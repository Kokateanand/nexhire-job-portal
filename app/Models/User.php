<?php
/**
 * NexHire - User Model
 */
class User extends Model {
    protected string $table = 'users';
    protected bool $softDelete = true;
    
    protected array $fillable = [
        'full_name',
        'email',
        'mobile',
        'mobile_hash',
        'password_hash',
        'two_factor_secret',
        'two_factor_enabled',
        'last_2fa_slice',
        'two_factor_recovery_codes',
        'role',
        'status',
        'session_version',
        'email_verified',
        'email_verified_at',
        'mobile_verified',
        'mobile_verified_at',
        'profile_photo',
        'bio',
        'job_title',
        'linkedin_url',
        'github_url',
        'website_url',
        'remember_token',
        'last_login_at',
        'last_login_ip',
        'preferred_language',
        'admin_tier',
        'admin_scope_json',
        'sidebar_hidden_links',
    ];
    
    /**
     * Sanitize user profile array, stripping sensitive authentication secrets and hashes.
     */
    public static function sanitize(?array $user): ?array {
        if (!$user) return null;
        unset($user['password_hash'], $user['two_factor_secret'], $user['two_factor_recovery_codes'], $user['remember_token']);
        return $user;
    }

    /**
     * Get the preferred password hashing algorithm.
     * Prefers Argon2id when available; falls back to Bcrypt.
     */
    public static function getHashAlgorithm(): string|int {
        if (defined('PASSWORD_ARGON2ID') && in_array('argon2id', password_algos(), true)) {
            return PASSWORD_ARGON2ID;
        }
        return PASSWORD_BCRYPT;
    }

    /**
     * Get OWASP shared-hosting-safe password hashing options for the active algorithm.
     * Uses OWASP Argon2id minimum (19 MiB RAM, t=2, p=1) so concurrent requests stay
     * well within Hostinger shared-hosting RAM/CPU bounds while keeping strong security.
     */
    public static function getHashOptions(): array {
        $argon2id = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : -1;
        if (self::getHashAlgorithm() === $argon2id) {
            $envMem  = function_exists('env') ? (int)env('ARGON2_MEMORY_COST', 19456) : 19456;
            $envTime = function_exists('env') ? (int)env('ARGON2_TIME_COST', 2) : 2;

            // Clamp within OWASP shared-hosting safe band (19 MiB..46 MiB, 2..4 passes)
            $memoryCost = max(19456, min(47104, $envMem ?: 19456));
            $timeCost   = max(2, min(4, $envTime ?: 2));

            return [
                'memory_cost' => $memoryCost,
                'time_cost'   => $timeCost,
                'threads'     => 1,
            ];
        }

        return [
            'cost' => 12, // High-security Bcrypt cost
        ];
    }

    /**
     * Constant-time dummy password verification for non-existent identifiers.
     * Ensures unknown-email authentication attempts execute identical Argon2id/Bcrypt work.
     */
    public static function verifyDummyPassword(string $password): void {
        $argon2id = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : -1;
        $dummyHash = self::getHashAlgorithm() === $argon2id
            ? '$argon2id$v=19$m=19456,t=2,p=1$UUFmMVBXRVcuZlMvVVJDUA$zcdQNXZ3XInrTQBy11QKSg2Vdnl90qzf1yhvjxmPF1w'
            : '$2y$12$ov0NWEXdSrGLXzm1Vft8NOTo7S1t7i52XGcCYRr9SuxMcGAvi.9JO';
        $dummyVerified = password_verify($password, $dummyHash);
        unset($dummyVerified);
    }

    /**
     * Hash a password using the secure algorithm and parameters.
     */
    public static function hashPassword(string $password): string {
        return password_hash($password, self::getHashAlgorithm(), self::getHashOptions());
    }

