<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/connection.php';

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $name = trim($_POST['name'] ?? '');
        $surname = trim($_POST['surname'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($name === '' || $surname === '' || $email === '' || $password === '') {
            echo json_encode(['status' => 'error', 'message' => 'Lütfen tüm alanları doldurun.']);
            exit;
        }

        // E-posta kontrolü
        $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
        if (!$stmt) {
            require_once __DIR__ . '/init_db.php';
            $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
        }
        if (!$stmt) {
            echo json_encode(['status' => 'error', 'message' => 'Veritabanı sorgu hatası: ' . $conn->error]);
            exit;
        }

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

        // Kayıt olan her kullanıcı kulüp üyesi (level=0, club_role='uye', is_active_member=0) olarak kaydedilir
        $stmt = $conn->prepare("INSERT INTO users (name, surname, email, password, level, is_active_member, club_role) VALUES (?, ?, ?, ?, 0, 0, 'uye')");
        if (!$stmt) {
            // cPanel'de yeni sütunlar henüz eklenmediyse init_db.php ile otomatik ekle ve tekrar dene
            require_once __DIR__ . '/init_db.php';
            $stmt = $conn->prepare("INSERT INTO users (name, surname, email, password, level, is_active_member, club_role) VALUES (?, ?, ?, ?, 0, 0, 'uye')");
        }
        if (!$stmt) {
            $stmt = $conn->prepare("INSERT INTO users (name, surname, email, pass) VALUES (?, ?, ?, ?)");
        }

        if ($stmt) {
            $stmt->bind_param("ssss", $name, $surname, $email, $hashed_password);
            if ($stmt->execute()) {
                $_SESSION['user_id'] = $conn->insert_id;
                $_SESSION['user_name'] = $name;
                $_SESSION['user_level'] = 0;
                $_SESSION['club_role'] = 'uye';
                echo json_encode(['status' => 'success', 'message' => 'KBÜ BTK üyeliğiniz oluşturuldu! Profilinize yönlendiriliyorsunuz...']);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Kayıt sırasında bir hata oluştu: ' . $stmt->error]);
            }
            $stmt->close();
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Veritabanı sütun hatası: ' . $conn->error]);
        }
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Geçersiz istek yöntemi.']);
    }
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => 'Sunucu hatası: ' . $e->getMessage()]);
}
$conn->close();
