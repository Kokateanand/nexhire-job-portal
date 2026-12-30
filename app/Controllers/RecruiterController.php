<?php
/**
 * NexHire - Recruiter Controller
 * Composes domain traits for clean modular architecture
 */
require_once __DIR__ . '/Recruiter/RecruiterJobTrait.php';
require_once __DIR__ . '/Recruiter/RecruiterApplicantTrait.php';
require_once __DIR__ . '/Recruiter/RecruiterBillingTrait.php';
require_once __DIR__ . '/Recruiter/RecruiterProfileTrait.php';
require_once __DIR__ . '/Recruiter/RecruiterAdsTrait.php';
require_once __DIR__ . '/Recruiter/RecruiterTeamTrait.php';
require_once __DIR__ . '/../Services/RecruiterSubscriptionService.php';
require_once __DIR__ . '/../Services/RecruiterProfileService.php';
require_once __DIR__ . '/../Services/ProfileViewService.php';

class RecruiterController extends Controller {
    use RecruiterJobTrait, RecruiterApplicantTrait, RecruiterBillingTrait, RecruiterProfileTrait, RecruiterAdsTrait, RecruiterTeamTrait;

    public function __construct() {
        $this->requireRole(ROLE_RECRUITER);
    }

    protected function requireRole(string ...$roles): void {
        parent::requireRole(...$roles);
        // KYC blocking is now handled dynamically per action (e.g. storeJob, toggleJob) 
        // to allow recruiters to explore the platform first.
    }

    public function view(string $view, array $data = [], string $layout = 'dashboard'): void {
        parent::view($view, $data, $layout);
    }

    /**
     * Unified Subscription & Quota Calculator
     * Delegated directly to RecruiterSubscriptionService
     */
    public function getSubscriptionQuota(int $userId): array {
        return RecruiterSubscriptionService::getSubscriptionQuota($userId);
    }

    /**
     * Recruiter Main Dashboard
     */
    public function dashboard(): void {
        $this->requireRole(ROLE_RECRUITER);
        $userId = (int)Session::userId();
        $agg = \App\Services\RecruiterWorkspaceService::getDashboardAggregates($userId);

        // Fetch recent 5 jobs
        $jobModel = new Job();
        $recentJobs = $jobModel->getByRecruiter($userId, 1, 5)['data'] ?? [];

        $company = (new Company())->getByRecruiterId($userId) ?: [];
        $quota = $this->getSubscriptionQuota($userId);
        $completeness = RecruiterProfileService::calculateCompleteness($userId);
        $kycStatus = $this->getKycStatus();

        $this->view('recruiter.dashboard', [
            'pageTitle'     => 'Recruiter Dashboard', 
            'totalJobs'     => $agg['totalJobs'], 
            'activeJobs'    => $agg['activeJobs'],
            'totalApps'     => $agg['totalApps'], 
            'recentJobs'    => $recentJobs,
            'company'       => $company,
            'quota'         => $quota,
            'completeness'  => $completeness,
            'kycStatus'     => $kycStatus,
            'nextInterview' => $agg['nextInterview'],
        ], 'dashboard');
    }

