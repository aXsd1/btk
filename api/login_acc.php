<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/connection.php';

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($email === '' || $password === '') {
            echo json_encode(['status' => 'error', 'message' => 'Lütfen e-posta ve şifrenizi girin.']);
            exit;
        }

        $stmt = $conn->prepare("SELECT id, name, surname, password, level, club_role FROM users WHERE email = ?");
        if (!$stmt) {
            require_once __DIR__ . '/init_db.php';
            $stmt = $conn->prepare("SELECT id, name, surname, password, level, club_role FROM users WHERE email = ?");
        }
        if (!$stmt) {
            $stmt = $conn->prepare("SELECT id, name, surname, pass as password, level, 'uye' as club_role FROM users WHERE email = ?");
        }

        if ($stmt) {
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($row = $result->fetch_assoc()) {
                if (password_verify($password, $row['password'])) {
                    $_SESSION['user_id'] = $row['id'];
                    $_SESSION['user_name'] = $row['name'];
                    $_SESSION['user_level'] = (int)$row['level'];
                    $_SESSION['club_role'] = $row['club_role'] ?? 'uye';

                    echo json_encode(['status' => 'success', 'message' => 'Giriş başarılı! Yönlendiriliyorsunuz...']);
                } else {
                    echo json_encode(['status' => 'error', 'message' => 'Hatalı şifre.']);
                }
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Bu e-posta adresiyle kayıtlı kullanıcı bulunamadı.']);
            }
            $stmt->close();
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Veritabanı hatası: ' . $conn->error]);
        }
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Geçersiz istek yöntemi.']);
    }
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => 'Sunucu hatası: ' . $e->getMessage()]);
}
$conn->close();
