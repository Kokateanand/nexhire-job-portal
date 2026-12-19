<?php
namespace App\Services;

use PDO;
use Throwable;
use Session;

/**
 * NexHire - Audit Service
 * Centralized, tamper-resistant audit trail logging for Administrator and Billing actions.
 * Records: Who (user_id, email, role, IP, user-agent),
 *          What (action, category, entity_type, entity_id, description, old_values, new_values),
 *          When (created_at).
 * Automatically redacts passwords, tokens, API keys, and sensitive financial secrets.
 */
class AuditService {

    public const CATEGORY_ADMIN    = 'admin';
    public const CATEGORY_BILLING  = 'billing';
    public const CATEGORY_AUTH     = 'auth';
    public const CATEGORY_SECURITY = 'security';
    public const CATEGORY_SYSTEM   = 'system';
    public const CATEGORY_GENERAL  = 'general';

    /**
     * Keys to redact from before/after structured change state
     */
    protected static array $sensitiveKeyPatterns = [
        'password', 'passwd', 'token', 'secret', 'api_key', 'apikey', 'app_key',
        'cvv', 'cvc', 'card_number', 'card_no', 'cardnum', 'account_number',
        'auth_bearer', 'authorization', 'salt', 'hash', 'otp', 'pin', 'session_id'
    ];

    /**
     * Log an administrative action
     */
    public static function logAdminAction(
        string $action,
        string $description,
        ?string $entityType = null,
        ?int $entityId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?int $actorUserId = null,
        ?string $actorEmail = null,
        ?string $actorRole = null
    ): ?int {
        $id = self::log(
            $action,
            $description,
            $entityType,
            $entityId,
            $oldValues,
            $newValues,
            self::CATEGORY_ADMIN,
            $actorUserId,
            $actorEmail,
            $actorRole
        );

        if (class_exists('App\\Services\\SecurityAlertService')) {
            SecurityAlertService::recordEvent('admin.action', null, [
                'action'      => $action,
                'entity_type' => $entityType,
                'entity_id'   => $entityId,
                'admin_id'    => $actorUserId,
            ]);
        }

        return $id;
    }

    /**
     * Log a failed authentication / login attempt (without logging passwords or secrets)
     */
    public static function logFailedLogin(
        string $identifier,
        string $reason = 'invalid_credentials',
        ?int $userId = null,
        array $details = []
    ): ?int {
        $cleanIdentifier = trim(function_exists('redactSensitiveSecrets') ? redactSensitiveSecrets($identifier) : $identifier);
        $desc = "Failed login for identifier '{$cleanIdentifier}'. Reason: {$reason}.";
        
        $context = array_merge([
            'identifier' => $cleanIdentifier,
            'reason'     => $reason,
        ], self::redactArray($details));

        $insertId = self::log(
            'auth.login_failed',
            $desc,
            'user',
            $userId,
            null,
            $context,
            self::CATEGORY_SECURITY,
            $userId,
            str_contains($cleanIdentifier, '@') ? $cleanIdentifier : null
        );

        if (class_exists('App\\Services\\SecurityAlertService')) {
            SecurityAlertService::recordEvent('auth.login_failed', null, $context);
        }

        return $insertId;
    }

    /**
     * Log a password recovery / reset event (never logging tokens or passwords)
     */
    public static function logPasswordReset(
        string $stage,
        string $email,
        ?int $userId = null,
        array $details = []
    ): ?int {
        $cleanEmail = trim(function_exists('redactSensitiveSecrets') ? redactSensitiveSecrets($email) : $email);
        $desc = "Password reset [{$stage}] for email '{$cleanEmail}'.";

        $cleanDetails = self::redactArray($details);
        // Guarantee no token or password parameters leak
        unset($cleanDetails['token'], $cleanDetails['raw_token'], $cleanDetails['password'], $cleanDetails['confirm_password']);

        $context = array_merge([
            'email' => $cleanEmail,
            'stage' => $stage,
        ], $cleanDetails);

        $insertId = self::log(
            'auth.password_reset.' . $stage,
            $desc,
            'user',
            $userId,
            null,
            $context,
            self::CATEGORY_SECURITY,
            $userId,
            $cleanEmail
        );

        if (class_exists('App\\Services\\SecurityAlertService')) {
            SecurityAlertService::recordEvent('auth.password_reset', null, $context);
        }

        return $insertId;
    }

