<?php
/**
 * Lightweight SMTP mail helper for AfyaScan AI.
 */

function afyaMailConfig(): array {
    static $config = null;
    if ($config === null) {
        $config = require __DIR__ . '/../config/mail.php';
    }
    return $config;
}

function afyaMailIsConfigured(): bool {
    $config = afyaMailConfig();
    return !empty($config['enabled'])
        && !empty($config['host'])
        && !empty($config['port'])
        && !empty($config['username'])
        && !empty($config['password'])
        && !empty($config['from_email']);
}

function smtpReadResponse($socket): array {
    $lines = [];
    while (($line = fgets($socket, 515)) !== false) {
        $lines[] = rtrim($line, "\r\n");
        if (preg_match('/^\d{3}\s/', $line)) {
            break;
        }
    }

    $last = end($lines) ?: '';
    $code = (int) substr($last, 0, 3);
    return ['code' => $code, 'message' => implode("\n", $lines)];
}

function smtpCommand($socket, string $command, array $expectedCodes): array {
    fwrite($socket, $command . "\r\n");
    $response = smtpReadResponse($socket);
    if (!in_array($response['code'], $expectedCodes, true)) {
        return [
            'success' => false,
            'message' => "SMTP command failed: {$command} | {$response['message']}"
        ];
    }
    return ['success' => true, 'message' => $response['message']];
}

function smtpFormatAddress(string $email, string $name = ''): string {
    $email = trim($email);
    $name = trim($name);
    if ($name === '') {
        return '<' . $email . '>';
    }

    $safeName = str_replace(['"', "\r", "\n"], ["'", '', ''], $name);
    return '"' . $safeName . '" <' . $email . '>';
}

function smtpBuildMessage(array $config, string $toEmail, string $toName, string $subject, string $htmlBody, string $textBody): string {
    $boundary = 'afyascan_' . bin2hex(random_bytes(12));
    $subject = str_replace(["\r", "\n"], '', $subject);

    $headers = [
        'Date: ' . date(DATE_RFC2822),
        'From: ' . smtpFormatAddress($config['from_email'], $config['from_name'] ?? ''),
        'To: ' . smtpFormatAddress($toEmail, $toName),
        'Subject: ' . $subject,
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
    ];

    $message = implode("\r\n", $headers) . "\r\n\r\n";
    $message .= '--' . $boundary . "\r\n";
    $message .= "Content-Type: text/plain; charset=UTF-8\r\n";
    $message .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
    $message .= $textBody . "\r\n\r\n";
    $message .= '--' . $boundary . "\r\n";
    $message .= "Content-Type: text/html; charset=UTF-8\r\n";
    $message .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
    $message .= $htmlBody . "\r\n\r\n";
    $message .= '--' . $boundary . "--\r\n";

    return preg_replace('/^\./m', '..', $message);
}

function sendAfyaMail(string $toEmail, string $toName, string $subject, string $htmlBody, string $textBody): array {
    $config = afyaMailConfig();
    if (!afyaMailIsConfigured()) {
        return ['success' => false, 'message' => 'SMTP mail is not configured.'];
    }

    $host = $config['host'];
    $port = (int) $config['port'];
    $timeout = (int) ($config['timeout'] ?? 30);

    $socket = @stream_socket_client("tcp://{$host}:{$port}", $errno, $errstr, $timeout);
    if (!$socket) {
        return ['success' => false, 'message' => "Could not connect to SMTP server: {$errstr} ({$errno})"];
    }

    stream_set_timeout($socket, $timeout);
    $response = smtpReadResponse($socket);
    if ($response['code'] !== 220) {
        fclose($socket);
        return ['success' => false, 'message' => 'SMTP greeting failed: ' . $response['message']];
    }

    $serverName = $_SERVER['SERVER_NAME'] ?? 'localhost';
    foreach ([
        ['EHLO ' . $serverName, [250]],
        ['STARTTLS', [220]],
    ] as [$command, $codes]) {
        $result = smtpCommand($socket, $command, $codes);
        if (!$result['success']) {
            fclose($socket);
            return $result;
        }
    }

    if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
        fclose($socket);
        return ['success' => false, 'message' => 'Could not enable TLS for SMTP connection.'];
    }

    foreach ([
        ['EHLO ' . $serverName, [250]],
        ['AUTH LOGIN', [334]],
        [base64_encode($config['username']), [334]],
        [base64_encode($config['password']), [235]],
        ['MAIL FROM:<' . $config['from_email'] . '>', [250]],
        ['RCPT TO:<' . $toEmail . '>', [250, 251]],
        ['DATA', [354]],
    ] as [$command, $codes]) {
        $result = smtpCommand($socket, $command, $codes);
        if (!$result['success']) {
            fclose($socket);
            return $result;
        }
    }

    $message = smtpBuildMessage($config, $toEmail, $toName, $subject, $htmlBody, $textBody);
    fwrite($socket, $message . "\r\n.\r\n");
    $response = smtpReadResponse($socket);
    if ($response['code'] !== 250) {
        fclose($socket);
        return ['success' => false, 'message' => 'SMTP message was not accepted: ' . $response['message']];
    }

    smtpCommand($socket, 'QUIT', [221]);
    fclose($socket);

    return ['success' => true, 'message' => 'Email sent.'];
}

function sendPasswordResetEmail(string $toEmail, string $toName, string $resetUrl): array {
    $subject = 'Reset your AfyaScan AI password';
    $safeName = htmlspecialchars($toName ?: 'AfyaScan AI user', ENT_QUOTES, 'UTF-8');
    $safeUrl = htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8');

    $textBody = "Hello {$toName},\n\nUse this link to reset your AfyaScan AI password:\n{$resetUrl}\n\nThis link expires in 30 minutes. If you did not request this reset, please ignore this email.";

    $htmlBody = "
        <div style=\"font-family: Arial, sans-serif; color: #0f2b43; line-height: 1.6;\">
            <h2 style=\"margin-bottom: 8px;\">Reset your AfyaScan AI password</h2>
            <p>Hello {$safeName},</p>
            <p>Use the button below to set a new password. This link expires in 30 minutes.</p>
            <p>
                <a href=\"{$safeUrl}\" style=\"display: inline-block; padding: 12px 18px; background: #0f766e; color: #ffffff; text-decoration: none; border-radius: 8px; font-weight: bold;\">
                    Reset Password
                </a>
            </p>
            <p style=\"font-size: 13px; color: #52677f;\">If the button does not work, copy and paste this link into your browser:<br>{$safeUrl}</p>
            <p style=\"font-size: 13px; color: #52677f;\">If you did not request this reset, please ignore this email.</p>
        </div>
    ";

    return sendAfyaMail($toEmail, $toName, $subject, $htmlBody, $textBody);
}
?>
