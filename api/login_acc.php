<?php
session_start();
header('Content-Type: application/json');
require_once 'connection.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {
        echo json_encode(['status' => 'error', 'message' => 'Lütfen e-posta ve şifrenizi girin.']);
        exit;
    }

    $stmt = $conn->prepare("SELECT id, name, surname, password, level FROM users WHERE email = ?");
    if (!$stmt) {
        // fallback in case column is named 'pass'
        $stmt = $conn->prepare("SELECT id, name, surname, pass as password, level FROM users WHERE email = ?");
    }
    
    if ($stmt) {
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($row = $result->fetch_assoc()) {
            // Check plain text match or hashed match
            if ($password === $row['password'] || password_verify($password, $row['password'])) {
                $_SESSION['user_id'] = $row['id'];
                $_SESSION['user_name'] = $row['name'];
                $_SESSION['user_level'] = $row['level'];
                
                echo json_encode(['status' => 'success', 'message' => 'Giriş başarılı! Yönlendiriliyorsunuz...']);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Hatalı şifre.']);
            }
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Bu e-posta adresiyle kayıtlı kullanıcı bulunamadı.']);
        }
        $stmt->close();
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Veritabanı hatası.']);
    }
}
$conn->close();
?>
