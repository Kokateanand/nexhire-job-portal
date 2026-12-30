<?php
namespace App\Services;

use PDO;
use ZipArchive;
use Exception;

/**
 * NexHire - Downloadable Report Export Service (Phase 5)
 * Universal report generation in CSV, XLSX, and PDF formats for Admin and Recruiters.
 * Enforces strict ownership-based scoping, memory-safe O(1) streaming, and RFC 4180 compliance.
 */
class ReportExportService {

    /**
     * Entry point to export a report.
     *
     * @param string $role 'admin' or 'recruiter'
     * @param string $type Report category ('financial', 'hiring', 'subscriptions', 'activity', 'applicants', 'jobs', 'billing')
     * @param string $format 'csv', 'xlsx', 'pdf', or 'print'
     * @param array $filters Query parameters (date_from, date_to, status, job_id, etc.)
     * @param int $userId Authenticated user ID
     * @return void
     */
    public static function exportReport(string $role, string $type, string $format, array $filters, int $userId): void {
        $format = strtolower(trim($format));
        if (!in_array($format, ['csv', 'xlsx', 'pdf', 'print'], true)) {
            $format = 'csv';
        }

        $type = strtolower(trim($type));
        $data = self::fetchReportData($role, $type, $filters, $userId);

        // Defense-in-depth: strip any credential/2FA/token columns from report rows before serialization
        if (!empty($data['rows']) && is_array($data['rows'])) {
            $data['rows'] = array_map(
                static fn($r) => is_array($r) ? \App\Core\Crypto::stripSensitiveExportFields($r) : $r,
                $data['rows']
            );
        }

        // Audit and log every download
        self::logDownload($userId, $role, $type, $format, $filters, count($data['rows'] ?? []));

        $brandSlug = function_exists('siteBrandSlug') ? siteBrandSlug() : 'portal';
        $filename = $brandSlug . '_' . $type . '_report_' . date('Ymd_His');

        switch ($format) {
            case 'csv':
                self::streamCsv($filename, $data['headers'], $data['rows'], $data['kpis'] ?? []);
                break;
            case 'xlsx':
                self::streamXlsx($filename, ucfirst($type) . ' Report', $data['headers'], $data['rows'], $data['kpis'] ?? []);
                break;
            case 'pdf':
                self::streamPdf($filename, $data['title'], $data['headers'], $data['rows'], $data['kpis'] ?? [], $data['subtitle'] ?? '');
                break;
            case 'print':
                self::renderPrintView($data['title'], $data['headers'], $data['rows'], $data['kpis'] ?? [], $data['subtitle'] ?? '', $data['back_url'] ?? '');
                break;
        }
        if (php_sapi_name() !== 'cli') {
            exit;
        }
    }

    /**
     * Dispatch data retrieval based on role and report type.
     */
    public static function fetchReportData(string $role, string $type, array $filters, int $userId): array {
        $db = getDB();

        // Direct dispatch to comprehensive ReportService for the 6 core domains
        if (in_array($type, ['users', 'jobs', 'recruiters', 'applications', 'activity', 'summary'], true)) {
            return ReportService::getExportData($role, $type, $filters, $userId);
        }

        if ($role === 'admin') {
            return match ($type) {
                'financial', 'revenue' => self::getAdminFinancialData($db, $filters),
                'hiring' => self::getAdminHiringData($db, $filters),
                'subscriptions' => self::getAdminSubscriptionsData($db, $filters),
                'activity_legacy' => self::getAdminActivityData($db, $filters),
                default => throw new Exception("Unsupported admin report type: {$type}")
            };
        } elseif ($role === 'recruiter') {
            return match ($type) {
                'applicants' => self::getRecruiterApplicantsData($db, $filters, $userId),
                'jobs_legacy' => self::getRecruiterJobsData($db, $filters, $userId),
                'billing' => self::getRecruiterBillingData($db, $filters, $userId),
                default => throw new Exception("Unsupported recruiter report type: {$type}")
            };
        }

        throw new Exception("Unauthorized role for report export: {$role}");
    }

