<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/connection.php';
require_once __DIR__ . '/helpers.php';

$action = $_REQUEST['action'] ?? 'list';
$departments = btk_get_departments();
$roles = btk_get_roles();

if ($action === 'list') {
    // Seviye 1 (Aktif Üye) ve üzeri üye listesini görüntüleyebilir
    $actor = btk_require_member_list_access($conn);
    $actorLevel = btk_get_user_level($actor);

    $sql = "SELECT id, name, surname, email, register_date, level, is_active_member, club_role, department FROM users ORDER BY level DESC, is_active_member DESC, name ASC";
    $res = $conn->query($sql);
    $members = [];
    while ($res && ($row = $res->fetch_assoc())) {
        $row['id'] = (int)$row['id'];
        $row['level'] = (int)$row['level'];
        $row['is_active_member'] = (int)$row['is_active_member'];
        $row['role_label'] = $roles[$row['club_role']] ?? 'Üye';
        $row['level_label'] = btk_level_label($row['level']);
        $row['department_label'] = $row['department'] ? ($departments[$row['department']] ?? $row['department']) : '-';
        $members[] = $row;
    }
    echo json_encode([
        'status' => 'success',
        'data' => $members,
        'departments' => $departments,
        'roles' => $roles,
        'actor_level' => $actorLevel,
        'actor_id' => (int)$actor['id'],
    ]);
    $conn->close();
    exit;
}

