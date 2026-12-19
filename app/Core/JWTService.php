<?php
/**
 * NexHire - Cryptographically Hardened JSON Web Token (JWT) Service
 * 
 * Implements RFC 7519 compliant JWT generation and verification with strict defenses against:
 * 1. Insecure / Weak / Default Secrets (enforces minimum 256-bit / 32-char entropy)
 * 2. "None" Algorithm Exploitation (strictly blocks alg: 'none', 'None', 'NONE')
 * 3. Algorithm Confusion Attacks (strictly whitelists HS256)
 * 4. Timing Side-Channel Attacks (constant-time signature verification via hash_equals)
 * 5. Token Tampering (immediate signature mismatch detection)
 * 6. Expired, Not-Before, and Future-Dated Token Replay (strict lifecycle claims validation)
 * 7. Token Revocation / Blacklisting (unique JTI tracking with TTL cleanup)
 * 8. Secret Key Rotation (seamless zero-downtime key rotation support)
 */

namespace App\Core;

use RuntimeException;
use InvalidArgumentException;

class InsecureJwtSecretException extends RuntimeException {}

class JWTService {
    /**
     * Default short-lived API access token lifetime (30 minutes, within 15-60 min window)
     */
    public const DEFAULT_ACCESS_TTL = 1800;

    /**
     * Minimum allowed JWT access token lifetime on API issuance endpoints (15 minutes)
     */
    public const MIN_ACCESS_TTL = 900;

    /**
     * Maximum allowed JWT access token lifetime on API issuance endpoints (60 minutes)
     */
    public const MAX_ACCESS_TTL = 3600;

    /**
     * Default refresh token lifetime in seconds (14 days)
     */
    public const DEFAULT_REFRESH_TTL = 1209600;

    /**
     * Whitelist of strictly permitted cryptographic signing algorithms
     */
    private const ALLOWED_ALGORITHMS = ['HS256'];

    /**
     * Minimum secret key length in bytes/characters (256 bits)
     */
    private const MIN_SECRET_LENGTH = 32;

    /**
     * Clock skew tolerance in seconds for distributed cluster verification
     */
    private const CLOCK_SKEW_SECONDS = 60;

    /**
     * Known weak, default, or placeholder secrets that are strictly prohibited
     */
    private const BLACKLISTED_SECRETS = [
        'secret',
        'password',
        '123456',
        '12345678',
        'jwt_secret',
        'your_jwt_secret',
        'your-secret-key',
        'change_this_to_cryptographically_secure_random_64_char_hex_string',
        'admin',
        'default',
        'test',
        'app_key',
        'key',
        'supersecret',
        'qwerty',
        'welcome',
        'root',
        'masterkey',
    ];

    private static string $storageDir = '';

    /**
     * Initialize blacklist storage directory
     */
    private static function initStorage(): void {
        if (self::$storageDir === '') {
            self::$storageDir = dirname(__DIR__, 2) . '/writable/jwt_blacklist';
            nhEnsureDir(self::$storageDir, 0755);
        }
    }

    /**
     * Retrieve the active JWT signing secret, validating its cryptographic entropy
     *
     * @throws InsecureJwtSecretException
     */
    public static function getSecret(): string {
        $secret = '';
        if (function_exists('env')) {
            $secret = (string) env('JWT_SECRET', '');
            if (empty($secret)) {
                $secret = (string) env('APP_KEY', '');
            }
        }

        if (empty($secret) && defined('JWT_SECRET')) {
            $secret = (string) JWT_SECRET;
        }

        if (empty($secret) && defined('APP_KEY')) {
            $secret = (string) APP_KEY;
        }

        self::validateSecretStrength($secret);
        return $secret;
    }

    /**
     * Validate that a secret key meets strict cryptographic entropy requirements
     *
     * @throws InsecureJwtSecretException
     */
    public static function validateSecretStrength(string $secret): bool {
        $trimmed = trim($secret);
        $len = strlen($trimmed);

        if ($len === 0) {
            throw new InsecureJwtSecretException(
                "JWT Security Error: JWT signing secret is empty. A cryptographically secure secret (minimum 32 characters / 256 bits) must be configured."
            );
        }

        if ($len < self::MIN_SECRET_LENGTH) {
            throw new InsecureJwtSecretException(
                "JWT Security Error: JWT signing secret is too short ({$len} characters). Minimum required length is " . self::MIN_SECRET_LENGTH . " characters (256 bits) to prevent offline dictionary and brute-force attacks."
            );
        }

        $lower = strtolower($trimmed);
        foreach (self::BLACKLISTED_SECRETS as $forbidden) {
            if ($lower === $forbidden || str_contains($lower, $forbidden)) {
                throw new InsecureJwtSecretException(
                    "JWT Security Error: Prohibited weak, placeholder, or default JWT secret detected ('{$forbidden}'). A high-entropy cryptographic secret must be generated."
                );
            }
        }

        return true;
    }

