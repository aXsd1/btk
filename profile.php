<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.html");
    exit;
}
require_once 'api/connection.php';

$user_id = $_SESSION['user_id'];
$stmt = $conn->prepare("SELECT name, surname, email, register_date, level FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();
$conn->close();

if (!$user) {
    session_destroy();
    header("Location: login.html");
    exit;
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/login.css">
    <title>Profilim - Baston Team Kuy</title>
    <link rel="stylesheet" href="assets/css/profile.css">
</head>
<body>
    <header>
        <div class="container">
            <div class="header-inner">
                <a href="index.html" class="logo">
                    <div class="logo-icon">BTK</div>
                    <span class="logo-text">BASTON TEAM KUY</span>
                </a>
                <nav>
                    <ul>
                        <li><a href="#">Ana Sayfa</a></li>
                        <li><a href="#etkinlikler">Etkinlikler</a></li>
                        <li><a href="#hakkimizda">Hakkımızda</a></li>
                        <li><a href="#iletisim">İletişim</a></li>
                    </ul>
                </nav>
                <a href="api/logout.php" class="btn btn-outline">Çıkış Yap</a>
            </div>
        </div>
    </header>

    <main class="container profile-container">
        <div class="profile-header">
            <div class="profile-avatar">
                <?php echo mb_substr($user['name'], 0, 1) . mb_substr($user['surname'], 0, 1); ?>
            </div>
            <div class="profile-info">
                <h1><?php echo htmlspecialchars($user['name'] . ' ' . $user['surname']); ?></h1>
                <p><?php echo htmlspecialchars($user['email']); ?></p>
            </div>
        </div>
        
        <div class="profile-body">
            <h3 style="margin-bottom: 24px; color: var(--color-teal-darker); font-family: var(--font-heading);">Hesap Bilgileri</h3>
            
            <div class="profile-details-grid">
                <div class="detail-item">
                    <span>İsim Soyisim</span>
                    <strong><?php echo htmlspecialchars($user['name'] . ' ' . $user['surname']); ?></strong>
                </div>
                <div class="detail-item">
                    <span>E-posta</span>
                    <strong><?php echo htmlspecialchars($user['email']); ?></strong>
                </div>
                <div class="detail-item">
                    <span>Kayıt Tarihi</span>
                    <strong><?php echo date('d M Y, H:i', strtotime($user['register_date'])); ?></strong>
                </div>
                <div class="detail-item">
                    <span>Hesap Türü</span>
                    <strong>
                        <?php if ($user['level'] > 0): ?>
                            <span class="badge admin">Yönetici</span>
                        <?php else: ?>
                            <span class="badge">Standart Üye</span>
                        <?php endif; ?>
                    </strong>
                </div>
            </div>
            
            <a href="api/logout.php" class="btn btn-primary logout-btn">Hesaptan Çıkış Yap</a>
        </div>
    </main>
</body>
</html>
