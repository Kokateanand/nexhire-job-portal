<?php

namespace App\Core;

use PDO;
use InvalidArgumentException;
use RuntimeException;
use Session;

/**
 * Exception thrown when Row-Level Security policy check fails.
 */
class RlsViolationException extends RuntimeException
{
    protected string $table;
    protected string $operation;
    protected ?int $actorId;
    protected ?string $actorRole;

    public function __construct(string $message, string $table = '', string $operation = 'read', ?int $actorId = null, ?string $actorRole = null)
    {
        parent::__construct($message, 403);
        $this->table = $table;
        $this->operation = $operation;
        $this->actorId = $actorId;
        $this->actorRole = $actorRole;
    }

    public function getTable(): string
    {
        return $this->table;
    }

    public function getOperation(): string
    {
        return $this->operation;
    }
}

/**
 * Enterprise Row-Level Security (RLS) & Multi-Tenant Data Isolation Engine
 *
 * Implements authoritative Row-Level Security for MySQL / MariaDB environments.
 * Every database table has RLS explicitly enabled (rls_enabled = 1) with fine-grained
 * read (SELECT) and write (INSERT, UPDATE, DELETE) policies.
 */
class RowLevelSecurity
{
    /**
     * Cache of policies loaded in memory
     */
    private static ?array $policies = null;

    /**
     * Check if RLS is enabled for a given table.
     * In NexHire, EVERY table in the schema has RLS turned ON.
     */
    public static function isRlsEnabled(string $table): bool
    {
        $policy = self::getPolicy($table);
        return $policy !== null && ($policy['rls_enabled'] ?? true) === true;
    }

    /**
     * Get the active RLS policy for a given table
     */
    public static function getPolicy(string $table): ?array
    {
        $all = self::getAllPolicies();
        return $all[$table] ?? null;
    }

    /**
     * Retrieve the current execution actor context from Session or explicit override
     *
     * @return array{user_id: ?int, role: string, company_id: ?int, is_super_admin: bool, scoped_state_id: ?int, scoped_company_id: ?int}
     */
    public static function getActorContext(?array $overrideActor = null): array
    {
        if ($overrideActor !== null) {
            return [
                'user_id'           => isset($overrideActor['id']) ? (int)$overrideActor['id'] : (isset($overrideActor['user_id']) ? (int)$overrideActor['user_id'] : null),
                'role'              => (string)($overrideActor['role'] ?? 'guest'),
                'company_id'        => isset($overrideActor['company_id']) ? (int)$overrideActor['company_id'] : null,
                'is_super_admin'    => !empty($overrideActor['is_super_admin']) || ($overrideActor['role'] ?? '') === 'super_admin' || ($overrideActor['role'] ?? '') === 'admin',
                'scoped_state_id'   => isset($overrideActor['scoped_state_id']) ? (int)$overrideActor['scoped_state_id'] : null,
                'scoped_company_id' => isset($overrideActor['scoped_company_id']) ? (int)$overrideActor['scoped_company_id'] : null,
            ];
        }

        $userId = null;
        $role = 'guest';
        $companyId = null;
        $isSuperAdmin = false;
        $scopedStateId = null;
        $scopedCompanyId = null;

        if (class_exists('Session') && Session::isLoggedIn()) {
            $userId = (int)Session::userId();
            $role = (string)(Session::userRole() ?: Session::get('user_role') ?: Session::get('role') ?: 'guest');
            $companyId = Session::get('company_id') ? (int)Session::get('company_id') : null;

            if ($role === 'admin' || $role === 'super_admin') {
                $isSuperAdmin = true;
                if (class_exists('AdminScopeService')) {
                    $ctx = \AdminScopeService::getAdminContext($userId);
                    $isSuperAdmin = !empty($ctx['is_super_admin']);
                    $scopedStateId = $ctx['state_id'] ?? null;
                    $scopedCompanyId = $ctx['company_id'] ?? null;
                }
            }
        }

        return [
            'user_id'           => $userId,
            'role'              => $role,
            'company_id'        => $companyId,
            'is_super_admin'    => $isSuperAdmin,
            'scoped_state_id'   => $scopedStateId,
            'scoped_company_id' => $scopedCompanyId,
        ];
    }

    /**
     * Apply Row-Level Security SELECT query conditions to filter rows
     *
     * @param string $table The table being queried
     * @param array $conditions Array of SQL condition strings (passed by reference)
     * @param array $params Array of bound parameters (passed by reference)
     * @param array|null $actor Optional actor context override
     */
    public static function applyReadScope(string $table, array &$conditions, array &$params, ?array $actor = null): void
    {
        $policy = self::getPolicy($table);
        if (!$policy) {
            return;
        }

        $ctx = self::getActorContext($actor);

        // 1. Super Admin has unrestricted read access across all tables
        if ($ctx['is_super_admin']) {
            return;
        }

        // 2. Scoped Admin (Regional or Tenant Admin)
        if ($ctx['role'] === 'admin') {
            if ($ctx['scoped_company_id'] && !empty($policy['tenant_column'])) {
                $pName = 'rls_scope_co_' . bin2hex(random_bytes(3));
                $conditions[] = "`{$policy['tenant_column']}` = :{$pName}";
                $params[$pName] = $ctx['scoped_company_id'];
            }
            if ($ctx['scoped_state_id'] && in_array($table, ['jobs', 'companies', 'job_alerts'])) {
                $pName = 'rls_scope_st_' . bin2hex(random_bytes(3));
                $conditions[] = "`state_id` = :{$pName}";
                $params[$pName] = $ctx['scoped_state_id'];
            }
            return;
        }

        // 3. Public Read: If table allows public read, filter by active/published status when unauthenticated or normal user
        if ($policy['public_read']) {
            $statusCol = $policy['status_column'] ?? null;
            if ($statusCol && $ctx['role'] !== 'recruiter') {
                if ($table === 'jobs') {
                    $conditions[] = "`status` = 'active' AND (`deadline` IS NULL OR `deadline` >= CURDATE())";
                } elseif ($table === 'blogs') {
                    $conditions[] = "`is_published` = 1";
                } elseif ($table === 'faqs' || $table === 'pages') {
                    $conditions[] = "`is_active` = 1";
                }
            }
            // If table has tenant/owner columns and user is authenticated, recruiter can see their own drafts
            if ($ctx['role'] === 'recruiter' && !empty($policy['owner_column']) && $ctx['user_id']) {
                $pName = 'rls_pub_own_' . bin2hex(random_bytes(3));
                $conditions[] = "(`status` = 'active' OR `{$policy['owner_column']}` = :{$pName})";
                $params[$pName] = $ctx['user_id'];
            }
            return;
        }

        // 4. Owner Scoped Tables (e.g. Job Seeker Profile, Saved Jobs, Resumes, Alerts, Notifications)
        if (!empty($policy['owner_column'])) {
            $ownerCol = $policy['owner_column'];
            if (!$ctx['user_id']) {
                // Guests cannot read private owner-scoped records
                $conditions[] = "1 = 0";
                return;
            }
            $pName = 'rls_own_' . bin2hex(random_bytes(3));
            $conditions[] = "`{$ownerCol}` = :{$pName}";
            $params[$pName] = $ctx['user_id'];
            return;
        }

        // 5. Tenant Scoped Tables (e.g. Company subscriptions, Ad Bookings, Invoices)
        if (!empty($policy['tenant_column'])) {
            $tenantCol = $policy['tenant_column'];
            $tenantId = $ctx['company_id'];
            if (!$tenantId) {
                // Must belong to a valid tenant company
                $conditions[] = "1 = 0";
                return;
            }
            $pName = 'rls_ten_' . bin2hex(random_bytes(3));
            $conditions[] = "`{$tenantCol}` = :{$pName}";
            $params[$pName] = $tenantId;
            return;
        }

        // 6. System & Administrative Tables: Deny read to non-admins
        if (in_array('admin', $policy['access_roles'], true) && !in_array('guest', $policy['access_roles'], true) && !in_array('jobseeker', $policy['access_roles'], true) && !in_array('recruiter', $policy['access_roles'], true)) {
            $conditions[] = "1 = 0";
        }
    }

