<?php
/**
 * NexHire - Multi-Level Admin Scope & Authorization Service
 * 
 * Enforces forward-compatible role tiers, module gating, and tenant/regional
 * data isolation for administrative dashboards and operations.
 * 
 * Supported Admin Tiers:
 * - super_admin: Full unconstrained platform access (Default).
 * - finance_admin: Access to reports, billing, subscriptions, refunds. Restricted from system maintenance, settings, users.
 * - compliance_admin: Access to fraud reports, job approvals, company verifications. Restricted from financial reports and billing.
 * - support_admin: Access to contact messages, chatbot feedback, user profiles. Restricted from financial and maintenance operations.
 * - tenant_admin / scoped_admin: Scoped to specific company_id or state_id. Can only view and mutate company-owned records.
 */

class AdminScopeService {

    /**
     * Default module permissions per admin role
     */
    private const ROLE_PERMISSIONS = [
        'super_admin' => [
            'dashboard', 'reports', 'billing', 'jobs', 'users', 'companies',
            'hiring', 'fraud', 'reviews', 'system', 'maintenance', 'cms', 'settings',
            'contacts', 'chatbot', 'media', 'scrapers', 'locations', 'ads',
            'subscriptions', 'refunds', 'verification', 'seo', 'llm'
        ],
        'finance_admin' => [
            'dashboard', 'reports', 'billing', 'subscriptions', 'refunds', 'ads'
        ],
        'compliance_admin' => [
            'dashboard', 'jobs', 'companies', 'fraud', 'reviews', 'verification', 'ads'
        ],
        'moderator' => [
            'dashboard', 'jobs', 'companies', 'fraud', 'reviews', 'verification', 'ads', 'users'
        ],
        'support_admin' => [
            'dashboard', 'users', 'contacts', 'chatbot'
        ],
        'tenant_admin' => [
            'dashboard', 'jobs', 'hiring', 'fraud', 'companies', 'verification'
        ]
    ];

    /**
     * Request-level cache of persisted user tier/scope loaded from DB
     */
    private static array $dbUserScopeCache = [];

    /**
     * Clear cached DB scope for a user (call after admin governance mutation)
     */
    public static function clearUserContextCache(?int $adminId = null): void {
        if ($adminId !== null && $adminId > 0) {
            unset(self::$dbUserScopeCache[$adminId]);
        } else {
            self::$dbUserScopeCache = [];
        }
    }

    /**
     * Human-readable supported admin access tiers
     */
    public static function getSupportedTiers(): array {
        return [
            'super_admin'      => 'Super Admin (Full Unconstrained Access)',
            'finance_admin'    => 'Finance Admin (Billing, Subscriptions, Refunds, Reports, Ads)',
            'compliance_admin' => 'Compliance Admin (KYC, Companies, Jobs, Fraud, Reviews, Ads)',
            'moderator'        => 'Content & User Moderator (Users, Jobs, Companies, Fraud, Reviews)',
            'support_admin'    => 'Support Admin (Users, Contact Tickets, Chatbot Feedback)',
            'tenant_admin'     => 'Tenant / Scoped Admin (Assigned Company / State Only)',
        ];
    }

    /**
     * Default module list for a given tier
     */
    public static function getDefaultModulesForTier(string $tier): array {
        $normalized = strtolower(trim($tier));
        if ($normalized === '') {
            return self::ROLE_PERMISSIONS['super_admin'];
        }
        // Fail closed for unrecognized non-empty tiers instead of promoting to super_admin
        return self::ROLE_PERMISSIONS[$normalized] ?? self::ROLE_PERMISSIONS['support_admin'];
    }

