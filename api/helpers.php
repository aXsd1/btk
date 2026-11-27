<?php
/**
 * KBÜ BTK Ortak Yardımcı Fonksiyonlar (Yetkilendirme, Roller, Birimler, Mail)
 */

function btk_get_departments(): array {
    return [
        'sosyal_medya'    => 'Sosyal Medya',
        'iletisim'        => 'İletişim',
        'sponsorluk'      => 'Sponsorluk',
        'proje'           => 'Proje',
        'etkinlik_egitim' => 'Etkinlik ve Eğitim',
    ];
}

function btk_get_roles(): array {
    return [
        'baskan'            => 'Kulüp Başkanı',
        'baskan_yardimcisi' => 'Kulüp Başkan Yardımcısı',
        'birim_baskani'     => 'Birim Başkanı',
        'birim_yardimcisi'  => 'Birim Başkan Yardımcısı',
        'uye'               => 'Üye',
    ];
}

function btk_role_to_level(string $clubRole, int $isActive = 0): int {
    switch ($clubRole) {
        case 'baskan': return 5;
        case 'baskan_yardimcisi': return 4;
        case 'birim_baskani': return 3;
        case 'birim_yardimcisi': return 2;
        default: return $isActive ? 1 : 0;
    }
}

function btk_level_label(int $level): string {
    $labels = [
        0 => 'Üye',
        1 => 'Aktif Üye',
        2 => 'Birim Başkan Yardımcısı',
        3 => 'Birim Başkanı',
        4 => 'Kulüp Başkan Yardımcısı',
        5 => 'Kulüp Başkanı',
    ];
    return $labels[$level] ?? 'Üye';
}

function btk_get_user_level(array $user): int {
    return (int)($user['level'] ?? 0);
}

function btk_is_manager(array $user): bool {
    return btk_get_user_level($user) >= 2;
}

function btk_can_access_panel(array $user): bool {
    return btk_get_user_level($user) >= 1;
}

function btk_is_top_management(array $user): bool {
    return btk_get_user_level($user) >= 4;
}

function btk_current_user(mysqli $conn): ?array {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    $uid = (int)$_SESSION['user_id'];
    $stmt = $conn->prepare("SELECT id, name, surname, email, register_date, level, is_active_member, club_role, department FROM users WHERE id = ?");
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param("i", $uid);
    $stmt->execute();
    $res = $stmt->get_result();
    $user = $res->fetch_assoc() ?: null;
    $stmt->close();
    return $user;
}

function btk_require_member_list_access(mysqli $conn): array {
    $user = btk_current_user($conn);
    if (!$user || !btk_can_access_panel($user)) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status' => 'error', 'message' => 'Bu alanı görüntülemek için en az Aktif Üye (Seviye 1) olmalısınız.']);
        exit;
    }
    return $user;
}

function btk_require_manager(mysqli $conn): array {
    $user = btk_current_user($conn);
    if (!$user || !btk_is_manager($user)) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status' => 'error', 'message' => 'Bu işlem için yönetici yetkisi (Seviye 2+) gereklidir.']);
        exit;
    }
    return $user;
}

/**
 * Seçilen saat dizisini (örn. [12, 13, 14, 15, 16]) okunabilir aralıklara dönüştürür.
 * Örn: [12, 13, 14, 15, 16] -> "12:00 - 17:00"
 * Örn: [12, 14, 15] -> "12:00 - 13:00, 14:00 - 16:00"
 */
function btk_format_hour_ranges(array $hours): string {
    $hours = array_values(array_unique(array_map('intval', $hours)));
    sort($hours);
    if (empty($hours)) {
        return '';
    }
    $ranges = [];
    $start = $hours[0];
    $prev = $hours[0];
    for ($i = 1, $n = count($hours); $i < $n; $i++) {
        if ($hours[$i] === $prev + 1) {
            $prev = $hours[$i];
        } else {
            $ranges[] = sprintf('%02d:00 - %02d:00', $start, $prev + 1);
            $start = $hours[$i];
            $prev = $hours[$i];
        }
    }
    $ranges[] = sprintf('%02d:00 - %02d:00', $start, $prev + 1);
    return implode(', ', $ranges);
}

/**
 * Türkçe tarih formatlayıcı (örn: "2026-11-27" -> "27 Kasım 2026 Cuma")
 */
