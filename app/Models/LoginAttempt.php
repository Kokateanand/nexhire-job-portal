<?php
/**
 * NexHire - LoginAttempt Model
 * Persistent DB-backed login rate-limiting and lockout tracking.
 */

class LoginAttempt extends Model {
    protected string $table = 'login_attempts';

    protected array $fillable = [
        'identifier',
        'ip_address',
        'attempted_at',
    ];

    /**
     * Get configured max failed attempts before lockout (defaults to 5).
     */
    public function getMaxAttempts(): int {
        $default = defined('MAX_LOGIN_ATTEMPTS') ? (int) MAX_LOGIN_ATTEMPTS : 5;
        $val = (int) getSetting('max_login_attempts', (string) $default);
        return max(3, min(50, $val > 0 ? $val : $default));
    }

    /**
     * Get configured lockout window in minutes (defaults to 15).
     */
    public function getLockoutMinutes(): int {
        $default = defined('LOCKOUT_DURATION_MINUTES') ? (int) LOCKOUT_DURATION_MINUTES : 15;
        $val = (int) getSetting('lockout_duration_minutes', (string) $default);
        return max(1, min(1440, $val > 0 ? $val : $default));
    }

    /**
     * Record a failed login attempt for the normalized identifier and client IP.
     */
    public function recordAttempt(string $identifier, ?string $ip = null): void {
        $normIdentifier = strtolower(trim($identifier));
        if ($normIdentifier === '') {
            $normIdentifier = '__empty__';
        }
        $normIdentifier = mb_substr($normIdentifier, 0, 150);
        $clientIp = $ip ?? (class_exists('RateLimiter') ? RateLimiter::getClientIp() : ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'));

        try {
            $stmt = $this->db->prepare(
                "INSERT INTO login_attempts (identifier, ip_address, attempted_at) VALUES (?, ?, NOW())"
            );
            $stmt->execute([$normIdentifier, $clientIp]);

            // Opportunistic cleanup of expired attempts (> 24 hours)
            if (mt_rand(1, 50) === 1) {
                $pruneCutoff = date('Y-m-d H:i:s', time() - 86400);
                $pruneStmt = $this->db->prepare("DELETE FROM login_attempts WHERE attempted_at < ?");
                $pruneStmt->execute([$pruneCutoff]);
            }
        } catch (\Throwable $e) {
            error_log('[LoginAttempt::recordAttempt] ' . $e->getMessage());
        }
    }

    /**
     * Check whether the identifier or IP is currently locked out.
     */
    public function isLocked(string $identifier, ?string $ip = null): bool {
        $maxAttempts = $this->getMaxAttempts();
        $lockoutMinutes = $this->getLockoutMinutes();
        $cutoff = date('Y-m-d H:i:s', time() - ($lockoutMinutes * 60));

        $normIdentifier = strtolower(trim($identifier));
        if ($normIdentifier === '') {
            $normIdentifier = '__empty__';
        }
        $normIdentifier = mb_substr($normIdentifier, 0, 150);
        $clientIp = $ip ?? (class_exists('RateLimiter') ? RateLimiter::getClientIp() : ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'));

        try {
            // 1. Per-identifier lockout (exact threshold, e.g., 5 attempts in 15 min)
            $stmt = $this->db->prepare(
                "SELECT COUNT(*) FROM login_attempts WHERE identifier = ? AND attempted_at >= ?"
            );
            $stmt->execute([$normIdentifier, $cutoff]);
            if ((int) $stmt->fetchColumn() >= $maxAttempts) {
                return true;
            }

            // 2. Per-IP credential stuffing guard (2x identifier threshold)
            $ipThreshold = max($maxAttempts * 2, 10);
            $stmtIp = $this->db->prepare(
                "SELECT COUNT(*) FROM login_attempts WHERE ip_address = ? AND attempted_at >= ?"
            );
            $stmtIp->execute([$clientIp, $cutoff]);
            if ((int) $stmtIp->fetchColumn() >= $ipThreshold) {
                return true;
            }
        } catch (\Throwable $e) {
            error_log('[LoginAttempt::isLocked] ' . $e->getMessage());
            // Fail safe: deny excessive uncertainty? Wait — do not brick logins on DB query hiccup unless fatal
        }

        return false;
    }

    /**
     * Clear failed login attempts for an identifier upon successful authentication.
     */
    public function clearAttempts(string $identifier, ?string $ip = null): void {
        $normIdentifier = strtolower(trim($identifier));
        if ($normIdentifier === '') {
            return;
        }
        $normIdentifier = mb_substr($normIdentifier, 0, 150);

        try {
            if ($ip !== null && $ip !== '') {
                $stmt = $this->db->prepare("DELETE FROM login_attempts WHERE identifier = ? AND ip_address = ?");
                $stmt->execute([$normIdentifier, $ip]);
            } else {
                $stmt = $this->db->prepare("DELETE FROM login_attempts WHERE identifier = ?");
                $stmt->execute([$normIdentifier]);
            }
        } catch (\Throwable $e) {
            error_log('[LoginAttempt::clearAttempts] ' . $e->getMessage());
        }
    }
}
