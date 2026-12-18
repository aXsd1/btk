<?php
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit;
}

return [
    'host' => getenv('BTK_SMTP_HOST') ?: 'smtp.example.com',
    'port' => (int)(getenv('BTK_SMTP_PORT') ?: 465),
    'encryption' => getenv('BTK_SMTP_ENCRYPTION') ?: 'ssl', // 'ssl' (465) veya 'tls' (587 STARTTLS)
    'username' => getenv('BTK_SMTP_USER') ?: 'noreply@example.com',
    'password' => getenv('BTK_SMTP_PASS') ?: '',
    'from_email' => getenv('BTK_SMTP_FROM_EMAIL') ?: 'noreply@example.com',
    'from_name' => getenv('BTK_SMTP_FROM_NAME') ?: 'KBÜ BTK',
    'reply_to' => getenv('BTK_SMTP_REPLY_TO') ?: 'noreply@example.com',
    'timeout' => 15,
    'verify_peer' => true,
];