    /**
     * Sanitize URI by redacting sensitive parameters from query strings
     */
    public static function sanitizeUri(string $uri): string {
        if (empty($uri)) {
            return '';
        }
        $parts = parse_url($uri);
        if (!empty($parts['query'])) {
            parse_str($parts['query'], $queryParams);
            $sanitizedParams = self::redactArray($queryParams);
            $newQuery = urldecode(http_build_query($sanitizedParams));
            $uri = ($parts['path'] ?? '') . ($newQuery !== '' ? '?' . $newQuery : '') . (isset($parts['fragment']) ? '#' . $parts['fragment'] : '');
        }
        return function_exists('redactSensitiveSecrets') ? redactSensitiveSecrets($uri) : $uri;
    }

    /**
     * Log a 403 Forbidden / Access Denied security event
     */
    public static function logForbidden(
        string $uri,
        string $reason = 'forbidden',
        ?int $userId = null,
        ?string $userRole = null,
        array $details = []
    ): ?int {
        $cleanUri = self::sanitizeUri($uri);
        $desc = "403 Forbidden for URI '{$cleanUri}'. Reason: {$reason}. Role: " . ($userRole ?? 'guest') . ".";

        $context = array_merge([
            'uri'    => $cleanUri,
            'reason' => $reason,
            'role'   => $userRole,
        ], self::redactArray($details));

        $insertId = self::log(
            'security.access_denied_403',
            $desc,
            'security',
            $userId,
            null,
            $context,
            self::CATEGORY_SECURITY,
            $userId,
            null,
            $userRole
        );

        if (class_exists('App\\Services\\SecurityAlertService')) {
            SecurityAlertService::recordEvent('security.access_denied_403', null, $context);
        }

        return $insertId;
    }

    /**
     * Log a billing, subscription, payment, or coupon action
     */
    public static function logBillingAction(
        string $action,
        string $description,
        ?string $entityType = null,
        ?int $entityId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?int $actorUserId = null,
        ?string $actorEmail = null,
        ?string $actorRole = null
    ): ?int {
        return self::log(
            $action,
            $description,
            $entityType,
            $entityId,
            $oldValues,
            $newValues,
            self::CATEGORY_BILLING,
            $actorUserId,
            $actorEmail,
            $actorRole
        );
    }

