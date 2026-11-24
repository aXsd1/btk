<?php
/**
 * Veritabanı şemasını güncelleyen ve başlangıç verilerini (seed) güvenli şekilde yükleyen betik.
 * CLI veya web üzerinden idempotent olarak çalıştırılabilir.
 */
if (!isset($conn) || !($conn instanceof mysqli)) {
    require_once __DIR__ . '/connection.php';
}
$conn->set_charset("utf8mb4");

function btk_column_exists(mysqli $conn, string $table, string $column): bool {
    $tableEsc = $conn->real_escape_string($table);
    $colEsc = $conn->real_escape_string($column);
    $res = $conn->query("SHOW COLUMNS FROM `{$tableEsc}` LIKE '{$colEsc}'");
    return $res && $res->num_rows > 0;
}

// 1. users tablosuna rol, birim ve aktif üye sütunları ekle
if (!btk_column_exists($conn, 'users', 'is_active_member')) {
    $conn->query("ALTER TABLE users ADD COLUMN is_active_member TINYINT(1) NOT NULL DEFAULT 0 AFTER level");
}
if (!btk_column_exists($conn, 'users', 'club_role')) {
    $conn->query("ALTER TABLE users ADD COLUMN club_role VARCHAR(32) NOT NULL DEFAULT 'uye' AFTER is_active_member");
}
if (!btk_column_exists($conn, 'users', 'department')) {
    $conn->query("ALTER TABLE users ADD COLUMN department VARCHAR(32) DEFAULT NULL AFTER club_role");
}

// 2. event tablosu sütun boyutlarını genişlet
$conn->query("ALTER TABLE event MODIFY COLUMN event_name VARCHAR(150) NOT NULL");
$conn->query("ALTER TABLE event MODIFY COLUMN event_des TEXT NOT NULL");
$conn->query("ALTER TABLE event MODIFY COLUMN event_url VARCHAR(255) DEFAULT NULL");
$conn->query("ALTER TABLE event MODIFY COLUMN event_page VARCHAR(255) DEFAULT NULL");