    /**
     * Check if the current actor is permitted to read an existing database record
     */
    public static function canRead(string $table, ?array $row, ?array $actor = null): bool
    {
        if ($row === null) {
            return false;
        }

        $policy = self::getPolicy($table);
        if (!$policy) {
            return true;
        }

        $ctx = self::getActorContext($actor);

        // Super Admin bypass
        if ($ctx['is_super_admin']) {
            return true;
        }

        // Public read tables
        if ($policy['public_read']) {
            if ($table === 'jobs' && isset($row['status'])) {
                if ($row['status'] === 'active') {
                    return true;
                }
                // Recruiter can view own inactive/draft jobs
                if ($ctx['role'] === 'recruiter' && isset($row['recruiter_id']) && (int)$row['recruiter_id'] === $ctx['user_id']) {
                    return true;
                }
                return false;
            }
            if ($table === 'blogs' && isset($row['is_published'])) {
                return (bool)$row['is_published'];
            }
            return true;
        }

        // Owner check
        if (!empty($policy['owner_column'])) {
            if (isset($row[$policy['owner_column']]) && $ctx['user_id'] && (int)$row[$policy['owner_column']] === $ctx['user_id']) {
                return true;
            }
            // In job_applications, recruiter who posted the job can also view applicant rows
            if ($table === 'job_applications' && $ctx['role'] === 'recruiter' && isset($row['job_id'])) {
                return self::recruiterOwnsJobApplication($row, $ctx);
            }
            // If table ALSO has a tenant column, allow colleagues in the same company/tenant to view
            if (!empty($policy['tenant_column']) && isset($row[$policy['tenant_column']])) {
                return !empty($ctx['company_id']) && (int)$row[$policy['tenant_column']] === (int)$ctx['company_id'];
            }
            return false;
        }

        // Tenant check
        if (!empty($policy['tenant_column'])) {
            if (isset($row[$policy['tenant_column']])) {
                return !empty($ctx['company_id']) && (int)$row[$policy['tenant_column']] === (int)$ctx['company_id'];
            }
            return false;
        }

        // Role-based allowed access
        if (in_array($ctx['role'], $policy['access_roles'], true)) {
            return true;
        }

        return false;
    }

    /**
     * Check if the current actor is permitted to write (INSERT, UPDATE, DELETE) a record
     */
    public static function canWrite(string $table, ?array $row, string $operation = 'update', ?array $actor = null): bool
    {
        $policy = self::getPolicy($table);
        if (!$policy) {
            return true;
        }

        $ctx = self::getActorContext($actor);

        // Super Admin bypass
        if ($ctx['is_super_admin']) {
            return true;
        }

        $op = strtolower($operation);

        // Scoped Admin mutation boundary check
        if ($ctx['role'] === 'admin') {
            if ($ctx['scoped_company_id'] && !empty($policy['tenant_column']) && $row && isset($row[$policy['tenant_column']])) {
                return (int)$row[$policy['tenant_column']] === $ctx['scoped_company_id'];
            }
            return true;
        }

        // Tables restricted to Admin writes only (e.g. settings, categories, pricing, locations, faqs, pages)
        $writeRoles = $policy['write_roles'] ?? ['admin'];
        if (!in_array($ctx['role'], $writeRoles, true)) {
            return false;
        }

        // INSERT operation
        if ($op === 'insert') {
            return true;
        }

        // UPDATE / DELETE operations require row ownership or tenant ownership verification
        if ($row !== null) {
            // Owner verification
            if (!empty($policy['owner_column'])) {
                if (isset($row[$policy['owner_column']]) && $ctx['user_id'] && (int)$row[$policy['owner_column']] === $ctx['user_id']) {
                    return true;
                }
                // If table also has tenant_column, check if tenant matches
                if (!empty($policy['tenant_column']) && isset($row[$policy['tenant_column']])) {
                    return !empty($ctx['company_id']) && (int)$row[$policy['tenant_column']] === (int)$ctx['company_id'] && in_array($ctx['role'], $policy['write_roles'], true);
                }
                return false;
            }

            // Tenant verification
            if (!empty($policy['tenant_column'])) {
                if (isset($row[$policy['tenant_column']])) {
                    return !empty($ctx['company_id']) && (int)$row[$policy['tenant_column']] === (int)$ctx['company_id'];
                }
                return false;
            }
        }

        return true;
    }

    /**
     * Assert that the actor can read the row, throwing RlsViolationException on breach
     */
    public static function assertCanRead(string $table, ?array $row, ?array $actor = null): void
    {
        if (!self::canRead($table, $row, $actor)) {
            $ctx = self::getActorContext($actor);
            $tableLabel = htmlspecialchars($table);
            $roleLabel = htmlspecialchars($ctx['role']);
            throw new RlsViolationException("RLS Policy Violation: Role '{$roleLabel}' (User #{$ctx['user_id']}) is unauthorized to read record in table '{$tableLabel}'.", $table, 'read', $ctx['user_id'], $ctx['role']);
        }
    }

    /**
     * Assert that the actor can write the row, throwing RlsViolationException on breach
     */
    public static function assertCanWrite(string $table, ?array $row, string $operation = 'update', ?array $actor = null): void
    {
        if (!self::canWrite($table, $row, $operation, $actor)) {
            $ctx = self::getActorContext($actor);
            $tableLabel = htmlspecialchars($table);
            $roleLabel = htmlspecialchars($ctx['role']);
            $opLabel = strtoupper(htmlspecialchars($operation));
            throw new RlsViolationException("RLS Policy Violation: Role '{$roleLabel}' (User #{$ctx['user_id']}) is unauthorized to {$opLabel} record in table '{$tableLabel}'.", $table, $operation, $ctx['user_id'], $ctx['role']);
        }
    }