    /**
     * Clamp requested JWT access token lifetime to the secure 15-60 minute window.
     */
    public static function clampAccessTtl(?int $requestedSeconds = null): int {
        $envDefault = (int)(function_exists('env') ? env('JWT_ACCESS_TTL_SECONDS', self::DEFAULT_ACCESS_TTL) : self::DEFAULT_ACCESS_TTL);
        if ($envDefault < self::MIN_ACCESS_TTL || $envDefault > self::MAX_ACCESS_TTL) {
            $envDefault = self::DEFAULT_ACCESS_TTL;
        }
        if ($requestedSeconds === null || $requestedSeconds <= 0) {
            return $envDefault;
        }
        return max(self::MIN_ACCESS_TTL, min(self::MAX_ACCESS_TTL, $requestedSeconds));
    }

    /**
     * Clamp requested refresh token lifetime to 1 hour - 30 days.
     */
    public static function getRefreshTtl(?int $requestedSeconds = null): int {
        $envDefault = (int)(function_exists('env') ? env('JWT_REFRESH_TTL_SECONDS', self::DEFAULT_REFRESH_TTL) : self::DEFAULT_REFRESH_TTL);
        if ($envDefault < 3600 || $envDefault > (30 * 86400)) {
            $envDefault = self::DEFAULT_REFRESH_TTL;
        }
        if ($requestedSeconds === null || $requestedSeconds <= 0) {
            return $envDefault;
        }
        return max(3600, min(30 * 86400, $requestedSeconds));
    }