    /**
     * Log every download into report_downloads and audit trail
     */
    public static function logDownload(int $userId, string $role, string $type, string $format, array $filters, int $rowCount): void {
        try {
            $db = getDB();
            $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
            $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? 'CLI/Unknown', 0, 255);
            $filtersJson = json_encode($filters, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            $stmt = $db->prepare("
                INSERT INTO report_downloads (user_id, role, report_type, format, filters_json, row_count, ip_address, user_agent, created_at)
                VALUES (:uid, :role, :type, :fmt, :filters, :cnt, :ip, :ua, NOW())
            ");
            $stmt->execute([
                'uid'     => $userId,
                'role'    => $role,
                'type'    => $type,
                'fmt'     => $format,
                'filters' => $filtersJson,
                'cnt'     => $rowCount,
                'ip'      => $ip,
                'ua'      => $ua
            ]);

            if (class_exists('App\\Services\\AuditService')) {
                AuditService::log(
                    'report.download',
                    "Exported {$type} report in {$format} format ({$rowCount} rows).",
                    'report',
                    $userId,
                    null,
                    ['type' => $type, 'format' => $format, 'row_count' => $rowCount],
                    AuditService::CATEGORY_ADMIN,
                    $userId
                );
            }
        } catch (\Throwable $e) {
            error_log("Failed to log report download: " . $e->getMessage());
        }
    }

    /**
     * Protect against CSV / Excel Formula Injection (CWE-1236)
     */
    public static function sanitizeCell(mixed $value): string {
        $str = (string)($value ?? '');
        $trimmed = ltrim($str, " \t\r\n\0\x0B");
        if ((isset($str[0]) && in_array($str[0], ['=', '+', '-', '@', "\t", "\r", "\n"], true))
            || (isset($trimmed[0]) && in_array($trimmed[0], ['=', '+', '-', '@'], true))
        ) {
            return "'" . $str;
        }
        return $str;
    }

    // =========================================================================
    // ADMIN DATA DISPATCHERS
    // =========================================================================

    public static function getAdminFinancialData(mixed $db = null, array $filters = []): array {
        if (is_array($db)) { $filters = $db; $db = null; }
        $db = $db ?? getDB();
        $where = ["1=1"];
        $params = [];

        if (!empty($filters['date_from'])) {
            $where[] = "p.created_at >= :date_from";
            $params['date_from'] = $filters['date_from'] . ' 00:00:00';
        }
        if (!empty($filters['date_to'])) {
            $where[] = "p.created_at <= :date_to";
            $params['date_to'] = $filters['date_to'] . ' 23:59:59';
        }
        if (!empty($filters['status']) && $filters['status'] !== 'all') {
            $where[] = "p.status = :status";
            $params['status'] = $filters['status'];
        }

        $whereClause = implode(" AND ", $where);

        $sql = "
            SELECT p.id, p.transaction_id, p.amount, p.currency, p.payment_method, 
                   p.status, p.refunded_amount, p.created_at,
                   u.full_name as user_name, u.email as user_email,
                   COALESCE(sp.name, 'Subscription / Boost') as item_name
            FROM payments p
            LEFT JOIN users u ON p.user_id = u.id
            LEFT JOIN user_subscriptions us ON p.subscription_id = us.id
            LEFT JOIN subscription_plans sp ON us.plan_id = sp.id
            WHERE {$whereClause}
            ORDER BY p.created_at DESC
        ";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $records = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $totalRevenue = 0.0;
        $totalRefunds = 0.0;
        $successCount = 0;

        $rows = [];
        $defaultCur = function_exists('currencyCode') ? currencyCode() : 'INR';
        foreach ($records as $r) {
            $amt = (float)($r['amount'] ?? 0);
            $ref = (float)($r['refunded_amount'] ?? 0);
            if (in_array($r['status'], ['paid', 'completed', 'success', 'refunded', 'refund_pending', 'refund_failed'], true)) {
                $totalRevenue += $amt;
                $successCount++;
            }
            if ($r['status'] === 'refunded') {
                $totalRefunds += $ref > 0 ? $ref : $amt;
            } else {
                $totalRefunds += $ref;
            }

            $rows[] = [
                'tx_id'       => $r['transaction_id'] ?: '#' . $r['id'],
                'user'        => $r['user_name'] ?: 'User #' . $r['id'],
                'email'       => $r['user_email'] ?: '-',
                'item'        => $r['item_name'],
                'amount'      => number_format($amt, 2),
                'currency'    => strtoupper($r['currency'] ?: $defaultCur),
                'method'      => ucfirst(str_replace('_', ' ', $r['payment_method'] ?: 'online')),
                'status'      => ucfirst($r['status'] ?: 'pending'),
                'date'        => function_exists('formatDateTime') ? formatDateTime((string)$r['created_at']) : date('Y-m-d H:i', strtotime($r['created_at']))
            ];
        }

        return [
            'title'    => 'Financial & Revenue Analytics Report',
            'subtitle' => 'Platform Transactions, Gross Revenue, and Net Margins',
            'back_url' => url('/admin/reports'),
            'kpis'     => [
                ['label' => 'Total Transactions', 'value' => number_format(count($records))],
                ['label' => 'Gross Revenue', 'value' => function_exists('formatCurrency') ? formatCurrency($totalRevenue) : ('₹' . number_format($totalRevenue, 2))],
                ['label' => 'Total Refunds', 'value' => function_exists('formatCurrency') ? formatCurrency($totalRefunds) : ('₹' . number_format($totalRefunds, 2))],
                ['label' => 'Net Profit', 'value' => function_exists('formatCurrency') ? formatCurrency(max(0.0, $totalRevenue - $totalRefunds)) : ('₹' . number_format(max(0.0, $totalRevenue - $totalRefunds), 2))],
            ],
            'headers'  => ['Transaction ID', 'Customer Name', 'Email Address', 'Plan / Item', 'Amount', 'Currency', 'Payment Method', 'Status', 'Date / Time'],
            'rows'     => $rows
        ];
    }

    public static function getAdminHiringData(mixed $db = null, array $filters = []): array {
        if (is_array($db)) { $filters = $db; $db = null; }
        $db = $db ?? getDB();
        $where = ["j.status != 'deleted'"];
        $params = [];

        if (!empty($filters['date_from'])) {
            $where[] = "j.created_at >= :date_from";
            $params['date_from'] = $filters['date_from'] . ' 00:00:00';
        }
        if (!empty($filters['date_to'])) {
            $where[] = "j.created_at <= :date_to";
            $params['date_to'] = $filters['date_to'] . ' 23:59:59';
        }
        if (!empty($filters['category_id']) && $filters['category_id'] !== 'all') {
            $where[] = "j.category_id = :category_id";
            $params['category_id'] = (int)$filters['category_id'];
        }

        $whereClause = implode(" AND ", $where);

        $sql = "
            SELECT j.id, j.title, j.city, j.work_type, j.status, j.created_at,
                   COALESCE(c.name, j.client_company_name, 'Direct Employer') as company_name,
                   COALESCE(jc.name, 'General') as category_name,
                   (SELECT COUNT(*) FROM job_applications ja WHERE ja.job_id = j.id) as total_applications,
                   (SELECT COUNT(*) FROM job_applications ja WHERE ja.job_id = j.id AND ja.status = 'shortlisted') as total_shortlisted,
                   (SELECT COUNT(*) FROM job_applications ja WHERE ja.job_id = j.id AND ja.status = 'hired') as total_hired
            FROM jobs j
            LEFT JOIN companies c ON j.company_id = c.id
            LEFT JOIN job_categories jc ON j.category_id = jc.id
            WHERE {$whereClause}
            ORDER BY j.created_at DESC
        ";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $records = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $totJobs = count($records);
        $activeJobs = 0;
        $totApps = 0;
        $totHires = 0;

        $rows = [];
        foreach ($records as $r) {
            if ($r['status'] === 'active') $activeJobs++;
            $totApps += (int)$r['total_applications'];
            $totHires += (int)$r['total_hired'];

            $rows[] = [
                'id'           => '#' . $r['id'],
                'title'        => $r['title'],
                'category'     => $r['category_name'],
                'company'      => $r['company_name'],
                'location'     => $r['city'] ?: 'Flexible',
                'work_type'    => ucfirst(str_replace('_', ' ', $r['work_type'] ?: 'full_time')),
                'applications' => (int)$r['total_applications'],
                'shortlisted'  => (int)$r['total_shortlisted'],
                'hired'        => (int)$r['total_hired'],
                'status'       => ucfirst($r['status']),
                'date'         => function_exists('formatDate') ? formatDate((string)$r['created_at']) : date('Y-m-d', strtotime($r['created_at']))
            ];
        }

        return [
            'title'    => 'Platform Hiring & Application Statistics Report',
            'subtitle' => 'Job Postings, Application Pipelines, and Placement Metrics',
            'back_url' => url('/admin/hiring-reports'),
            'kpis'     => [
                ['label' => 'Total Jobs Posted', 'value' => number_format($totJobs)],
                ['label' => 'Active Postings', 'value' => number_format($activeJobs)],
                ['label' => 'Total Applications', 'value' => number_format($totApps)],
                ['label' => 'Confirmed Hires', 'value' => number_format($totHires)],
            ],
            'headers'  => ['Job ID', 'Job Title', 'Category', 'Company / Employer', 'Location', 'Work Type', 'Applications', 'Shortlisted', 'Hired', 'Status', 'Posted Date'],
            'rows'     => $rows
        ];
    }

    public static function getAdminSubscriptionsData(mixed $db = null, array $filters = []): array {
        if (is_array($db)) { $filters = $db; $db = null; }
        $db = $db ?? getDB();
        $where = ["1=1"];
        $params = [];

        if (!empty($filters['status']) && $filters['status'] !== 'all') {
            $where[] = "us.status = :status";
            $params['status'] = $filters['status'];
        }

        $whereClause = implode(" AND ", $where);

        $sql = "
            SELECT us.id, us.plan_name, us.plan_price, us.job_post_limit, us.resume_view_limit,
                   us.starts_at, us.ends_at, us.status, us.auto_renew, us.created_at,
                   u.full_name as recruiter_name, u.email as recruiter_email,
                   COALESCE(c.name, 'Independent Recruiter') as company_name
            FROM user_subscriptions us
            LEFT JOIN users u ON us.user_id = u.id
            LEFT JOIN recruiter_profiles rp ON u.id = rp.user_id
            LEFT JOIN companies c ON rp.company_id = c.id
            WHERE {$whereClause}
            ORDER BY us.created_at DESC
        ";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $records = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $totalValue = 0.0;
        $activeCount = 0;
        $rows = [];

        foreach ($records as $r) {
            $price = (float)($r['plan_price'] ?? 0);
            $totalValue += $price;
            if ($r['status'] === 'active') $activeCount++;

            $rows[] = [
                'id'         => '#' . $r['id'],
                'recruiter'  => $r['recruiter_name'] ?: 'Recruiter #' . $r['id'],
                'company'    => $r['company_name'],
                'email'      => $r['recruiter_email'] ?: '-',
                'plan'       => $r['plan_name'] ?: 'Standard',
                'price'      => function_exists('formatCurrency') ? formatCurrency($price) : ('₹' . number_format($price, 2)),
                'job_limit'  => $r['job_post_limit'],
                'cv_limit'   => $r['resume_view_limit'],
                'starts_at'  => $r['starts_at'] ? (function_exists('formatDate') ? formatDate((string)$r['starts_at']) : date('Y-m-d', strtotime($r['starts_at']))) : '-',
                'ends_at'    => $r['ends_at'] ? (function_exists('formatDate') ? formatDate((string)$r['ends_at']) : date('Y-m-d', strtotime($r['ends_at']))) : '-',
                'auto_renew' => $r['auto_renew'] ? 'Yes' : 'No',
                'status'     => ucfirst($r['status'])
            ];
        }

        return [
            'title'    => 'Subscription Plans & Revenue Report',
            'subtitle' => 'Active Subscriptions, Quota Allocations, and Renewal Status',
            'back_url' => url('/admin/subscriptions'),
            'kpis'     => [
                ['label' => 'Total Subscriptions', 'value' => number_format(count($records))],
                ['label' => 'Active Plans', 'value' => number_format($activeCount)],
                ['label' => 'Gross Billed', 'value' => function_exists('formatCurrency') ? formatCurrency($totalValue) : ('₹' . number_format($totalValue, 2))],
            ],
            'headers'  => ['Sub ID', 'Recruiter Name', 'Company', 'Email', 'Plan Name', 'Price', 'Job Limit', 'CV Limit', 'Start Date', 'Expiry Date', 'Auto Renew', 'Status'],
            'rows'     => $rows
        ];
    }

    public static function getAdminActivityData(mixed $db = null, array $filters = []): array {
        if (is_array($db)) { $filters = $db; $db = null; }
        $db = $db ?? getDB();
        $where = ["1=1"];
        $params = [];

        if (!empty($filters['filter']) && $filters['filter'] !== 'all') {
            if ($filters['filter'] === 'security' || $filters['filter'] === '403') {
                $where[] = "(al.action LIKE 'access_denied%' OR al.action LIKE '%blocked%' OR al.action LIKE '%403%')";
            } elseif ($filters['filter'] === 'admin') {
                $where[] = "(al.actor_role = 'admin' OR al.action LIKE 'admin_%')";
            } elseif ($filters['filter'] === 'auth') {
                $where[] = "(al.action LIKE '%login%' OR al.action LIKE '%logout%' OR al.action LIKE '%auth%')";
            } elseif ($filters['filter'] === 'billing') {
                $where[] = "(al.category = 'billing' OR al.action LIKE '%payment%' OR al.action LIKE '%subscription%')";
            }
        }

        if (!empty($filters['q'])) {
            $where[] = "(al.description LIKE :q OR al.actor_email LIKE :q OR al.action LIKE :q OR al.ip_address LIKE :q)";
            $params['q'] = '%' . trim($filters['q']) . '%';
        }

        if (!empty($filters['date_from'])) {
            $where[] = "al.created_at >= :date_from";
            $params['date_from'] = $filters['date_from'] . ' 00:00:00';
        }
        if (!empty($filters['date_to'])) {
            $where[] = "al.created_at <= :date_to";
            $params['date_to'] = $filters['date_to'] . ' 23:59:59';
        }

        $whereClause = implode(" AND ", $where);

        $sql = "
            SELECT al.id, al.created_at, al.actor_email, al.actor_role, al.action, 
                   al.category, al.description, al.ip_address,
                   COALESCE(u.full_name, al.actor_email, 'System') as actor_name
            FROM activity_log al
            LEFT JOIN users u ON al.user_id = u.id
            WHERE {$whereClause}
            ORDER BY al.created_at DESC
            LIMIT 500
        ";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $records = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $denialsCount = 0;
        $rows = [];

        foreach ($records as $r) {
            if (str_contains($r['action'], 'access_denied') || str_contains($r['action'], '403')) {
                $denialsCount++;
            }

            $rows[] = [
                'id'          => '#' . $r['id'],
                'timestamp'   => function_exists('formatDateTime') ? formatDateTime((string)$r['created_at']) : date('Y-m-d H:i:s', strtotime($r['created_at'])),
                'actor'       => $r['actor_name'],
                'role'        => ucfirst($r['actor_role'] ?: 'System'),
                'action'      => $r['action'],
                'category'    => ucfirst($r['category'] ?: 'General'),
                'description' => $r['description'] ?: '-',
                'ip_address'  => $r['ip_address'] ?: '-'
            ];
        }

        return [
            'title'    => 'Platform Security & Audit Log Report',
            'subtitle' => 'Authentication Events, Administrative Mutations, and Security Denials',
            'back_url' => url('/admin/activity-log'),
            'kpis'     => [
                ['label' => 'Total Logged Events', 'value' => number_format(count($records))],
                ['label' => 'Security / 403 Denials', 'value' => number_format($denialsCount)],
            ],
            'headers'  => ['Log ID', 'Timestamp', 'Actor Name', 'Role', 'Action', 'Category', 'Description', 'IP Address'],
            'rows'     => $rows
        ];
    }

    // =========================================================================
    // RECRUITER DATA DISPATCHERS (STRICT OWNERSHIP SCOPING)
    // =========================================================================

    public static function getRecruiterApplicantsData(mixed $db = null, mixed $filters = [], int $recruiterId = 0): array {
        if (is_array($db)) {
            $recruiterId = !empty($filters) && is_numeric($filters) ? (int)$filters : $recruiterId;
            $filters = $db;
            $db = null;
        }
        $db = $db ?? getDB();
        // Enforce ownership/company team scoping (A13-BUG-02)
        $accessibleCompanyId = class_exists('TeamAccessService') ? TeamAccessService::getAccessibleCompanyId($recruiterId) : 0;
        if ($accessibleCompanyId > 0) {
            $where = ["(j.recruiter_id = :recruiter_id OR j.company_id = :company_id)"];
            $params = ['recruiter_id' => $recruiterId, 'company_id' => $accessibleCompanyId];
        } else {
            $where = ["j.recruiter_id = :recruiter_id"];
            $params = ['recruiter_id' => $recruiterId];
        }

        if (!empty($filters['job_id'])) {
            $where[] = "ja.job_id = :job_id";
            $params['job_id'] = (int)$filters['job_id'];
        }

        if (!empty($filters['status']) && $filters['status'] !== 'all') {
            $where[] = "ja.status = :status";
            $params['status'] = $filters['status'];
        }

        $where[] = "ja.deleted_at IS NULL";
        $where[] = "j.deleted_at IS NULL";
        $whereClause = implode(" AND ", $where);

        $sql = "
            SELECT ja.id, ja.status, ja.applied_at, ja.rating, ja.recruiter_notes,
                   j.title as job_title,
                   u.full_name as candidate_name, u.email as candidate_email, u.mobile as candidate_phone,
                   jsp.profile_headline, jsp.total_experience_years
            FROM job_applications ja
            INNER JOIN jobs j ON ja.job_id = j.id
            LEFT JOIN users u ON ja.jobseeker_id = u.id
            LEFT JOIN jobseeker_profiles jsp ON u.id = jsp.user_id
            WHERE {$whereClause}
            ORDER BY ja.applied_at DESC
        ";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $records = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $totApps = count($records);
        $shortlisted = 0;
        $hired = 0;
        $rows = [];

        foreach ($records as $r) {
            if (!empty($r['candidate_phone']) && is_string($r['candidate_phone'])) {
                $r['candidate_phone'] = \App\Core\Crypto::decryptField($r['candidate_phone'], 'users.mobile', false);
            }
            if ($r['status'] === 'shortlisted') $shortlisted++;
            if ($r['status'] === 'hired') $hired++;

            $expYrs = !empty($r['total_experience_years']) ? $r['total_experience_years'] . ' yrs' : 'Fresher';

            $rows[] = [
                'id'            => '#' . $r['id'],
                'candidate'     => $r['candidate_name'] ?: 'Applicant #' . $r['id'],
                'email'         => $r['candidate_email'] ?: '-',
                'phone'         => $r['candidate_phone'] ?: '-',
                'job_title'     => $r['job_title'],
                'status'        => ucfirst($r['status'] ?: 'applied'),
                'experience'    => $expYrs,
                'qualification' => $r['profile_headline'] ?: '-',
                'rating'        => $r['rating'] ? $r['rating'] . ' ★' : '-',
                'applied_at'    => function_exists('formatDateTime') ? formatDateTime((string)$r['applied_at']) : date('Y-m-d H:i', strtotime($r['applied_at'])),
                'notes'         => $r['recruiter_notes'] ?: '-'
            ];
        }

        return [
            'title'    => 'Candidate Applications Report',
            'subtitle' => 'Applicant Pipeline, Screening Ratings, and Recruitment Stages',
            'back_url' => url('/recruiter/dashboard'),
            'kpis'     => [
                ['label' => 'Total Applicants', 'value' => number_format($totApps)],
                ['label' => 'Shortlisted', 'value' => number_format($shortlisted)],
                ['label' => 'Confirmed Hires', 'value' => number_format($hired)],
            ],
            'headers'  => ['App ID', 'Candidate Name', 'Email', 'Phone', 'Applied Job', 'Status', 'Experience', 'Qualification', 'Rating', 'Applied Date', 'Recruiter Notes'],
            'rows'     => $rows
        ];
    }

    public static function getRecruiterJobsData(mixed $db = null, mixed $filters = [], int $recruiterId = 0): array {
        if (is_array($db)) {
            $recruiterId = !empty($filters) && is_numeric($filters) ? (int)$filters : $recruiterId;
            $filters = $db;
            $db = null;
        }
        $db = $db ?? getDB();
        $where = ["j.recruiter_id = :recruiter_id AND j.status != 'deleted'"];
        $params = ['recruiter_id' => $recruiterId];

        if (!empty($filters['status']) && $filters['status'] !== 'all') {
            $where[] = "j.status = :status";
            $params['status'] = $filters['status'];
        }

        $whereClause = implode(" AND ", $where);

        $sql = "
            SELECT j.id, j.title, j.city, j.work_type, j.status, j.views_count, j.applications_count,
                   j.salary_min, j.salary_max, j.deadline, j.created_at,
                   COALESCE(jc.name, 'General') as category_name
            FROM jobs j
            LEFT JOIN job_categories jc ON j.category_id = jc.id
            WHERE {$whereClause}
            ORDER BY j.created_at DESC
        ";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $records = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $totJobs = count($records);
        $active = 0;
        $totViews = 0;
        $totApps = 0;
        $rows = [];

        foreach ($records as $r) {
            if ($r['status'] === 'active') $active++;
            $totViews += (int)$r['views_count'];
            $totApps += (int)$r['applications_count'];

            if ($r['salary_min'] || $r['salary_max']) {
                $salaryMinStr = function_exists('formatCurrency') ? formatCurrency((float)($r['salary_min'] ?? 0), 0) : ('₹' . number_format((float)($r['salary_min'] ?? 0)));
                $salaryMaxStr = function_exists('formatCurrency') ? formatCurrency((float)($r['salary_max'] ?? 0), 0) : ('₹' . number_format((float)($r['salary_max'] ?? 0)));
                $salary = $salaryMinStr . ' - ' . $salaryMaxStr;
            } else {
                $salary = 'Negotiable';
            }

            $rows[] = [
                'id'           => '#' . $r['id'],
                'title'        => $r['title'],
                'category'     => $r['category_name'],
                'city'         => $r['city'] ?: 'Flexible',
                'work_type'    => ucfirst(str_replace('_', ' ', $r['work_type'] ?: 'full_time')),
                'salary'       => $salary,
                'views'        => number_format((int)$r['views_count']),
                'applications' => number_format((int)$r['applications_count']),
                'status'       => ucfirst($r['status']),
                'posted_date'  => function_exists('formatDate') ? formatDate((string)$r['created_at']) : date('Y-m-d', strtotime($r['created_at'])),
                'deadline'     => $r['deadline'] ? (function_exists('formatDate') ? formatDate((string)$r['deadline']) : date('Y-m-d', strtotime($r['deadline']))) : 'Open'
            ];
        }

        return [
            'title'    => 'Employer Job Postings & Performance Report',
            'subtitle' => 'Job Views, Applicant Volumes, and Listing Statuses',
            'back_url' => url('/recruiter/jobs'),
            'kpis'     => [
                ['label' => 'Total Jobs', 'value' => number_format($totJobs)],
                ['label' => 'Active Postings', 'value' => number_format($active)],
                ['label' => 'Total Job Views', 'value' => number_format($totViews)],
                ['label' => 'Total Applications', 'value' => number_format($totApps)],
            ],
            'headers'  => ['Job ID', 'Title', 'Category', 'Location', 'Work Type', 'Salary', 'Views', 'Applications', 'Status', 'Posted Date', 'Deadline'],
            'rows'     => $rows
        ];
    }

    public static function getRecruiterBillingData(mixed $db = null, mixed $filters = [], int $recruiterId = 0): array {
        if (is_array($db)) {
            $recruiterId = !empty($filters) && is_numeric($filters) ? (int)$filters : $recruiterId;
            $filters = $db;
            $db = null;
        }
        $db = $db ?? getDB();
        $sql = "
            SELECT p.id, p.transaction_id, p.amount, p.currency, p.payment_method, 
                   p.status, p.created_at,
                   COALESCE(sp.name, 'Recruiter Quota / Boost') as plan_name
            FROM payments p
            LEFT JOIN user_subscriptions us ON p.subscription_id = us.id
            LEFT JOIN subscription_plans sp ON us.plan_id = sp.id
            WHERE p.user_id = :user_id
            ORDER BY p.created_at DESC
        ";

        $stmt = $db->prepare($sql);
        $stmt->execute(['user_id' => $recruiterId]);
        $records = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $totalSpent = 0.0;
        $rows = [];

        $defaultCur = function_exists('currencyCode') ? currencyCode() : 'INR';
        foreach ($records as $r) {
            $amt = (float)($r['amount'] ?? 0);
            if (in_array($r['status'], ['paid', 'completed', 'success', 'refund_pending', 'refund_failed'], true)) {
                $totalSpent += $amt;
            }

            $rows[] = [
                'tx_id'    => $r['transaction_id'] ?: '#' . $r['id'],
                'plan'     => $r['plan_name'],
                'amount'   => number_format($amt, 2),
                'currency' => strtoupper($r['currency'] ?: $defaultCur),
                'method'   => ucfirst(str_replace('_', ' ', $r['payment_method'] ?: 'online')),
                'status'   => ucfirst($r['status'] ?: 'pending'),
                'date'     => function_exists('formatDateTime') ? formatDateTime((string)$r['created_at']) : date('Y-m-d H:i', strtotime($r['created_at']))
            ];
        }

        return [
            'title'    => 'Recruiter Billing & Invoices Report',
            'subtitle' => 'Subscription Invoices and Payment Transaction History',
            'back_url' => url('/recruiter/billing'),
            'kpis'     => [
                ['label' => 'Total Invoices', 'value' => number_format(count($records))],
                ['label' => 'Total Invested', 'value' => function_exists('formatCurrency') ? formatCurrency($totalSpent) : ('₹' . number_format($totalSpent, 2))],
            ],
            'headers'  => ['Invoice Reference', 'Plan / Item', 'Amount', 'Currency', 'Payment Method', 'Status', 'Transaction Date'],
            'rows'     => $rows
        ];
    }

    // =========================================================================
    // EXPORT STREAMERS (CSV, XLSX, PDF, PRINT)
    // =========================================================================

    /**
     * Stream RFC 4180 compliant CSV with UTF-8 BOM.
     */
    public static function streamCsv(string $filename, array $headers, array $rows, array $kpis = []): void {
        if (php_sapi_name() !== 'cli' && ob_get_level()) ob_end_clean();

        if (!headers_sent()) {
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . rawurlencode($filename) . '.csv"');
            header('Pragma: no-cache');
            header('Expires: 0');
        }

        $out = fopen('php://output', 'w');
        // UTF-8 BOM for perfect Excel / Apple Numbers recognition
        fwrite($out, "\xEF\xBB\xBF");

        // KPI Summary Block if present
        if (!empty($kpis)) {
            fputcsv($out, ['--- SUMMARY METRICS ---']);
            foreach ($kpis as $kpi) {
                fputcsv($out, [$kpi['label'], $kpi['value']]);
            }
            fputcsv($out, []); // Blank separator line
        }

        // Table Headers
        fputcsv($out, $headers);

        // Data Rows
        foreach ($rows as $row) {
            $sanitizedRow = array_map([self::class, 'sanitizeCell'], array_values($row));
            fputcsv($out, $sanitizedRow);
        }

        fclose($out);
    }

