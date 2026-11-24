<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/connection.php';
require_once __DIR__ . '/helpers.php';

$manager = btk_require_manager($conn);
$action = $_REQUEST['action'] ?? 'list';

if ($action === 'list') {
    $res = $conn->query("SELECT id, event_name, event_date, event_des, event_url, event_page FROM event ORDER BY event_date DESC");
    $rows = [];
    while ($res && ($r = $res->fetch_assoc())) {
        $rows[] = $r;
    }
    echo json_encode(['status' => 'success', 'data' => $rows]);
    $conn->close();
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($action === 'create' || $action === 'update')) {
    $id = (int)($_POST['id'] ?? 0);
    $name = trim($_POST['event_name'] ?? '');
    $dateRaw = trim($_POST['event_date'] ?? '');
    $des = trim($_POST['event_des'] ?? '');
    $page = trim($_POST['event_page'] ?? '');
    $imageName = trim($_POST['event_url'] ?? '');

    if ($name === '' || $dateRaw === '' || $des === '') {
        echo json_encode(['status' => 'error', 'message' => 'Etkinlik adı, tarih ve açıklama zorunludur.']);
        $conn->close();
        exit;
    }

    // datetime-local formatı "2026-11-27T14:00" -> "2026-11-27 14:00:00"
    $dateNormalized = str_replace('T', ' ', $dateRaw);
    if (strlen($dateNormalized) === 16) {
        $dateNormalized .= ':00';
    }

    // Dosya yükleme varsa kaydet
    if (!empty($_FILES['event_image']['name']) && $_FILES['event_image']['error'] === UPLOAD_ERR_OK) {
        $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        $ext = strtolower(pathinfo($_FILES['event_image']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed, true)) {
            echo json_encode(['status' => 'error', 'message' => 'Sadece jpg, png, webp veya gif görselleri yüklenebilir.']);
            $conn->close();
            exit;
        }
        $targetName = 'event_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
        $targetPath = dirname(__DIR__) . '/assets/img/' . $targetName;
        if (move_uploaded_file($_FILES['event_image']['tmp_name'], $targetPath)) {
            $imageName = $targetName;
        }
    }

    if ($action === 'create') {
        $stmt = $conn->prepare("INSERT INTO event (event_name, event_date, event_des, event_url, event_page) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("sssss", $name, $dateNormalized, $des, $imageName, $page);
        $ok = $stmt->execute();
        $newId = $conn->insert_id;
        $stmt->close();
        echo json_encode($ok
            ? ['status' => 'success', 'message' => 'Etkinlik başarıyla paylaşıldı.', 'id' => $newId]
            : ['status' => 'error', 'message' => 'Etkinlik kaydedilemedi.']);
    } else {
        if ($imageName === '' && $id > 0) {
            $cur = $conn->query("SELECT event_url FROM event WHERE id = $id");
            if ($cur && ($c = $cur->fetch_assoc())) {
                $imageName = $c['event_url'] ?? '';
            }
        }
        $stmt = $conn->prepare("UPDATE event SET event_name = ?, event_date = ?, event_des = ?, event_url = ?, event_page = ? WHERE id = ?");
        $stmt->bind_param("sssssi", $name, $dateNormalized, $des, $imageName, $page, $id);
        $ok = $stmt->execute();
        $stmt->close();
        echo json_encode($ok
            ? ['status' => 'success', 'message' => 'Etkinlik güncellendi.']
            : ['status' => 'error', 'message' => 'Etkinlik güncellenemedi.']);
    }
    $conn->close();
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    $stmt = $conn->prepare("DELETE FROM event WHERE id = ?");
    $stmt->bind_param("i", $id);
    $ok = $stmt->execute();
    $stmt->close();
    echo json_encode($ok
        ? ['status' => 'success', 'message' => 'Etkinlik silindi.']
        : ['status' => 'error', 'message' => 'Etkinlik silinemedi.']);
    $conn->close();
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Geçersiz işlem.']);
$conn->close();