// Aşağıdaki tüm yazma işlemleri en az Seviye 2 (Birim Başkan Yardımcısı+) gerektirir
$manager = btk_require_manager($conn);
$actorLevel = btk_get_user_level($manager);
$actorId = (int)$manager['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'toggle_active') {
    $userId = (int)($_POST['user_id'] ?? 0);
    $isActive = (int)($_POST['is_active_member'] ?? 0) ? 1 : 0;

    if ($actorLevel < 5 && $userId === $actorId) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Kendi üyelik seviyenizi değiştiremezsiniz.']);
        $conn->close();
        exit;
    }

    $tRes = $conn->query("SELECT id, level, is_active_member, club_role FROM users WHERE id = {$userId} LIMIT 1");
    $target = $tRes ? $tRes->fetch_assoc() : null;
    if (!$target) {
        echo json_encode(['status' => 'error', 'message' => 'Kullanıcı bulunamadı.']);
        $conn->close();
        exit;
    }
    $targetLevel = (int)$target['level'];
    if ($actorLevel < 5 && $targetLevel >= $actorLevel) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Yalnızca kendinizden düşük seviyedeki üyeleri düzenleyebilirsiniz.']);
        $conn->close();
        exit;
    }

    if ($isActive === 0 && $actorLevel < 4) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Aktif üyelikten çıkarma/değişiklik işlemi yalnızca Seviye 4+ (Kulüp Başkan Yardımcısı / Kulüp Başkanı) yetkisindedir.']);
        $conn->close();
        exit;
    }

    if ($isActive === 1) {
        $newLevel = max(1, $targetLevel);
        $stmt = $conn->prepare("UPDATE users SET is_active_member = 1, level = ? WHERE id = ?");
        $stmt->bind_param("ii", $newLevel, $userId);
    } else {
        // Pasife çekilince rolü Üye (0) ve birimi NULL olur
        $stmt = $conn->prepare("UPDATE users SET is_active_member = 0, level = 0, club_role = 'uye', department = NULL WHERE id = ?");
        $stmt->bind_param("i", $userId);
    }
    $ok = $stmt->execute();
    $stmt->close();

    echo json_encode($ok
        ? ['status' => 'success', 'message' => $isActive ? 'Üye Aktif Üye (Seviye 1) olarak işaretlendi.' : 'Üye Standart Üye (Seviye 0) olarak güncellendi.']
        : ['status' => 'error', 'message' => 'İşlem başarısız.']);
    $conn->close();
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'update_role') {
    $userId = (int)($_POST['user_id'] ?? 0);
    $isActive = isset($_POST['is_active_member']) ? (int)$_POST['is_active_member'] : 0;
    $clubRole = $_POST['club_role'] ?? 'uye';
    $department = $_POST['department'] ?? null;
    if ($department === '') {
        $department = null;
    }

    if ($actorLevel < 5 && $userId === $actorId) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Kendi rolünüzü veya biriminizi değiştiremezsiniz.']);
        $conn->close();
        exit;
    }

    $tRes = $conn->query("SELECT id, level, is_active_member, club_role, department FROM users WHERE id = {$userId} LIMIT 1");
    $target = $tRes ? $tRes->fetch_assoc() : null;
    if (!$target) {
        echo json_encode(['status' => 'error', 'message' => 'Kullanıcı bulunamadı.']);
        $conn->close();
        exit;
    }
    $targetLevel = (int)$target['level'];
    if ($actorLevel < 5 && $targetLevel >= $actorLevel) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Yalnızca kendinizden düşük seviyedeki üyeleri düzenleyebilirsiniz.']);
        $conn->close();
        exit;
    }

    if (!array_key_exists($clubRole, $roles)) {
        echo json_encode(['status' => 'error', 'message' => 'Geçersiz rol seçimi.']);
        $conn->close();
        exit;
    }
    if ($department !== null && !array_key_exists($department, $departments)) {
        echo json_encode(['status' => 'error', 'message' => 'Geçersiz birim seçimi.']);
        $conn->close();
        exit;
    }

    // Seviye 2 ve 3: Sadece henüz birimi atanmamış aktif üyeye ilk kez birim atayabilir; değişiklik (birim/rol değiştirme) 4+ yetkisindedir
    if ($actorLevel < 4) {
        $currentDept = $target['department'] ?? '';
        $currentRole = $target['club_role'] ?? 'uye';
        $currentActive = (int)$target['is_active_member'];

        if ($currentActive === 0 && $isActive === 0) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Birim ataması için üyenin önce Aktif Üye olması gerekir.']);
            $conn->close();
            exit;
        }
        if ($clubRole !== $currentRole) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Rol değişikliği yalnızca Seviye 4+ yetkisindedir.']);
            $conn->close();
            exit;
        }
        if ($currentDept !== '' && $currentDept !== null && $department !== $currentDept) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Mevcut birim değişikliği yalnızca Seviye 4+ yetkisindedir.']);
            $conn->close();
            exit;
        }
        $isActive = 1;
        $newLevel = max(1, $targetLevel);
    } else {
        // Seviye 4 ve 5
        if ($isActive === 0) {
            $clubRole = 'uye';
            $department = null;
        }
        $newLevel = btk_role_to_level($clubRole, $isActive);
        if ($newLevel > 0) {
            $isActive = 1;
        }
        // Seviye 4 kendisiyle aynı veya üst seviyeye (4 veya 5) atama yapamaz; Seviye 5 alt seviyeleri (0-4) atar
        if ($newLevel >= $actorLevel && $actorLevel < 5) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Kendi seviyenize veya üstüne rol atayamazsınız.']);
            $conn->close();
            exit;
        }
    }

    $stmt = $conn->prepare("UPDATE users SET is_active_member = ?, club_role = ?, department = ?, level = ? WHERE id = ?");
    $stmt->bind_param("issii", $isActive, $clubRole, $department, $newLevel, $userId);
    $ok = $stmt->execute();
    $stmt->close();

    echo json_encode($ok
        ? ['status' => 'success', 'message' => 'Üye rolü ve seviyesi güncellendi.']
        : ['status' => 'error', 'message' => 'Güncelleme başarısız oldu.']);
    $conn->close();
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'create_member') {
    $name = trim($_POST['name'] ?? '');
    $surname = trim($_POST['surname'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '123456';
    $isActive = (int)($_POST['is_active_member'] ?? 1) ? 1 : 0;
    $clubRole = $_POST['club_role'] ?? 'uye';
    $department = ($_POST['department'] ?? '') !== '' ? $_POST['department'] : null;

    if ($name === '' || $surname === '' || $email === '') {
        echo json_encode(['status' => 'error', 'message' => 'Ad, soyad ve e-posta zorunludur.']);
        $conn->close();
        exit;
    }

    if ($actorLevel < 4) {
        $clubRole = 'uye';
    }
    if (in_array($clubRole, ['baskan', 'baskan_yardimcisi'], true)) {
        $department = null;
    }
    if ($isActive === 0) {
        $clubRole = 'uye';
        $department = null;
    }

    $newLevel = btk_role_to_level($clubRole, $isActive);
    if ($newLevel >= $actorLevel && $actorLevel < 5) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Kendi seviyenize eşit veya daha yüksek seviyede üye oluşturamazsınız.']);
        $conn->close();
        exit;
    }
    if ($newLevel > 0) $isActive = 1;

    $chk = $conn->prepare("SELECT id FROM users WHERE email = ?");
    $chk->bind_param("s", $email);
    $chk->execute();
    $chk->store_result();
    if ($chk->num_rows > 0) {
        echo json_encode(['status' => 'error', 'message' => 'Bu e-posta adresi zaten kayıtlı.']);
        $chk->close();
        $conn->close();
        exit;
    }
    $chk->close();

    $hashed = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $conn->prepare("INSERT INTO users (name, surname, email, password, level, is_active_member, club_role, department) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("ssssiiss", $name, $surname, $email, $hashed, $newLevel, $isActive, $clubRole, $department);
    $ok = $stmt->execute();
    $newId = $conn->insert_id;
    $stmt->close();

    echo json_encode($ok
        ? ['status' => 'success', 'message' => 'Yeni üye eklendi.', 'id' => $newId]
        : ['status' => 'error', 'message' => 'Üye eklenemedi.']);
    $conn->close();
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Geçersiz işlem.']);
$conn->close();
