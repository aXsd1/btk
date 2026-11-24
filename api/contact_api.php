<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/connection.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Geçersiz istek.']);
    $conn->close();
    exit;
}

$fullName = trim($_POST['full_name'] ?? '');
$email = trim($_POST['email'] ?? '');
$message = trim($_POST['message'] ?? '');

if ($fullName === '' || $email === '' || $message === '') {
    echo json_encode(['status' => 'error', 'message' => 'Lütfen tüm alanları doldurun.']);
    $conn->close();
    exit;
}

$stmt = $conn->prepare("INSERT INTO contact_messages (full_name, email, message) VALUES (?, ?, ?)");
$stmt->bind_param("sss", $fullName, $email, $message);
$ok = $stmt->execute();
$stmt->close();
$conn->close();

echo json_encode($ok
    ? ['status' => 'success', 'message' => 'Mesajınız KBÜ BTK ekibine iletildi! En kısa sürede dönüş yapacağız.']
    : ['status' => 'error', 'message' => 'Mesaj gönderilirken bir hata oluştu.']);