    /**
     * Get active admin context (role, allowed modules, company_id scope, state_id scope)
     */
    public static function getAdminContext(?int $adminId = null): array {
        if ($adminId === null && class_exists('Session') && Session::has('user_id')) {
            $adminId = (int) Session::userId();
        }

        // Check if explicit test or session override exists
        $sessionRole = (class_exists('Session')) ? Session::get('admin_role') : null;
        $sessionScope = (class_exists('Session')) ? (Session::get('admin_scope') ?? []) : [];

        $dbRole = null;
        $dbUserRole = null;
        $dbScope = [];
        if (empty($sessionRole) && empty($sessionScope) && $adminId !== null && $adminId > 0 && function_exists('getDB')) {
            if (!array_key_exists($adminId, self::$dbUserScopeCache)) {
                try {
                    $db = getDB();
                    $stmt = $db->prepare("SELECT role, admin_tier, admin_scope_json FROM users WHERE id = ? LIMIT 1");
                    $stmt->execute([$adminId]);
                    $uRow = $stmt->fetch(PDO::FETCH_ASSOC);
                    $parsedScope = (!empty($uRow['admin_scope_json']) && is_string($uRow['admin_scope_json']))
                        ? (json_decode($uRow['admin_scope_json'], true) ?: [])
                        : [];
                    self::$dbUserScopeCache[$adminId] = [
                        'user_role' => !empty($uRow['role']) ? strtolower(trim((string)$uRow['role'])) : null,
                        'tier'      => !empty($uRow['admin_tier']) ? strtolower(trim((string)$uRow['admin_tier'])) : null,
                        'scope'     => is_array($parsedScope) ? $parsedScope : [],
                    ];
                } catch (\Throwable $e) {
                    \App\Core\ErrorHandler::logWarningThrowable($e, 'AdminScopeService::getAdminContext DB lookup failed');
                    self::$dbUserScopeCache[$adminId] = ['user_role' => null, 'tier' => null, 'scope' => []];
                }
            }
            $dbUserRole = self::$dbUserScopeCache[$adminId]['user_role'] ?? null;
            $dbRole = self::$dbUserScopeCache[$adminId]['tier'] ?? null;
            $dbScope = self::$dbUserScopeCache[$adminId]['scope'] ?? [];
        }

        // Fail closed immediately if the DB account is not an administrator
        if ($dbUserRole !== null && $dbUserRole !== 'admin') {
            return [
                'admin_id'        => $adminId,
                'role'            => 'restricted',
                'company_id'      => null,
                'state_id'        => null,
                'allowed_modules' => [],
                'is_super_admin'  => false,
            ];
        }

        $rawTier = strtolower(trim((string)($sessionRole ?: ($dbRole ?? ''))));
        if ($rawTier === '') {
            $role = 'super_admin';
        } elseif (isset(self::ROLE_PERMISSIONS[$rawTier])) {
            $role = $rawTier;
        } else {
            // Fail closed on unrecognized non-empty admin_tier strings
            $role = 'support_admin';
        }
        $effectiveScope = !empty($sessionScope) ? $sessionScope : $dbScope;
        $companyId = $effectiveScope['company_id'] ?? null;
        $stateId = $effectiveScope['state_id'] ?? null;
        $allowedModules = $effectiveScope['allowed_modules'] ?? self::ROLE_PERMISSIONS[$role];

        return [
            'admin_id'        => $adminId,
            'role'            => $role,
            'company_id'      => $companyId ? (int) $companyId : null,
            'state_id'        => $stateId ? (int) $stateId : null,
            'allowed_modules' => $allowedModules,
            'is_super_admin'  => ($role === 'super_admin' && empty($companyId) && empty($stateId)),
        ];
    }

    /**
     * Set temporary or session scope (for testing or delegated admin sessions)
     */
    public static function setSessionScope(string $role, array $scopeData = []): void {
        if (class_exists('Session')) {
            Session::set('admin_role', $role);
            Session::set('admin_scope', $scopeData);
        }
    }

    /**
     * Clear session scope back to default
     */
    public static function clearSessionScope(): void {
        if (class_exists('Session')) {
            Session::remove('admin_role');
            Session::remove('admin_scope');
        }
    }

    /**
     * Check if active admin can access a specific administrative module
     */
    public static function canAccessModule(string $module, ?int $adminId = null): bool {
        $context = self::getAdminContext($adminId);
        if ($context['is_super_admin']) {
            return true;
        }
        return in_array($module, $context['allowed_modules'], true);
    }

