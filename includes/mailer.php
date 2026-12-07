<?php
/**
 * Email Service: uses PHPMailer (when installed in vendor/ or includes/lib/PHPMailer)
 * with a zero-dependency PHP 8+ SMTP (STARTTLS/SSL) fallback and local log mode.
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

if (!function_exists('sendEmailNotification')) {
    /**
     * Send an email and record the attempt in notifications.
     *
     * @return array{sent: bool, message_id: ?string, error: ?string}
     */
    function sendEmailNotification(
        string $toEmail,
        string $subject,
        string $htmlBody,
        string $textBody = '',
        ?int $userId = null,
        ?int $bookingId = null,
        string $templateKey = 'generic_email'
    ): array {
        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return ['sent' => false, 'message_id' => null, 'error' => 'Invalid recipient email.'];
        }

        $host = (string) env('MAIL_HOST', '');
        $username = (string) env('MAIL_USERNAME', '');
        $password = (string) env('MAIL_PASSWORD', '');

        if (APP_ENV === 'local' && ($host === '' || $username === '' || $password === '')) {
            error_log(sprintf("[DEV EMAIL] To: %s | Subject: %s\n%s", $toEmail, $subject, $textBody ?: strip_tags($htmlBody)));
            $result = ['sent' => true, 'message_id' => 'log_mail_' . bin2hex(random_bytes(5)), 'error' => null];
        } elseif (loadPhpmailerIfAvailable()) {
            $result = dispatchViaPhpmailer($toEmail, $subject, $htmlBody, $textBody);
        } else {
            $result = dispatchViaNativeSmtp($toEmail, $subject, $htmlBody, $textBody);
        }

        logNotificationRow(
            $userId,
            $bookingId,
            'email',
            $toEmail,
            $templateKey,
            $subject,
            $textBody ?: strip_tags($htmlBody),
            $result
        );

        return $result;
    }
}

if (!function_exists('loadPhpmailerIfAvailable')) {
    function loadPhpmailerIfAvailable(): bool
    {
        if (class_exists(\PHPMailer\PHPMailer\PHPMailer::class)) {
            return true;
        }

        $candidates = [
            ROOT_PATH . '/vendor/autoload.php',
            INCLUDES_PATH . '/lib/PHPMailer/src/PHPMailer.php',
        ];

        foreach ($candidates as $path) {
            if (is_file($path)) {
                if (str_ends_with($path, 'autoload.php')) {
                    require_once $path;
                } else {
                    require_once dirname($path) . '/Exception.php';
                    require_once $path;
                    require_once dirname($path) . '/SMTP.php';
                }
                return class_exists(\PHPMailer\PHPMailer\PHPMailer::class);
            }
        }

        return false;
    }
}

if (!function_exists('dispatchViaPhpmailer')) {
    function dispatchViaPhpmailer(string $toEmail, string $subject, string $htmlBody, string $textBody): array
    {
        try {
            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = (string) env('MAIL_HOST', 'localhost');
            $mail->Port = (int) env('MAIL_PORT', 587);
            $mail->SMTPAuth = (string) env('MAIL_USERNAME', '') !== '';
            $mail->Username = (string) env('MAIL_USERNAME', '');
            $mail->Password = (string) env('MAIL_PASSWORD', '');
            $enc = strtolower((string) env('MAIL_ENCRYPTION', 'tls'));
            $mail->SMTPSecure = $enc === 'ssl'
                ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
                : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;

            $mail->CharSet = 'UTF-8';
            $mail->setFrom((string) env('MAIL_FROM_ADDRESS', 'bookings@mahixturf.in'), (string) env('MAIL_FROM_NAME', APP_NAME));
            $mail->addAddress($toEmail);
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $htmlBody;
            $mail->AltBody = $textBody !== '' ? $textBody : strip_tags($htmlBody);

            $mail->send();
            return ['sent' => true, 'message_id' => $mail->getLastMessageID() ?: 'phpmailer_ok', 'error' => null];
        } catch (Throwable $e) {
            error_log('[PHPMailer Error] ' . $e->getMessage());
            return ['sent' => false, 'message_id' => null, 'error' => $e->getMessage()];
        }
    }
}