    /**
     * Stream native OpenXML .xlsx via ZipArchive without third-party dependencies.
     */
    public static function streamXlsx(string $filename, string $sheetTitle, array $headers, array $rows, array $kpis = []): void {
        $tempZip = tempnam(sys_get_temp_dir(), 'nex_xlsx_') . '.xlsx';
        $zip = new ZipArchive();

        if ($zip->open($tempZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new Exception("Unable to initialize XLSX packaging.");
        }

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
  <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
  <Default Extension="xml" ContentType="application/xml"/>
  <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
  <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
  <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
</Types>';

        $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>';

        $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
  <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
</Relationships>';

        $cleanSheetTitle = preg_replace('/[\\\\\\/\\?\\*\\[\\]]/', '', $sheetTitle);
        $cleanSheetTitle = substr($cleanSheetTitle, 0, 31) ?: 'Report';

        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
  <sheets>
    <sheet name="' . htmlspecialchars($cleanSheetTitle, ENT_XML1, 'UTF-8') . '" sheetId="1" r:id="rId1"/>
  </sheets>
</workbook>';

        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <fonts count="3">
    <font><name val="Calibri"/><sz val="11"/><color theme="1"/></font>
    <font><b/><color rgb="FFFFFFFF"/><name val="Calibri"/><sz val="11"/></font>
    <font><b/><color rgb="FF1E293B"/><name val="Calibri"/><sz val="11"/></font>
  </fonts>
  <fills count="4">
    <fill><patternFill patternType="none"/></fill>
    <fill><patternFill patternType="gray125"/></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FF4F46E5"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFF8FAFC"/></patternFill></fill>
  </fills>
  <borders count="2">
    <border><left/><right/><top/><bottom/></border>
    <border>
      <left style="thin"><color rgb="FFE2E8F0"/></left>
      <right style="thin"><color rgb="FFE2E8F0"/></right>
      <top style="thin"><color rgb="FFE2E8F0"/></top>
      <bottom style="thin"><color rgb="FFE2E8F0"/></bottom>
    </border>
  </borders>
  <cellStyleXfs count="1">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>
  </cellStyleXfs>
  <cellXfs count="4">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
    <xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>
    <xf numFmtId="0" fontId="2" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>
    <xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>
  </cellXfs>
</styleSheet>';

        // Build worksheet XML
        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
        $sheetXml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' . "\n";
        $sheetXml .= '<sheetData>' . "\n";

        $rIndex = 1;

        // KPI summary block if present
        if (!empty($kpis)) {
            $sheetXml .= '<row r="' . $rIndex . '">' . "\n";
            $sheetXml .= '<c r="A' . $rIndex . '" s="2" t="inlineStr"><is><t>EXECUTIVE SUMMARY METRICS</t></is></c>' . "\n";
            $sheetXml .= '</row>' . "\n";
            $rIndex++;

            foreach ($kpis as $kpi) {
                $sheetXml .= '<row r="' . $rIndex . '">' . "\n";
                $sheetXml .= '<c r="A' . $rIndex . '" t="inlineStr"><is><t>' . htmlspecialchars($kpi['label'], ENT_XML1, 'UTF-8') . '</t></is></c>' . "\n";
                $sheetXml .= '<c r="B' . $rIndex . '" s="2" t="inlineStr"><is><t>' . htmlspecialchars($kpi['value'], ENT_XML1, 'UTF-8') . '</t></is></c>' . "\n";
                $sheetXml .= '</row>' . "\n";
                $rIndex++;
            }
            $rIndex++; // blank line
        }

        // Table Header
        $sheetXml .= '<row r="' . $rIndex . '">' . "\n";
        $colLetters = range('A', 'Z');
        foreach ($headers as $cIdx => $header) {
            $colName = ($cIdx < 26) ? $colLetters[$cIdx] : 'A' . $colLetters[$cIdx - 26];
            $sheetXml .= '<c r="' . $colName . $rIndex . '" s="1" t="inlineStr"><is><t>' . htmlspecialchars($header, ENT_XML1, 'UTF-8') . '</t></is></c>' . "\n";
        }
        $sheetXml .= '</row>' . "\n";
        $rIndex++;

        // Data Rows
        foreach ($rows as $row) {
            $sheetXml .= '<row r="' . $rIndex . '">' . "\n";
            $cIdx = 0;
            foreach ($row as $val) {
                $colName = ($cIdx < 26) ? $colLetters[$cIdx] : 'A' . $colLetters[$cIdx - 26];
                $valStr = (string)$val;
                if (is_numeric($val) && !str_starts_with($valStr, '0') && strlen($valStr) < 12 && !in_array($valStr[0], ['=', '+', '-', '@'], true)) {
                    $sheetXml .= '<c r="' . $colName . $rIndex . '" s="3"><v>' . $valStr . '</v></c>' . "\n";
                } else {
                    $safeStr = self::sanitizeCell($valStr);
                    $sheetXml .= '<c r="' . $colName . $rIndex . '" s="3" t="inlineStr"><is><t>' . htmlspecialchars($safeStr, ENT_XML1, 'UTF-8') . '</t></is></c>' . "\n";
                }
                $cIdx++;
            }
            $sheetXml .= '</row>' . "\n";
            $rIndex++;
        }

        $sheetXml .= '</sheetData>' . "\n";
        $sheetXml .= '</worksheet>';

        $zip->addFromString('[Content_Types].xml', $contentTypes);
        $zip->addFromString('_rels/.rels', $rels);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);
        $zip->addFromString('xl/workbook.xml', $workbook);
        $zip->addFromString('xl/styles.xml', $styles);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        if (php_sapi_name() !== 'cli' && ob_get_level()) ob_end_clean();

        if (!headers_sent()) {
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . rawurlencode($filename) . '.xlsx"');
            header('Content-Length: ' . filesize($tempZip));
            header('Pragma: no-cache');
            header('Expires: 0');
        }

