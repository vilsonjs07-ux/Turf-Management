<?php
/**
 * SMS / OTP Delivery Service via REST API (cURL).
 *
 * Supports:
 * - msg91  (MSG91 OTP v5 API)
 * - twilio (Twilio Programmable Messaging REST API)
 * - log    (Local dev mode: writes OTP to php_error.log without calling external APIs)
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

if (!function_exists('sendOtpSms')) {
    /**
     * Send an OTP SMS to an E.164 phone number and log delivery status in notifications.
     *
     * @return array{sent: bool, provider: string, message_id: ?string, error: ?string}
     */
    function sendOtpSms(string $phoneE164, string $otpCode, ?int $userId = null): array
    {
        $provider = strtolower((string) env('SMS_PROVIDER', 'log'));
        $maskedBody = sprintf('Your %s verification code is ******. Valid for %d minutes.', APP_NAME, OTP_EXPIRY_MINUTES);

        $result = match ($provider) {
            'msg91'  => dispatchMsg91Otp($phoneE164, $otpCode),
            'twilio' => dispatchTwilioSms($phoneE164, sprintf('Your %s verification code is %s. Valid for %d minutes.', APP_NAME, $otpCode, OTP_EXPIRY_MINUTES)),
            default  => dispatchLogSms($phoneE164, $otpCode),
        };

        logSmsNotification($userId, $phoneE164, 'otp_verification', $maskedBody, $result);

        return $result;
    }
}

if (!function_exists('dispatchLogSms')) {
    function dispatchLogSms(string $phoneE164, string $otpCode): array
    {
        error_log(sprintf('[DEV SMS OTP] To: %s | OTP: %s', $phoneE164, $otpCode));
        return [
            'sent'       => true,
            'provider'   => 'log',
            'message_id' => 'log_' . bin2hex(random_bytes(6)),
            'error'      => null,
        ];
    }
}

if (!function_exists('dispatchMsg91Otp')) {
    function dispatchMsg91Otp(string $phoneE164, string $otpCode): array
    {
        $authKey = (string) env('MSG91_AUTH_KEY', '');
        $templateId = (string) env('MSG91_TEMPLATE_ID', '');
        if ($authKey === '' || $templateId === '') {
            return [
                'sent'       => false,
                'provider'   => 'msg91',
                'message_id' => null,
                'error'      => 'MSG91 credentials are not configured.',
            ];
        }

        if (!function_exists('curl_init')) {
            return [
                'sent'       => false,
                'provider'   => 'msg91',
                'message_id' => null,
                'error'      => 'PHP cURL extension is required for MSG91.',
            ];
        }

        // MSG91 expects country code without leading '+'
        $mobileDigits = ltrim($phoneE164, '+');
        $payload = json_encode([
            'template_id' => $templateId,
            'mobile'      => $mobileDigits,
            'otp'         => $otpCode,
            'otp_expiry'  => OTP_EXPIRY_MINUTES,
        ], JSON_THROW_ON_ERROR);

        $ch = curl_init('https://control.msg91.com/api/v5/otp');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER     => [
                'authkey: ' . $authKey,
                'Content-Type: application/json',
                'Accept: application/json',
            ],
        ]);

        $responseBody = curl_exec($ch);
        $curlErr = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($responseBody === false || $curlErr !== '') {
            error_log('[MSG91 cURL Error] ' . $curlErr);
            return [
                'sent'       => false,
                'provider'   => 'msg91',
                'message_id' => null,
                'error'      => 'SMS gateway request failed.',
            ];
        }

        $decoded = json_decode($responseBody, true);
        $ok = $httpCode >= 200 && $httpCode < 300 && (($decoded['type'] ?? '') === 'success');

        return [
            'sent'       => $ok,
            'provider'   => 'msg91',
            'message_id' => $decoded['request_id'] ?? null,
            'error'      => $ok ? null : ($decoded['message'] ?? 'MSG91 rejected request.'),
        ];
    }
}

if (!function_exists('dispatchTwilioSms')) {
    function dispatchTwilioSms(string $phoneE164, string $message): array
    {
        $sid = (string) env('TWILIO_ACCOUNT_SID', '');
        $token = (string) env('TWILIO_AUTH_TOKEN', '');
        $from = (string) env('TWILIO_FROM_NUMBER', '');

        if ($sid === '' || $token === '' || $from === '') {
            return [
                'sent'       => false,
                'provider'   => 'twilio',
                'message_id' => null,
                'error'      => 'Twilio credentials are not configured.',
            ];
        }

        if (!function_exists('curl_init')) {
            return [
                'sent'       => false,
                'provider'   => 'twilio',
                'message_id' => null,
                'error'      => 'PHP cURL extension is required for Twilio.',
            ];
        }

        $url = sprintf('https://api.twilio.com/2010-04-01/Accounts/%s/Messages.json', rawurlencode($sid));
        $postFields = http_build_query([
            'To'   => $phoneE164,
            'From' => $from,
            'Body' => $message,
        ]);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $postFields,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_USERPWD        => $sid . ':' . $token,
        ]);

        $responseBody = curl_exec($ch);
        $curlErr = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($responseBody === false || $curlErr !== '') {
            error_log('[Twilio cURL Error] ' . $curlErr);
            return [
                'sent'       => false,
                'provider'   => 'twilio',
                'message_id' => null,
                'error'      => 'SMS gateway request failed.',
            ];
        }

        $decoded = json_decode($responseBody, true);
        $ok = $httpCode >= 200 && $httpCode < 300 && !empty($decoded['sid']);

        return [
            'sent'       => $ok,
            'provider'   => 'twilio',
            'message_id' => $decoded['sid'] ?? null,
            'error'      => $ok ? null : ($decoded['message'] ?? 'Twilio rejected request.'),
        ];
    }
}

if (!function_exists('logSmsNotification')) {
    function logSmsNotification(?int $userId, string $phoneE164, string $templateKey, string $body, array $result): void
    {
        try {
            $pdo = getDB();
            $stmt = $pdo->prepare(
                'INSERT INTO notifications
                 (user_id, booking_id, channel, recipient, template_key, subject, body, status, provider_message_id, error_message, sent_at_utc)
                 VALUES (:user_id, NULL, :channel, :recipient, :template_key, NULL, :body, :status, :msg_id, :err, :sent_at)'
            );
            $sent = (bool) ($result['sent'] ?? false);
            $stmt->execute([
                ':user_id'      => $userId,
                ':channel'      => 'sms',
                ':recipient'    => $phoneE164,
                ':template_key' => $templateKey,
                ':body'         => $body,
                ':status'       => $sent ? 'sent' : 'failed',
                ':msg_id'       => $result['message_id'] ?? null,
                ':err'          => $result['error'] ?? null,
                ':sent_at'      => $sent ? utcNow() : null,
            ]);
        } catch (Throwable $e) {
            error_log('[SMS Notification Log Error] ' . $e->getMessage());
        }
    }
}