if (!function_exists('dispatchViaNativeSmtp')) {
    /**
     * Minimal RFC-5321 SMTP client fallback (supports SSL 465 and STARTTLS 587)
     * when PHPMailer is not installed in /vendor.
     */
    function dispatchViaNativeSmtp(string $toEmail, string $subject, string $htmlBody, string $textBody): array
    {
        $host = (string) env('MAIL_HOST', '');
        $port = (int) env('MAIL_PORT', 587);
        $user = (string) env('MAIL_USERNAME', '');
        $pass = (string) env('MAIL_PASSWORD', '');
        $enc = strtolower((string) env('MAIL_ENCRYPTION', 'tls'));
        $fromEmail = (string) env('MAIL_FROM_ADDRESS', 'bookings@mahixturf.in');
        $fromName = (string) env('MAIL_FROM_NAME', APP_NAME);

        if ($host === '') {
            return ['sent' => false, 'message_id' => null, 'error' => 'MAIL_HOST is not configured.'];
        }

        $transport = ($enc === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $socket = @stream_socket_client($transport, $errno, $errstr, 10);
        if (!$socket) {
            return ['sent' => false, 'message_id' => null, 'error' => "SMTP connect failed: $errstr ($errno)"];
        }

        $readReply = static function ($sock): array {
            $lines = '';
            while (($line = fgets($sock, 515)) !== false) {
                $lines .= $line;
                if (strlen($line) < 4 || $line[3] === ' ') {
                    break;
                }
            }
            $code = (int) substr($lines, 0, 3);
            return [$code, trim($lines)];
        };

        $sendCmd = static function ($sock, string $cmd) use ($readReply): array {
            fwrite($sock, $cmd . "\r\n");
            return $readReply($sock);
        };

        try {
            [$code, $msg] = $readReply($socket);
            if ($code !== 220) {
                throw new RuntimeException("SMTP greeting error: $msg");
            }

            $serverName = $_SERVER['SERVER_NAME'] ?? 'localhost';
            [$code, $msg] = $sendCmd($socket, "EHLO $serverName");
            if ($code !== 250) {
                throw new RuntimeException("SMTP EHLO error: $msg");
            }

            if ($enc === 'tls') {
                [$code, $msg] = $sendCmd($socket, 'STARTTLS');
                if ($code !== 220) {
                    throw new RuntimeException("SMTP STARTTLS error: $msg");
                }
                if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new RuntimeException('Failed to negotiate TLS.');
                }
                [$code, $msg] = $sendCmd($socket, "EHLO $serverName");
                if ($code !== 250) {
                    throw new RuntimeException("SMTP post-TLS EHLO error: $msg");
                }
            }

            if ($user !== '' && $pass !== '') {
                [$code, $msg] = $sendCmd($socket, 'AUTH LOGIN');
                if ($code !== 334) {
                    throw new RuntimeException("SMTP AUTH error: $msg");
                }
                [$code, $msg] = $sendCmd($socket, base64_encode($user));
                if ($code !== 334) {
                    throw new RuntimeException("SMTP username error: $msg");
                }
                [$code, $msg] = $sendCmd($socket, base64_encode($pass));
                if ($code !== 235) {
                    throw new RuntimeException("SMTP auth failed: $msg");
                }
            }

            [$code, $msg] = $sendCmd($socket, "MAIL FROM:<$fromEmail>");
            if ($code !== 250) {
                throw new RuntimeException("SMTP MAIL FROM error: $msg");
            }

            [$code, $msg] = $sendCmd($socket, "RCPT TO:<$toEmail>");
            if ($code !== 250 && $code !== 251) {
                throw new RuntimeException("SMTP RCPT TO error: $msg");
            }

            [$code, $msg] = $sendCmd($socket, 'DATA');
            if ($code !== 354) {
                throw new RuntimeException("SMTP DATA error: $msg");
            }

            $boundary = 'bnd_' . bin2hex(random_bytes(8));
            $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
            $plain = $textBody !== '' ? $textBody : strip_tags($htmlBody);

            $headers = [
                'Date: ' . gmdate('r'),
                sprintf('From: %s <%s>', $fromName, $fromEmail),
                'To: <' . $toEmail . '>',
                'Subject: ' . $encodedSubject,
                'MIME-Version: 1.0',
                'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
            ];

            $body = "--$boundary\r\n"
                . "Content-Type: text/plain; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($plain)) . "\r\n"
                . "--$boundary\r\n"
                . "Content-Type: text/html; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($htmlBody)) . "\r\n"
                . "--$boundary--\r\n.";

            fwrite($socket, implode("\r\n", $headers) . "\r\n\r\n" . $body . "\r\n");
            [$code, $msg] = $readReply($socket);
            if ($code !== 250) {
                throw new RuntimeException("SMTP message rejected: $msg");
            }

            $sendCmd($socket, 'QUIT');
            fclose($socket);
            return ['sent' => true, 'message_id' => 'smtp_' . bin2hex(random_bytes(5)), 'error' => null];
        } catch (Throwable $e) {
            if (is_resource($socket)) {
                fclose($socket);
            }
            error_log('[NativeSMTP Error] ' . $e->getMessage());
            return ['sent' => false, 'message_id' => null, 'error' => $e->getMessage()];
        }
    }
}

if (!function_exists('logNotificationRow')) {
    function logNotificationRow(
        ?int $userId,
        ?int $bookingId,
        string $channel,
        string $recipient,
        string $templateKey,
        ?string $subject,
        string $body,
        array $result
    ): void {
        try {
            $pdo = getDB();
            $stmt = $pdo->prepare(
                'INSERT INTO notifications
                 (user_id, booking_id, channel, recipient, template_key, subject, body, status, provider_message_id, error_message, sent_at_utc)
                 VALUES (:uid, :bid, :ch, :rec, :tpl, :subj, :body, :status, :mid, :err, :sent_at)'
            );
            $sent = (bool) ($result['sent'] ?? false);
            $stmt->execute([
                ':uid'     => $userId,
                ':bid'     => $bookingId,
                ':ch'      => $channel,
                ':rec'     => $recipient,
                ':tpl'     => $templateKey,
                ':subj'    => $subject,
                ':body'    => $body,
                ':status'  => $sent ? 'sent' : 'failed',
                ':mid'     => $result['message_id'] ?? null,
                ':err'     => $result['error'] ?? null,
                ':sent_at' => $sent ? utcNow() : null,
            ]);
        } catch (Throwable $e) {
            error_log('[Notification Log Error] ' . $e->getMessage());
        }
    }
}