function btk_format_turkish_date(string $dateStr): string {
    $months = [
        1 => 'Ocak', 2 => 'Şubat', 3 => 'Mart', 4 => 'Nisan',
        5 => 'Mayıs', 6 => 'Haziran', 7 => 'Temmuz', 8 => 'Ağustos',
        9 => 'Eylül', 10 => 'Ekim', 11 => 'Kasım', 12 => 'Aralık'
    ];
    $days = [
        1 => 'Pazartesi', 2 => 'Salı', 3 => 'Çarşamba', 4 => 'Perşembe',
        5 => 'Cuma', 6 => 'Cumartesi', 7 => 'Pazar'
    ];
    $ts = strtotime($dateStr);
    if (!$ts) return $dateStr;
    $d = date('j', $ts);
    $m = $months[(int)date('n', $ts)] ?? '';
    $y = date('Y', $ts);
    $dow = $days[(int)date('N', $ts)] ?? '';
    return trim("$d $m $y $dow");
}

/**
 * Görev atama e-postasını gönderir ve mail_logs tablosuna kaydeder.
 */
function btk_send_assignment_mail(
    mysqli $conn,
    int $taskId,
    int $userId,
    string $recipientEmail,
    string $recipientName,
    string $taskTitle,
    string $taskDate,
    string $formattedRange,
    string $departmentLabel,
    string $description
): array {
    require_once __DIR__ . '/mailer.php';

    $datePretty = btk_format_turkish_date($taskDate);
    $subject = "KBÜ BTK Görevlendirme: {$taskTitle} ({$datePretty})";
    $body = "Merhaba {$recipientName},\n\n"
          . "Karabük Üniversitesi Bilişim Teknolojileri ve Yazılım Kulübü (KBÜ BTK) tarafından size yeni bir görev tahsis edilmiştir.\n\n"
          . "Görev: {$taskTitle}\n"
          . "Birim: {$departmentLabel}\n"
          . "Tarih: {$datePretty}\n"
          . "Size Tahsis Edilen Saatler: {$formattedRange}\n";
    if (trim($description) !== '') {
        $body .= "Açıklama: {$description}\n";
    }
    $body .= "\nMüsaitlik durumunuza göre belirlenen bu saatlerde görev yerinde/ekibinde bulunmanızı rica ederiz.\n\n"
           . "Saygılarımızla,\nKBÜ BTK Yönetim Kurulu";

    $esc = static function (string $val): string {
        return htmlspecialchars($val, ENT_QUOTES, 'UTF-8');
    };
    $descHtml = '';
    if (trim($description) !== '') {
        $descHtml = '<tr>'
            . '<td style="padding:10px 14px;border-bottom:1px solid #e5e7eb;color:#6b7280;font-weight:600;width:160px;vertical-align:top;">Açıklama</td>'
            . '<td style="padding:10px 14px;border-bottom:1px solid #e5e7eb;color:#111827;">' . nl2br($esc($description)) . '</td>'
            . '</tr>';
    }

    $htmlBody = '<!DOCTYPE html><html lang="tr"><head><meta charset="UTF-8"></head>'
        . '<body style="margin:0;padding:24px;background:#f3f4f6;font-family:Segoe UI,Arial,sans-serif;color:#111827;">'
        . '<div style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:10px;overflow:hidden;border:1px solid #e5e7eb;">'
        . '<div style="background:#0f172a;color:#ffffff;padding:20px 24px;">'
        . '<div style="font-size:12px;letter-spacing:1px;text-transform:uppercase;color:#93c5fd;">KBÜ BTK</div>'
        . '<h2 style="margin:6px 0 0;font-size:20px;font-weight:600;">Yeni Görevlendirme Bildirimi</h2>'
        . '</div>'
        . '<div style="padding:24px;">'
        . '<p style="margin:0 0 14px;font-size:15px;">Merhaba <strong>' . $esc($recipientName) . '</strong>,</p>'
        . '<p style="margin:0 0 18px;font-size:14px;line-height:1.6;color:#374151;">'
        . 'Karabük Üniversitesi Bilişim Teknolojileri ve Yazılım Kulübü (KBÜ BTK) tarafından size yeni bir görev tahsis edilmiştir.'
        . '</p>'
        . '<table style="width:100%;border-collapse:collapse;border:1px solid #e5e7eb;border-radius:8px;font-size:14px;">'
        . '<tr><td style="padding:10px 14px;border-bottom:1px solid #e5e7eb;color:#6b7280;font-weight:600;width:160px;">Görev</td><td style="padding:10px 14px;border-bottom:1px solid #e5e7eb;color:#111827;font-weight:600;">' . $esc($taskTitle) . '</td></tr>'
        . '<tr><td style="padding:10px 14px;border-bottom:1px solid #e5e7eb;color:#6b7280;font-weight:600;">Birim</td><td style="padding:10px 14px;border-bottom:1px solid #e5e7eb;color:#111827;">' . $esc($departmentLabel) . '</td></tr>'
        . '<tr><td style="padding:10px 14px;border-bottom:1px solid #e5e7eb;color:#6b7280;font-weight:600;">Tarih</td><td style="padding:10px 14px;border-bottom:1px solid #e5e7eb;color:#111827;">' . $esc($datePretty) . '</td></tr>'
        . '<tr><td style="padding:10px 14px;border-bottom:1px solid #e5e7eb;color:#6b7280;font-weight:600;">Tahsis Edilen Saatler</td><td style="padding:10px 14px;border-bottom:1px solid #e5e7eb;color:#1d4ed8;font-weight:700;">' . $esc($formattedRange) . '</td></tr>'
        . $descHtml
        . '</table>'
        . '<p style="margin:18px 0 0;font-size:14px;line-height:1.6;color:#374151;">'
        . 'Müsaitlik durumunuza göre belirlenen bu saatlerde görev yerinde/ekibinde bulunmanızı rica ederiz.'
        . '</p>'
        . '<p style="margin:18px 0 0;font-size:14px;color:#111827;">Saygılarımızla,<br><strong>KBÜ BTK Yönetim Kurulu</strong></p>'
        . '</div>'
        . '<div style="background:#f9fafb;padding:12px 24px;font-size:12px;color:#6b7280;border-top:1px solid #e5e7eb;">'
        . 'Bu e-posta KBÜ BTK görevlendirme sistemi tarafından otomatik olarak gönderilmiştir.'
        . '</div>'
        . '</div></body></html>';

    $sendResult = btk_smtp_send($recipientEmail, $recipientName, $subject, $body, $htmlBody);
    $status = $sendResult['ok'] ? 'sent' : 'failed';

    $stmt = $conn->prepare("INSERT INTO mail_logs (task_id, user_id, recipient_email, recipient_name, subject, body, status) VALUES (?, ?, ?, ?, ?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param("iisssss", $taskId, $userId, $recipientEmail, $recipientName, $subject, $body, $status);
        $stmt->execute();
        $stmt->close();
    }

    return [
        'recipient_email' => $recipientEmail,
        'recipient_name'  => $recipientName,
        'subject'         => $subject,
        'body'            => $body,
        'formatted_range' => $formattedRange,
        'status'          => $status,
        'error'           => $sendResult['error'],
    ];
}