// 3. schedules (Ders Programı / Dolu Saatler) tablosu
$conn->query("
    CREATE TABLE IF NOT EXISTS schedules (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        day_of_week TINYINT NOT NULL COMMENT '1=Pazartesi .. 7=Pazar',
        hour TINYINT NOT NULL COMMENT '8..20 arası saat başlangıcı (12 => 12:00-13:00)',
        course_name VARCHAR(100) NOT NULL DEFAULT 'Ders',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY unique_user_slot (user_id, day_of_week, hour),
        CONSTRAINT fk_schedule_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci
");

// 4. tasks (Görevler) tablosu
$conn->query("
    CREATE TABLE IF NOT EXISTS tasks (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(150) NOT NULL,
        description TEXT,
        department VARCHAR(32) DEFAULT NULL,
        task_date DATE NOT NULL,
        start_hour TINYINT NOT NULL,
        end_hour TINYINT NOT NULL,
        created_by INT NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_task_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci
");

// 5. task_assignments (Görev Tahsisleri) tablosu
$conn->query("
    CREATE TABLE IF NOT EXISTS task_assignments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        task_id INT NOT NULL,
        user_id INT NOT NULL,
        assigned_hours VARCHAR(100) NOT NULL,
        formatted_range VARCHAR(100) NOT NULL,
        email_sent TINYINT(1) NOT NULL DEFAULT 1,
        email_content TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY unique_task_user (task_id, user_id),
        CONSTRAINT fk_assign_task FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,
        CONSTRAINT fk_assign_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci
");

// 6. mail_logs (Gönderilen E-postalar Kaydı) tablosu
$conn->query("
    CREATE TABLE IF NOT EXISTS mail_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        task_id INT DEFAULT NULL,
        user_id INT DEFAULT NULL,
        recipient_email VARCHAR(120) NOT NULL,
        recipient_name VARCHAR(100) NOT NULL,
        subject VARCHAR(255) NOT NULL,
        body TEXT NOT NULL,
        status VARCHAR(32) NOT NULL DEFAULT 'logged_local',
        sent_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci
");

// 7. contact_messages (İletişim Formu Mesajları) tablosu
$conn->query("
    CREATE TABLE IF NOT EXISTS contact_messages (
        id INT AUTO_INCREMENT PRIMARY KEY,
        full_name VARCHAR(100) NOT NULL,
        email VARCHAR(120) NOT NULL,
        message TEXT NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci
");

// 8. Mevcut kullanıcıyı (id=4, erinada16@gmail.com) Kulüp Başkanı yap (eğer henüz kimse başkan değilse)
$chkBoss = $conn->query("SELECT id FROM users WHERE club_role = 'baskan' LIMIT 1");
if ($chkBoss && $chkBoss->num_rows === 0) {
    $conn->query("UPDATE users SET level = 5, is_active_member = 1, club_role = 'baskan', department = NULL WHERE id = 4");
}

// 8b. Tüm mevcut kullanıcıların level değerlerini yeni 0-5 hiyerarşisine senkronize et
$conn->query("UPDATE users SET level = 5, is_active_member = 1 WHERE club_role = 'baskan'");
$conn->query("UPDATE users SET level = 4, is_active_member = 1 WHERE club_role = 'baskan_yardimcisi'");
$conn->query("UPDATE users SET level = 3, is_active_member = 1 WHERE club_role = 'birim_baskani'");
$conn->query("UPDATE users SET level = 2, is_active_member = 1 WHERE club_role = 'birim_yardimcisi'");
$conn->query("UPDATE users SET level = 1 WHERE club_role = 'uye' AND is_active_member = 1");
$conn->query("UPDATE users SET level = 0 WHERE club_role = 'uye' AND is_active_member = 0");

// 9. Örnek ekip üyeleri ve ders programları (sadece sistemde başka aktif üye yoksa ekle)
$chkMembers = $conn->query("SELECT COUNT(*) as cnt FROM users");
$memberCount = $chkMembers ? (int)$chkMembers->fetch_assoc()['cnt'] : 0;

if ($memberCount <= 1) {
    $defaultPass = password_hash('123456', PASSWORD_DEFAULT);
    $seedUsers = [
        // İsmayil: 27 Kasım Cuma 12:00 - 17:00 tamamen müsait (örnek senaryo) -> Aktif Üye (level 1)
        ['İsmayil', 'Yılmaz', 'ismayil@kbubtk.org', 1, 1, 'uye', 'proje'],
        ['Ayşe', 'Kaya', 'ayse@kbubtk.org', 4, 1, 'baskan_yardimcisi', null],
        ['Zeynep', 'Demir', 'zeynep@kbubtk.org', 3, 1, 'birim_baskani', 'sosyal_medya'],
        ['Kerem', 'Aksoy', 'kerem@kbubtk.org', 2, 1, 'birim_yardimcisi', 'sosyal_medya'],
        ['Elif', 'Şahin', 'elif@kbubtk.org', 3, 1, 'birim_baskani', 'iletisim'],
        ['Mert', 'Öztürk', 'mert@kbubtk.org', 2, 1, 'birim_yardimcisi', 'iletisim'],
        ['Selin', 'Aydın', 'selin@kbubtk.org', 3, 1, 'birim_baskani', 'sponsorluk'],
        ['Burak', 'Kılıç', 'burak@kbubtk.org', 2, 1, 'birim_yardimcisi', 'sponsorluk'],
        ['Ahmet', 'Arslan', 'ahmet@kbubtk.org', 3, 1, 'birim_baskani', 'proje'],
        ['Ece', 'Yıldız', 'ece@kbubtk.org', 2, 1, 'birim_yardimcisi', 'proje'],
    ];

    $insUser = $conn->prepare("INSERT IGNORE INTO users (name, surname, email, password, level, is_active_member, club_role, department) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    foreach ($seedUsers as $su) {
        $insUser->bind_param("ssssiiss", $su[0], $su[1], $su[2], $defaultPass, $su[3], $su[4], $su[5], $su[6]);
        $insUser->execute();
    }
    $insUser->close();

    // Örnek ders programları ekle:
    // Erin (id=4): Cuma (5) günü 12:00-13:00 MÜSAİT, 13:00-17:00 DERSTE (13,14,15,16 dolu)
    $erinRes = $conn->query("SELECT id FROM users WHERE id = 4 OR email = 'erinada16@gmail.com' LIMIT 1");
    if ($erinRes && ($erinRow = $erinRes->fetch_assoc())) {
        $erinId = (int)$erinRow['id'];
        $erinSlots = [
            [1, 9, 'Veri Yapıları'], [1, 10, 'Veri Yapıları'], [1, 11, 'Veri Yapıları'],
            [3, 14, 'İşletim Sistemleri'], [3, 15, 'İşletim Sistemleri'],
            [5, 13, 'Yazılım Mühendisliği'], [5, 14, 'Yazılım Mühendisliği'],
            [5, 15, 'Bilgisayar Ağları'], [5, 16, 'Bilgisayar Ağları'],
        ];
        $insSch = $conn->prepare("INSERT IGNORE INTO schedules (user_id, day_of_week, hour, course_name) VALUES (?, ?, ?, ?)");
        foreach ($erinSlots as $sl) {
            $insSch->bind_param("iiis", $erinId, $sl[0], $sl[1], $sl[2]);
            $insSch->execute();
        }
        $insSch->close();
    }

    // İsmayil: Cuma (5) 12:00-17:00 tamamen MÜSAİT; Pazartesi-Salı sabah dersleri var
    $ismRes = $conn->query("SELECT id FROM users WHERE email = 'ismayil@kbubtk.org' LIMIT 1");
    if ($ismRes && ($ismRow = $ismRes->fetch_assoc())) {
        $ismId = (int)$ismRow['id'];
        $ismSlots = [
            [1, 9, 'Algoritmalar'], [1, 10, 'Algoritmalar'],
            [2, 10, 'Veritabanı'], [2, 11, 'Veritabanı'],
            [4, 15, 'Web Programlama'], [4, 16, 'Web Programlama'],
        ];
        $insSch = $conn->prepare("INSERT IGNORE INTO schedules (user_id, day_of_week, hour, course_name) VALUES (?, ?, ?, ?)");
        foreach ($ismSlots as $sl) {
            $insSch->bind_param("iiis", $ismId, $sl[0], $sl[1], $sl[2]);
            $insSch->execute();
        }
        $insSch->close();
    }
}

// 10. Etkinlik tablosundaki tekrar eden test verilerini temizle ve @kbubtk gerçek etkinliklerini ekle
$dupCheck = $conn->query("SELECT COUNT(*) as cnt FROM event WHERE event_name = 'Hackhathon 26'");
if ($dupCheck && (int)$dupCheck->fetch_assoc()['cnt'] > 1) {
    $conn->query("DELETE FROM event WHERE id > 1 AND event_name = 'Hackhathon 26'");
}

$evCountRes = $conn->query("SELECT COUNT(*) as cnt FROM event");
$evCount = $evCountRes ? (int)$evCountRes->fetch_assoc()['cnt'] : 0;
if ($evCount <= 1) {
    // Mevcut 1. kaydı daha temiz başlıkla güncelle
    $conn->query("UPDATE event SET event_name = 'BTK Hackathon 2026 - Proje Vitrini', event_des = 'Karabük Üniversitesi, GSB ve Teknokent iş birliğiyle düzenlenen BTK Hackathon 2026 kapsamında geliştirilen Yapay Zeka, IoT, Siber Güvenlik ve Yeşil Teknoloji projelerini keşfedin ve puanlayın.', event_page = '/hackhathon/' WHERE id = 1");

    $realEvents = [
        [
            "SCA'26 | 11. Uluslararası Akıllı Şehirler Konferansı",
            "2026-11-10 09:30:00",
            "Karabük Üniversitesi Demir Çelik Enstitüsü Konferans Salonu'nda düzenlenen SCA'26 konferansında Yapay Zeka, IoT, dijital dönüşüm ve sürdürülebilir şehirler oturumlarında öğrenci gönüllüsü ve katılımcı olarak yer alın.",
            "btk_ekip.jpg",
            "https://sca26.medi-asd.org/#about"
        ],
        [
            "Siber Güvenlik Dünyasına Giriş & Linux Eğitimi",
            "2026-10-23 16:30:00",
            "Siber Vatan Yetkinlik Merkezi ve eğitmenlerimiz iş birliğiyle gerçekleştirilen 4 saatlik uygulamalı Siber Güvenlik ve Linux atölyesi.",
            "",
            "https://linktr.ee/kbubtk"
        ],
        [
            "Geleneksel Tanışma Kahvaltısı & KBÜFEST",
            "2026-10-18 10:00:00",
            "Bilgisayar ve Bilişim Bilimleri Fakültesi akademisyenlerimiz ve üyelerimizle Turta Pasta Bistro'da buluştuğumuz tanışma kahvaltısı ve KBÜFEST stant etkinliklerimiz.",
            "btk_ekip.jpg",
            "https://www.instagram.com/kbubtk/"
        ]
    ];

    $insEv = $conn->prepare("INSERT INTO event (event_name, event_date, event_des, event_url, event_page) VALUES (?, ?, ?, ?, ?)");
    foreach ($realEvents as $ev) {
        $insEv->bind_param("sssss", $ev[0], $ev[1], $ev[2], $ev[3], $ev[4]);
        $insEv->execute();
    }
    $insEv->close();
}

if (php_sapi_name() === 'cli') {
    echo "KBÜ BTK veritabanı şeması ve başlangıç verileri başarıyla güncellendi.\n";
}