    /**
     * 2.4 Recruiter Job Analytics Dashboard
     */
    public function analytics(): void {
        $this->requireRole(ROLE_RECRUITER);
        $userId = (int)Session::userId();

        // A10-BUG-06: Enforce team permission parity with sidebar menu filtering
        if (class_exists('TeamAccessService')
            && !TeamAccessService::hasPermission($userId, 'manage_jobs')
            && !TeamAccessService::hasPermission($userId, 'manage_billing')
            && !TeamAccessService::hasPermission($userId, 'manage_company')) {
            $this->flash('error', 'Your team role does not have permission to access job analytics.');
            $this->redirect(url('/recruiter/dashboard'));
            return;
        }

        // IDOR Defense: Prevent one recruiter from viewing another recruiter's analytics
        $requestedRecruiterId = $_GET['recruiter_id'] ?? $_GET['user_id'] ?? null;
        if ($requestedRecruiterId !== null && (int)$requestedRecruiterId !== $userId) {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => 'Access denied. You can only view your own analytics.'], 403);
                return;
            }
            $this->render403('Access denied. You can only view your own analytics.');
            return;
        }

        $fromDate = trim($_GET['from_date'] ?? '');
        $toDate = trim($_GET['to_date'] ?? '');
        $metrics = $this->computeAnalyticsMetrics($userId, $fromDate, $toDate);

        $this->view('recruiter.analytics', [
            'pageTitle'        => 'Job Analytics',
            'kycStatus'        => $this->getKycStatus(),
            'jobs'             => $metrics['jobs'],
            'totalViews'       => $metrics['totalViews'],
            'totalApps'        => $metrics['totalApps'],
            'avgConversion'    => $metrics['avgConversion'],
            'activeJobs'       => $metrics['activeJobs'],
            'fromDate'         => $fromDate,
            'toDate'           => $toDate,
        ], 'dashboard');
    }

    /**
     * JSON API Endpoint for Recruiter Job Analytics
     */
    public function apiAnalytics(): void {
        $this->requireRole(ROLE_RECRUITER);
        $userId = (int)Session::userId();

        if (class_exists('TeamAccessService')
            && !TeamAccessService::hasPermission($userId, 'manage_jobs')
            && !TeamAccessService::hasPermission($userId, 'manage_billing')
            && !TeamAccessService::hasPermission($userId, 'manage_company')) {
            $this->json(['success' => false, 'error' => 'Your team role does not have permission to access job analytics.'], 403);
            return;
        }

        $requestedRecruiterId = $_GET['recruiter_id'] ?? $_GET['user_id'] ?? null;
        if ($requestedRecruiterId !== null && (int)$requestedRecruiterId !== (int)$userId) {
            $this->json(['success' => false, 'error' => 'Access denied. You can only view your own analytics.'], 403);
            return;
        }

        $fromDate = trim($_GET['from_date'] ?? '');
        $toDate = trim($_GET['to_date'] ?? '');
        $metrics = $this->computeAnalyticsMetrics((int)$userId, $fromDate, $toDate);

        $this->json([
            'success'       => true,
            'total_views'   => $metrics['totalViews'],
            'total_apps'    => $metrics['totalApps'],
            'avg_conversion'=> $metrics['avgConversion'],
            'active_jobs'   => $metrics['activeJobs'],
            'jobs'          => $metrics['jobs']
        ]);
    }

    /**
     * Shared company-scoped analytics metrics calculator for web & JSON endpoints.
     */
    private function computeAnalyticsMetrics(int $userId, string $fromDate, string $toDate): array {
        return \App\Services\RecruiterWorkspaceService::computeAnalyticsMetrics($userId, $fromDate, $toDate);
    }

    /**
     * 3.2 Talent Search — Resume Database
     */
    public function talentSearch(): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!$this->ensureKycApprovedForExport('Please complete your employer KYC verification to search candidate profiles.')) {
            return;
        }

        $search = trim((string)($_GET['search'] ?? ''));
        $city = trim((string)($_GET['city'] ?? ''));
        $expMin = (int)($_GET['exp_min'] ?? 0);
        $expMax = (int)($_GET['exp_max'] ?? 99);
        $jobType = (string)($_GET['job_type'] ?? '');
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = max(10, min(100, (int)($_GET['per_page'] ?? 12)));

        $result = \App\Services\RecruiterWorkspaceService::searchTalent(
            (int)Session::userId(),
            $search,
            $city,
            $expMin,
            $expMax,
            $jobType,
            $page,
            $perPage
        );
        $total = $result['total'];

        $this->view('recruiter.talent-search', [
            'pageTitle'   => 'Talent Search',
            'seekers'     => $result['seekers'],
            'total'       => $total,
            'totalPages'  => (int)ceil($total / $perPage),
            'currentPage' => $page,
            'perPage'     => $perPage,
            'search'      => $search,
            'city'        => $city,
            'expMin'      => $expMin,
            'expMax'      => $expMax,
            'jobType'     => $jobType,
        ], 'dashboard');
    }

    /**
     * Direct Candidate Profile View (Talent Search Detail)
     */
    public function candidateProfile(string $id): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!$this->ensureKycApprovedForExport('Please complete your employer KYC verification to view candidate profiles.')) {
            return;
        }
        $recruiterId = (int) Session::userId();
        $candidateId = (int) $id;

        if ($candidateId <= 0) {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => 'Invalid candidate selected.'], 400);
                return;
            }
            $this->flash('error', 'Invalid candidate selected.');
            $this->redirect(url('/recruiter/talent-search'));
            return;
        }

        $res = \App\Services\RecruiterWorkspaceService::getCandidateProfileForRecruiter($recruiterId, $candidateId);

        if ($res['status'] === 'not_found') {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => 'Candidate not found.'], 404);
                return;
            }
            $this->flash('error', 'Candidate not found or inactive.');
            $this->redirect(url('/recruiter/talent-search'));
            return;
        }
        if ($res['status'] === 'blocked') {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => 'Access denied. Candidate has blocked this company.'], 403);
                return;
            }
            $this->render403('Access denied. You do not have permission to view this candidate.');
            return;
        }
        if ($res['status'] === 'private') {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => 'Access denied. This candidate profile is private.'], 403);
                return;
            }
            $this->render403('Access denied. This candidate profile is private.');
            return;
        }

        $candidate = (array)($res['candidate'] ?? []);
        $skills = $res['skills'] ?? [];
        $education = $res['education'] ?? [];
        $experience = $res['experience'] ?? [];
        $projects = $res['projects'] ?? [];
        $certifications = $res['certifications'] ?? [];
        $languages = $res['languages'] ?? [];
        $achievements = $res['achievements'] ?? [];
        $contactHidden = (bool)($res['contactHidden'] ?? false);

        if ($this->isAjax()) {
            $this->json([
                'success' => true,
                'candidate' => array_merge($candidate, [
                    'skills'         => $skills,
                    'education'      => $education,
                    'experience'     => $experience,
                    'projects'       => $projects,
                    'certifications' => $certifications,
                    'languages'      => $languages,
                    'achievements'   => $achievements,
                    'contact_hidden' => $contactHidden,
                ])
            ]);
            return;
        }

        $this->view('recruiter.candidate-profile', [
            'pageTitle'      => e($candidate['full_name']) . ' - Candidate Profile',
            'candidate'      => $candidate,
            'skills'         => $skills,
            'education'      => $education,
            'experience'     => $experience,
            'projects'       => $projects,
            'certifications' => $certifications,
            'languages'      => $languages,
            'achievements'   => $achievements,
            'contactHidden'  => $contactHidden,
        ], 'dashboard');
    }

    /**
     * Recruiter Reports Hub (Scoped strictly to own employer data)
     * Supports tabs: summary, jobs, applications, activity
     */
    public function reports(): void {
        $this->requireRole(ROLE_RECRUITER);
        $userId = (int)(Session::get('user_id') ?? 0);

        // A10-BUG-06: Enforce team permission parity on performance reports
        if (class_exists('TeamAccessService')
            && !TeamAccessService::hasPermission($userId, 'manage_jobs')
            && !TeamAccessService::hasPermission($userId, 'manage_billing')
            && !TeamAccessService::hasPermission($userId, 'manage_company')) {
            $this->flash('error', 'Your team role does not have permission to access performance reports.');
            $this->redirect(url('/recruiter/dashboard'));
            return;
        }

        $tab = (string)($this->input('tab', 'summary'));
        if (!in_array($tab, ['summary', 'jobs', 'applications', 'activity'], true)) {
            $tab = 'summary';
        }

        $filters = $_GET;
        $days = (int)($this->input('days', 30));

        $reportData = match($tab) {
            'jobs'         => \App\Services\ReportService::getJobsReport($filters, 'recruiter', $userId),
            'applications' => \App\Services\ReportService::getApplicationsReport($filters, 'recruiter', $userId),
            'activity'     => \App\Services\ReportService::getActivityReport($filters, 'recruiter', $userId),
            default        => \App\Services\ReportService::getSummaryDashboard($days, 'recruiter', $userId),
        };

        $filterOpts = \App\Services\RecruiterWorkspaceService::getReportsFilterOptions($userId);

        $this->view('recruiter.reports', [
            'pageTitle'  => 'Employer Performance Reports',
            'kycStatus'  => $this->getKycStatus(),
            'activeTab'  => $tab,
            'reportData' => $reportData,
            'filters'    => $filters,
            'categories' => $filterOpts['categories'],
            'myJobs'     => $filterOpts['myJobs'],
            'citiesList' => $filterOpts['citiesList'],
            'days'       => $days
        ], 'dashboard');
    }

    /**
     * Require approved employer KYC before exporting candidate PII.
     */
    private function ensureKycApprovedForExport(string $message, string $redirectPath = '/recruiter/approval'): bool {
        if ($this->getKycStatus() === 'approved') {
            return true;
        }
        if ($this->isAjax()) {
            $this->json(['success' => false, 'error' => $message], 403);
            return false;
        }
        $this->flash('error', $message);
        $this->redirect(url($redirectPath));
        return false;
    }

    /**
     * Universal Recruiter Multi-Format Report Export
     * Supports: summary, jobs, applications, activity, billing
     * Formats: csv, xlsx, pdf, print
     */
    public function exportReport(): void {
        $this->requireRole(ROLE_RECRUITER);
        $type = (string)($this->input('type') ?? 'summary');
        $format = (string)($this->input('format') ?? 'csv');
        $userId = (int)(Session::get('user_id') ?? 0);
        if (strtolower(trim($type)) === 'billing' && class_exists('TeamAccessService') && !TeamAccessService::hasPermission($userId, 'manage_billing')) {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => 'Your team role does not have permission to export billing reports.'], 403);
                return;
            }
            $this->flash('error', 'Your team role does not have permission to export billing reports.');
            $this->redirect(url('/recruiter/dashboard'));
            return;
        }
        if (!$this->ensureKycApprovedForExport('Please complete your employer KYC verification to export recruiter reports and data.')) {
            return;
        }
        \App\Services\ReportExportService::exportReport('recruiter', $type, $format, $_GET, $userId);
    }

    /**
     * Export applicants for a specific job posting with strict ownership and KYC validation
     */
    public function exportApplicants(string $id): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!$this->ensureKycApprovedForExport('Please complete your employer KYC verification to export applicant data.')) {
            return;
        }
        $jobId = (int)$id;
        $userId = (int)(Session::get('user_id') ?? 0);
        $job = (new Job())->findById($jobId);
        $canExport = $job && (
            class_exists('TeamAccessService')
                ? TeamAccessService::canAccessCompanyResource($userId, (int)$job['recruiter_id'], (int)($job['company_id'] ?? 0), 'manage_applicants')
                : ((int)$job['recruiter_id'] === $userId)
        );
        if (!$canExport) {
            $this->flash('error', 'Job not found.');
            $this->redirect(url('/recruiter/jobs'));
            return;
        }
        $format = (string)($this->input('format') ?? 'csv');
        $filters = array_merge($_GET, ['job_id' => $jobId]);
        \App\Services\ReportExportService::exportReport('recruiter', 'applicants', $format, $filters, $userId);
    }
}