    /**
     * Helper to verify if recruiter owns the job associated with an application
     */
    private static function recruiterOwnsJobApplication(array $appRow, array $ctx): bool
    {
        if (empty($ctx['user_id'])) {
            return false;
        }
        $db = function_exists('getDB') ? getDB() : null;
        if (!$db) {
            return false;
        }
        $stmt = $db->prepare("SELECT recruiter_id, company_id FROM jobs WHERE id = ? LIMIT 1");
        $stmt->execute([(int)$appRow['job_id']]);
        $job = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$job) {
            return false;
        }
        if ((int)$job['recruiter_id'] === $ctx['user_id']) {
            return true;
        }
        if ($ctx['company_id'] && (int)$job['company_id'] === $ctx['company_id']) {
            return true;
        }
        return false;
    }

    /**
     * Initialize and synchronize the persistent database RLS registry table (`rls_policies`)
     *
     * @return int Total number of tables registered with RLS = 1
     */
    public static function initDatabaseRegistry(?PDO $pdo = null): int
    {
        $db = $pdo ?? (function_exists('getDB') ? getDB() : null);
        if (!$db) {
            return 0;
        }

        // 1. Create rls_policies table if it does not exist
        $db->exec("
            CREATE TABLE IF NOT EXISTS `rls_policies` (
                `table_name` VARCHAR(64) NOT NULL PRIMARY KEY,
                `rls_enabled` TINYINT(1) NOT NULL DEFAULT 1,
                `read_policy` TEXT NOT NULL,
                `write_policy` TEXT NOT NULL,
                `owner_column` VARCHAR(64) DEFAULT NULL,
                `tenant_column` VARCHAR(64) DEFAULT NULL,
                `public_read` TINYINT(1) NOT NULL DEFAULT 0,
                `access_roles` VARCHAR(255) NOT NULL,
                `write_roles` VARCHAR(255) NOT NULL,
                `enforcement_mode` ENUM('strict', 'audit') NOT NULL DEFAULT 'strict',
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        // 2. Fetch all defined policies and upsert them
        $policies = self::getAllPolicies();
        $stmt = $db->prepare("
            INSERT INTO `rls_policies` (
                `table_name`, `rls_enabled`, `read_policy`, `write_policy`, 
                `owner_column`, `tenant_column`, `public_read`, `access_roles`, `write_roles`, `enforcement_mode`
            ) VALUES (
                :table_name, :rls_enabled, :read_policy, :write_policy,
                :owner_column, :tenant_column, :public_read, :access_roles, :write_roles, :enforcement_mode
            ) ON DUPLICATE KEY UPDATE
                `rls_enabled` = VALUES(`rls_enabled`),
                `read_policy` = VALUES(`read_policy`),
                `write_policy` = VALUES(`write_policy`),
                `owner_column` = VALUES(`owner_column`),
                `tenant_column` = VALUES(`tenant_column`),
                `public_read` = VALUES(`public_read`),
                `access_roles` = VALUES(`access_roles`),
                `write_roles` = VALUES(`write_roles`),
                `enforcement_mode` = VALUES(`enforcement_mode`)
        ");

        $count = 0;
        foreach ($policies as $table => $p) {
            $stmt->execute([
                'table_name'       => $table,
                'rls_enabled'      => 1, // Row Level Security ON
                'read_policy'      => $p['read_policy'],
                'write_policy'     => $p['write_policy'],
                'owner_column'     => $p['owner_column'] ?? null,
                'tenant_column'    => $p['tenant_column'] ?? null,
                'public_read'      => !empty($p['public_read']) ? 1 : 0,
                'access_roles'     => implode(',', $p['access_roles'] ?? ['admin']),
                'write_roles'      => implode(',', $p['write_roles'] ?? ['admin']),
                'enforcement_mode' => 'strict'
            ]);
            $count++;
        }

        return $count;
    }

    /**
     * Authoritative RLS Policy Matrix for ALL 109 schema tables + rls_policies
     */
    public static function getAllPolicies(): array
    {
        if (self::$policies !== null) {
            return self::$policies;
        }

        self::$policies = [
            // ==========================================
            // 1. User Identity & Authentication (5)
            // ==========================================
            'users' => [
                'rls_enabled' => true,
                'owner_column' => 'id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter', 'jobseeker'],
                'write_roles' => ['admin', 'recruiter', 'jobseeker'],
                'read_policy' => 'Users can read their own account record (id = actor.id); Super Admin can read all users; Scoped Admin can read users within assigned tenant/region.',
                'write_policy' => 'Users can mutate own profile/password (id = actor.id); Admin can suspend, activate, or update roles.'
            ],
            'login_attempts' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'Strictly restricted to Admin and automated security subsystem for brute-force analysis.',
                'write_policy' => 'Security subsystem logs login attempts; Admin can clear lockouts.'
            ],
            'otp_codes' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'System only: OTP hashes verified during authentication; strictly isolated by user_id/identifier.',
                'write_policy' => 'System only: Created during registration, login 2FA, or password recovery.'
            ],
            'password_resets' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'System only: Verified against cryptographically hashed token.',
                'write_policy' => 'System only: Created on forgot password, consumed and deleted on reset.'
            ],
            'personal_access_tokens' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter', 'jobseeker'],
                'write_roles' => ['admin', 'recruiter', 'jobseeker'],
                'read_policy' => 'Token owner can inspect active tokens (user_id = actor.id); Admin can inspect all.',
                'write_policy' => 'Token owner can create/revoke own API tokens (user_id = actor.id).'
            ],

            // ==========================================
            // 2. Job Seeker Profile & Portfolio (11)
            // ==========================================
            'jobseeker_profiles' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter', 'jobseeker'],
                'write_roles' => ['admin', 'jobseeker'],
                'read_policy' => 'Candidate owns profile (user_id = actor.id); Recruiters can view if public/applied; Admin has full view.',
                'write_policy' => 'Candidate can modify own profile (user_id = actor.id); Admin can moderate.'
            ],
            'jobseeker_education' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter', 'jobseeker'],
                'write_roles' => ['admin', 'jobseeker'],
                'read_policy' => 'Candidate can read own education; Recruiter can read for active applicants; Admin can read all.',
                'write_policy' => 'Candidate can create, edit, or delete own education records only.'
            ],
            'jobseeker_experience' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter', 'jobseeker'],
                'write_roles' => ['admin', 'jobseeker'],
                'read_policy' => 'Candidate can read own experience; Recruiter can read for active applicants; Admin can read all.',
                'write_policy' => 'Candidate can create, edit, or delete own experience records only.'
            ],
            'jobseeker_projects' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter', 'jobseeker'],
                'write_roles' => ['admin', 'jobseeker'],
                'read_policy' => 'Candidate can read own projects; Recruiter can read for active applicants; Admin can read all.',
                'write_policy' => 'Candidate can create, edit, or delete own project records only.'
            ],
            'jobseeker_certifications' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter', 'jobseeker'],
                'write_roles' => ['admin', 'jobseeker'],
                'read_policy' => 'Candidate can read own certifications; Recruiter can read for active applicants; Admin can read all.',
                'write_policy' => 'Candidate can create, edit, or delete own certification records only.'
            ],
            'jobseeker_languages' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter', 'jobseeker'],
                'write_roles' => ['admin', 'jobseeker'],
                'read_policy' => 'Candidate can read own languages; Recruiter can read for active applicants; Admin can read all.',
                'write_policy' => 'Candidate can create, edit, or delete own language records only.'
            ],
            'jobseeker_achievements' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter', 'jobseeker'],
                'write_roles' => ['admin', 'jobseeker'],
                'read_policy' => 'Candidate can read own achievements; Recruiter can read for active applicants; Admin can read all.',
                'write_policy' => 'Candidate can create, edit, or delete own achievement records only.'
            ],
            'jobseeker_skills' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter', 'jobseeker'],
                'write_roles' => ['admin', 'jobseeker'],
                'read_policy' => 'Candidate can read own skills; Recruiter can read for applicants; Admin can read all.',
                'write_policy' => 'Candidate can add/remove skills; Assessment engine sets verified badge.'
            ],
            'jobseeker_preferred_categories' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin', 'jobseeker'],
                'write_roles' => ['admin', 'jobseeker'],
                'read_policy' => 'Candidate can read own category preferences; Admin can read all.',
                'write_policy' => 'Candidate can update own category preferences.'
            ],
            'user_resumes' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter', 'jobseeker'],
                'write_roles' => ['admin', 'jobseeker'],
                'read_policy' => 'Candidate can view own resumes; Recruiter can view submitted resumes; Admin can view all.',
                'write_policy' => 'Candidate can upload/delete own resumes; unauthorized deletion blocked.'
            ],
            'resume_parse_jobs' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin', 'jobseeker'],
                'write_roles' => ['admin', 'jobseeker', 'system'],
                'read_policy' => 'Candidate can view own parse jobs (user_id = actor.id); Admin can view all.',
                'write_policy' => 'System updates status; Candidate can initiate parse jobs.'
            ],

            // ==========================================
            // 3. Job Seeker Engagement & Privacy (4)
            // ==========================================
            'saved_jobs' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin', 'jobseeker'],
                'write_roles' => ['admin', 'jobseeker'],
                'read_policy' => 'Strictly isolated to row owner (user_id = actor.id); Admin read allowed.',
                'write_policy' => 'Candidate can save or unsave jobs for own account only.'
            ],
            'job_alerts' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin', 'jobseeker'],
                'write_roles' => ['admin', 'jobseeker'],
                'read_policy' => 'Strictly isolated to row owner (user_id = actor.id); Admin read allowed.',
                'write_policy' => 'Candidate can create, toggle, or delete own job alerts.'
            ],
            'blocked_companies' => [
                'rls_enabled' => true,
                'owner_column' => 'seeker_id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin', 'jobseeker'],
                'write_roles' => ['admin', 'jobseeker'],
                'read_policy' => 'Candidate can view their own blocked companies list (seeker_id = actor.id).',
                'write_policy' => 'Candidate can block or unblock companies for their own profile.'
            ],
            'profile_views' => [
                'rls_enabled' => true,
                'owner_column' => 'jobseeker_id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin', 'jobseeker'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'Candidate views analytics on who viewed their profile; Admin can read all.',
                'write_policy' => 'System inserts record when an authorized recruiter views candidate profile.'
            ],

            // ==========================================
            // 4. Employer & Company Organization (4)
            // ==========================================
            'recruiter_profiles' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => 'company_id',
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter'],
                'write_roles' => ['admin', 'recruiter'],
                'read_policy' => 'Recruiter can view own profile and colleagues in same company_id; Admin can view all.',
                'write_policy' => 'Recruiter can edit own profile; Admin can verify KYC/employer status.'
            ],
            'companies' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => 'id',
                'public_read' => true,
                'status_column' => 'is_verified',
                'access_roles' => ['admin', 'recruiter', 'jobseeker', 'guest'],
                'write_roles' => ['admin', 'recruiter'],
                'read_policy' => 'Public can view verified company directory; Recruiter views own company; Admin views all.',
                'write_policy' => 'Recruiter modifies own company profile; Admin moderates and verifies.'
            ],
            'company_reviews' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => 'company_id',
                'public_read' => true,
                'status_column' => 'status',
                'access_roles' => ['admin', 'recruiter', 'jobseeker', 'guest'],
                'write_roles' => ['admin', 'jobseeker'],
                'read_policy' => 'Public can view approved reviews; Reviewer views own reviews; Admin views all.',
                'write_policy' => 'Candidate can submit review (user_id = actor.id); Admin moderates/approves.'
            ],
            'career_portals' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => 'company_id',
                'public_read' => true,
                'status_column' => 'is_active',
                'access_roles' => ['admin', 'recruiter', 'jobseeker', 'guest'],
                'write_roles' => ['admin', 'recruiter'],
                'read_policy' => 'Public can view active branded career pages; Company recruiters view own; Admin views all.',
                'write_policy' => 'Company recruiters customize own portal; Admin moderates.'
            ],

            // ==========================================
            // 5. Jobs, Applications & Hiring (8)
            // ==========================================
            'jobs' => [
                'rls_enabled' => true,
                'owner_column' => 'recruiter_id',
                'tenant_column' => 'company_id',
                'public_read' => true,
                'status_column' => 'status',
                'access_roles' => ['admin', 'recruiter', 'jobseeker', 'guest'],
                'write_roles' => ['admin', 'recruiter'],
                'read_policy' => 'Public reads active published jobs; Recruiter reads own draft/active jobs; Admin reads all.',
                'write_policy' => 'Recruiter can create, update, or close own jobs; Cross-recruiter tampering blocked; Admin moderates.'
            ],
            'job_applications' => [
                'rls_enabled' => true,
                'owner_column' => 'jobseeker_id',
                'tenant_column' => 'job_id',
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter', 'jobseeker'],
                'write_roles' => ['admin', 'recruiter', 'jobseeker'],
                'read_policy' => 'Candidate reads own applications; Recruiter reads applications for their own posted jobs; Admin reads all.',
                'write_policy' => 'Candidate creates/withdraws own application; Recruiter updates status, rating, and notes; Admin moderates.'
            ],
            'application_status_history' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => 'application_id',
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter', 'jobseeker'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'Applicant reads own application timeline; Hiring recruiter reads candidate timeline; Admin reads all.',
                'write_policy' => 'System inserts transition records during state changes.'
            ],
            'application_answers' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => 'application_id',
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter', 'jobseeker'],
                'write_roles' => ['admin', 'jobseeker'],
                'read_policy' => 'Applicant reads own answers; Reviewing recruiter reads answers; Admin reads all.',
                'write_policy' => 'Applicant submits answers upon job application.'
            ],
            'job_questions' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => 'job_id',
                'public_read' => true,
                'access_roles' => ['admin', 'recruiter', 'jobseeker', 'guest'],
                'write_roles' => ['admin', 'recruiter'],
                'read_policy' => 'Applicants and public read questions for that job; Recruiter reads own; Admin reads all.',
                'write_policy' => 'Recruiter who posted the job manages screening questions; Admin moderates.'
            ],
            'screening_questions' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => 'company_id',
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter'],
                'write_roles' => ['admin', 'recruiter'],
                'read_policy' => 'Company recruiters read own question library; Admin reads all.',
                'write_policy' => 'Company recruiters create/update questions in own library.'
            ],
            'screening_answers' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => 'application_id',
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter', 'jobseeker'],
                'write_roles' => ['admin', 'jobseeker'],
                'read_policy' => 'Applicant reads own answers; Reviewing recruiter reads answers; Admin reads all.',
                'write_policy' => 'Applicant submits answers during application flow.'
            ],
            'hiring_records' => [
                'rls_enabled' => true,
                'owner_column' => 'recruiter_id',
                'tenant_column' => 'company_id',
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter', 'jobseeker'],
                'write_roles' => ['admin', 'recruiter'],
                'read_policy' => 'Hiring recruiter reads own records; Hired candidate reads own confirmation; Admin reads all.',
                'write_policy' => 'Recruiter creates record upon hiring candidate; Admin moderates.'
            ],

            // ==========================================
            // 6. Interviews & Video Rooms (8)
            // ==========================================
            'interviews' => [
                'rls_enabled' => true,
                'owner_column' => 'candidate_id',
                'tenant_column' => 'company_id',
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter', 'jobseeker'],
                'write_roles' => ['admin', 'recruiter'],
                'read_policy' => 'Candidate reads own scheduled interviews; Recruiter reads company interviews; Admin reads all.',
                'write_policy' => 'Recruiter schedules/reschedules/cancels own interviews; Admin moderates.'
            ],
            'interview_schedules' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => 'company_id',
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter', 'jobseeker'],
                'write_roles' => ['admin', 'recruiter'],
                'read_policy' => 'Participants and organizing recruiter read schedule slots; Admin reads all.',
                'write_policy' => 'Organizing recruiter creates/updates schedule slots.'
            ],
            'interview_feedback' => [
                'rls_enabled' => true,
                'owner_column' => 'panelist_user_id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter'],
                'write_roles' => ['admin', 'recruiter'],
                'read_policy' => 'Recruiters and assigned panelists read evaluation feedback; Admin reads all; Hidden from candidate.',
                'write_policy' => 'Interview panelist or recruiter submits evaluation feedback.'
            ],
            'interview_panelists' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter'],
                'write_roles' => ['admin', 'recruiter'],
                'read_policy' => 'Panelist reads assigned interviews; Organizing recruiter reads company panelists; Admin reads all.',
                'write_policy' => 'Organizing recruiter assigns or removes panelists.'
            ],
            'interview_questions' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => 'company_id',
                'public_read' => true,
                'status_column' => 'is_approved',
                'access_roles' => ['admin', 'recruiter', 'jobseeker', 'guest'],
                'write_roles' => ['admin', 'recruiter'],
                'read_policy' => 'Public reads community approved questions; Recruiter reads company questions; Admin reads all.',
                'write_policy' => 'Recruiter adds questions for own company; Admin approves/moderates.'
            ],
            'interview_question_upvotes' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => null,
                'public_read' => true,
                'access_roles' => ['admin', 'recruiter', 'jobseeker'],
                'write_roles' => ['admin', 'recruiter', 'jobseeker'],
                'read_policy' => 'Public reads upvote counts; User reads own upvotes; Admin reads all.',
                'write_policy' => 'Authenticated user upvotes or removes upvote (user_id = actor.id).'
            ],
            'interview_room_participants' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter', 'jobseeker'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'Participants in active room and organizing recruiter read participant list; Admin reads all.',
                'write_policy' => 'System logs joining and leaving of video room.'
            ],
            'video_interviews' => [
                'rls_enabled' => true,
                'owner_column' => 'applicant_id',
                'tenant_column' => 'recruiter_id',
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter', 'jobseeker'],
                'write_roles' => ['admin', 'recruiter'],
                'read_policy' => 'Invited applicant and organizing recruiter read video interview session; Admin reads all.',
                'write_policy' => 'Organizing recruiter creates and updates session state; Admin moderates.'
            ],

            // ==========================================
            // 7. Messaging, Inbox & Social (7)
            // ==========================================
            'conversations' => [
                'rls_enabled' => true,
                'owner_column' => 'seeker_id',
                'tenant_column' => 'recruiter_id',
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter', 'jobseeker'],
                'write_roles' => ['admin', 'recruiter', 'jobseeker'],
                'read_policy' => 'Strictly limited to participants (seeker_id = actor.id OR recruiter_id = actor.id); Admin audit read.',
                'write_policy' => 'Participants can archive or delete conversation from their own inbox.'
            ],
            'messages' => [
                'rls_enabled' => true,
                'owner_column' => 'sender_id',
                'tenant_column' => 'conversation_id',
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter', 'jobseeker'],
                'write_roles' => ['admin', 'recruiter', 'jobseeker'],
                'read_policy' => 'Participants of parent conversation read messages; Admin audit read; Unauthorized third-parties blocked.',
                'write_policy' => 'Authenticated sender (sender_id = actor.id) inserts message into conversation.'
            ],
            'communities' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => true,
                'status_column' => 'is_active',
                'access_roles' => ['admin', 'recruiter', 'jobseeker', 'guest'],
                'write_roles' => ['admin'],
                'read_policy' => 'Public and members read active communities; Admin reads all.',
                'write_policy' => 'Admin creates/moderates communities.'
            ],
            'community_members' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => 'community_id',
                'public_read' => true,
                'access_roles' => ['admin', 'recruiter', 'jobseeker', 'guest'],
                'write_roles' => ['admin', 'recruiter', 'jobseeker'],
                'read_policy' => 'Members and public view community roster; Admin reads all.',
                'write_policy' => 'User joins or leaves community (user_id = actor.id).'
            ],
            'community_posts' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => 'community_id',
                'public_read' => true,
                'access_roles' => ['admin', 'recruiter', 'jobseeker', 'guest'],
                'write_roles' => ['admin', 'recruiter', 'jobseeker'],
                'read_policy' => 'Public and community members read published posts; Admin reads all.',
                'write_policy' => 'Author creates/edits own post (user_id = actor.id); Admin moderates/deletes.'
            ],
            'community_replies' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => 'post_id',
                'public_read' => true,
                'access_roles' => ['admin', 'recruiter', 'jobseeker', 'guest'],
                'write_roles' => ['admin', 'recruiter', 'jobseeker'],
                'read_policy' => 'Public and community members read post replies; Admin reads all.',
                'write_policy' => 'Author creates/edits own reply (user_id = actor.id); Admin moderates/deletes.'
            ],
            'community_likes' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => null,
                'public_read' => true,
                'access_roles' => ['admin', 'recruiter', 'jobseeker'],
                'write_roles' => ['admin', 'recruiter', 'jobseeker'],
                'read_policy' => 'Public reads like totals; User reads own likes; Admin reads all.',
                'write_policy' => 'User likes or unlikes post/reply (user_id = actor.id).'
            ],

            // ==========================================
            // 8. Subscriptions, Payments & Ads (11)
            // ==========================================
            'subscription_plans' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => true,
                'status_column' => 'is_active',
                'access_roles' => ['admin', 'recruiter', 'jobseeker', 'guest'],
                'write_roles' => ['admin'],
                'read_policy' => 'Public reads active pricing tiers; Admin reads all.',
                'write_policy' => 'Admin only: Manages subscription plan packages and pricing.'
            ],
            'user_subscriptions' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => 'company_id',
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'Subscriber reads own active plan (user_id = actor.id); Admin reads all.',
                'write_policy' => 'Payment gateway activates/cancels plans; Admin manages quotas.'
            ],
            'payments' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'Payer reads own transactions and invoices (user_id = actor.id); Admin reads all.',
                'write_policy' => 'Payment gateway webhook records payments; Admin processes verified refunds.'
            ],
            'coupons' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => true,
                'status_column' => 'is_active',
                'access_roles' => ['admin', 'recruiter', 'jobseeker', 'guest'],
                'write_roles' => ['admin'],
                'read_policy' => 'Users validate active coupon codes at checkout; Admin reads all.',
                'write_policy' => 'Admin only: Creates and modifies promotional discount coupons.'
            ],
            'addon_packages' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => true,
                'access_roles' => ['admin', 'recruiter', 'guest'],
                'write_roles' => ['admin'],
                'read_policy' => 'Recruiters and public browse available add-on packages; Admin reads all.',
                'write_policy' => 'Admin only: Configures add-on packages.'
            ],
            'ad_packages' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => true,
                'access_roles' => ['admin', 'recruiter', 'guest'],
                'write_roles' => ['admin'],
                'read_policy' => 'Advertisers and public browse ad placement tiers; Admin reads all.',
                'write_policy' => 'Admin only: Configures advertising packages.'
            ],
            'ad_placements' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => true,
                'access_roles' => ['admin', 'recruiter', 'guest'],
                'write_roles' => ['admin'],
                'read_policy' => 'Public and advertisers view ad slot definitions; Admin reads all.',
                'write_policy' => 'Admin only: Configures ad slot positions.'
            ],
            'ad_bookings' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter'],
                'write_roles' => ['admin', 'recruiter'],
                'read_policy' => 'Advertiser reads own booking orders (user_id = actor.id); Admin reads all.',
                'write_policy' => 'Advertiser creates booking; Admin approves or requests changes.'
            ],
            'ads' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => null,
                'public_read' => true,
                'status_column' => 'status',
                'access_roles' => ['admin', 'recruiter', 'jobseeker', 'guest'],
                'write_roles' => ['admin', 'recruiter'],
                'read_policy' => 'Public reads active running ads; Advertiser reads own campaign ads; Admin reads all.',
                'write_policy' => 'Advertiser creates/modifies own ads; Admin reviews, pauses, or rejects.'
            ],
            'ad_analytics_daily' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'Advertiser views impressions/clicks for own ads (user_id = actor.id); Admin views all.',
                'write_policy' => 'System tracker increments impressions/clicks daily.'
            ],
            'ad_blocked_dates' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => true,
                'access_roles' => ['admin', 'recruiter', 'guest'],
                'write_roles' => ['admin'],
                'read_policy' => 'Advertisers check slot availability during checkout; Admin reads all.',
                'write_policy' => 'Admin blocks calendar dates for exclusive campaigns.'
            ],
            'ad_status_history' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => 'ad_id',
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'Advertiser reviews campaign status audit trail; Admin reads all.',
                'write_policy' => 'System logs campaign status transitions.'
            ],

            // ==========================================
            // 9. Skill Assessments & Anti-Cheat (3)
            // ==========================================
            'skill_assessments' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => true,
                'status_column' => 'is_active',
                'access_roles' => ['admin', 'jobseeker', 'guest'],
                'write_roles' => ['admin'],
                'read_policy' => 'Public and jobseekers browse active skill tests; Admin reads all.',
                'write_policy' => 'Admin only: Configures assessment categories, time limits, and passing thresholds.'
            ],
            'assessment_questions' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin', 'jobseeker'],
                'write_roles' => ['admin'],
                'read_policy' => 'Candidate reads questions only within active authorized attempt token; Admin reads all.',
                'write_policy' => 'Admin only: Creates and maintains authoritative question bank.'
            ],
            'assessment_attempts' => [
                'rls_enabled' => true,
                'owner_column' => 'jobseeker_id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin', 'jobseeker'],
                'write_roles' => ['admin', 'jobseeker', 'system'],
                'read_policy' => 'Candidate reads own assessment test scores (jobseeker_id = actor.id); Admin reads all.',
                'write_policy' => 'Candidate initiates attempt; Server-side grader evaluates and locks final score.'
            ],

            // ==========================================
            // 10. Notifications & Messaging (6)
            // ==========================================
            'notifications' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter', 'jobseeker'],
                'write_roles' => ['admin', 'recruiter', 'jobseeker', 'system'],
                'read_policy' => 'Strictly isolated to recipient (user_id = actor.id); Admin audit read.',
                'write_policy' => 'System/Admin dispatches notification; Recipient can mark read or clear.'
            ],
            'contact_messages' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin', 'guest', 'jobseeker', 'recruiter'],
                'read_policy' => 'Admin only: Support team reviews incoming contact requests.',
                'write_policy' => 'Public guest or authenticated user submits support ticket via contact form.'
            ],
            'chatbot_feedback' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin', 'guest', 'jobseeker', 'recruiter'],
                'read_policy' => 'Admin only: Reviews AI response ratings and user suggestions.',
                'write_policy' => 'End user submits thumbs up/down and feedback comments.'
            ],
            'email_campaigns' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin'],
                'read_policy' => 'Admin only: Email campaign marketing performance dashboard.',
                'write_policy' => 'Admin only: Creates and executes scheduled outreach campaigns.'
            ],
            'email_queue' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'Admin and queue recovery worker inspect pending emails.',
                'write_policy' => 'System mailer pushes notifications to queue.'
            ],
            'email_suppressions' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'Admin only: Inspects bounced, complained, and manually suppressed email addresses.',
                'write_policy' => 'System email webhook/cron and Admin record email delivery suppressions.'
            ],
            'email_templates' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin'],
                'read_policy' => 'Admin only: Email layout definitions.',
                'write_policy' => 'Admin only: Edits system transactional email templates.'
            ],

            // ==========================================
            // 11. Content, CMS & Localization (12)
            // ==========================================
            'blogs' => [
                'rls_enabled' => true,
                'owner_column' => 'author_id',
                'tenant_column' => null,
                'public_read' => true,
                'status_column' => 'is_published',
                'access_roles' => ['admin', 'recruiter', 'jobseeker', 'guest'],
                'write_roles' => ['admin'],
                'read_policy' => 'Public reads published career articles; Admin reads drafts and manages articles.',
                'write_policy' => 'Admin only: Publishes, updates, or deletes blog articles.'
            ],
            'blog_categories' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => true,
                'access_roles' => ['admin', 'recruiter', 'jobseeker', 'guest'],
                'write_roles' => ['admin'],
                'read_policy' => 'Public reads blog topic categories; Admin reads all.',
                'write_policy' => 'Admin only: Manages article taxonomy.'
            ],
            'blog_comments' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => null,
                'public_read' => true,
                'status_column' => 'status',
                'access_roles' => ['admin', 'recruiter', 'jobseeker', 'guest'],
                'write_roles' => ['admin', 'recruiter', 'jobseeker', 'guest'],
                'read_policy' => 'Public can read approved comments (status = "approved"); Authors can read own comments; Admin reads all.',
                'write_policy' => 'Authenticated users and verified guests can insert comments with bot check; Authors can delete own comments; Admin moderates.'
            ],
            'faqs' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => true,
                'status_column' => 'is_active',
                'access_roles' => ['admin', 'recruiter', 'jobseeker', 'guest'],
                'write_roles' => ['admin'],
                'read_policy' => 'Public reads active support FAQs; Admin reads all.',
                'write_policy' => 'Admin only: Creates and modifies FAQ entries.'
            ],
            'faq_categories' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => true,
                'access_roles' => ['admin', 'recruiter', 'jobseeker', 'guest'],
                'write_roles' => ['admin'],
                'read_policy' => 'Public reads support categories; Admin reads all.',
                'write_policy' => 'Admin only: Manages FAQ taxonomy.'
            ],
            'pages' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => true,
                'status_column' => 'is_active',
                'access_roles' => ['admin', 'recruiter', 'jobseeker', 'guest'],
                'write_roles' => ['admin'],
                'read_policy' => 'Public reads published custom pages (terms, privacy, about); Admin reads all.',
                'write_policy' => 'Admin only: Creates and edits custom CMS pages.'
            ],
            'menus' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => true,
                'access_roles' => ['admin', 'recruiter', 'jobseeker', 'guest'],
                'write_roles' => ['admin'],
                'read_policy' => 'Public reads navigation links; Admin reads all.',
                'write_policy' => 'Admin only: Configures header and footer navigation menus.'
            ],
            'job_categories' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => true,
                'access_roles' => ['admin', 'recruiter', 'jobseeker', 'guest'],
                'write_roles' => ['admin'],
                'read_policy' => 'Public reads job industry classifications; Admin reads all.',
                'write_policy' => 'Admin only: Configures industry taxonomy.'
            ],
            'countries' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => true,
                'access_roles' => ['admin', 'recruiter', 'jobseeker', 'guest'],
                'write_roles' => ['admin'],
                'read_policy' => 'Public reads countries reference data; Admin reads all.',
                'write_policy' => 'Admin only: Manages country master list.'
            ],
            'states' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => true,
                'access_roles' => ['admin', 'recruiter', 'jobseeker', 'guest'],
                'write_roles' => ['admin'],
                'read_policy' => 'Public reads state/province reference data; Admin reads all.',
                'write_policy' => 'Admin only: Manages state master list.'
            ],
            'districts' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => true,
                'access_roles' => ['admin', 'recruiter', 'jobseeker', 'guest'],
                'write_roles' => ['admin'],
                'read_policy' => 'Public reads district administrative units; Admin reads all.',
                'write_policy' => 'Admin only: Manages district master list.'
            ],
            'talukas' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => true,
                'access_roles' => ['admin', 'recruiter', 'jobseeker', 'guest'],
                'write_roles' => ['admin'],
                'read_policy' => 'Public reads taluka/subdistrict reference data; Admin reads all.',
                'write_policy' => 'Admin only: Manages taluka master list.'
            ],
            'villages' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => true,
                'access_roles' => ['admin', 'recruiter', 'jobseeker', 'guest'],
                'write_roles' => ['admin'],
                'read_policy' => 'Public reads village and PIN code mappings; Admin reads all.',
                'write_policy' => 'Admin only: Manages village data.'
            ],
            'translations' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => true,
                'access_roles' => ['admin', 'recruiter', 'jobseeker', 'guest'],
                'write_roles' => ['admin'],
                'read_policy' => 'Public reads localization strings; Admin reads all.',
                'write_policy' => 'Admin only: Manages multi-language translation dictionaries.'
            ],

            // ==========================================
            // 12. SEO Engine & Search Console (14)
            // ==========================================
            'seo_404_logs' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'Admin only: Reviews detected 404 dead links and 301 redirection rules.',
                'write_policy' => 'Router logs 404 events; Admin configures 301 redirects.'
            ],
            'seo_audit_issues' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'Admin only: SEO health audit findings.',
                'write_policy' => 'SEO audit engine records issues; Admin marks resolved.'
            ],
            'seo_audit_runs' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'Admin only: SEO audit batch logs.',
                'write_policy' => 'Audit daemon records batch runs.'
            ],
            'seo_automation_jobs' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'Admin only: Background SEO automation jobs.',
                'write_policy' => 'System cron schedules and updates job status.'
            ],
            'seo_competitors' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin'],
                'read_policy' => 'Admin only: Competitor search performance monitoring.',
                'write_policy' => 'Admin only: Adds or removes competitor domains.'
            ],
            'seo_indexing_logs' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'Admin only: Search engine ping and IndexNow delivery logs.',
                'write_policy' => 'SeoService logs responses from Google, Bing, Yandex, IndexNow.'
            ],
            'seo_indexing_queue' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'Admin and index dispatcher inspect pending URLs.',
                'write_policy' => 'System inserts newly published job/blog URLs.'
            ],
            'seo_integrations' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin'],
                'read_policy' => 'Admin only: Google Search Console and Bing Webmaster API credentials.',
                'write_policy' => 'Admin only: Stores OAuth credentials and IndexNow keys.'
            ],
            'seo_keywords' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin'],
                'read_policy' => 'Admin only: Targeted search ranking keywords.',
                'write_policy' => 'Admin only: Manages keyword list.'
            ],
            'seo_local_business' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => true,
                'access_roles' => ['admin', 'guest', 'jobseeker', 'recruiter'],
                'write_roles' => ['admin'],
                'read_policy' => 'Public reads local business schema markup; Admin reads all.',
                'write_policy' => 'Admin only: Configures local business NAP (Name, Address, Phone).'
            ],
            'seo_notifications' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'Admin only: SEO ranking drop alerts and crawl anomaly notifications.',
                'write_policy' => 'SEO audit daemon generates alerts.'
            ],
            'seo_page_metadata' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => true,
                'access_roles' => ['admin', 'guest', 'jobseeker', 'recruiter'],
                'write_roles' => ['admin'],
                'read_policy' => 'Public reads meta titles, descriptions, and OpenGraph tags; Admin reads all.',
                'write_policy' => 'Admin only: Customizes per-route SEO tags.'
            ],
            'seo_performance_reports' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'Admin only: Search engine impression and click-through reports.',
                'write_policy' => 'System fetches and persists Google Search Console metrics.'
            ],
            'seo_schema_settings' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => true,
                'access_roles' => ['admin', 'guest', 'jobseeker', 'recruiter'],
                'write_roles' => ['admin'],
                'read_policy' => 'Public reads structured data (JSON-LD) configuration; Admin reads all.',
                'write_policy' => 'Admin only: Configures Schema.org JobPosting, Organization, and FAQPage.'
            ],

            // ==========================================
            // 13. System, Logs & Infrastructure (13)
            // ==========================================
            'activity_log' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'Admin only: System audit trail for security and regulatory compliance.',
                'write_policy' => 'System helpers (logActivity) insert records on mutations.'
            ],
            'automation_funnels' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin'],
                'read_policy' => 'Admin only: Email sequence automations and onboarding funnels.',
                'write_policy' => 'Admin only: Configures funnel trigger conditions.'
            ],
            'bulk_import_batches' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin'],
                'read_policy' => 'Admin only: Tracks mass job import batch status.',
                'write_policy' => 'Admin only: Submits and runs bulk imports.'
            ],
            'bulk_import_urls' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin'],
                'read_policy' => 'Admin only: URLs queued for bulk scraping and import.',
                'write_policy' => 'Admin only: Inserts and moderates bulk URLs.'
            ],
            'fraud_reports' => [
                'rls_enabled' => true,
                'owner_column' => 'reporter_user_id',
                'tenant_column' => 'reported_company_id',
                'public_read' => false,
                'access_roles' => ['admin', 'jobseeker', 'recruiter'],
                'write_roles' => ['admin', 'jobseeker', 'recruiter'],
                'read_policy' => 'Reporter can read status of own report; Scoped Admin can read tenant reports; Super Admin reads all.',
                'write_policy' => 'Authenticated user submits fraud report; Admin reviews and resolves.'
            ],
            'idempotency_keys' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'System only: Validates unique request keys to prevent duplicate payments.',
                'write_policy' => 'Payment controller logs transaction idempotency keys.'
            ],
            'migration_history' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'Admin only: Authoritative schema versioning ledger.',
                'write_policy' => 'Migration runner records executed database migrations.'
            ],
            'migrations' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'Admin only: Legacy migration tracker.',
                'write_policy' => 'Migration runner records completed migrations.'
            ],
            'moderation_logs' => [
                'rls_enabled' => true,
                'owner_column' => 'uploader_user_id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin'],
                'read_policy' => 'Admin only: Audit log of approvals, rejections, suspensions, and changes.',
                'write_policy' => 'Admin controllers record moderation decisions.'
            ],
            'optimized_images' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'Admin and media scanner check WebP compression metadata.',
                'write_policy' => 'Image optimizer records converted file hashes.'
            ],
            'site_settings' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => true,
                'access_roles' => ['admin', 'recruiter', 'jobseeker', 'guest'],
                'write_roles' => ['admin'],
                'read_policy' => 'Public reads safe settings (site_name, currency); Admin reads and manages all.',
                'write_policy' => 'Super Admin only: Modifies system configuration parameters.'
            ],
            'system_updates' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin'],
                'read_policy' => 'Admin only: System maintenance announcements and update notices.',
                'write_policy' => 'Super Admin only: Posts system updates.'
            ],
            'utm_conversions' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'Admin only: Marketing attribution metrics.',
                'write_policy' => 'System logs UTM campaign conversions.'
            ],
            'webhook_events' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'Admin only: Payment gateway webhook delivery payloads.',
                'write_policy' => 'Webhook controller logs incoming verified HMAC payloads.'
            ],

            // ==========================================
            // 14. Enterprise Growth, Teams & PWA Push (5)
            // ==========================================
            'company_team_members' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => 'company_id',
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter'],
                'write_roles' => ['admin', 'recruiter'],
                'read_policy' => 'Company owner/members read seats in own company; Admin reads all.',
                'write_policy' => 'Company owner/admin invites or updates seats within plan quota.'
            ],
            'credit_wallets' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin', 'jobseeker', 'recruiter'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'Owner reads own wallet balance; Admin reads all.',
                'write_policy' => 'Server-side referral & checkout wallet engine credits/debits atomically.'
            ],
            'credit_transactions' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin', 'jobseeker', 'recruiter'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'Owner reads own wallet ledger; Admin reads all.',
                'write_policy' => 'Server-side transaction ledger appends immutable credit/debit entries.'
            ],
            'referrals' => [
                'rls_enabled' => true,
                'owner_column' => 'referrer_id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin', 'jobseeker', 'recruiter'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'Referrer reads own referral invitations; Admin moderates all.',
                'write_policy' => 'System records validated signups and reward status.'
            ],
            'push_subscriptions' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin', 'jobseeker', 'recruiter'],
                'write_roles' => ['admin', 'jobseeker', 'recruiter', 'system'],
                'read_policy' => 'Owner manages own device push endpoints; Admin reads aggregates.',
                'write_policy' => 'Authenticated device registers/unregisters own Web Push subscription.'
            ],

            // ==========================================
            // 15. Row-Level Security Meta-Registry & Extended Modules (8)
            // ==========================================
            'data_import_batches' => [
                'rls_enabled' => true,
                'owner_column' => 'created_by',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin'],
                'read_policy' => 'Admin only: Reads bulk data import batch history and validation summaries.',
                'write_policy' => 'Admin only: Creates, executes, and reverts bulk data import batches.'
            ],
            'data_import_batch_items' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin'],
                'read_policy' => 'Admin only: Reads per-row bulk data import batch audit items.',
                'write_policy' => 'Admin only: Records and reverts per-row bulk data import batch items.'
            ],
            'data_import_schedules' => [
                'rls_enabled' => true,
                'owner_column' => 'created_by',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'Admin only: Reads scheduled Data Exchange import feeds and run status.',
                'write_policy' => 'Admin configures scheduled import feeds; cron worker updates execution timestamps.'
            ],
            'llm_logs' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'Admin only: Reviews AI/LLM request telemetry, token usage, and latency logs.',
                'write_policy' => 'System AI router appends execution telemetry logs.'
            ],
            'llm_providers' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin'],
                'read_policy' => 'Admin only: Reads configured LLM provider endpoints, models, and health status.',
                'write_policy' => 'Super Admin only: Configures LLM providers, API keys, and fallback order.'
            ],
            'redirects' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => true,
                'access_roles' => ['admin', 'guest', 'jobseeker', 'recruiter'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'Public router resolves 301/302 URL redirects; Admin manages all redirect rules.',
                'write_policy' => 'Admin manages redirect rules; Router increments hit counters.'
            ],
            'report_downloads' => [
                'rls_enabled' => true,
                'owner_column' => 'user_id',
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin', 'recruiter'],
                'write_roles' => ['admin', 'recruiter', 'system'],
                'read_policy' => 'Owner (Recruiter) reads own report download audit entries; Admin reads all.',
                'write_policy' => 'Recruiter and Admin export services record report download audit entries.'
            ],
            'seo_bot_visits' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'Admin only: Inspects search engine and AI crawler bot visit telemetry.',
                'write_policy' => 'System tracker logs search engine and AI crawler bot hits.'
            ],
            'rls_policies' => [
                'rls_enabled' => true,
                'owner_column' => null,
                'tenant_column' => null,
                'public_read' => false,
                'access_roles' => ['admin'],
                'write_roles' => ['admin', 'system'],
                'read_policy' => 'Admin & RLS Engine read table access policy definitions.',
                'write_policy' => 'Super Admin & RLS Engine register and update security policies.'
            ]
        ];

        return self::$policies;
    }
}
