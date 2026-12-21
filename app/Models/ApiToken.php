<?php
/**
 * NexHire - API Token Model
 * Manages stateless Personal Access Tokens for API authentication.
 */

class ApiToken extends Model {
    protected string $table = 'personal_access_tokens';

    /**
     * Create a new API token for a user.
     * Generates a cryptographically secure token, stores its sha256 hash,
     * and returns the plaintext token (only once).
     *
     * @param int $userId
     * @param string $name Token description / label
     * @param array $abilities Allowed scopes, e.g. ['*'] or ['jobs:read', 'jobs:write']
     * @param int|null $expiresInSeconds Time-to-live in seconds (null = does not expire)
     * @return array ['token' => string, 'id' => int, 'name' => string, 'expires_at' => ?string]
     */
    public function createToken(int $userId, string $name = 'default', array $abilities = ['*'], ?int $expiresInSeconds = null): array {
        $plainToken = 'nex_' . bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $plainToken);

        $expiresAt = null;
        if ($expiresInSeconds !== null && $expiresInSeconds > 0) {
            $expiresAt = date('Y-m-d H:i:s', time() + $expiresInSeconds);
        }

        $stmt = $this->db->prepare("
            INSERT INTO `personal_access_tokens` 
                (`tokenable_type`, `tokenable_id`, `name`, `token_hash`, `abilities`, `expires_at`, `created_at`, `updated_at`)
            VALUES 
                ('User', :user_id, :name, :token_hash, :abilities, :expires_at, NOW(), NOW())
        ");

        $stmt->execute([
            ':user_id'    => $userId,
            ':name'       => htmlspecialchars(trim($name), ENT_QUOTES, 'UTF-8'),
            ':token_hash' => $tokenHash,
            ':abilities'  => json_encode($abilities),
            ':expires_at' => $expiresAt,
        ]);

        $tokenId = (int)$this->db->lastInsertId();

        return [
            'id'         => $tokenId,
            'name'       => $name,
            'token'      => $plainToken,
            'abilities'  => $abilities,
            'expires_at' => $expiresAt,
            'created_at' => date('Y-m-d H:i:s'),
        ];
    }