    /**
     * Assert module access or fail-closed with HTTP 403 / redirect
     */
    public static function assertModuleAccess(string $module, ?int $adminId = null): bool {
        if (!self::canAccessModule($module, $adminId)) {
            $context = self::getAdminContext($adminId);
            $roleLabel = ucwords(str_replace('_', ' ', $context['role']));
            $msg = "Access Denied: {$roleLabel} does not have permission to access the '{$module}' module.";
            return self::denyAccessResponse($msg);
        }
        return true;
    }

    /**
     * Assert that the current admin holds at least one of the specified module keys.
     */
    public static function assertAnyModuleAccess(array $modules): bool {
        foreach ($modules as $mod) {
            if (self::canAccessModule((string)$mod)) {
                return true;
            }
        }
        return self::assertModuleAccess((string)($modules[0] ?? 'system'));
    }

    /**
     * Assert entity access or fail-closed with HTTP 403 / redirect
     */
    public static function assertEntityAccess(string $entity, int $entityId, ?int $adminId = null): bool {
        if (!self::canAccessEntity($entity, $entityId, $adminId)) {
            $context = self::getAdminContext($adminId);
            $roleLabel = ucwords(str_replace('_', ' ', $context['role']));
            $msg = "Access Denied: {$roleLabel} does not have permission to access or mutate {$entity} #{$entityId} outside assigned scope boundary.";
            return self::denyAccessResponse($msg);
        }
        return true;
    }

    /**
     * Emit consistent HTTP 403 JSON response or flash/redirect for denied scope checks.
     */
    private static function denyAccessResponse(string $msg): bool {
        if (!headers_sent()) {
            http_response_code(403);
        }

        if (class_exists('Session')) {
            Session::flash('error', $msg);
            Session::set('flash_error', $msg);
        }

        $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
            || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

        if ($isAjax) {
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode(['success' => false, 'error' => $msg, 'code' => 403]);
            if (!defined('IN_UNIT_TEST')) {
                exit;
            }
            return false;
        }

        if (function_exists('url') && !defined('IN_UNIT_TEST')) {
            header('Location: ' . url('/admin/dashboard'));
            exit;
        }
        return false;
    }

    /**
     * Apply scope conditions and parameters to a SQL query based on active admin context
     * 
     * Supported entities:
     * - 'jobs'
     * - 'hiring_records'
     * - 'fraud_reports'
     * - 'companies'
     */
    public static function applyScope(string $entity, array &$conditions, array &$params, string $tableAlias = ''): void {
        $context = self::getAdminContext();
        if ($context['is_super_admin']) {
            return; // No query restrictions for super_admin
        }

        $alias = $tableAlias !== '' ? rtrim($tableAlias, '.') . '.' : '';

        // Company Scope
        if (!empty($context['company_id'])) {
            $compId = (int) $context['company_id'];
            switch ($entity) {
                case 'jobs':
                    $conditions[] = "{$alias}company_id = :scope_company_id";
                    $params['scope_company_id'] = $compId;
                    break;

                case 'hiring_records':
                    $conditions[] = "{$alias}company_id = :scope_company_id";
                    $params['scope_company_id'] = $compId;
                    break;

                case 'fraud_reports':
                    $conditions[] = "({$alias}reported_company_id = :scope_company_id OR {$alias}reported_job_id IN (SELECT id FROM jobs WHERE company_id = :scope_comp_sub))";
                    $params['scope_company_id'] = $compId;
                    $params['scope_comp_sub'] = $compId;
                    break;

                case 'companies':
                    $conditions[] = "{$alias}id = :scope_company_id";
                    $params['scope_company_id'] = $compId;
                    break;
            }
        }

        // Regional Scope (state_id)
        if (!empty($context['state_id'])) {
            $stateId = (int) $context['state_id'];
            switch ($entity) {
                case 'jobs':
                    $conditions[] = "{$alias}state_id = :scope_state_id";
                    $params['scope_state_id'] = $stateId;
                    break;

                case 'companies':
                    $conditions[] = "{$alias}state_id = :scope_state_id";
                    $params['scope_state_id'] = $stateId;
                    break;
            }
        }
    }