    /**
     * Generate a signed JSON Web Token (JWT)
     *
     * @param array $payload Claims to encode into the token (must include 'sub')
     * @param int|null $expiresInSeconds Lifetime in seconds (default 1800s / 30 min access token)
     * @param string|null $customSecret Optional override secret for testing
     * @return string Serialized JWT (header.payload.signature)
     * @throws InsecureJwtSecretException|InvalidArgumentException
     */
    public static function generate(array $payload, ?int $expiresInSeconds = null, ?string $customSecret = null): string {
        $secret = $customSecret ?? self::getSecret();
        self::validateSecretStrength($secret);

        if (empty($payload['sub'])) {
            throw new InvalidArgumentException("JWT payload must contain a subject ('sub') claim.");
        }

        $now = time();
        $ttl = self::clampAccessTtl($expiresInSeconds);

        $defaultClaims = [
            'iss'       => defined('APP_NAME') ? APP_NAME : 'NexHire',
            'iat'       => $now,
            'nbf'       => $now,
            'exp'       => $now + $ttl,
            'jti'       => bin2hex(random_bytes(16)),
            'token_use' => 'access',
        ];

        // Merge defaults with custom payload, preserving custom claims
        $mergedPayload = array_merge($defaultClaims, $payload);

        $header = [
            'typ' => 'JWT',
            'alg' => 'HS256',
        ];

        $headerEncoded = self::base64UrlEncode(json_encode($header, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $payloadEncoded = self::base64UrlEncode(json_encode($mergedPayload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        $dataToSign = "{$headerEncoded}.{$payloadEncoded}";
        $rawSignature = hash_hmac('sha256', $dataToSign, $secret, true);
        $signatureEncoded = self::base64UrlEncode($rawSignature);

        return "{$headerEncoded}.{$payloadEncoded}.{$signatureEncoded}";
    }

    /**
     * Verify and decode a JSON Web Token (JWT)
     *
     * @param string $jwt Token string to verify
     * @param string|null $customSecret Optional secret override
     * @return array ['valid' => bool, 'payload' => ?array, 'error' => ?string, 'code' => ?string]
     */
    public static function verify(string $jwt, ?string $customSecret = null): array {
        $parts = explode('.', trim($jwt));
        if (count($parts) !== 3) {
            return [
                'valid'   => false,
                'payload' => null,
                'error'   => 'Malformed JWT: Token must consist of three dot-separated segments.',
                'code'    => 'INVALID_FORMAT',
            ];
        }

        [$headerSeg, $payloadSeg, $sigSeg] = $parts;

        // 1. Decode and strictly inspect header
        $headerJson = self::base64UrlDecode($headerSeg);
        if ($headerJson === null) {
            return [
                'valid'   => false,
                'payload' => null,
                'error'   => 'Malformed JWT: Header contains invalid Base64Url encoding.',
                'code'    => 'INVALID_HEADER_ENCODING',
            ];
        }

        $header = json_decode($headerJson, true);
        if (!is_array($header) || empty($header['alg'])) {
            return [
                'valid'   => false,
                'payload' => null,
                'error'   => 'Malformed JWT: Header must contain an algorithm specification (alg).',
                'code'    => 'MISSING_ALGORITHM',
            ];
        }

        $alg = (string)$header['alg'];

        // 2. Strict Defense Against "none" Algorithm Attacks
        if (strtolower($alg) === 'none') {
            return [
                'valid'   => false,
                'payload' => null,
                'error'   => 'Security Violation: The "none" algorithm is strictly forbidden.',
                'code'    => 'ALGORITHM_NONE_FORBIDDEN',
            ];
        }

        // 3. Strict Defense Against Algorithm Confusion
        if (!in_array($alg, self::ALLOWED_ALGORITHMS, true)) {
            return [
                'valid'   => false,
                'payload' => null,
                'error'   => "Unsupported or disallowed algorithm '{$alg}'. Only " . implode(', ', self::ALLOWED_ALGORITHMS) . " is permitted.",
                'code'    => 'UNSUPPORTED_ALGORITHM',
            ];
        }

        // 4. Resolve candidate secrets (primary + optional rotation keys)
        $secretsToTry = [];
        if ($customSecret !== null) {
            $secretsToTry[] = $customSecret;
        } else {
            try {
                $secretsToTry[] = self::getSecret();
            } catch (InsecureJwtSecretException $e) {
                return [
                    'valid'   => false,
                    'payload' => null,
                    'error'   => $e->getMessage(),
                    'code'    => 'INSECURE_SERVER_SECRET',
                ];
            }

            // Check rotation secrets if configured
            $rotSecrets = (string)(function_exists('env') ? env('JWT_ROTATION_SECRETS', '') : '');
            if (!empty($rotSecrets)) {
                $extraKeys = array_filter(array_map('trim', explode(',', $rotSecrets)));
                foreach ($extraKeys as $k) {
                    if (strlen($k) >= self::MIN_SECRET_LENGTH) {
                        $secretsToTry[] = $k;
                    }
                }
            }
        }

        // 5. Verify Cryptographic Signature using constant-time hash_equals
        $dataToVerify = "{$headerSeg}.{$payloadSeg}";
        $rawSignature = self::base64UrlDecode($sigSeg);
        if ($rawSignature === null) {
            return [
                'valid'   => false,
                'payload' => null,
                'error'   => 'Invalid signature encoding.',
                'code'    => 'INVALID_SIGNATURE_ENCODING',
            ];
        }

        $signatureMatches = false;
        foreach ($secretsToTry as $sec) {
            $expectedSig = hash_hmac('sha256', $dataToVerify, $sec, true);
            if (hash_equals($expectedSig, $rawSignature)) {
                $signatureMatches = true;
                break;
            }
        }

        if (!$signatureMatches) {
            return [
                'valid'   => false,
                'payload' => null,
                'error'   => 'Cryptographic verification failed: Signature mismatch or token tampered.',
                'code'    => 'SIGNATURE_MISMATCH',
            ];
        }

        // 6. Decode Payload after signature is verified
        $payloadJson = self::base64UrlDecode($payloadSeg);
        if ($payloadJson === null) {
            return [
                'valid'   => false,
                'payload' => null,
                'error'   => 'Malformed JWT: Payload contains invalid Base64Url encoding.',
                'code'    => 'INVALID_PAYLOAD_ENCODING',
            ];
        }

        $payload = json_decode($payloadJson, true);
        if (!is_array($payload)) {
            return [
                'valid'   => false,
                'payload' => null,
                'error'   => 'Malformed JWT: Payload is not a valid JSON object.',
                'code'    => 'INVALID_PAYLOAD_JSON',
            ];
        }

        $now = time();

        // 7. Validate Expiration ('exp')
        if (isset($payload['exp']) && is_numeric($payload['exp'])) {
            if ($now > ((int)$payload['exp'] + self::CLOCK_SKEW_SECONDS)) {
                return [
                    'valid'   => false,
                    'payload' => $payload,
                    'error'   => 'Token has expired.',
                    'code'    => 'TOKEN_EXPIRED',
                ];
            }
        }

        // 8. Validate Not-Before ('nbf')
        if (isset($payload['nbf']) && is_numeric($payload['nbf'])) {
            if ($now < ((int)$payload['nbf'] - self::CLOCK_SKEW_SECONDS)) {
                return [
                    'valid'   => false,
                    'payload' => $payload,
                    'error'   => 'Token is not yet active (nbf in future).',
                    'code'    => 'TOKEN_NOT_YET_VALID',
                ];
            }
        }

        // 9. Validate Issued-At ('iat')
        if (isset($payload['iat']) && is_numeric($payload['iat'])) {
            if ((int)$payload['iat'] > ($now + self::CLOCK_SKEW_SECONDS)) {
                return [
                    'valid'   => false,
                    'payload' => $payload,
                    'error'   => 'Token was issued in the future (iat in future).',
                    'code'    => 'TOKEN_ISSUED_IN_FUTURE',
                ];
            }
        }

        // 10. Reject refresh tokens submitted where an access token is expected
        if (($payload['token_use'] ?? 'access') === 'refresh' || ($payload['typ'] ?? '') === 'refresh') {
            return [
                'valid'   => false,
                'payload' => $payload,
                'error'   => 'Refresh tokens cannot be used directly for API authorization.',
                'code'    => 'TOKEN_TYPE_MISMATCH',
            ];
        }

        // 11. Validate Revocation Status (JTI Blacklist)
        if (!empty($payload['jti']) && is_string($payload['jti'])) {
            if (self::isRevoked($payload['jti'])) {
                return [
                    'valid'   => false,
                    'payload' => $payload,
                    'error'   => 'Token has been revoked.',
                    'code'    => 'TOKEN_REVOKED',
                ];
            }
        }

        return [
            'valid'   => true,
            'payload' => $payload,
            'error'   => null,
            'code'    => 'OK',
        ];
    }

    /**
     * Revoke a JWT by placing its JTI on the revocation blacklist until its natural expiration
     */
    public static function revoke(string $jwt): bool {
        $parts = explode('.', trim($jwt));
        if (count($parts) !== 3) {
            return false;
        }

        $payloadJson = self::base64UrlDecode($parts[1]);
        if (!$payloadJson) return false;
        $payload = json_decode($payloadJson, true);
        if (!is_array($payload) || empty($payload['jti'])) {
            return false;
        }

        $jti = (string)$payload['jti'];
        $exp = isset($payload['exp']) ? (int)$payload['exp'] : (time() + 86400);

        self::initStorage();
        $file = self::$storageDir . '/' . md5($jti) . '.json';
        $data = [
            'jti'        => $jti,
            'expires_at' => $exp,
            'revoked_at' => time(),
        ];

        return nhWriteFileAtomic($file, (string) json_encode($data), 0640);
    }

    /**
     * Check if a JTI has been revoked
     */
    public static function isRevoked(string $jti): bool {
        self::initStorage();
        $file = self::$storageDir . '/' . md5($jti) . '.json';
        $raw = nhReadFile($file);
        if (!$raw) return false;
        $data = json_decode($raw, true);
        if (!is_array($data)) return false;

        $now = time();
        if (isset($data['expires_at']) && $now > $data['expires_at']) {
            nhSafeUnlink($file); // Auto-cleanup expired blacklist entry
            return false;
        }

        return true;
    }

    /**
     * Clear all expired entries from the blacklist directory
     */
    public static function cleanBlacklist(): int {
        self::initStorage();
        $files = glob(self::$storageDir . '/*.json');
        if (!$files) return 0;
        $now = time();
        $cleaned = 0;
        foreach ($files as $file) {
            $raw = nhReadFile($file);
            if ($raw) {
                $data = json_decode($raw, true);
                if (is_array($data) && isset($data['expires_at']) && $now > $data['expires_at']) {
                    if (nhSafeUnlink($file)) {
                        $cleaned++;
                    }
                }
            }
        }
        return $cleaned;
    }

    /**
     * Standard URL-safe Base64 encode
     */
    public static function base64UrlEncode(string $data): string {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * Standard URL-safe Base64 decode
     */
    public static function base64UrlDecode(string $data): ?string {
        $remainder = strlen($data) % 4;
        if ($remainder) {
            $data .= str_repeat('=', 4 - $remainder);
        }
        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        return $decoded !== false ? $decoded : null;
    }
}

if (!class_exists('JWTService')) {
    class_alias(\App\Core\JWTService::class, 'JWTService');
}