/**
 * Silinen / iptal edilen görev için görevli üyeye iptal bildirimi e-postası gönderir ve mail_logs tablosuna kaydeder.
 */
function btk_send_task_cancellation_mail(
    mysqli $conn,
    int $taskId,
    int $userId,
    string $recipientEmail,
    string $recipientName,
    string $taskTitle,
    string $taskDate,
    string $formattedRange,
    string $departmentLabel,
    string $description
): array {
    require_once __DIR__ . '/mailer.php';

    $datePretty = btk_format_turkish_date($taskDate);
    $subject = "KBÜ BTK Görev İptali: {$taskTitle} ({$datePretty})";
    $body = "Merhaba {$recipientName},\n\n"
          . "Karabük Üniversitesi Bilişim Teknolojileri ve Yazılım Kulübü (KBÜ BTK) tarafından size daha önce tahsis edilen aşağıdaki görev iptal edilmiştir.\n\n"
          . "Görev: {$taskTitle}\n"
          . "Birim: {$departmentLabel}\n"
          . "Tarih: {$datePretty}\n"
          . "İptal Edilen Saatler: {$formattedRange}\n";
    if (trim($description) !== '') {
        $body .= "Açıklama: {$description}\n";
    }
    $body .= "\nİptal nedeniyle belirtilen saatlerde görev yerinde bulunmanıza gerek yoktur.\n\n"
           . "Saygılarımızla,\nKBÜ BTK Yönetim Kurulu";

    $esc = static function (string $val): string {
        return htmlspecialchars($val, ENT_QUOTES, 'UTF-8');
    };
    $descHtml = '';
    if (trim($description) !== '') {
        $descHtml = '<tr>'
            . '<td style="padding:10px 14px;border-bottom:1px solid #e5e7eb;color:#6b7280;font-weight:600;width:160px;vertical-align:top;">Açıklama</td>'
            . '<td style="padding:10px 14px;border-bottom:1px solid #e5e7eb;color:#111827;">' . nl2br($esc($description)) . '</td>'
            . '</tr>';
    }

    $htmlBody = '<!DOCTYPE html><html lang="tr"><head><meta charset="UTF-8"></head>'
        . '<body style="margin:0;padding:24px;background:#f3f4f6;font-family:Segoe UI,Arial,sans-serif;color:#111827;">'
        . '<div style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:10px;overflow:hidden;border:1px solid #e5e7eb;">'
        . '<div style="background:#7f1d1d;color:#ffffff;padding:20px 24px;">'
        . '<div style="font-size:12px;letter-spacing:1px;text-transform:uppercase;color:#fecaca;">KBÜ BTK</div>'
        . '<h2 style="margin:6px 0 0;font-size:20px;font-weight:600;">Görevlendirme İptal Bildirimi</h2>'
        . '</div>'
        . '<div style="padding:24px;">'
        . '<p style="margin:0 0 14px;font-size:15px;">Merhaba <strong>' . $esc($recipientName) . '</strong>,</p>'
        . '<p style="margin:0 0 18px;font-size:14px;line-height:1.6;color:#374151;">'
        . 'Karabük Üniversitesi Bilişim Teknolojileri ve Yazılım Kulübü (KBÜ BTK) tarafından size daha önce tahsis edilen aşağıdaki görev <strong>iptal edilmiştir</strong>.'
        . '</p>'
        . '<table style="width:100%;border-collapse:collapse;border:1px solid #e5e7eb;border-radius:8px;font-size:14px;">'
        . '<tr><td style="padding:10px 14px;border-bottom:1px solid #e5e7eb;color:#6b7280;font-weight:600;width:160px;">Görev</td><td style="padding:10px 14px;border-bottom:1px solid #e5e7eb;color:#111827;font-weight:600;">' . $esc($taskTitle) . '</td></tr>'
        . '<tr><td style="padding:10px 14px;border-bottom:1px solid #e5e7eb;color:#6b7280;font-weight:600;">Birim</td><td style="padding:10px 14px;border-bottom:1px solid #e5e7eb;color:#111827;">' . $esc($departmentLabel) . '</td></tr>'
        . '<tr><td style="padding:10px 14px;border-bottom:1px solid #e5e7eb;color:#6b7280;font-weight:600;">Tarih</td><td style="padding:10px 14px;border-bottom:1px solid #e5e7eb;color:#111827;">' . $esc($datePretty) . '</td></tr>'
        . '<tr><td style="padding:10px 14px;border-bottom:1px solid #e5e7eb;color:#6b7280;font-weight:600;">İptal Edilen Saatler</td><td style="padding:10px 14px;border-bottom:1px solid #e5e7eb;color:#b91c1c;font-weight:700;">' . $esc($formattedRange) . '</td></tr>'
        . $descHtml
        . '</table>'
        . '<p style="margin:18px 0 0;font-size:14px;line-height:1.6;color:#374151;">'
        . 'İptal nedeniyle belirtilen saatlerde görev yerinde bulunmanıza gerek yoktur.'
        . '</p>'
        . '<p style="margin:18px 0 0;font-size:14px;color:#111827;">Saygılarımızla,<br><strong>KBÜ BTK Yönetim Kurulu</strong></p>'
        . '</div>'
        . '<div style="background:#f9fafb;padding:12px 24px;font-size:12px;color:#6b7280;border-top:1px solid #e5e7eb;">'
        . 'Bu e-posta KBÜ BTK görevlendirme sistemi tarafından otomatik olarak gönderilmiştir.'
        . '</div>'
        . '</div></body></html>';

    $sendResult = btk_smtp_send($recipientEmail, $recipientName, $subject, $body, $htmlBody);
    $status = $sendResult['ok'] ? 'sent' : 'failed';

    $stmt = $conn->prepare("INSERT INTO mail_logs (task_id, user_id, recipient_email, recipient_name, subject, body, status) VALUES (?, ?, ?, ?, ?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param("iisssss", $taskId, $userId, $recipientEmail, $recipientName, $subject, $body, $status);
        $stmt->execute();
        $stmt->close();
    }

    return [
        'recipient_email' => $recipientEmail,
        'recipient_name'  => $recipientName,
        'subject'         => $subject,
        'body'            => $body,
        'formatted_range' => $formattedRange,
        'status'          => $status,
        'error'           => $sendResult['error'],
    ];
}