    /**
     * Core audit logger
     */
    public static function log(
        string $action,
        string $description = '',
        ?string $entityType = null,
        ?int $entityId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $category = null,
        ?int $actorUserId = null,
        ?string $actorEmail = null,
        ?string $actorRole = null
    ): ?int {
        try {
            // Infer category if not explicitly provided
            if (empty($category) || $category === self::CATEGORY_GENERAL) {
                $category = self::inferCategory($action, $entityType);
            }

            // Resolve actor identity
            $resolvedActor = self::resolveActor($actorUserId, $actorEmail, $actorRole);
            $userId     = $resolvedActor['id'];
            $actorEmail = $resolvedActor['email'];
            $actorRole  = $resolvedActor['role'];

            // Sanitize text descriptions and redact secrets
            if (function_exists('redactSensitiveSecrets')) {
                $description = redactSensitiveSecrets($description);
                $action      = redactSensitiveSecrets($action);
            }

            // Redact secrets in structured states
            $sanitizedOld = ($oldValues !== null) ? self::redactArray($oldValues) : null;
            $sanitizedNew = ($newValues !== null) ? self::redactArray($newValues) : null;

            $oldJson = ($sanitizedOld !== null) ? json_encode($sanitizedOld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null;
            $newJson = ($sanitizedNew !== null) ? json_encode($sanitizedNew, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null;

            // Resolve Client IP
            $ip = self::resolveClientIp();
            $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500);

            if (!function_exists('getDB')) {
                return null;
            }

            $db = getDB();
            if (!$db) {
                return null;
            }

            $sql = "INSERT INTO `activity_log` 
                    (`user_id`, `actor_email`, `actor_role`, `action`, `category`, `description`, `old_values`, `new_values`, `entity_type`, `entity_id`, `ip_address`, `user_agent`, `created_at`) 
                    VALUES 
                    (:uid, :email, :role, :action, :cat, :desc, :old_val, :new_val, :etype, :eid, :ip, :ua, NOW())";

            $stmt = $db->prepare($sql);
            $stmt->execute([
                'uid'     => $userId ?: null,
                'email'   => $actorEmail ? substr($actorEmail, 0, 150) : null,
                'role'    => $actorRole ? substr($actorRole, 0, 50) : null,
                'action'  => substr($action, 0, 100),
                'cat'     => substr($category, 0, 50),
                'desc'    => $description ?: null,
                'old_val' => $oldJson,
                'new_val' => $newJson,
                'etype'   => $entityType ? substr($entityType, 0, 50) : null,
                'eid'     => ($entityId && $entityId > 0) ? $entityId : null,
                'ip'      => substr($ip, 0, 45),
                'ua'      => $ua ?: null,
            ]);

            return (int) $db->lastInsertId();
        } catch (Throwable $e) {
            // Audit logging must never bring down the primary transaction, but record diagnostic
            error_log("[NexHire AuditService] Error recording audit log: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Helper to compute diff between old and new state
     * Returns an array with ['old' => [...], 'new' => [...]] containing only modified fields
     */
    public static function computeDiff(array $before, array $after, array $ignoreKeys = ['updated_at', 'created_at']): array {
        $oldDiff = [];
        $newDiff = [];

        // Check modified or removed keys
        foreach ($before as $key => $val) {
            if (in_array($key, $ignoreKeys, true)) continue;
            if (!array_key_exists($key, $after)) {
                $oldDiff[$key] = $val;
                $newDiff[$key] = null;
            } elseif ($after[$key] != $val) {
                $oldDiff[$key] = $val;
                $newDiff[$key] = $after[$key];
            }
        }

        // Check newly added keys
        foreach ($after as $key => $val) {
            if (in_array($key, $ignoreKeys, true)) continue;
            if (!array_key_exists($key, $before)) {
                $oldDiff[$key] = null;
                $newDiff[$key] = $val;
            }
        }

        return [
            'old' => $oldDiff,
            'new' => $newDiff,
        ];
    }

    /**
     * Recursively redact passwords, keys, tokens, and sensitive data from an associative array
     */
    public static function redactArray(array $data): array {
        $redacted = [];
        foreach ($data as $key => $value) {
            $isSensitiveKey = false;
            $lowerKey = strtolower((string)$key);

            foreach (self::$sensitiveKeyPatterns as $pattern) {
                if (str_contains($lowerKey, $pattern)) {
                    $isSensitiveKey = true;
                    break;
                }
            }

            if ($isSensitiveKey) {
                $redacted[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $redacted[$key] = self::redactArray($value);
            } elseif (is_string($value)) {
                $redacted[$key] = function_exists('redactSensitiveSecrets') 
                    ? redactSensitiveSecrets($value) 
                    : $value;
            } else {
                $redacted[$key] = $value;
            }
        }
        return $redacted;
    }

    /**
     * Infer activity category from action or entityType
     */
    public static function inferCategory(string $action, ?string $entityType = null): string {
        $lowerAction = strtolower($action);
        $lowerEntity = strtolower((string)$entityType);

        // Billing actions
        if (
            str_contains($lowerAction, 'plan') ||
            str_contains($lowerAction, 'coupon') ||
            str_contains($lowerAction, 'subscription') ||
            str_contains($lowerAction, 'refund') ||
            str_contains($lowerAction, 'payment') ||
            str_contains($lowerAction, 'billing') ||
            str_contains($lowerAction, 'invoice') ||
            in_array($lowerEntity, ['subscription_plan', 'subscription_plans', 'coupon', 'coupons', 'subscription', 'subscriptions', 'payment', 'payments', 'refund'])
        ) {
            return self::CATEGORY_BILLING;
        }

        // Admin actions (explicit checks, promotions, suspensions, settings)
        if (
            str_starts_with($lowerAction, 'admin_') ||
            str_starts_with($lowerAction, 'security_admin_') ||
            str_contains($lowerAction, '_promoted') ||
            str_contains($lowerAction, '_suspended') ||
            str_contains($lowerAction, 'settings_') ||
            str_contains($lowerAction, 'customization_') ||
            str_contains($lowerAction, 'job_') ||
            str_contains($lowerAction, 'user_') ||
            str_contains($lowerAction, 'company_') ||
            str_contains($lowerAction, 'fraud_') ||
            str_contains($lowerAction, 'bulk_import') ||
            str_contains($lowerAction, 'scraper_') ||
            str_contains($lowerAction, 'review_') ||
            in_array($lowerEntity, ['user', 'users', 'job', 'jobs', 'company', 'companies', 'settings', 'scraper', 'location'])
        ) {
            return self::CATEGORY_ADMIN;
        }

        // Security / Access denial actions
        if (
            str_starts_with($lowerAction, 'access_denied') ||
            str_contains($lowerAction, 'blocked') ||
            str_contains($lowerAction, 'failed') ||
            str_contains($lowerAction, 'csrf') ||
            str_contains($lowerAction, 'rate_limit') ||
            str_contains($lowerAction, 'suspicious')
        ) {
            return self::CATEGORY_SECURITY;
        }

        // Auth actions
        if (
            in_array($lowerAction, ['login', 'logout', 'register', 'account_activated', 'otp_verified', 'password_reset', 'password_change', 'admin_login_success', 'admin_login_failed']) ||
            str_starts_with($lowerAction, 'auth_')
        ) {
            return self::CATEGORY_AUTH;
        }

        // Check if currently acting as admin
        if (class_exists('Session') && Session::userRole() === 'admin') {
            return self::CATEGORY_ADMIN;
        }

        return self::CATEGORY_GENERAL;
    }

    /**
     * Resolve actor ID, email, and role from arguments or current session/DB
     */
    protected static function resolveActor(?int $userId = null, ?string $email = null, ?string $role = null): array {
        if ($userId === null && class_exists('Session')) {
            $userId = Session::userId();
        }

        if (class_exists('Session')) {
            if ($email === null) {
                $email = Session::get('user_email');
            }
            if ($role === null) {
                $role = Session::userRole();
            }
        }

        // Validate user_id exists in database to prevent foreign key constraint violations
        if ($userId && function_exists('getDB')) {
            try {
                $db = getDB();
                if ($db) {
                    $stmt = $db->prepare("SELECT id, email, role FROM users WHERE id = :id LIMIT 1");
                    $stmt->execute(['id' => $userId]);
                    $row = $stmt->fetch(PDO::FETCH_ASSOC);
                    if ($row) {
                        $email = $email ?? $row['email'];
                        $role  = $role ?? $row['role'];
                    } else {
                        // User ID does not exist in users table; nullify to respect foreign key constraint
                        $userId = null;
                    }
                }
            } catch (Throwable $e) {
                error_log('[AuditService] User fallback lookup failed: ' . $e->getMessage());
            }
        }

        return [
            'id'    => $userId,
            'email' => $email,
            'role'  => $role,
        ];
    }

    /**
     * Resolve remote IP address safely, enforcing trusted proxy validation to prevent header spoofing
     */
    protected static function resolveClientIp(): string {
        if (class_exists('RateLimiter')) {
            return \RateLimiter::getClientIp();
        }
        $remote = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        return filter_var($remote, FILTER_VALIDATE_IP) ? $remote : '127.0.0.1';
    }
}

// Global class alias for root namespace compatibility
if (!class_exists('AuditService', false)) {
    class_alias('App\\Services\\AuditService', 'AuditService');
}
