<?php
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit;
}

/**
 * Sıfır bağımlılıklı SMTP istemcisi (SSL/STARTTLS + AUTH LOGIN + UTF-8 Base64 MIME).
 */
function btk_smtp_send(
    string $toEmail,
    string $toName,
    string $subject,
    string $textBody,
    ?string $htmlBody = null,
    ?string $replyTo = null
): array {
    $toEmail = trim($toEmail);
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Geçersiz alıcı e-posta adresi.'];
    }

    $configPath = __DIR__ . '/mail_config.php';
    if (!is_file($configPath)) {
        return ['ok' => false, 'error' => 'Mail yapılandırma dosyası bulunamadı.'];
    }
    $cfg = require $configPath;

    $host = (string)($cfg['host'] ?? '');
    $port = (int)($cfg['port'] ?? 465);
    $encryption = strtolower((string)($cfg['encryption'] ?? 'ssl'));
    $username = (string)($cfg['username'] ?? '');
    $password = (string)($cfg['password'] ?? '');
    $fromEmail = (string)($cfg['from_email'] ?? $username);
    $fromName = (string)($cfg['from_name'] ?? 'KBÜ BTK');
    $defaultReplyTo = (string)($cfg['reply_to'] ?? $fromEmail);
    $timeout = max(5, (int)($cfg['timeout'] ?? 15));
    $verifyPeer = (bool)($cfg['verify_peer'] ?? true);

    if ($host === '' || $fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'SMTP sunucu veya gönderici adresi yapılandırması eksik.'];
    }

    $stripCrlf = static function (string $value): string {
        return trim(str_replace(["\r", "\n"], ' ', $value));
    };

    $encodeHeader = static function (string $value) use ($stripCrlf): string {
        $clean = $stripCrlf($value);
        if ($clean === '') {
            return '';
        }
        return '=?UTF-8?B?' . base64_encode($clean) . '?=';
    };

    $toNameClean = $stripCrlf($toName);
    $subjectClean = $stripCrlf($subject);
    $replyToClean = $replyTo !== null ? trim($stripCrlf($replyTo)) : $stripCrlf($defaultReplyTo);
    if ($replyToClean !== '' && !filter_var($replyToClean, FILTER_VALIDATE_EMAIL)) {
        $replyToClean = '';
    }

    $remote = ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $ctx = stream_context_create([
        'ssl' => [
            'verify_peer' => $verifyPeer,
            'verify_peer_name' => $verifyPeer,
            'allow_self_signed' => !$verifyPeer,
        ],
    ]);

    $fp = @stream_socket_client($remote, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
        return ['ok' => false, 'error' => "SMTP bağlantı hatası ({$errno}): {$errstr}"];
    }

    stream_set_timeout($fp, $timeout);

    $readResponse = static function () use ($fp): array {
        $lines = [];
        $code = 0;
        while (($line = fgets($fp, 1024)) !== false) {
            $lines[] = rtrim($line, "\r\n");
            if (strlen($line) >= 3 && ctype_digit(substr($line, 0, 3))) {
                $code = (int)substr($line, 0, 3);
            }
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        return [$code, implode("\n", $lines)];
    };

    $sendCmd = static function (string $cmd, array $expectedCodes, string $stepLabel) use ($fp, $readResponse): array {
        if (@fwrite($fp, $cmd . "\r\n") === false) {
            return [false, "{$stepLabel}: SMTP soketine yazılamadı."];
        }
        [$code, $resp] = $readResponse();
        if (!in_array($code, $expectedCodes, true)) {
            $msg = $resp !== '' ? $resp : 'Yanıt alınamadı';
            return [false, "{$stepLabel} başarısız (HTTP/SMTP {$code}): {$msg}"];
        }
        return [true, $resp];
    };

    try {
        [$greetCode, $greetResp] = $readResponse();
        if ($greetCode !== 220) {
            return ['ok' => false, 'error' => "SMTP karşılama hatası ({$greetCode}): {$greetResp}"];
        }

        [$ok, $err] = $sendCmd('EHLO btkbu.com', [250], 'EHLO');
        if (!$ok) {
            return ['ok' => false, 'error' => $err];
        }

        if ($encryption === 'tls') {
            [$ok, $err] = $sendCmd('STARTTLS', [220], 'STARTTLS');
            if (!$ok) {
                return ['ok' => false, 'error' => $err];
            }
            $cryptoOk = @stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            if (!$cryptoOk) {
                return ['ok' => false, 'error' => 'STARTTLS şifrelemesi başlatılamadı.'];
            }
            [$ok, $err] = $sendCmd('EHLO btkbu.com', [250], 'EHLO (TLS)');
            if (!$ok) {
                return ['ok' => false, 'error' => $err];
            }
        }

        if ($username !== '') {
            [$ok, $err] = $sendCmd('AUTH LOGIN', [334], 'AUTH LOGIN');
            if (!$ok) {
                return ['ok' => false, 'error' => $err];
            }
            [$ok, $err] = $sendCmd(base64_encode($username), [334], 'AUTH kullanıcı adı');
            if (!$ok) {
                return ['ok' => false, 'error' => $err];
            }
            [$ok, $err] = $sendCmd(base64_encode($password), [235], 'AUTH kimlik doğrulama');
            if (!$ok) {
                return ['ok' => false, 'error' => 'SMTP kimlik doğrulaması başarısız.'];
            }
        }

        [$ok, $err] = $sendCmd("MAIL FROM:<{$fromEmail}>", [250], 'MAIL FROM');
        if (!$ok) {
            return ['ok' => false, 'error' => $err];
        }

        [$ok, $err] = $sendCmd("RCPT TO:<{$toEmail}>", [250, 251], 'RCPT TO');
        if (!$ok) {
            return ['ok' => false, 'error' => $err];
        }

        [$ok, $err] = $sendCmd('DATA', [354], 'DATA');
        if (!$ok) {
            return ['ok' => false, 'error' => $err];
        }

        $fromHeader = $fromName !== ''
            ? $encodeHeader($fromName) . " <{$fromEmail}>"
            : "<{$fromEmail}>";
        $toHeader = $toNameClean !== ''
            ? $encodeHeader($toNameClean) . " <{$toEmail}>"
            : "<{$toEmail}>";

        $headers = [
            'Date: ' . date(DATE_RFC2822),
            'From: ' . $fromHeader,
            'To: ' . $toHeader,
        ];
        if ($replyToClean !== '') {
            $headers[] = "Reply-To: <{$replyToClean}>";
        }
        $headers[] = 'Subject: ' . $encodeHeader($subjectClean);
        $headers[] = 'Message-ID: <' . bin2hex(random_bytes(16)) . '@btkbu.com>';
        $headers[] = 'MIME-Version: 1.0';

        if ($htmlBody !== null && $htmlBody !== '') {
            $boundary = '=_btk_' . bin2hex(random_bytes(12));
            $headers[] = "Content-Type: multipart/alternative; boundary=\"{$boundary}\"";

            $textB64 = rtrim(chunk_split(base64_encode($textBody), 76, "\r\n"));
            $htmlB64 = rtrim(chunk_split(base64_encode($htmlBody), 76, "\r\n"));

            $mimeBody = "--{$boundary}\r\n"
                . "Content-Type: text/plain; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n"
                . $textB64 . "\r\n\r\n"
                . "--{$boundary}\r\n"
                . "Content-Type: text/html; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n"
                . $htmlB64 . "\r\n\r\n"
                . "--{$boundary}--";
        } else {
            $headers[] = 'Content-Type: text/plain; charset=UTF-8';
            $headers[] = 'Content-Transfer-Encoding: base64';
            $mimeBody = rtrim(chunk_split(base64_encode($textBody), 76, "\r\n"));
        }

        $rawMessage = implode("\r\n", $headers) . "\r\n\r\n" . $mimeBody . "\r\n.";
        [$ok, $err] = $sendCmd($rawMessage, [250], 'Mesaj gönderimi');
        if (!$ok) {
            return ['ok' => false, 'error' => $err];
        }

        @fwrite($fp, "QUIT\r\n");
        return ['ok' => true, 'error' => null];
    } finally {
        if (is_resource($fp)) {
            @fclose($fp);
        }
    }
}
