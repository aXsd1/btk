<?php
session_start();
header('Content-Type: application/json');
require_once 'connection.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = $_POST['name'] ?? '';
    $surname = $_POST['surname'] ?? '';
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';

    if (empty($name) || empty($surname) || empty($email) || empty($password)) {
        echo json_encode(['status' => 'error', 'message' => 'Lütfen tüm alanları doldurun.']);
        exit;
    }

    // Check if email already exists
    $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $stmt->store_result();
    
    if ($stmt->num_rows > 0) {
        echo json_encode(['status' => 'error', 'message' => 'Bu e-posta adresi zaten kullanımda.']);
        $stmt->close();
        exit;
    }
    $stmt->close();

    $hashed_password = password_hash($password, PASSWORD_DEFAULT);

    // Assuming the table might have a `password` column
    $stmt = $conn->prepare("INSERT INTO users (name, surname, email, password) VALUES (?, ?, ?, ?)");
    if (!$stmt) {
        // Fallback if the column is missing or named differently (e.g., 'pass')
        $stmt = $conn->prepare("INSERT INTO users (name, surname, email, pass) VALUES (?, ?, ?, ?)");
    }
    
    if ($stmt) {
        $stmt->bind_param("ssss", $name, $surname, $email, $hashed_password);
        if ($stmt->execute()) {
            $_SESSION['user_id'] = $conn->insert_id;
            $_SESSION['user_name'] = $name;
            $_SESSION['user_level'] = 0;
            echo json_encode(['status' => 'success', 'message' => 'Kayıt başarılı! Giriş yapılıyor...']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Kayıt sırasında bir hata oluştu.']);
        }
        $stmt->close();
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Veritabanı sütun hatası. Lütfen "password" sütununun olduğundan emin olun.']);
    }
}
$conn->close();
?>
