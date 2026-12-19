<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Authenticated field-level encryption using AES-256-GCM and HKDF-SHA256 key derivation from APP_KEY.
 * Format: enc2:<base64(12-byte IV || 16-byte GCM tag || ciphertext)>
 */
final class Crypto {
    public const PREFIX = 'enc2:';
    private const CIPHER = 'aes-256-gcm';
    private const IV_LEN = 12;
    private const TAG_LEN = 16;

    /**
     * Sensitive authentication/token field keys excluded from user exports & reports.
     */
    public const SENSITIVE_EXPORT_KEYS = [
        'password',
        'passwd',
        'password_hash',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'remember_token',
        'token',
        'token_hash',
        'auth_token',
        'refresh_token',
        'invite_token',
        'room_token',
        'attempt_token',
        'otp_code',
        'api_token',
        'access_token',
        'secret',
        'secret_key',
        'private_key',
    ];

    /**
     * Recursively remove credential hashes, 2FA secrets, recovery codes, and tokens from export rows.
     */
    public static function stripSensitiveExportFields(array $data): array {
        $cleaned = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(strtolower(trim($key)), self::SENSITIVE_EXPORT_KEYS, true)) {
                continue;
            }
            $cleaned[$key] = is_array($value) ? self::stripSensitiveExportFields($value) : $value;
        }
        return $cleaned;
    }

    /**
     * Check whether a value is already encrypted with the AES-256-GCM envelope.
     */
    public static function isEncrypted(?string $value): bool {
        return $value !== null && str_starts_with($value, self::PREFIX);
    }

    /**
     * Encrypt a plaintext field value with AES-256-GCM bound to optional Additional Authenticated Data.
     *
     * @throws RuntimeException If APP_KEY is missing, OpenSSL GCM is unavailable, or encryption fails.
     */
    public static function encrypt(string $plaintext, string $aad = 'pii'): string {
        if ($plaintext === '' || self::isEncrypted($plaintext)) {
            return $plaintext;
        }
        if (!function_exists('openssl_encrypt') || !in_array(self::CIPHER, openssl_get_cipher_methods(), true)) {
            throw new RuntimeException('AES-256-GCM cipher is unavailable in OpenSSL.');
        }

        $key = self::deriveSubkey($aad);
        $iv = random_bytes(self::IV_LEN);
        $tag = '';

        $ciphertext = openssl_encrypt(
            $plaintext,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            $aad,
            self::TAG_LEN
        );

        if ($ciphertext === false || strlen($tag) !== self::TAG_LEN) {
            throw new RuntimeException('AES-256-GCM encryption failed.');
        }

        return self::PREFIX . base64_encode($iv . $tag . $ciphertext);
    }

    /**
     * Decrypt an AES-256-GCM field value, passing legacy non-enc2 plaintext through when valid.
     *
     * @throws RuntimeException When $throwOnTamper is true and authentication or key resolution fails.
     */
    public static function decrypt(?string $stored, string $aad = 'pii', bool $throwOnTamper = false): string {
        if ($stored === null || $stored === '') {
            return '';
        }
        if (!self::isEncrypted($stored)) {
            // Preserve pre-migration legacy plaintext seamlessly
            return $stored;
        }
        if (!function_exists('openssl_decrypt')) {
            if ($throwOnTamper) {
                throw new RuntimeException('OpenSSL decryption is unavailable.');
            }
            return '';
        }

        $payloadB64 = substr($stored, strlen(self::PREFIX));
        $raw = base64_decode($payloadB64, true);
        if ($raw === false || strlen($raw) < (self::IV_LEN + self::TAG_LEN)) {
            error_log('[Crypto] Malformed AES-256-GCM envelope encountered for context: ' . $aad);
            if ($throwOnTamper) {
                throw new RuntimeException('Malformed encrypted payload.');
            }
            return '';
        }

        $iv = substr($raw, 0, self::IV_LEN);
        $tag = substr($raw, self::IV_LEN, self::TAG_LEN);
        $ciphertext = substr($raw, self::IV_LEN + self::TAG_LEN);

        try {
            $key = self::deriveSubkey($aad);
        } catch (RuntimeException $e) {
            error_log('[Crypto] Key derivation failed for context ' . $aad . ': ' . $e->getMessage());
            if ($throwOnTamper) {
                throw $e;
            }
            return '';
        }

        $plaintext = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            $aad
        );

        if ($plaintext === false) {
            error_log('[Crypto] AES-256-GCM authentication tag verification failed for context: ' . $aad);
            if ($throwOnTamper) {
                throw new RuntimeException('Encrypted payload failed integrity verification.');
            }
            return '';
        }

        return $plaintext;
    }

    /**
     * Normalize an Indian or international mobile number for deterministic blind-index hashing.
     */
    public static function normalizeMobileForIndex(?string $value): ?string {
        if ($value === null) {
            return null;
        }
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }
        $digits = preg_replace('/\D/', '', $trimmed);
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        }
        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }
        return $digits !== '' ? $digits : strtolower($trimmed);
    }

    /**
     * Compute a keyed HMAC-SHA256 blind index for searchable encrypted columns (e.g. users.mobile).
     */
    public static function blindIndex(?string $value, string $context = 'users.mobile', bool $mobileNormalize = true): ?string {
        if ($value === null) {
            return null;
        }
        $canonical = $mobileNormalize ? self::normalizeMobileForIndex($value) : trim($value);
        if ($canonical === null || $canonical === '') {
            return null;
        }
        $key = self::deriveSubkey('blind_index:' . $context);
        return hash_hmac('sha256', $canonical, $key);
    }

    /**
     * Encrypt a nullable string field before DB storage using AES-256-GCM.
     */
    public static function encryptField(?string $value, string $aad = 'pii', bool $uppercase = false): ?string {
        if ($value === null) {
            return null;
        }
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }
        if (self::isEncrypted($trimmed)) {
            return $trimmed;
        }
        $normalized = $uppercase ? strtoupper($trimmed) : $trimmed;
        return self::encrypt($normalized, $aad);
    }

    /**
     * Decrypt a nullable field value, returning legacy non-enc2 plaintext unchanged.
     */
    public static function decryptField(?string $stored, string $aad = 'pii', bool $throwOnTamper = false): ?string {
        if ($stored === null) {
            return null;
        }
        if ($stored === '') {
            return '';
        }
        return self::decrypt($stored, $aad, $throwOnTamper);
    }

    /**
     * Decrypt mapped encrypted columns in a single DB row in-place.
     *
     * @param array<string, string> $fieldAadMap Map of column name => AAD context
     */
    public static function decryptRow(?array $row, array $fieldAadMap, bool $throwOnTamper = false): ?array {
        if (!$row) {
            return $row;
        }
        foreach ($fieldAadMap as $column => $aad) {
            if (isset($row[$column]) && is_string($row[$column]) && $row[$column] !== '') {
                $row[$column] = self::decrypt($row[$column], $aad, $throwOnTamper);
            }
        }
        return $row;
    }

    /**
     * Derive a domain-separated 256-bit key from APP_KEY using HKDF-SHA256.
     */
    private static function deriveSubkey(string $context): string {
        $appKey = self::resolveAppKey();
        if ($appKey === '') {
            throw new RuntimeException('APP_KEY is not configured; refusing unauthenticated PII storage.');
        }

        return hash_hkdf('sha256', $appKey, 32, 'nexhire:aes256gcm:' . $context, '');
    }

    private static function resolveAppKey(): string {
        if (defined('APP_KEY') && APP_KEY !== '') {
            return APP_KEY;
        }
        if (function_exists('env')) {
            $envKey = env('APP_KEY', '');
            if (is_string($envKey) && $envKey !== '') {
                return $envKey;
            }
        }
        $serverKey = $_ENV['APP_KEY'] ?? $_SERVER['APP_KEY'] ?? getenv('APP_KEY');
        return is_string($serverKey) ? $serverKey : '';
    }
}
