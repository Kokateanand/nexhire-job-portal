<?php
/**
 * NexHire - SMS Gateway Service
 * Supports Fast2SMS (Indian Mobile SMS & OTP Delivery), Twilio, and Secure Local Simulation
 */
class SmsService {

    /**
     * Normalize Indian phone number to 10 digits
     */
    public static function cleanIndianPhone(string $phone): string {
        $digits = preg_replace('/\D/', '', $phone);
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }
        return $digits;
    }

    /**
     * Send OTP SMS to user's phone number
     */
    public static function sendOTP(string $phone, string $otp, string $purpose = 'security verification'): array {
        $cleanPhone = self::cleanIndianPhone($phone);
        if (strlen($cleanPhone) !== 10) {
            return ['success' => false, 'error' => 'Invalid 10-digit Indian mobile number: ' . htmlspecialchars($phone)];
        }

        $provider = getSetting('sms_gateway_provider', 'disabled');
        $apiKey = trim(getSetting('sms_gateway_api_key', ''));
        $siteName = function_exists('siteBrandName') ? siteBrandName() : getSetting('site_name', 'Job Portal');

        $message = "Your {$siteName} {$purpose} code is: {$otp}. Valid for 10 minutes. Please do not share this code with anyone.";

        // 1. Simulation / Disabled Provider
        if ($provider === 'disabled' || empty($apiKey)) {
            self::logSms($cleanPhone, $message, 'SIMULATED (Provider disabled or no API key set)');
            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['dev_sms_otp'] = $otp;
                $_SESSION['dev_otp'] = $otp;
            }
            return [
                'success' => true,
                'simulated' => true,
                'message' => 'SMS simulated successfully. Code logged to server.'
            ];
        }

        // 2. Fast2SMS Provider (India Telecom Gateway)
        if ($provider === 'fast2sms') {
            return self::sendViaFast2SMS($cleanPhone, $otp, $apiKey, $message);
        }

        // 3. Twilio Provider
        if ($provider === 'twilio') {
            return self::sendViaTwilio($cleanPhone, $message, $apiKey);
        }

        return ['success' => false, 'error' => 'Unsupported SMS provider: ' . htmlspecialchars($provider)];
    }

    /**
     * Dispatch via Fast2SMS Indian Gateway (Dev API & OTP route)
     */
    private static function sendViaFast2SMS(string $phone, string $otp, string $apiKey, string $message): array {
        // Fast2SMS Quick SMS / OTP endpoint
        $url = 'https://www.fast2sms.com/dev/bulkV2';

        $postData = [
            'route' => 'otp',
            'variables_values' => $otp,
            'numbers' => $phone
        ];

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postData));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "authorization: {$apiKey}",
            "accept: */*",
            "content-type: application/x-www-form-urlencoded"
        ]);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);

        $response = curl_exec($ch);
        $err = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($err) {
            self::logSms($phone, $message, 'FAILED (cURL error: ' . $err . ')');
            return ['success' => false, 'error' => 'Fast2SMS network connection failed: ' . $err];
        }

        $resJson = json_decode($response, true);
        if ($httpCode === 200 && !empty($resJson['return'])) {
            self::logSms($phone, $message, 'SENT (Fast2SMS request_id: ' . ($resJson['request_id'] ?? 'OK') . ')');
            return ['success' => true, 'provider' => 'fast2sms', 'message' => 'SMS delivered successfully via Fast2SMS.'];
        }

        $errMsg = $resJson['message'][0] ?? $resJson['message'] ?? 'Fast2SMS gateway returned error code ' . $httpCode;
        self::logSms($phone, $message, 'FAILED (Fast2SMS: ' . $errMsg . ')');
        return ['success' => false, 'error' => 'Fast2SMS error: ' . $errMsg];
    }

    /**
     * Dispatch via Twilio Gateway
     */
    private static function sendViaTwilio(string $phone, string $message, string $apiKey): array {
        $sid = getSetting('sms_twilio_sid', '');
        $from = getSetting('sms_gateway_sender_id', '');
        if (empty($sid) || empty($from)) {
            return ['success' => false, 'error' => 'Twilio Account SID or From Number is missing.'];
        }

        $url = "https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json";
        $toPhone = '+91' . $phone;

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_USERPWD, "{$sid}:{$apiKey}");
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
            'To' => $toPhone,
            'From' => $from,
            'Body' => $message
        ]));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $resJson = json_decode($response, true);
        if ($httpCode >= 200 && $httpCode < 300) {
            self::logSms($phone, $message, 'SENT (Twilio SID: ' . ($resJson['sid'] ?? 'OK') . ')');
            return ['success' => true, 'provider' => 'twilio', 'message' => 'SMS delivered successfully via Twilio.'];
        }

        $err = $resJson['message'] ?? 'Twilio dispatch failed.';
        self::logSms($phone, $message, 'FAILED (Twilio: ' . $err . ')');
        return ['success' => false, 'error' => 'Twilio error: ' . $err];
    }

    /**
     * Log SMS dispatch in audit log
     */
    private static function logSms(string $phone, string $message, string $status): void {
        $logDir = dirname(__DIR__, 2) . '/writable/logs';
        nhEnsureDir($logDir, 0755);
        $line = sprintf(
            "[%s] [SMS] Phone: +91%s | Status: %s | Content: %s\n",
            date('Y-m-d H:i:s'),
            $phone,
            $status,
            $message
        );
        nhStreamCall(static fn () => file_put_contents($logDir . '/sms.log', $line, FILE_APPEND | LOCK_EX), $_);
    }
}