        readfile($tempZip);
        nhSafeUnlink($tempZip);
    }

    /**
     * Pure-PHP binary PDF generator conforming to PDF-1.4 specification.
     */
    public static function streamPdf(string $filename, string $reportTitle, array $headers, array $rows, array $kpis = [], string $subtitle = ''): void {
        $pdf = new PurePdfBuilder();
        $pdf->generate($reportTitle, $headers, $rows, $kpis, $subtitle);
        $pdfContent = $pdf->output();

        if (php_sapi_name() !== 'cli' && ob_get_level()) ob_end_clean();

        if (!headers_sent()) {
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . rawurlencode($filename) . '.pdf"');
            header('Content-Length: ' . strlen($pdfContent));
            header('Pragma: no-cache');
            header('Expires: 0');
        }

        echo $pdfContent;
    }

    /**
     * Render high-resolution executive printable web view.
     */
    public static function renderPrintView(string $reportTitle, array $headers, array $rows, array $kpis = [], string $subtitle = '', string $backUrl = ''): void {
        ?>
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <?php $repBrand = function_exists('siteBrandName') ? siteBrandName() : 'Portal'; ?>
            <title><?= htmlspecialchars($reportTitle) ?> - <?= htmlspecialchars($repBrand) ?> Report</title>
            <?= function_exists('renderFaviconTags') ? renderFaviconTags() : '' ?>
            <?= function_exists('renderDynamicGoogleFontsLink') ? renderDynamicGoogleFontsLink(false) : '' ?>
            <?= function_exists('renderBrandThemeCssVars') ? renderBrandThemeCssVars() : '' ?>
            <style<?= class_exists(\App\Core\SecurityHeaders::class) ? \App\Core\SecurityHeaders::nonceAttr() : '' ?>>
                body {
                    font-family: var(--font-sans, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif);
                    background: #f8fafc;
                    color: #0f172a;
                    margin: 0;
                    padding: 24px;
                    font-size: 13px;
                    line-height: 1.5;
                }
                .report-wrapper {
                    max-width: 1100px;
                    margin: 0 auto;
                    background: #ffffff;
                    border: 1px solid #e2e8f0;
                    border-radius: 16px;
                    padding: 32px;
                    box-shadow: 0 4px 20px rgba(0, 0, 0, 0.05);
                }
                .report-header {
                    display: flex;
                    justify-content: space-between;
                    align-items: flex-start;
                    border-bottom: 2px solid #e2e8f0;
                    padding-bottom: 20px;
                    margin-bottom: 24px;
                }
                .brand-title {
                    font-family: var(--font-heading, sans-serif);
                    font-size: 24px;
                    font-weight: 800;
                    color: var(--primary, #4f46e5);
                    margin: 0 0 4px 0;
                    display: flex;
                    align-items: center;
                    gap: 10px;
                }
                .brand-title img.site-custom-logo { max-height: 32px; width: auto; }
                .report-title {
                    font-family: var(--font-heading, sans-serif);
                    font-size: 18px;
                    font-weight: 700;
                    color: #0f172a;
                    margin: 0 0 4px 0;
                }
                .report-subtitle {
                    font-size: 13px;
                    color: #64748b;
                    margin: 0;
                }
                .header-actions {
                    display: flex;
                    gap: 10px;
                }
                .btn-print {
                    background: var(--primary, #4f46e5);
                    color: #ffffff;
                    border: none;
                    border-radius: 8px;
                    padding: 8px 16px;
                    font-size: 13px;
                    font-weight: 600;
                    cursor: pointer;
                    display: inline-flex;
                    align-items: center;
                    gap: 6px;
                    text-decoration: none;
                }
                .btn-back {
                    background: #f1f5f9;
                    color: #334155;
                    border: 1px solid #cbd5e1;
                    border-radius: 8px;
                    padding: 8px 16px;
                    font-size: 13px;
                    font-weight: 600;
                    cursor: pointer;
                    text-decoration: none;
                }
                .kpi-grid {
                    display: grid;
                    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
                    gap: 16px;
                    margin-bottom: 24px;
                }
                .kpi-card {
                    background: #f8fafc;
                    border: 1px solid #e2e8f0;
                    border-radius: 12px;
                    padding: 16px;
                }
                .kpi-label {
                    font-size: 11px;
                    font-weight: 700;
                    text-transform: uppercase;
                    color: #64748b;
                    margin-bottom: 4px;
                }
                .kpi-value {
                    font-size: 22px;
                    font-weight: 800;
                    color: #0f172a;
                }
                .table-container {
                    overflow-x: auto;
                    border: 1px solid #e2e8f0;
                    border-radius: 12px;
                }
                table {
                    width: 100%;
                    border-collapse: collapse;
                    text-align: left;
                    font-size: 12.5px;
                }
                th {
                    background: #f1f5f9;
                    color: #334155;
                    font-weight: 700;
                    padding: 12px 14px;
                    border-bottom: 1px solid #cbd5e1;
                    white-space: nowrap;
                }
                td {
                    padding: 10px 14px;
                    border-bottom: 1px solid #f1f5f9;
                    color: #1e293b;
                }
                tr:nth-child(even) td {
                    background: #fafafa;
                }
                tr:hover td {
                    background: #f8fafc;
                }
                .report-footer {
                    margin-top: 32px;
                    padding-top: 16px;
                    border-top: 1px solid #e2e8f0;
                    display: flex;
                    justify-content: space-between;
                    font-size: 11px;
                    color: #94a3b8;
                }
                @media print {
                    body {
                        background: #ffffff;
                        padding: 0;
                    }
                    .report-wrapper {
                        border: none;
                        box-shadow: none;
                        padding: 0;
                        max-width: 100%;
                    }
                    .header-actions {
                        display: none !important;
                    }
                    @page {
                        size: A4 landscape;
                        margin: 15mm;
                    }
                }
            </style>
        </head>
        <body>
            <div class="report-wrapper">
                <div class="report-header">
                    <div>
                        <div class="brand-title"><?= function_exists('renderSiteLogo') ? renderSiteLogo('footer') : htmlspecialchars($repBrand) ?> <span>Executive Report</span></div>
                        <h1 class="report-title"><?= htmlspecialchars($reportTitle) ?></h1>
                        <?php if ($subtitle): ?>
                            <p class="report-subtitle"><?= htmlspecialchars($subtitle) ?></p>
                        <?php endif; ?>
                        <div class="report-subtitle" style="margin-top:4px;">Generated: <?= htmlspecialchars(function_exists('formatDateTime') ? formatDateTime('now') : date('d M Y H:i')) ?> (<?= htmlspecialchars(date_default_timezone_get()) ?>)</div>
                    </div>
                    <div class="header-actions">
                        <?php if ($backUrl): ?>
                            <a href="<?= htmlspecialchars($backUrl) ?>" class="btn-back">← Back</a>
                        <?php endif; ?>
                        <button type="button" class="btn-print" id="reportPrintBtn">Print / Save PDF</button>
                    </div>
                </div>

                <?php if (!empty($kpis)): ?>
                    <div class="kpi-grid">
                        <?php foreach ($kpis as $kpi): ?>
                            <div class="kpi-card">
                                <div class="kpi-label"><?= htmlspecialchars($kpi['label']) ?></div>
                                <div class="kpi-value"><?= htmlspecialchars($kpi['value']) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <?php foreach ($headers as $h): ?>
                                    <th><?= htmlspecialchars($h) ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($rows)): ?>
                                <tr>
                                    <td colspan="<?= count($headers) ?>" style="text-align:center; padding:30px; color:#94a3b8;">
                                        No records found matching the specified report criteria.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($rows as $row): ?>
                                    <tr>
                                        <?php foreach ($row as $val): ?>
                                            <td><?= htmlspecialchars((string)$val) ?></td>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="report-footer">
                    <?php
                    $repGenAt = function_exists('formatDateTime') ? formatDateTime(time()) : date('Y-m-d H:i:s');
                    $repTzLabel = date('T');
                    ?>
                    <span>Generated on <?= htmlspecialchars($repGenAt . ' ' . $repTzLabel) ?> | <?= htmlspecialchars($repBrand) ?> Enterprise Reporting Engine</span>
                    <span>Confidential & Proprietary</span>
                </div>
            </div>
            <script<?= class_exists(\App\Core\SecurityHeaders::class) ? \App\Core\SecurityHeaders::nonceAttr() : '' ?>>
                document.addEventListener('DOMContentLoaded', function() {
                    var btn = document.getElementById('reportPrintBtn');
                    if (btn) btn.addEventListener('click', function() { window.print(); });
                });
            </script>
        </body>
        </html>
        <?php
    }
}

