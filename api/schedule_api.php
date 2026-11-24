<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/connection.php';
require_once __DIR__ . '/helpers.php';

$currentUser = btk_current_user($conn);
if (!$currentUser) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Oturum açmanız gerekiyor.']);
    $conn->close();
    exit;
}

$action = $_REQUEST['action'] ?? 'get';
$targetUserId = isset($_REQUEST['user_id']) ? (int)$_REQUEST['user_id'] : (int)$currentUser['id'];
$isManager = btk_is_manager($currentUser);

// Yönetici değilse sadece kendi ders programını görebilir ve sadece aktif üyeyse düzenleyebilir
if ($targetUserId !== (int)$currentUser['id'] && !$isManager) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Başka bir üyenin ders programını düzenleme yetkiniz yok.']);
    $conn->close();
    exit;
}

if ($action === 'get') {
    $stmt = $conn->prepare("SELECT day_of_week, hour, course_name FROM schedules WHERE user_id = ? ORDER BY day_of_week, hour");
    $stmt->bind_param("i", $targetUserId);
    $stmt->execute();
    $res = $stmt->get_result();
    $slots = [];
    while ($row = $res->fetch_assoc()) {
        $slots[] = [
            'day_of_week' => (int)$row['day_of_week'],
            'hour'        => (int)$row['hour'],
            'course_name' => $row['course_name'],
        ];
    }
    $stmt->close();
    echo json_encode(['status' => 'success', 'user_id' => $targetUserId, 'slots' => $slots]);
    $conn->close();
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'toggle_slot') {
    if (!$isManager && (int)$currentUser['is_active_member'] !== 1) {
        echo json_encode(['status' => 'error', 'message' => 'Ders programı eklemek için Aktif Üye olarak sınıflandırılmış olmanız gerekir.']);
        $conn->close();
        exit;
    }

    $day = (int)($_POST['day_of_week'] ?? 0);
    $hour = (int)($_POST['hour'] ?? 0);
    $courseName = trim($_POST['course_name'] ?? 'Ders');
    if ($courseName === '') $courseName = 'Ders';

    if ($day < 1 || $day > 7 || $hour < 8 || $hour > 20) {
        echo json_encode(['status' => 'error', 'message' => 'Geçersiz gün veya saat aralığı (08:00 - 20:00).']);
        $conn->close();
        exit;
    }

    $chk = $conn->prepare("SELECT id FROM schedules WHERE user_id = ? AND day_of_week = ? AND hour = ?");
    $chk->bind_param("iii", $targetUserId, $day, $hour);
    $chk->execute();
    $res = $chk->get_result();
    $existing = $res->fetch_assoc();
    $chk->close();

    if ($existing) {
        $del = $conn->prepare("DELETE FROM schedules WHERE id = ?");
        $del->bind_param("i", $existing['id']);
        $del->execute();
        $del->close();
        echo json_encode(['status' => 'success', 'state' => 'free', 'message' => 'Saat müsait (boş) olarak işaretlendi.']);
    } else {
        $ins = $conn->prepare("INSERT INTO schedules (user_id, day_of_week, hour, course_name) VALUES (?, ?, ?, ?)");
        $ins->bind_param("iiis", $targetUserId, $day, $hour, $courseName);
        $ins->execute();
        $ins->close();
        echo json_encode(['status' => 'success', 'state' => 'busy', 'course_name' => $courseName, 'message' => 'Ders saati (dolu) olarak kaydedildi.']);
    }
    $conn->close();
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Geçersiz işlem.']);
$conn->close();
