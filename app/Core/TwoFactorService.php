<?php
/**
 * NexHire - RFC 6238 TOTP (Time-based One-Time Password) Two-Factor Authentication Service
 * Secure, zero-external-dependency 2FA engine for Recruiter & Admin accounts.
 */

class TwoFactorService {
    private static string $base32Chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    public const SECRET_AAD = 'users.two_factor_secret';

    /**
     * Encrypt a Base32 TOTP secret with AES-256-GCM bound to users.two_factor_secret.
     */
    public static function encryptSecret(string $plainSecret): string {
        $clean = strtoupper(trim($plainSecret));
        if ($clean === '') {
            return '';
        }
        if (\App\Core\Crypto::isEncrypted($plainSecret)) {
            return $plainSecret;
        }
        return \App\Core\Crypto::encrypt($clean, self::SECRET_AAD);
    }

    /**
     * Decrypt a stored TOTP secret (passes legacy Base32 plaintext through, fails closed on tamper).
     */
    public static function decryptSecret(?string $storedSecret, bool $throwOnTamper = false): string {
        if ($storedSecret === null || $storedSecret === '') {
            return '';
        }
        return \App\Core\Crypto::decrypt($storedSecret, self::SECRET_AAD, $throwOnTamper);
    }

    /**
     * Generate a random RFC 3548 Base32 secret key.
     *
     * @param int $length Length of the secret key (16 or 32 chars)
     * @return string
     */
    public static function generateSecret(int $length = 16): string {
        $validChars = self::$base32Chars;
        $secret = '';
        $maxIndex = strlen($validChars) - 1;

        for ($i = 0; $i < $length; $i++) {
            $secret .= $validChars[random_int(0, $maxIndex)];
        }

        return $secret;
    }

    /**
     * Generate standard otpauth:// URI for Authenticator apps (Google Authenticator, Authy, Microsoft Authenticator).
     *
     * @param string $issuer Name of company or app (e.g., 'NexHire')
     * @param string $account Email or username of the user
     * @param string $secret Base32 secret
     * @return string
     */
    public static function getOtpAuthUri(string $issuer, string $account, string $secret): string {
        $plainSecret = self::decryptSecret($secret);
        $encodedIssuer = rawurlencode($issuer);
        $encodedAccount = rawurlencode($account);
        return "otpauth://totp/{$encodedIssuer}:{$encodedAccount}?secret={$plainSecret}&issuer={$encodedIssuer}&algorithm=SHA1&digits=6&period=30";
    }

    /**
     * Render a crisp self-contained QR SVG string locally for an otpauth:// URI.
     */
    public static function getQrCodeSvg(string $otpAuthUri, int $size = 188): string {
        if ($otpAuthUri === '') {
            return '';
        }
        if (!class_exists(\App\Core\QrCode::class)) {
            require_once __DIR__ . '/QrCode.php';
        }
        return \App\Core\QrCode::svg($otpAuthUri, $size);
    }

    /**
     * Render a base64 SVG data URI locally for an otpauth:// URI (CSP img-src data: safe).
     */
    public static function getQrCodeDataUri(string $otpAuthUri, int $size = 188): string {
        if ($otpAuthUri === '') {
            return '';
        }
        if (!class_exists(\App\Core\QrCode::class)) {
            require_once __DIR__ . '/QrCode.php';
        }
        return \App\Core\QrCode::svgDataUri($otpAuthUri, $size);
    }

    /**
     * Verify a 6-digit TOTP code against the secret key.
     *
     * @param string $secret The base32 secret
     * @param string $code The 6-digit code supplied by user
     * @param int $discrepancy Number of 30-second windows before/after to check for clock drift (1 = +/- 30s)
     * @param int $timeStep Duration of time step in seconds (default 30)
     * @return bool
     */
    /**
     * Verify a 6-digit TOTP code against the secret key.
     *
     * @param string $secret The base32 secret
     * @param string $code The 6-digit code supplied by user
     * @param int $discrepancy Number of 30-second windows before/after to check for clock drift (1 = +/- 30s)
     * @param int $timeStep Duration of time step in seconds (default 30)
     * @return bool
     */
    public static function verifyCode(string $secret, string $code, int $discrepancy = 1, int $timeStep = 30): bool {
        return self::verifyCodeWithSlice($secret, $code, $discrepancy, $timeStep) !== null;
    }