/**
 * Self-Contained Pure-PHP Binary PDF Generator (A4 Landscape Table Builder)
 * Produces valid PDF-1.4 documents with custom color fills, headers, zebra tables, and pagination.
 */
class PurePdfBuilder {
    private string $buffer = '';
    private array $offsets = [];
    private array $pages = [];
    private string $currentPage = '';
    private float $pageWidth = 841.89; // A4 Landscape
    private float $pageHeight = 595.28;

    public function __construct() {
        $this->buffer = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    }

    private function newObject(int $id): void {
        $this->offsets[$id] = strlen($this->buffer);
        $this->buffer .= "$id 0 obj\n";
    }

    private function endObject(): void {
        $this->buffer .= "endobj\n";
    }

    public function addPage(): void {
        if (!empty($this->currentPage)) {
            $this->pages[] = $this->currentPage;
        }
        $this->currentPage = "q\n";
    }

    public function drawRect(float $x, float $y, float $w, float $h, float $r, float $g, float $b, bool $fill = true): void {
        $yPdf = $this->pageHeight - $y - $h;
        $this->currentPage .= sprintf("%.2f %.2f %.2f %s\n", $r, $g, $b, $fill ? 'rg' : 'RG');
        $this->currentPage .= sprintf("%.2f %.2f %.2f %.2f re %s\n", $x, $yPdf, $w, $h, $fill ? 'f' : 's');
    }