    /**
     * Find a valid, non-expired token by plaintext token string.
     * Also fetches the associated user and verifies active status.
     *
     * @param string $plainToken
     * @return array|null Returns combined token record and user record, or null if invalid
     */
    public function findValidToken(string $plainToken): ?array {
        if ($plainToken === '') {
            return null;
        }

        $tokenHash = hash('sha256', trim($plainToken));

        $stmt = $this->db->prepare("
            SELECT 
                pat.id AS token_id,
                pat.tokenable_id AS user_id,
                pat.name AS token_name,
                pat.abilities,
                pat.expires_at,
                pat.last_used_at,
                u.id,
                u.full_name,
                u.email,
                u.mobile,
                u.role,
                u.status
            FROM `personal_access_tokens` pat
            JOIN `users` u ON u.id = pat.tokenable_id
            WHERE pat.token_hash = :hash
              AND pat.tokenable_type = 'User'
              AND u.deleted_at IS NULL
            LIMIT 1
        ");

        $stmt->execute([':hash' => $tokenHash]);
        $record = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$record) {
            return null;
        }
        if (!empty($record['mobile']) && is_string($record['mobile'])) {
            $record['mobile'] = \App\Core\Crypto::decryptField($record['mobile'], 'users.mobile', false);
        }

        // Verify user account status
        if ($record['status'] !== 'active') {
            return null;
        }

        // Check if token has expired
        if (!empty($record['expires_at'])) {
            $expiryTimestamp = strtotime($record['expires_at']);
            if ($expiryTimestamp !== false && $expiryTimestamp < time()) {
                return null;
            }
        }

        // Parse abilities
        $abilities = [];
        if (!empty($record['abilities'])) {
            $parsed = json_decode($record['abilities'], true);
            if (is_array($parsed)) {
                $abilities = $parsed;
            }
        }
        $record['abilities'] = $abilities;

        // Update last_used_at timestamp
        $updateStmt = $this->db->prepare("
            UPDATE `personal_access_tokens` 
            SET `last_used_at` = NOW() 
            WHERE `id` = :id
        ");
        $updateStmt->execute([':id' => $record['token_id']]);

        return $record;
    }

    /**
     * Check if a token has a specific ability.
     *
     * @param array $tokenRecord Record returned from findValidToken
     * @param string $ability
     * @return bool
     */
    public static function can(array $tokenRecord, string $ability): bool {
        $abilities = $tokenRecord['abilities'] ?? [];
        if (in_array('*', $abilities, true)) {
            return true;
        }
        return in_array($ability, $abilities, true);
    }

    /**
     * Revoke (delete) a token by its plaintext string.
     */
    public function revokeToken(string $plainToken): bool {
        $tokenHash = hash('sha256', trim($plainToken));
        $stmt = $this->db->prepare("DELETE FROM `personal_access_tokens` WHERE `token_hash` = :hash AND `tokenable_type` = 'User'");
        return $stmt->execute([':hash' => $tokenHash]);
    }

    /**
     * Revoke a token by ID and User ID (owner verification).
     */
    public function revokeTokenById(int $tokenId, int $userId): bool {
        $stmt = $this->db->prepare("DELETE FROM `personal_access_tokens` WHERE `id` = :id AND `tokenable_id` = :uid AND `tokenable_type` = 'User'");
        return $stmt->execute([':id' => $tokenId, ':uid' => $userId]);
    }

    /**
     * Create a cryptographically random revocable refresh token linked to a token family.
     */
    public function createRefreshToken(int $userId, string $familyId, array $abilities = ['*'], ?int $expiresInSeconds = null, ?string $linkedJti = null): array {
        $plainRefresh = 'nexr_' . bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $plainRefresh);
        $ttl = ($expiresInSeconds !== null && $expiresInSeconds > 0) ? $expiresInSeconds : 1209600;
        $expiresAt = date('Y-m-d H:i:s', time() + $ttl);

        $meta = [
            'abilities' => $abilities,
            'family'    => $familyId,
            'jti'       => $linkedJti,
        ];

        $stmt = $this->db->prepare("
            INSERT INTO `personal_access_tokens`
                (`tokenable_type`, `tokenable_id`, `name`, `token_hash`, `abilities`, `expires_at`, `created_at`, `updated_at`)
            VALUES
                ('RefreshToken', :user_id, :name, :token_hash, :abilities, :expires_at, NOW(), NOW())
        ");
        $stmt->execute([
            ':user_id'    => $userId,
            ':name'       => 'jwt_refresh:' . substr(preg_replace('/[^a-zA-Z0-9_\-]/', '', $familyId), 0, 64),
            ':token_hash' => $tokenHash,
            ':abilities'  => json_encode($meta, JSON_UNESCAPED_SLASHES),
            ':expires_at' => $expiresAt,
        ]);

        return [
            'id'         => (int)$this->db->lastInsertId(),
            'token'      => $plainRefresh,
            'family'     => $familyId,
            'abilities'  => $abilities,
            'expires_at' => $expiresAt,
            'expires_in' => $ttl,
        ];
    }

    /**
     * Atomically verify and rotate a refresh token.
     * Deletes the consumed refresh token and issues a replacement in the same family.
     */
    public function rotateRefreshToken(string $plainRefreshToken, string $newLinkedJti, ?int $expiresInSeconds = null): ?array {
        $plainRefreshToken = trim($plainRefreshToken);
        if ($plainRefreshToken === '' || !str_starts_with($plainRefreshToken, 'nexr_')) {
            return null;
        }
        $tokenHash = hash('sha256', $plainRefreshToken);

        $startedTx = false;
        try {
            if (!$this->db->inTransaction()) {
                $this->db->beginTransaction();
                $startedTx = true;
            }

            $stmt = $this->db->prepare("
                SELECT pat.id AS token_id, pat.tokenable_id AS user_id, pat.abilities, pat.expires_at,
                       u.id, u.full_name, u.email, u.role, u.status, u.session_version, u.deleted_at, u.two_factor_enabled, u.two_factor_secret
                FROM `personal_access_tokens` pat
                JOIN `users` u ON u.id = pat.tokenable_id
                WHERE pat.token_hash = :hash
                  AND pat.tokenable_type = 'RefreshToken'
                LIMIT 1
                FOR UPDATE
            ");
            $stmt->execute([':hash' => $tokenHash]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row || ($row['status'] ?? '') !== 'active' || !empty($row['deleted_at'])) {
                if ($startedTx) $this->db->rollBack();
                return null;
            }

            if (!empty($row['expires_at'])) {
                $expTs = strtotime((string)$row['expires_at']);
                if ($expTs !== false && $expTs < time()) {
                    $this->db->prepare("DELETE FROM `personal_access_tokens` WHERE `id` = :id")->execute([':id' => $row['token_id']]);
                    if ($startedTx) $this->db->commit();
                    return null;
                }
            }

            // Consume single-use refresh token immediately
            $delStmt = $this->db->prepare("DELETE FROM `personal_access_tokens` WHERE `id` = :id");
            $delStmt->execute([':id' => $row['token_id']]);
            if ($delStmt->rowCount() < 1) {
                if ($startedTx) $this->db->rollBack();
                return null;
            }

            $meta = json_decode((string)($row['abilities'] ?? '{}'), true);
            $abilities = is_array($meta['abilities'] ?? null) ? $meta['abilities'] : ['*'];
            $familyId = !empty($meta['family']) ? (string)$meta['family'] : bin2hex(random_bytes(8));

            $newRefresh = $this->createRefreshToken((int)$row['user_id'], $familyId, $abilities, $expiresInSeconds, $newLinkedJti);
            if ($startedTx) $this->db->commit();

            return [
                'user'      => $row,
                'abilities' => $abilities,
                'refresh'   => $newRefresh,
            ];
        } catch (\Throwable $e) {
            if ($startedTx && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            return null;
        }
    }

    /**
     * Revoke a specific refresh token by plaintext value.
     */
    public function revokeRefreshToken(string $plainRefreshToken): bool {
        $plainRefreshToken = trim($plainRefreshToken);
        if ($plainRefreshToken === '') {
            return false;
        }
        $tokenHash = hash('sha256', $plainRefreshToken);
        $stmt = $this->db->prepare("DELETE FROM `personal_access_tokens` WHERE `token_hash` = :hash AND `tokenable_type` = 'RefreshToken'");
        return $stmt->execute([':hash' => $tokenHash]);
    }

    /**
     * Revoke all refresh tokens associated with a user ID.
     */
    public function revokeAllRefreshTokens(int $userId): bool {
        $stmt = $this->db->prepare("DELETE FROM `personal_access_tokens` WHERE `tokenable_id` = :uid AND `tokenable_type` = 'RefreshToken'");
        return $stmt->execute([':uid' => $userId]);
    }

    /**
     * Revoke all tokens for a user (e.g. on password reset or account logout all).
     */
    public function revokeAllUserTokens(int $userId): bool {
        $stmt = $this->db->prepare("DELETE FROM `personal_access_tokens` WHERE `tokenable_id` = :uid");
        return $stmt->execute([':uid' => $userId]);
    }

    /**
     * Get list of active tokens for a user (without hashes).
     */
    public function getUserTokens(int $userId): array {
        $stmt = $this->db->prepare("
            SELECT 
                `id`, 
                `name`, 
                `abilities`, 
                `last_used_at`, 
                `expires_at`, 
                `created_at`
            FROM `personal_access_tokens`
            WHERE `tokenable_id` = :uid
              AND `tokenable_type` = 'User'
            ORDER BY `created_at` DESC
        ");
        $stmt->execute([':uid' => $userId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$row) {
            $row['abilities'] = !empty($row['abilities']) ? json_decode($row['abilities'], true) : ['*'];
        }

        return $rows;
    }
}
