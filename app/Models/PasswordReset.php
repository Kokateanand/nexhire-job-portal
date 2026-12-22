<?php
/**
 * NexHire - Password Reset Token Model
 * Manages cryptographically secure, SHA-256 hashed, expiring single-use password reset tokens.
 */

class PasswordReset extends Model {
    protected string $table = 'password_resets';

    protected array $fillable = [
        'user_id',
        'email',
        'token',
        'expires_at',
        'is_used',
    ];

    /**
     * Create a new cryptographically secure, single-use password reset token.
     * Generates a 64-character (256-bit entropy) token, stores only its SHA-256 hash in the database,
     * invalidates any prior unconsumed tokens for the user, and sets an explicit 60-minute expiry.
     *
     * @param int $userId Target user ID
     * @param string $email User email address
     * @param int $expiryMinutes Token lifetime in minutes (default: 60)
     * @return string Raw unhashed token to be embedded into the reset URL
     */
    public function createToken(int $userId, string $email, int $expiryMinutes = 60): string {
        // 1. Generate 64-character cryptographically random token (256 bits of entropy)
        $rawToken = bin2hex(random_bytes(32));

        // 2. Hash the token with SHA-256 before database storage to prevent database leak exposure
        $tokenHash = hash('sha256', $rawToken);
        $expiresAt = date('Y-m-d H:i:s', time() + ($expiryMinutes * 60));

        $db = $this->db;

        // 3. Invalidate any existing unused reset tokens for this user/email (prevents token accumulation)
        $stmtCancel = $db->prepare("UPDATE {$this->table} SET is_used = 1 WHERE (user_id = ? OR email = ?) AND is_used = 0");
        $stmtCancel->execute([$userId, strtolower(trim($email))]);

        // 4. Store hashed token record with explicit expiration timestamp (using database clock for cross-system consistency)
        $stmtInsert = $db->prepare("
            INSERT INTO {$this->table} (user_id, email, token, expires_at, is_used, created_at)
            VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE), 0, NOW())
        ");
        $stmtInsert->execute([$userId, strtolower(trim($email)), $tokenHash, $expiryMinutes]);

        return $rawToken;
    }

    /**
     * Verify a submitted raw reset token.
     * Computes SHA-256 hash and verifies against database records where is_used = 0 and expires_at > NOW().
     *
     * @param string|null $rawToken The raw token submitted from URL or form
     * @return array|null Returns reset record array if valid and active, null otherwise
     */
    public function verifyToken(?string $rawToken): ?array {
        if (empty($rawToken) || strlen($rawToken) < 32) {
            return null;
        }

        $tokenHash = hash('sha256', trim($rawToken));
        $db = $this->db;

        $stmt = $db->prepare("
            SELECT * FROM {$this->table}
            WHERE token = ? AND is_used = 0 AND expires_at > NOW()
            LIMIT 1
        ");
        $stmt->execute([$tokenHash]);
        $record = $stmt->fetch();

        return $record ?: null;
    }

    /**
     * Get specific token status diagnostic reason (valid, expired, already_used, invalid)
     *
     * @param string|null $rawToken
     * @return string Status descriptor
     */
    public function getTokenStatus(?string $rawToken): string {
        if (empty($rawToken) || strlen($rawToken) < 32) {
            return 'invalid';
        }

        $tokenHash = hash('sha256', trim($rawToken));
        $db = $this->db;

        $stmt = $db->prepare("
            SELECT *, (expires_at > NOW()) as is_not_expired 
            FROM {$this->table} 
            WHERE token = ? 
            ORDER BY id DESC LIMIT 1
        ");
        $stmt->execute([$tokenHash]);
        $record = $stmt->fetch();

        if (!$record) {
            return 'invalid';
        }
        if (!empty($record['is_used'])) {
            return 'already_used';
        }
        if (empty($record['is_not_expired'])) {
            return 'expired';
        }

        return 'valid';
    }

    /**
     * Consume and invalidate a reset token after successful password reset.
     * Immediately sets is_used = 1 (single-use enforcement) and invalidates all other active tokens for the user.
     *
     * @param string $rawToken Raw token that was verified
     * @param int|null $userId User ID to purge concurrent tokens for
     * @return bool
     */
    public function consumeToken(string $rawToken, ?int $userId = null): bool {
        $raw = trim($rawToken);
        if ($raw === '' || strlen($raw) < 32) {
            return false;
        }
        $tokenHash = hash('sha256', $raw);
        $db = $this->db;

        // Atomically claim the token only if still unused and unexpired
        $stmt = $db->prepare("UPDATE {$this->table} SET is_used = 1 WHERE token = ? AND is_used = 0 AND expires_at > NOW()");
        $stmt->execute([$tokenHash]);
        if ($stmt->rowCount() < 1) {
            return false;
        }

        // Invalidate any other tokens belonging to this user
        if ($userId) {
            $stmtUser = $db->prepare("UPDATE {$this->table} SET is_used = 1 WHERE user_id = ?");
            $stmtUser->execute([$userId]);
        }

        return true;
    }

    /**
     * Purge obsolete or consumed reset tokens older than retention limit.
     *
     * @param int $days Retention days
     * @return int Number of deleted rows
     */
    public function purgeOldTokens(int $days = 7): int {
        $db = $this->db;
        $stmt = $db->prepare("
            DELETE FROM {$this->table}
            WHERE created_at < NOW() - INTERVAL ? DAY
               OR (is_used = 1 AND created_at < NOW() - INTERVAL 1 DAY)
        ");
        $stmt->execute([$days]);
        return $stmt->rowCount();
    }
}