    /**
     * Determine whether a password hash needs to be recomputed (e.g. legacy/low cost or plain/MD5).
     */
    public static function needsRehash(string $hash): bool {
        if (empty($hash) || !str_starts_with($hash, '$')) {
            return true;
        }
        return password_needs_rehash($hash, self::getHashAlgorithm(), self::getHashOptions());
    }

    /**
     * Transparently rehash a user's password if the current hash is outdated or lower-cost.
     */
    public function rehashPasswordIfRequired(int $userId, string $password, string $currentHash): ?string {
        if (self::needsRehash($currentHash)) {
            $newHash = self::hashPassword($password);
            $this->update($userId, ['password_hash' => $newHash]);
            return $newHash;
        }
        return null;
    }

    /**
     * Decrypt encrypted PII fields (mobile) on a user row when read.
     */
    public static function decryptRecord(?array $row): ?array {
        if (!$row) {
            return $row;
        }
        return \App\Core\Crypto::decryptRow($row, [
            'mobile' => 'users.mobile',
        ], false);
    }

    /**
     * Decrypt a list of user rows.
     */
    public static function decryptRecords(array $rows): array {
        return array_map([self::class, 'decryptRecord'], $rows);
    }

    /**
     * Normalize email, compute blind index & AES-256-GCM ciphertext for mobile,
     * and ensure any supplied 2FA secret is AES-256-GCM encrypted at rest.
     */
    private function prepareWriteData(array $data): array {
        if (isset($data['email'])) {
            $data['email'] = strtolower(trim((string)$data['email']));
        }
        if (array_key_exists('mobile', $data)) {
            $rawMob = $data['mobile'] !== null ? trim((string)$data['mobile']) : '';
            if ($rawMob === '') {
                $data['mobile'] = null;
                $data['mobile_hash'] = null;
            } elseif (\App\Core\Crypto::isEncrypted($rawMob)) {
                $plainMob = \App\Core\Crypto::decrypt($rawMob, 'users.mobile', false);
                $data['mobile'] = $rawMob;
                $data['mobile_hash'] = ($plainMob !== '') ? \App\Core\Crypto::blindIndex($plainMob, 'users.mobile', true) : null;
            } else {
                $data['mobile_hash'] = \App\Core\Crypto::blindIndex($rawMob, 'users.mobile', true);
                $data['mobile'] = \App\Core\Crypto::encrypt($rawMob, 'users.mobile');
            }
        }
        if (array_key_exists('two_factor_secret', $data) && !empty($data['two_factor_secret'])) {
            if (!class_exists('TwoFactorService')) {
                require_once dirname(__DIR__) . '/Core/TwoFactorService.php';
            }
            $data['two_factor_secret'] = TwoFactorService::encryptSecret((string)$data['two_factor_secret']);
        }
        return $data;
    }

    protected function prepareWriteDataForPersistence(array $data): array {
        return $this->prepareWriteData($data);
    }

    protected function afterHydrateRecord(?array $row): ?array {
        return self::decryptRecord($row);
    }

    /**
     * Find user by email
     */
    public function findByEmail(string $email): ?array {
        return $this->findBy('email', $email);
    }
    