    /**
     * Verify a 6-digit TOTP code and return the matched time slice, or null if invalid.
     * Used to prevent replay attacks by verifying that the matched slice is strictly greater than the last used slice.
     */
    public static function verifyCodeWithSlice(string $secret, string $code, int $discrepancy = 1, int $timeStep = 30): ?int {
        $code = trim($code);
        if (strlen($code) !== 6 || !ctype_digit($code)) {
            return null;
        }

        $plainSecret = self::decryptSecret($secret, false);
        if ($plainSecret === '' || strlen(trim($plainSecret)) < 8) {
            return null;
        }

        $currentTimeSlice = (int) floor(time() / $timeStep);

        for ($i = -$discrepancy; $i <= $discrepancy; $i++) {
            $slice = $currentTimeSlice + $i;
            $calculatedCode = self::getCode($plainSecret, $slice, $timeStep);
            if (hash_equals($calculatedCode, $code)) {
                return $slice;
            }
        }

        return null;
    }

    /**
     * Generate a set of cryptographically secure one-time backup recovery codes.
     *
     * @param int $count Number of backup codes to generate (default: 8)
     * @return array ['plain' => string[], 'hashed' => string[]]
     */
    public static function generateBackupCodes(int $count = 8): array {
        $plain = [];
        $hashed = [];

        for ($i = 0; $i < $count; $i++) {
            $raw = strtoupper(bin2hex(random_bytes(5))); // 10 hex characters
            $formatted = substr($raw, 0, 4) . '-' . substr($raw, 4, 4) . '-' . substr($raw, 8, 2);
            $plain[] = $formatted;
            $hashed[] = hash('sha256', $raw);
        }

        return [
            'plain'  => $plain,
            'hashed' => $hashed,
        ];
    }

    /**
     * Verify a backup recovery code against a stored list of SHA256 hashed codes.
     * If valid, returns the updated array of remaining hashed codes with the used code removed (burned).
     * If invalid or empty, returns null.
     *
     * @param string $code User-supplied recovery code
     * @param array|string|null $storedHashedCodes Stored array or JSON string of SHA256 hashes
     * @return array|null Updated array of remaining hashed codes, or null on verification failure
     */
    public static function verifyBackupCode(string $code, array|string|null $storedHashedCodes): ?array {
        if (empty($code) || empty($storedHashedCodes)) {
            return null;
        }

        if (is_string($storedHashedCodes)) {
            $decoded = json_decode($storedHashedCodes, true);
            if (!is_array($decoded)) {
                return null;
            }
            $storedHashedCodes = $decoded;
        }

        $normalizedCode = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
        if (strlen($normalizedCode) < 8) {
            return null;
        }

        $inputHash = hash('sha256', $normalizedCode);

        foreach ($storedHashedCodes as $index => $storedHash) {
            if (hash_equals($storedHash, $inputHash)) {
                // Single-use guarantee: burn the used recovery code
                unset($storedHashedCodes[$index]);
                return array_values($storedHashedCodes);
            }
        }

        return null;
    }

    /**
     * Calculate 6-digit TOTP code for a given time slice.
     *
     * @param string $secret Base32 secret
     * @param int|null $timeSlice Time slice (defaults to current)
     * @param int $timeStep Time step in seconds (30)
     * @return string 6-digit zero-padded code
     */
    public static function getCode(string $secret, ?int $timeSlice = null, int $timeStep = 30): string {
        $secret = self::decryptSecret($secret, false);
        if ($timeSlice === null) {
            $timeSlice = (int) floor(time() / $timeStep);
        }

        $secretKey = self::base32Decode($secret);

        // Pack time slice into 8-byte big-endian binary string
        $timeBytes = pack('N*', 0) . pack('N*', $timeSlice);

        // Calculate HMAC-SHA1
        $hmac = hash_hmac('sha1', $timeBytes, $secretKey, true);

        // Dynamic truncation (RFC 4226)
        $offset = ord(substr($hmac, -1)) & 0x0F;
        $hashPart = substr($hmac, $offset, 4);

        $value = unpack('N', $hashPart)[1];
        $value = $value & 0x7FFFFFFF;

        $modulo = 10 ** 6;
        $code = (string) ($value % $modulo);

        return str_pad($code, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Decode standard Base32 string into binary bytes.
     *
     * @param string $secret
     * @return string
     */
    private static function base32Decode(string $secret): string {
        $secret = strtoupper(trim($secret));
        if (empty($secret)) {
            return '';
        }

        $base32Chars = self::$base32Chars;
        $buffer = 0;
        $bufferBits = 0;
        $output = '';

        for ($i = 0, $len = strlen($secret); $i < $len; $i++) {
            $char = $secret[$i];
            if ($char === '=') {
                break;
            }
            $val = strpos($base32Chars, $char);
            if ($val === false) {
                continue; // Ignore padding or invalid chars
            }

            $buffer = ($buffer << 5) | $val;
            $bufferBits += 5;

            if ($bufferBits >= 8) {
                $bufferBits -= 8;
                $output .= chr(($buffer >> $bufferBits) & 0xFF);
            }
        }

        return $output;
    }
}