    public function drawLine(float $x1, float $y1, float $x2, float $y2, float $r = 0.8, float $g = 0.8, float $b = 0.8): void {
        $y1Pdf = $this->pageHeight - $y1;
        $y2Pdf = $this->pageHeight - $y2;
        $this->currentPage .= sprintf("%.2f %.2f %.2f RG 0.5 w %.2f %.2f m %.2f %.2f l S\n", $r, $g, $b, $x1, $y1Pdf, $x2, $y2Pdf);
    }

    public function drawText(string $text, float $x, float $y, float $size = 10, bool $bold = false, float $r = 0.1, float $g = 0.1, float $b = 0.1): void {
        $yPdf = $this->pageHeight - $y - $size;
        $font = $bold ? '/F2' : '/F1';
        // Clean ascii characters
        $clean = preg_replace('/[^\x20-\x7E]/', '', $text);
        $escaped = strtr($clean, ['(' => '\\(', ')' => '\\)', '\\' => '\\\\']);
        $this->currentPage .= sprintf("BT %.2f %.2f %.2f rg %s %.2f Tf %.2f %.2f Td (%s) Tj ET\n", 
            $r, $g, $b, $font, $size, $x, $yPdf, $escaped);
    }

    public function generate(string $title, array $headers, array $rows, array $kpis = [], string $subtitle = ''): void {
        $this->addPage();

        $leftMargin = 30;
        $contentWidth = $this->pageWidth - ($leftMargin * 2); // 781.89

        // 1. Top Brand Banner (uses dynamic theme_primary_color, site_name, timezone & date format)
        $repBrand = function_exists('siteBrandName') ? siteBrandName() : 'Job Portal';
        $tokens = function_exists('siteThemeTokens') ? siteThemeTokens() : ['primary' => '#4f46e5', 'accent' => '#00d9a5'];
        [$pr, $pg, $pb] = function_exists('hexToRgbFloat') ? hexToRgbFloat($tokens['primary'], [0.31, 0.27, 0.90]) : [0.31, 0.27, 0.90];
        [$ar, $ag, $ab] = function_exists('hexToRgbFloat') ? hexToRgbFloat($tokens['accent'], [0.0, 0.85, 0.65]) : [0.0, 0.85, 0.65];
        $this->drawRect($leftMargin, 20, $contentWidth, 50, $pr, $pg, $pb, true);
        $this->drawRect($leftMargin, 67, $contentWidth, 3, $ar, $ag, $ab, true);
        $this->drawText($repBrand, $leftMargin + 15, 28, 14, true, 1.0, 1.0, 1.0);
        $this->drawText($title, $leftMargin + 15, 45, 12, false, 0.95, 0.95, 1.0);
        $genDate = function_exists('formatDateTime') ? formatDateTime('now') : date('Y-m-d H:i');
        $this->drawText("Generated: " . $genDate . " " . date_default_timezone_get(), $leftMargin + $contentWidth - 210, 38, 9, false, 0.9, 0.9, 1.0);

        $curY = 82;

        // 2. KPI Summary Boxes if present
        if (!empty($kpis)) {
            $numKpis = count($kpis);
            $kpiWidth = ($contentWidth - (($numKpis - 1) * 12)) / $numKpis;
            $kpiX = $leftMargin;

            foreach ($kpis as $kpi) {
                $this->drawRect($kpiX, $curY, $kpiWidth, 38, 0.96, 0.97, 0.99, true);
                $this->drawRect($kpiX, $curY, $kpiWidth, 38, 0.88, 0.91, 0.95, false);
                $this->drawText(strtoupper($kpi['label']), $kpiX + 10, $curY + 7, 7.5, true, 0.4, 0.45, 0.55);
                $this->drawText($kpi['value'], $kpiX + 10, $curY + 20, 12, true, 0.1, 0.15, 0.25);
                $kpiX += $kpiWidth + 12;
            }
            $curY += 50;
        }

        // 3. Table Headers
        $numCols = count($headers);
        $colWidth = $contentWidth / max(1, $numCols);
        
        $this->drawRect($leftMargin, $curY, $contentWidth, 24, 0.93, 0.95, 0.98, true);
        $this->drawRect($leftMargin, $curY, $contentWidth, 24, 0.82, 0.85, 0.90, false);

        for ($c = 0; $c < $numCols; $c++) {
            $colX = $leftMargin + ($c * $colWidth);
            $this->drawText(substr($headers[$c], 0, 22), $colX + 6, $curY + 7, 8.5, true, 0.2, 0.25, 0.35);
        }
        $curY += 24;

        // 4. Data Rows with Auto Page Splitting
        $rowHeight = 18;
        $pageLimit = $this->pageHeight - 40;

        foreach ($rows as $rIdx => $row) {
            if ($curY + $rowHeight > $pageLimit) {
                // Footer for current page
                $this->drawText("Confidential - {$repBrand} Enterprise Reporting Engine", $leftMargin, $this->pageHeight - 25, 8, false, 0.5, 0.5, 0.6);
                
                // Add new page
                $this->addPage();
                $curY = 30;

                // Repeat headers on new page
                $this->drawRect($leftMargin, $curY, $contentWidth, 22, 0.93, 0.95, 0.98, true);
                $this->drawRect($leftMargin, $curY, $contentWidth, 22, 0.82, 0.85, 0.90, false);
                for ($c = 0; $c < $numCols; $c++) {
                    $colX = $leftMargin + ($c * $colWidth);
                    $this->drawText(substr($headers[$c], 0, 22), $colX + 6, $curY + 6, 8.5, true, 0.2, 0.25, 0.35);
                }
                $curY += 22;
            }

            // Alternating zebra fill
            if ($rIdx % 2 === 1) {
                $this->drawRect($leftMargin, $curY, $contentWidth, $rowHeight, 0.98, 0.99, 1.0, true);
            }
            $this->drawLine($leftMargin, $curY + $rowHeight, $leftMargin + $contentWidth, $curY + $rowHeight, 0.92, 0.93, 0.95);

            $cIdx = 0;
            foreach ($row as $val) {
                if ($cIdx >= $numCols) break;
                $colX = $leftMargin + ($cIdx * $colWidth);
                $cleanVal = substr((string)$val, 0, 26);
                $this->drawText($cleanVal, $colX + 6, $curY + 4, 8, false, 0.15, 0.2, 0.25);
                $cIdx++;
            }
            $curY += $rowHeight;
        }

        // Final footer
        $this->drawText("Confidential - {$repBrand} Enterprise Reporting Engine | Page " . count($this->pages), $leftMargin, $this->pageHeight - 25, 8, false, 0.5, 0.5, 0.6);
    }