    /**
     * Normalize an Indian mobile number input (strips non-digits, +91, leading 0)
     */
    public static function normalizeMobile(string $raw): string {
        $digits = preg_replace('/\D/', '', trim($raw));
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        }
        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }
        return $digits;
    }

    /**
     * Find user by mobile using keyed HMAC blind index (with legacy unhashed fallback).
     */
    public function findByMobile(string $mobile): ?array {
        $clean = trim($mobile);
        if ($clean === '') {
            $this->resetSoftDeleteScope();
            return null;
        }

        $digits = self::normalizeMobile($clean);
        if ($digits === '') {
            $this->resetSoftDeleteScope();
            return null;
        }

        try {
            $sd = $this->resolveSoftDeleteClause();
            $sdSql = $sd !== '' ? " AND {$sd}" : '';
            $hash = \App\Core\Crypto::blindIndex($clean, 'users.mobile', true);

            $stmt = $this->db->prepare("
                SELECT * FROM users
                WHERE (mobile_hash = :hash OR (mobile_hash IS NULL AND (mobile = :digits OR mobile = :raw OR mobile = :with_prefix))){$sdSql}
                LIMIT 1
            ");
            $stmt->execute([
                'hash'        => $hash,
                'digits'      => $digits,
                'raw'         => $clean,
                'with_prefix' => '+91 ' . $digits,
            ]);
            $result = $stmt->fetch();
            return self::decryptRecord($result ?: null);
        } finally {
            $this->resetSoftDeleteScope();
        }
    }
    
    /**
     * Find user by email or mobile
     */
    public function findByEmailOrMobile(string $identifier): ?array {
        $clean = trim($identifier);
        if ($clean === '') {
            $this->resetSoftDeleteScope();
            return null;
        }

        $cleanEmail = strtolower($clean);
        $cleanMobile = self::normalizeMobile($clean);

        try {
            $sd = $this->resolveSoftDeleteClause();
            $sdSql = $sd !== '' ? " AND {$sd}" : '';

            if (str_contains($clean, '@')) {
                $stmt = $this->db->prepare("SELECT * FROM users WHERE LOWER(email) = :email{$sdSql} LIMIT 1");
                $stmt->execute(['email' => $cleanEmail]);
                $result = $stmt->fetch();
                return self::decryptRecord($result ?: null);
            }

            if (!empty($cleanMobile)) {
                $hash = \App\Core\Crypto::blindIndex($clean, 'users.mobile', true);
                $stmt = $this->db->prepare("
                    SELECT * FROM users
                    WHERE (mobile_hash = :hash OR (mobile_hash IS NULL AND (mobile = :mobile OR mobile = :raw_id OR mobile = :with_prefix))){$sdSql}
                    LIMIT 1
                ");
                $stmt->execute([
                    'hash'        => $hash,
                    'mobile'      => $cleanMobile,
                    'raw_id'      => $clean,
                    'with_prefix' => '+91 ' . $cleanMobile,
                ]);
                $result = $stmt->fetch();
                return self::decryptRecord($result ?: null);
            }

            $stmt = $this->db->prepare("SELECT * FROM users WHERE LOWER(email) = :email{$sdSql} LIMIT 1");
            $stmt->execute(['email' => $cleanEmail]);
            $result = $stmt->fetch();
            return self::decryptRecord($result ?: null);
        } finally {
            $this->resetSoftDeleteScope();
        }
    }
    
    /**
     * Create a new user with hashed password
     */
    public function register(array $data): int {
        if (isset($data['name']) && !isset($data['full_name'])) {
            $data['full_name'] = $data['name'];
        }
        if (isset($data['role']) && $data['role'] === 'seeker') {
            $data['role'] = 'jobseeker';
        }
        // Security: Disallow self-assignment of administrative roles during registration.
        // Public registration is strictly confined to 'jobseeker' or 'recruiter'.
        $allowedRegistrationRoles = ['jobseeker', 'recruiter'];
        if (!isset($data['role']) || !in_array($data['role'], $allowedRegistrationRoles, true)) {
            $data['role'] = 'jobseeker';
        }

        $data['password_hash'] = self::hashPassword($data['password']);
        unset($data['password'], $data['confirm_password'], $data['name']);
        return $this->create($data);
    }
    
    /**
     * Verify password using native password_verify with secure fallback for legacy hash migration.
     * Supports Bcrypt, Argon2id, and safely bridges legacy MD5 / SHA-256 / plaintext hashes
     * so they can be transparently upgraded on login via User::needsRehash().
     */
    public function verifyPassword(string $password, string $hash): bool {
        if ($hash === '') {
            return false;
        }

        // 1. Native PHP password_verify (covers Bcrypt, Argon2i, Argon2id)
        if (password_verify($password, $hash)) {
            return true;
        }

        // 2. Legacy Migration Fallback (timing-safe comparison):
        // If legacy MD5 (32 hex characters)
        if (preg_match('/^[a-f0-9]{32}$/i', $hash) && hash_equals($hash, md5($password))) {
            return true;
        }

        // If legacy SHA1 (40 hex characters)
        if (preg_match('/^[a-f0-9]{40}$/i', $hash) && hash_equals($hash, sha1($password))) {
            return true;
        }

        // If legacy SHA256 (64 hex characters)
        if (preg_match('/^[a-f0-9]{64}$/i', $hash) && hash_equals($hash, hash('sha256', $password))) {
            return true;
        }

        // If legacy plaintext (not starting with standard prefix '$')
        if (!str_starts_with($hash, '$') && hash_equals($hash, $password)) {
            return true;
        }

        return false;
    }
    
    /**
     * Update last login
     */
    public function updateLastLogin(int $userId): void {
        $this->update($userId, [
            'last_login_at' => date('Y-m-d H:i:s'),
            'last_login_ip' => $_SERVER['REMOTE_ADDR'] ?? '',
        ]);
    }
    
    /**
     * Activate user account (marks both email and mobile verified)
     */
    public function activate(int $userId): void {
        $now = date('Y-m-d H:i:s');
        $this->update($userId, [
            'status'             => 'active',
            'email_verified'     => 1,
            'email_verified_at'  => $now,
            'mobile_verified'    => 1,
            'mobile_verified_at' => $now,
        ]);
    }

    /**
     * Mark email verified and promote to active if mobile is also verified
     */
    public function verifyEmail(int $userId): array {
        $now = date('Y-m-d H:i:s');
        $this->update($userId, [
            'email_verified'    => 1,
            'email_verified_at' => $now,
        ]);
        return $this->evaluateVerificationStatus($userId);
    }

    /**
     * Mark mobile verified and promote to active if email is also verified
     */
    public function verifyMobile(int $userId): array {
        $now = date('Y-m-d H:i:s');
        $this->update($userId, [
            'mobile_verified'    => 1,
            'mobile_verified_at' => $now,
        ]);
        return $this->evaluateVerificationStatus($userId);
    }

    /**
     * Evaluate if user is fully verified and update status accordingly
     */
    public function evaluateVerificationStatus(int $userId): array {
        $user = $this->findById($userId);
        if (!$user) return ['fully_verified' => false, 'user' => null];

        $emailOk = !empty($user['email_verified']) && !empty($user['email_verified_at']);
        $mobileOk = !empty($user['mobile_verified']) && !empty($user['mobile_verified_at']);

        if ($emailOk && $mobileOk && in_array($user['status'], ['unverified', 'pending'])) {
            $newStatus = 'active';
            if ($user['role'] === 'recruiter') {
                // Check if company KYC is approved
                $db = getDB();
                $compStmt = $db->prepare("
                    SELECT c.is_verified, c.kyc_status 
                    FROM recruiter_profiles rp 
                    JOIN companies c ON rp.company_id = c.id 
                    WHERE rp.user_id = ? LIMIT 1
                ");
                $compStmt->execute([$userId]);
                $comp = $compStmt->fetch(PDO::FETCH_ASSOC);
                if (!$comp || (int)$comp['is_verified'] !== 1) {
                    $newStatus = 'pending_verification';
                }
            }
            $this->update($userId, ['status' => $newStatus]);
            $user['status'] = $newStatus;
        }

        return [
            'fully_verified' => ($emailOk && $mobileOk),
            'email_verified' => $emailOk,
            'mobile_verified' => $mobileOk,
            'user' => $user,
        ];
    }
    
    /**
     * Get users by role with pagination
     */
    public function getByRole(string $role, int $page = 1, ?int $perPage = null): array {
        $resolvedPerPage = $perPage ?? (function_exists('getAdminItemsPerPage') ? getAdminItemsPerPage() : (defined('ADMIN_ITEMS_PER_PAGE') ? (int)ADMIN_ITEMS_PER_PAGE : 20));
        return $this->paginate($page, $resolvedPerPage, "role = :role", ['role' => $role], 'created_at DESC');
    }
    
    /**
     * Count by role
     */
    public function countByRole(string $role): int {
        return $this->count("role = :role", ['role' => $role]);
    }
    
    /**
     * Search users with role, status, verification, and temporal filtering
     */
    public function search(
        string $query,
        string $role = '',
        int $page = 1,
        string $status = '',
        string $dateFrom = '',
        string $dateTo = '',
        ?int $perPage = null,
        string $verified = ''
    ): array {
        $perPage = $perPage ?? (function_exists('getAdminItemsPerPage') ? getAdminItemsPerPage() : (defined('ADMIN_ITEMS_PER_PAGE') ? (int)ADMIN_ITEMS_PER_PAGE : 20));
        $conditions = [];
        $params = [];
        
        if ($query !== '') {
            $escaped = addcslashes($query, '%_\\');
            $digitsOnly = self::normalizeMobile($query);
            $mobHash = strlen($digitsOnly) >= 10 ? \App\Core\Crypto::blindIndex($digitsOnly, 'users.mobile', true) : null;
            if ($mobHash !== null) {
                $conditions[] = "(full_name LIKE :q OR email LIKE :q2 OR mobile_hash = :q_mob_hash OR (mobile_hash IS NULL AND mobile LIKE :q3))";
                $params['q_mob_hash'] = $mobHash;
            } else {
                $conditions[] = "(full_name LIKE :q OR email LIKE :q2 OR (mobile_hash IS NULL AND mobile LIKE :q3))";
            }
            $params['q'] = "%{$escaped}%";
            $params['q2'] = "%{$escaped}%";
            $params['q3'] = "%{$escaped}%";
        }
        
        if ($role !== '') {
            $conditions[] = "role = :role";
            $params['role'] = $role;
        }

        if ($status === 'pending_all') {
            $conditions[] = "status IN ('pending', 'unverified', 'pending_verification')";
        } elseif ($status === 'restricted') {
            $conditions[] = "status IN ('suspended', 'banned')";
        } elseif ($status === 'deleted') {
            $this->withTrashed();
            $conditions[] = "(status = 'deleted' OR deleted_at IS NOT NULL)";
        } elseif ($status !== '') {
            $conditions[] = "status = :status";
            $params['status'] = $status;
        } else {
            // Keep archived/soft-deleted accounts out of default listings unless explicitly filtered
            $conditions[] = "status != 'deleted'";
        }

        if ($verified === 'verified') {
            $conditions[] = "(email_verified = 1 AND mobile_verified = 1)";
        } elseif ($verified === 'email_only') {
            $conditions[] = "(email_verified = 1 AND mobile_verified = 0)";
        } elseif ($verified === 'unverified') {
            $conditions[] = "(email_verified = 0 OR mobile_verified = 0)";
        }

        if ($dateFrom !== '') {
            $conditions[] = "created_at >= :dfrom";
            $params['dfrom'] = strlen($dateFrom) === 10 ? $dateFrom . ' 00:00:00' : $dateFrom;
        }

        if ($dateTo !== '') {
            $conditions[] = "created_at <= :dto";
            $params['dto'] = strlen($dateTo) === 10 ? $dateTo . ' 23:59:59' : $dateTo;
        }
        
        $condition = implode(' AND ', $conditions);
        return $this->paginate($page, $perPage, $condition, $params, 'created_at DESC');
    }

    /**
     * Aggregate user counts by role, status, and verification for the Admin Users KPI bar.
     */
    public function getAdminSummaryStats(): array {
        $row = $this->db->query("
            SELECT
                COUNT(CASE WHEN status != 'deleted' AND deleted_at IS NULL THEN 1 END) AS total_users,
                COUNT(CASE WHEN status = 'active' AND deleted_at IS NULL THEN 1 END) AS active_users,
                COUNT(CASE WHEN status IN ('pending', 'unverified', 'pending_verification') AND deleted_at IS NULL THEN 1 END) AS pending_users,
                COUNT(CASE WHEN status IN ('suspended', 'banned') AND deleted_at IS NULL THEN 1 END) AS suspended_users,
                COUNT(CASE WHEN status = 'deleted' OR deleted_at IS NOT NULL THEN 1 END) AS deleted_users,
                COUNT(CASE WHEN role = 'jobseeker' AND status != 'deleted' AND deleted_at IS NULL THEN 1 END) AS jobseekers,
                COUNT(CASE WHEN role = 'recruiter' AND status != 'deleted' AND deleted_at IS NULL THEN 1 END) AS recruiters,
                COUNT(CASE WHEN role = 'admin' AND status != 'deleted' AND deleted_at IS NULL THEN 1 END) AS admins,
                COUNT(CASE WHEN status != 'deleted' AND deleted_at IS NULL AND (email_verified = 0 OR mobile_verified = 0) THEN 1 END) AS unverified_users
            FROM users
        ")->fetch(PDO::FETCH_ASSOC) ?: [];

        return array_map('intval', $row);
    }

    /**
     * Increment session_version and clear remember_token to force logout across all devices,
     * and revoke persisted API & refresh tokens so JWTs/refresh tokens cannot outlive password/security resets.
     */
    public function invalidateSessions(int $userId): bool {
        $stmt = $this->db->prepare("UPDATE users SET session_version = session_version + 1, remember_token = NULL WHERE id = :id");
        $ok = $stmt->execute(['id' => $userId]);
        $this->revokeApiTokensForUser($userId);
        return $ok;
    }

    /**
     * Revoke persisted API access & refresh tokens for a user (non-fatal on stripped unit fixtures without the table).
     */
    private function revokeApiTokensForUser(int $userId): void {
        try {
            $delStmt = $this->db->prepare("DELETE FROM personal_access_tokens WHERE tokenable_id = :id");
            $delStmt->execute(['id' => $userId]);
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            if (!str_contains($msg, 'no such table') && !str_contains($msg, "doesn't exist")) {
                error_log('[User::revokeApiTokensForUser] ' . $msg);
            }
        }
    }
    
    /**
     * Get recent registrations
     */
    public function recentRegistrations(int $limit = 10): array {
        $limit = max(1, (int) $limit);
        $stmt = $this->db->prepare("SELECT id, full_name, email, mobile, role, status, email_verified, profile_photo, last_login_at, created_at FROM users WHERE deleted_at IS NULL ORDER BY created_at DESC LIMIT :lim");
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return self::decryptRecords($stmt->fetchAll(PDO::FETCH_ASSOC));
    }
    
    /**
     * Count new registrations in period
     */
    public function countNewInPeriod(string $from, string $to = ''): int {
        $to = $to ?: date('Y-m-d H:i:s');
        return $this->count(
            "created_at >= :from AND created_at <= :to",
            ['from' => $from, 'to' => $to]
        );
    }
    
    /**
     * Change password, increment session_version to invalidate other devices, and clear remember/API tokens
     */
    public function changePassword(int $userId, string $newPassword): bool {
        $db = getDB();
        $stmt = $db->prepare("
            UPDATE users 
            SET password_hash = :hash, 
                remember_token = NULL, 
                session_version = session_version + 1 
            WHERE id = :id
        ");
        $ok = $stmt->execute([
            'hash' => self::hashPassword($newPassword),
            'id'   => $userId,
        ]);
        $this->revokeApiTokensForUser($userId);
        return $ok;
    }

    /**
     * Permanently delete a user after checking financial/subscription/hiring dependencies
     * and cleaning up any exclusively owned company profile and avatar photo.
     *
     * @param array<string, mixed> $user
     * @return array{success: bool, error?: string, code?: int}
     */
    public function permanentlyDeleteWithDependencies(int $userId, array $user): array {
        // Protect audit, billing, subscription, and hiring integrity against cascade wipeouts
        try {
            $finCheck = $this->db->prepare("SELECT COUNT(*) FROM payments WHERE user_id = ?");
            $finCheck->execute([$userId]);
            $hasPaid = (int)$finCheck->fetchColumn() > 0;

            $subCheck = $this->db->prepare("SELECT COUNT(*) FROM user_subscriptions WHERE user_id = ?");
            $subCheck->execute([$userId]);
            $hasSubs = (int)$subCheck->fetchColumn() > 0;

            $hireCheck = $this->db->prepare("SELECT COUNT(*) FROM hiring_records WHERE candidate_id = ? OR recruiter_id = ?");
            $hireCheck->execute([$userId, $userId]);
            $hasHires = (int)$hireCheck->fetchColumn() > 0;

            if ($hasPaid || $hasSubs || $hasHires) {
                return [
                    'success' => false,
                    'error'   => 'Cannot permanently delete user with billing, subscription, or hiring records. Use Archive (Soft Delete) instead.',
                    'code'    => 409,
                ];
            }
        } catch (\Throwable $e) {
            error_log("[User::permanentlyDeleteWithDependencies] Pre-delete dependency check note: " . $e->getMessage());
        }

        $manageTx = !nhInTransaction($this->db);
        nhBeginManagedTransaction($this->db, $manageTx);
        try {
            // Handle exclusively owned company cleanup safely if recruiter
            if (($user['role'] ?? '') === ROLE_RECRUITER) {
                $rpStmt = $this->db->prepare("SELECT company_id FROM recruiter_profiles WHERE user_id = ? LIMIT 1");
                $rpStmt->execute([$userId]);
                $companyId = (int)$rpStmt->fetchColumn();
                if ($companyId > 0) {
                    $sharedStmt = $this->db->prepare("SELECT COUNT(*) FROM recruiter_profiles WHERE company_id = ? AND user_id != ?");
                    $sharedStmt->execute([$companyId, $userId]);
                    $isShared = ((int)$sharedStmt->fetchColumn()) > 0;

                    $jobsStmt = $this->db->prepare("SELECT COUNT(*) FROM jobs WHERE company_id = ? AND recruiter_id != ?");
                    $jobsStmt->execute([$companyId, $userId]);
                    $hasOtherJobs = ((int)$jobsStmt->fetchColumn()) > 0;

                    if (!$isShared && !$hasOtherJobs) {
                        if (class_exists('AdMarketplaceService')) {
                            AdMarketplaceService::cascadeCompanySuspension($companyId);
                        }
                        (new Company())->forceDelete($companyId);
                    }
                }
            }

            // Safely remove uploaded profile photo inside public/uploads
            if (!empty($user['profile_photo']) && defined('ROOT_PATH')) {
                $uploadsRoot = realpath(ROOT_PATH . '/public/uploads');
                $photoFull = realpath(ROOT_PATH . '/public/uploads/' . ltrim((string)$user['profile_photo'], '/\\'));
                if ($uploadsRoot && $photoFull && str_starts_with($photoFull, $uploadsRoot) && is_file($photoFull)) {
                    nhSafeUnlink($photoFull);
                }
            }

            $this->forceDelete($userId);
            if ($manageTx && nhInTransaction($this->db)) {
                $this->db->commit();
            }
            return ['success' => true];
        } catch (\Throwable $e) {
            if ($manageTx && nhInTransaction($this->db)) {
                $this->db->rollBack();
            }
            error_log("[AdminUserTrait::deleteUser Permanent Error] " . $e->getMessage());
            return [
                'success' => false,
                'error'   => 'Permanent deletion failed because dependent records exist. Use Archive (Soft Delete) instead.',
                'code'    => 409,
            ];
        }
    }
}