    /**
     * Verify whether a specific entity record is within permitted admin scope
     */
    public static function canAccessEntity(string $entity, int $entityId, ?int $adminId = null): bool {
        $context = self::getAdminContext($adminId);
        if ($context['is_super_admin']) {
            return true;
        }

        if (empty($context['company_id']) && empty($context['state_id'])) {
            return true;
        }

        $db = getDB();
        switch ($entity) {
            case 'jobs':
                $stmt = $db->prepare("SELECT company_id, state_id FROM jobs WHERE id = ?");
                $stmt->execute([$entityId]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$row) return false;
                if (!empty($context['company_id']) && (int)($row['company_id'] ?? 0) !== (int)$context['company_id']) return false;
                if (!empty($context['state_id']) && (int)($row['state_id'] ?? 0) !== (int)$context['state_id']) return false;
                return true;

            case 'hiring_records':
                $stmt = $db->prepare("SELECT company_id FROM hiring_records WHERE id = ?");
                $stmt->execute([$entityId]);
                $cid = $stmt->fetchColumn();
                if ($cid === false) return false;
                if (!empty($context['company_id']) && (int)$cid !== (int)$context['company_id']) return false;
                return true;

            case 'fraud_reports':
                $stmt = $db->prepare("SELECT reported_company_id, reported_job_id FROM fraud_reports WHERE id = ?");
                $stmt->execute([$entityId]);
                $fr = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$fr) return false;
                if (!empty($context['company_id'])) {
                    $targetComp = (int)$context['company_id'];
                    if ((int)($fr['reported_company_id'] ?? 0) === $targetComp) return true;
                    if (!empty($fr['reported_job_id'])) {
                        $jobCompStmt = $db->prepare("SELECT company_id FROM jobs WHERE id = ?");
                        $jobCompStmt->execute([(int)$fr['reported_job_id']]);
                        $jobComp = (int)$jobCompStmt->fetchColumn();
                        if ($jobComp === $targetComp) return true;
                    }
                    return false;
                }
                return true;

            case 'companies':
                if (!empty($context['company_id']) && $entityId !== (int)$context['company_id']) return false;
                if (!empty($context['state_id'])) {
                    $stmt = $db->prepare("SELECT state_id FROM companies WHERE id = ?");
                    $stmt->execute([$entityId]);
                    $stateId = $stmt->fetchColumn();
                    if ($stateId !== false && (int)$stateId !== (int)$context['state_id']) return false;
                }
                return true;

            default:
                return true;
        }
    }

    /**
     * Detect active/non-deleted legacy or demo-style email accounts (never exposes passwords).
     *
     * @return array{title: string, message: string, emails: array<int, string>}|null
     */
    public static function getDemoAccountsWarning(): ?array {
        $fetch = static function (): array {
            try {
                $db = getDB();
                $stmt = $db->query("
                    SELECT LOWER(email)
                    FROM users
                    WHERE status != 'deleted'
                      AND deleted_at IS NULL
                      AND (
                          LOWER(email) IN (
                              'admin@nexhire.com', 'recruiter@nexhire.com', 'seeker@nexhire.com',
                              'demo@nexhire.com', 'demo@example.com',
                              'admin@demo.com', 'recruiter@demo.com', 'seeker@demo.com'
                          )
                          OR LOWER(email) LIKE 'demo%@%'
                          OR LOWER(email) LIKE '%@nexhire.local'
                          OR LOWER(email) LIKE '%@demo.local'
                      )
                    ORDER BY id ASC
                ");
                $rows = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
                return array_values(array_unique(array_filter(array_map('strval', $rows))));
            } catch (\Throwable $e) {
                error_log('[AdminScopeService::getDemoAccountsWarning] ' . $e->getMessage());
                return [];
            }
        };

        $emails = class_exists('Cache', false)
            ? Cache::remember('admin_demo_accounts_warning', 60, $fetch)
            : $fetch();

        if (empty($emails)) {
            return null;
        }
        return [
            'title'   => 'Demo Email Accounts Detected (' . count($emails) . ')',
            'message' => 'Active or pending user records using default demo emails were found in the database: ' . implode(', ', $emails) . '. Delete these accounts or rotate their credentials immediately.',
            'emails'  => $emails,
        ];
    }
}