    public function output(): string {
        if (!empty($this->currentPage)) {
            $this->pages[] = $this->currentPage;
        }

        $objId = 1;
        $catalogId = $objId++;
        $pagesId = $objId++;
        $font1Id = $objId++;
        $font2Id = $objId++;

        $pageObjIds = [];
        $contentObjIds = [];
        foreach ($this->pages as $p) {
            $pageObjIds[] = $objId++;
            $contentObjIds[] = $objId++;
        }

        $this->newObject($catalogId);
        $this->buffer .= "<</Type /Catalog /Pages $pagesId 0 R>>\n";
        $this->endObject();

        $kidsStr = implode(' 0 R ', $pageObjIds) . ' 0 R';
        $this->newObject($pagesId);
        $this->buffer .= sprintf("<</Type /Pages /Kids [%s] /Count %d>>\n", $kidsStr, count($this->pages));
        $this->endObject();

        $this->newObject($font1Id);
        $this->buffer .= "<</Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding>>\n";
        $this->endObject();

        $this->newObject($font2Id);
        $this->buffer .= "<</Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding>>\n";
        $this->endObject();

        for ($i = 0; $i < count($this->pages); $i++) {
            $pId = $pageObjIds[$i];
            $cId = $contentObjIds[$i];
            $contentStream = $this->pages[$i] . "Q\n";

            $this->newObject($pId);
            $this->buffer .= sprintf("<</Type /Page /Parent %d 0 R /MediaBox [0 0 %.2f %.2f] /Resources <</Font <</F1 %d 0 R /F2 %d 0 R>>>> /Contents %d 0 R>>\n",
                $pagesId, $this->pageWidth, $this->pageHeight, $font1Id, $font2Id, $cId);
            $this->endObject();

            $this->newObject($cId);
            $this->buffer .= sprintf("<</Length %d>>\nstream\n%s\nendstream\n", strlen($contentStream), $contentStream);
            $this->endObject();
        }

        $xrefOffset = strlen($this->buffer);
        $this->buffer .= "xref\n";
        $totalObjs = $objId;
        $this->buffer .= "0 $totalObjs\n";
        $this->buffer .= "0000000000 65535 f \n";
        for ($i = 1; $i < $totalObjs; $i++) {
            $this->buffer .= sprintf("%010d 00000 n \n", $this->offsets[$i]);
        }

        $this->buffer .= "trailer\n";
        $this->buffer .= sprintf("<</Size %d /Root %d 0 R>>\n", $totalObjs, $catalogId);
        $this->buffer .= "startxref\n";
        $this->buffer .= "$xrefOffset\n";
        $this->buffer .= "%%EOF\n";

        return $this->buffer;
    }
}
