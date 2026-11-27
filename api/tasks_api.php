<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/connection.php';
require_once __DIR__ . '/helpers.php';

$action = $_REQUEST['action'] ?? 'list';
$departments = btk_get_departments();

// Üyenin kendi görevlerini görüntülemesi için giriş kontrolü yeterli
if ($action === 'my_tasks') {
    $user = btk_current_user($conn);
    if (!$user) {
        http_response_code(401);
        echo json_encode(['status' => 'error', 'message' => 'Oturum açmanız gerekiyor.']);
        $conn->close();
        exit;
    }
    $uid = (int)$user['id'];
    $stmt = $conn->prepare("
        SELECT t.id, t.title, t.description, t.department, t.task_date, t.start_hour, t.end_hour,
               ta.formatted_range, ta.email_sent, ta.created_at
        FROM task_assignments ta
        JOIN tasks t ON t.id = ta.task_id
        WHERE ta.user_id = ?
        ORDER BY t.task_date DESC, t.start_hour ASC
    ");
    $stmt->bind_param("i", $uid);
    $stmt->execute();
    $res = $stmt->get_result();
    $items = [];
    while ($r = $res->fetch_assoc()) {
        $r['department_label'] = $r['department'] ? ($departments[$r['department']] ?? $r['department']) : 'Kulüp Geneli';
        $r['date_pretty'] = btk_format_turkish_date($r['task_date']);
        $items[] = $r;
    }
    $stmt->close();
    echo json_encode(['status' => 'success', 'data' => $items]);
    $conn->close();
    exit;
}

// Diğer tüm görevlendirme işlemleri yönetici yetkisi gerektirir
$manager = btk_require_manager($conn);

if ($action === 'calendar') {
    // Varsayılan hafta: 2026-11-23 Pazartesi (27 Kasım Cuma'yı içeren hafta) veya kullanıcının seçtiği tarih
    $weekStartStr = $_GET['week_start'] ?? '2026-11-23';
    $deptFilter = $_GET['department'] ?? '';

    $ts = strtotime($weekStartStr);
    if (!$ts) $ts = strtotime('2026-11-23');
    // Pazartesi'ye hizala
    $dow = (int)date('N', $ts);
    if ($dow !== 1) {
        $ts = strtotime('-' . ($dow - 1) . ' days', $ts);
    }

    // Aktif üyeleri getir
    $memberSql = "SELECT id, name, surname, email, club_role, department FROM users WHERE is_active_member = 1";
    if ($deptFilter !== '' && array_key_exists($deptFilter, $departments)) {
        $deptEsc = $conn->real_escape_string($deptFilter);
        $memberSql .= " AND (department = '{$deptEsc}' OR club_role IN ('baskan', 'baskan_yardimcisi'))";
    }
    $memberSql .= " ORDER BY name ASC, surname ASC";

    $mRes = $conn->query($memberSql);
    $members = [];
    while ($mRes && ($m = $mRes->fetch_assoc())) {
        $m['id'] = (int)$m['id'];
        $m['department_label'] = $m['department'] ? ($departments[$m['department']] ?? $m['department']) : 'Kulüp Yönetimi';
        $members[$m['id']] = $m;
    }

    // Tüm ders programlarını (dolu saatleri) çek
    $busyMap = []; // [user_id][day_of_week][hour] = course_name
    $sRes = $conn->query("SELECT user_id, day_of_week, hour, course_name FROM schedules");
    while ($sRes && ($s = $sRes->fetch_assoc())) {
        $busyMap[(int)$s['user_id']][(int)$s['day_of_week']][(int)$s['hour']] = $s['course_name'];
    }

    $days = [];
    $dayNames = [1 => 'Pazartesi', 2 => 'Salı', 3 => 'Çarşamba', 4 => 'Perşembe', 5 => 'Cuma', 6 => 'Cumartesi', 7 => 'Pazar'];
    $monthsTr = [1 => 'Ocak', 2 => 'Şubat', 3 => 'Mart', 4 => 'Nisan', 5 => 'Mayıs', 6 => 'Haziran', 7 => 'Temmuz', 8 => 'Ağustos', 9 => 'Eylül', 10 => 'Ekim', 11 => 'Kasım', 12 => 'Aralık'];

    for ($d = 0; $d < 7; $d++) {
        $dayTs = strtotime("+{$d} days", $ts);
        $dateIso = date('Y-m-d', $dayTs);
        $dayOfWeek = (int)date('N', $dayTs);
        $dayLabel = date('j', $dayTs) . ' ' . ($monthsTr[(int)date('n', $dayTs)] ?? '') . ' ' . ($dayNames[$dayOfWeek] ?? '');

        $hours = [];
        for ($h = 8; $h <= 19; $h++) {
            $freeMembers = [];
            $busyMembers = [];
            foreach ($members as $uid => $m) {
                if (isset($busyMap[$uid][$dayOfWeek][$h])) {
                    $busyMembers[] = [
                        'id' => $uid,
                        'name' => $m['name'] . ' ' . $m['surname'],
                        'first_name' => $m['name'],
                        'course' => $busyMap[$uid][$dayOfWeek][$h],
                    ];
                } else {
                    $freeMembers[] = [
                        'id' => $uid,
                        'name' => $m['name'] . ' ' . $m['surname'],
                        'first_name' => $m['name'],
                        'email' => $m['email'],
                        'department' => $m['department_label'],
                    ];
                }
            }
            $hours[$h] = [
                'hour' => $h,
                'label' => sprintf('%02d:00 - %02d:00', $h, $h + 1),
                'free_count' => count($freeMembers),
                'free_members' => $freeMembers,
                'busy_members' => $busyMembers,
            ];
        }

        $days[] = [
            'date' => $dateIso,
            'day_of_week' => $dayOfWeek,
            'label' => $dayLabel,
            'short_label' => date('j', $dayTs) . ' ' . ($monthsTr[(int)date('n', $dayTs)] ?? ''),
            'day_name' => $dayNames[$dayOfWeek] ?? '',
            'hours' => $hours,
        ];
    }

    echo json_encode([
        'status' => 'success',
        'week_start' => date('Y-m-d', $ts),
        'week_end' => date('Y-m-d', strtotime('+6 days', $ts)),
        'members' => array_values($members),
        'days' => $days,
    ]);
    $conn->close();
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'create') {
    $raw = file_get_contents('php://input');
    $payload = json_decode($raw, true);
    if (!is_array($payload)) {
        $payload = $_POST;
    }

    $title = trim($payload['title'] ?? '');
    $description = trim($payload['description'] ?? '');
    $department = ($payload['department'] ?? '') !== '' ? $payload['department'] : null;
    $taskDate = trim($payload['task_date'] ?? '');
    $startHour = (int)($payload['start_hour'] ?? 0);
    $endHour = (int)($payload['end_hour'] ?? 0);
    // assignments: { "user_id": [12, 13, 14], ... }
    $assignments = $payload['assignments'] ?? [];

    if ($title === '' || $taskDate === '' || $startHour < 8 || $endHour <= $startHour || empty($assignments)) {
        echo json_encode(['status' => 'error', 'message' => 'Görev başlığı, geçerli tarih/saat aralığı ve en az bir kişi tahsisi zorunludur.']);
        $conn->close();
        exit;
    }

    $creatorId = (int)$manager['id'];
    $stmt = $conn->prepare("INSERT INTO tasks (title, description, department, task_date, start_hour, end_hour, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("ssssiii", $title, $description, $department, $taskDate, $startHour, $endHour, $creatorId);
    if (!$stmt->execute()) {
        echo json_encode(['status' => 'error', 'message' => 'Görev oluşturulamadı.']);
        $stmt->close();
        $conn->close();
        exit;
    }
    $taskId = (int)$conn->insert_id;
    $stmt->close();

    $deptLabel = $department ? ($departments[$department] ?? $department) : 'Kulüp Geneli';
    $mailResults = [];
    $sentCount = 0;
    $failCount = 0;

    $insAssign = $conn->prepare("INSERT INTO task_assignments (task_id, user_id, assigned_hours, formatted_range, email_sent, email_content) VALUES (?, ?, ?, ?, ?, ?)");
    $uStmt = $conn->prepare("SELECT id, name, surname, email FROM users WHERE id = ?");

    foreach ($assignments as $uidRaw => $hoursArr) {
        $uid = (int)$uidRaw;
        if (!is_array($hoursArr) || empty($hoursArr)) continue;
        $cleanHours = array_values(array_unique(array_map('intval', $hoursArr)));
        sort($cleanHours);
        $formattedRange = btk_format_hour_ranges($cleanHours);
        $hoursJson = json_encode($cleanHours);

        $uStmt->bind_param("i", $uid);
        $uStmt->execute();
        $uRes = $uStmt->get_result();
        $uRow = $uRes->fetch_assoc();
        if (!$uRow) continue;

        $fullName = $uRow['name'] . ' ' . $uRow['surname'];
        $mailInfo = btk_send_assignment_mail(
            $conn,
            $taskId,
            $uid,
            $uRow['email'],
            $fullName,
            $title,
            $taskDate,
            $formattedRange,
            $deptLabel,
            $description
        );
        $mailResults[] = $mailInfo;

        $emailSentFlag = ($mailInfo['status'] === 'sent') ? 1 : 0;
        if ($emailSentFlag === 1) {
            $sentCount++;
        } else {
            $failCount++;
        }

        $emailBody = $mailInfo['body'];
        $insAssign->bind_param("iissis", $taskId, $uid, $hoursJson, $formattedRange, $emailSentFlag, $emailBody);
        $insAssign->execute();
    }
    $uStmt->close();
    $insAssign->close();

    $msg = $failCount === 0
        ? "Görev oluşturuldu ve tahsis edilen üyelere ({$sentCount} kişi) e-posta bildirimi gönderildi."
        : "Görev oluşturuldu. {$sentCount} e-posta gönderildi, {$failCount} e-posta gönderilemedi.";

    echo json_encode([
        'status' => 'success',
        'message' => $msg,
        'task_id' => $taskId,
        'mails' => $mailResults,
    ]);
    $conn->close();
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'delete') {
    $taskId = (int)($_POST['id'] ?? 0);
    if ($taskId <= 0) {
        $raw = file_get_contents('php://input');
        $payload = json_decode($raw, true);
        if (is_array($payload)) {
            $taskId = (int)($payload['id'] ?? 0);
        }
    }

    if ($taskId <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Geçersiz görev ID.']);
        $conn->close();
        exit;
    }

    $tStmt = $conn->prepare("SELECT id, title, description, department, task_date, start_hour, end_hour FROM tasks WHERE id = ?");
    $tStmt->bind_param("i", $taskId);
    $tStmt->execute();
    $tRes = $tStmt->get_result();
    $taskRow = $tRes->fetch_assoc();
    $tStmt->close();

    if (!$taskRow) {
        echo json_encode(['status' => 'error', 'message' => 'Görev bulunamadı.']);
        $conn->close();
        exit;
    }

    $aStmt = $conn->prepare("
        SELECT ta.user_id, ta.formatted_range, u.name, u.surname, u.email
        FROM task_assignments ta
        JOIN users u ON u.id = ta.user_id
        WHERE ta.task_id = ?
    ");
    $aStmt->bind_param("i", $taskId);
    $aStmt->execute();
    $aRes = $aStmt->get_result();
    $assignedUsers = [];
    while ($aRes && ($aRow = $aRes->fetch_assoc())) {
        $assignedUsers[] = $aRow;
    }
    $aStmt->close();

    $delStmt = $conn->prepare("DELETE FROM tasks WHERE id = ?");
    $delStmt->bind_param("i", $taskId);
    if (!$delStmt->execute()) {
        echo json_encode(['status' => 'error', 'message' => 'Görev silinemedi.']);
        $delStmt->close();
        $conn->close();
        exit;
    }
    $delStmt->close();

    $deptLabel = $taskRow['department'] ? ($departments[$taskRow['department']] ?? $taskRow['department']) : 'Kulüp Geneli';
    $mailResults = [];
    $sentCount = 0;
    $failCount = 0;

    foreach ($assignedUsers as $u) {
        $fullName = trim($u['name'] . ' ' . $u['surname']);
        $mailInfo = btk_send_task_cancellation_mail(
            $conn,
            $taskId,
            (int)$u['user_id'],
            $u['email'],
            $fullName,
            $taskRow['title'],
            $taskRow['task_date'],
            $u['formatted_range'],
            $deptLabel,
            (string)($taskRow['description'] ?? '')
        );
        $mailResults[] = $mailInfo;
        if ($mailInfo['status'] === 'sent') {
            $sentCount++;
        } else {
            $failCount++;
        }
    }

    if (count($assignedUsers) === 0) {
        $msg = 'Görev silindi.';
    } elseif ($failCount === 0) {
        $msg = "Görev silindi ve görevli kullanıcılara ({$sentCount} kişi) iptal bildirimi e-posta ile gönderildi.";
    } else {
        $msg = "Görev silindi. {$sentCount} iptal e-postası gönderildi, {$failCount} e-posta gönderilemedi.";
    }

    echo json_encode([
        'status' => 'success',
        'message' => $msg,
        'mails' => $mailResults,
    ]);
    $conn->close();
    exit;
}

if ($action === 'list') {
    $sql = "
        SELECT t.id, t.title, t.description, t.department, t.task_date, t.start_hour, t.end_hour, t.created_at,
               u.name AS creator_name, u.surname AS creator_surname
        FROM tasks t
        JOIN users u ON u.id = t.created_by
        ORDER BY t.task_date DESC, t.id DESC
    ";
    $res = $conn->query($sql);
    $tasks = [];
    while ($res && ($t = $res->fetch_assoc())) {
        $tid = (int)$t['id'];
        $t['department_label'] = $t['department'] ? ($departments[$t['department']] ?? $t['department']) : 'Kulüp Geneli';
        $t['date_pretty'] = btk_format_turkish_date($t['task_date']);
        $t['time_range'] = sprintf('%02d:00 - %02d:00', (int)$t['start_hour'], (int)$t['end_hour']);

        $aRes = $conn->query("
            SELECT ta.user_id, ta.formatted_range, ta.email_sent, ta.email_content, u.name, u.surname, u.email
            FROM task_assignments ta
            JOIN users u ON u.id = ta.user_id
            WHERE ta.task_id = {$tid}
            ORDER BY u.name ASC
        ");
        $assigns = [];
        while ($aRes && ($a = $aRes->fetch_assoc())) {
            $assigns[] = $a;
        }
        $t['assignments'] = $assigns;
        $tasks[] = $t;
    }

    // Son gönderilen mail kayıtları
    $mRes = $conn->query("SELECT id, task_id, recipient_email, recipient_name, subject, body, status, sent_at FROM mail_logs ORDER BY id DESC LIMIT 30");
    $mailLogs = [];
    while ($mRes && ($ml = $mRes->fetch_assoc())) {
        $mailLogs[] = $ml;
    }

    echo json_encode(['status' => 'success', 'data' => $tasks, 'mail_logs' => $mailLogs]);
    $conn->close();
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Geçersiz işlem.']);
$conn->close();
