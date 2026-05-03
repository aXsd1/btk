<?php
session_start();
header('Content-Type: application/json');
require_once 'connection.php';

// Kullanıcı girişi kontrolü
$user_id = $_SESSION['user_id'] ?? null;
if (!$user_id) {
    echo json_encode(['status' => 'error', 'message' => 'Lütfen oy vermek için giriş yapın.']);
    exit;
}

$project_id = $_POST['project_id'] ?? null;
$puan_one = $_POST['puan_one'] ?? null;
$puan_two = $_POST['puan_two'] ?? null;
$puan_three = $_POST['puan_three'] ?? null;
$puan_four = $_POST['puan_four'] ?? null;

if (!$project_id || !is_numeric($puan_one) || !is_numeric($puan_two) || !is_numeric($puan_three) || !is_numeric($puan_four)) {
    echo json_encode(['status' => 'error', 'message' => 'Lütfen tüm alanları geçerli bir şekilde doldurun.']);
    exit;
}

// Kullanıcının daha önce bu projeye oy verip vermediğini kontrol edelim
$check_stmt = $conn->prepare("SELECT id FROM hackathon26_vote WHERE project_id = ? AND user_id = ?");
if ($check_stmt) {
    $check_stmt->bind_param("ii", $project_id, $user_id);
    $check_stmt->execute();
    $check_stmt->store_result();
    if ($check_stmt->num_rows > 0) {
        echo json_encode(['status' => 'error', 'message' => 'Bu projeye zaten oy verdiniz.']);
        $check_stmt->close();
        exit;
    }
    $check_stmt->close();
}

$stmt = $conn->prepare("INSERT INTO hackathon26_vote (project_id, user_id, puan_one, puan_two, puan_three, puan_four) VALUES (?, ?, ?, ?, ?, ?)");
if ($stmt) {
    $stmt->bind_param("iidddd", $project_id, $user_id, $puan_one, $puan_two, $puan_three, $puan_four);
    if ($stmt->execute()) {
        echo json_encode(['status' => 'success']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Oy kaydetme başarısız.']);
    }
    $stmt->close();
} else {
    echo json_encode(['status' => 'error', 'message' => 'Veritabanı hatası.']);
}
$conn->close();
?>
