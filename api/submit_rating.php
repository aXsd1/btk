<?php
header('Content-Type: application/json');
require_once 'connection.php';

$project_id = $_POST['project_id'] ?? null;
$puan_one = $_POST['puan_one'] ?? null;
$puan_two = $_POST['puan_two'] ?? null;
$puan_three = $_POST['puan_three'] ?? null;
$puan_four = $_POST['puan_four'] ?? null;

if (!$project_id || !is_numeric($puan_one) || !is_numeric($puan_two) || !is_numeric($puan_three) || !is_numeric($puan_four)) {
    echo json_encode(['status' => 'error', 'message' => 'Lütfen tüm alanları geçerli bir şekilde doldurun.']);
    exit;
}

// In a real scenario, you'd likely sum or average scores into a separate table based on user.
// Since the prompt instructs to update these columns directly, we just do a direct UPDATE.
$stmt = $conn->prepare("UPDATE hackathon26 SET puan_one = ?, puan_two = ?, puan_three = ?, puan_four = ? WHERE id = ?");
if ($stmt) {
    $stmt->bind_param("ddddi", $puan_one, $puan_two, $puan_three, $puan_four, $project_id);
    if ($stmt->execute()) {
        echo json_encode(['status' => 'success']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Güncelleme başarısız.']);
    }
    $stmt->close();
} else {
    echo json_encode(['status' => 'error', 'message' => 'Veritabanı hatası.']);
}
$conn->close();
?>
