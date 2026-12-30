<?= component('dashboard-header', [
    'title'    => 'Recruiter Dashboard',
    'subtitle' => 'Manage your job postings and applicants.',
    'actions'  => [
        ['label' => 'Post a Job', 'url' => url('/recruiter/jobs/create'), 'icon' => 'fas fa-plus', 'class' => 'btn btn-primary']
    ]
]) ?>

<!-- Shimmer Skeleton Loading Placeholder for Recruiter Dashboard -->
<div id="recruiter-dashboard-skeleton" class="nh-skeleton-hidden" aria-hidden="true">
    <div class="stats-grid nh-mb-24">
        <div class="skeleton-card nh-h-100px nh-m-0"><div class="skeleton-line skeleton"></div><div class="skeleton-line short skeleton nh-mt-12"></div></div>
        <div class="skeleton-card nh-h-100px nh-m-0"><div class="skeleton-line skeleton"></div><div class="skeleton-line short skeleton nh-mt-12"></div></div>
        <div class="skeleton-card nh-h-100px nh-m-0"><div class="skeleton-line skeleton"></div><div class="skeleton-line short skeleton nh-mt-12"></div></div>
        <div class="skeleton-card nh-h-100px nh-m-0"><div class="skeleton-line skeleton"></div><div class="skeleton-line short skeleton nh-mt-12"></div></div>
    </div>
    <div class="skeleton-card">
        <div class="skeleton-header">
            <div class="skeleton-avatar skeleton"></div>
            <div class="skeleton-title-group">
                <div class="skeleton-title skeleton"></div>
                <div class="skeleton-subtitle skeleton"></div>
            </div>
        </div>
        <div class="skeleton-body">
            <div class="skeleton-line skeleton"></div>
            <div class="skeleton-line short skeleton"></div>
        </div>
    </div>
</div>

<?php
// Authoritative Dynamic Profile Completeness
$compData = is_array($completeness ?? null) ? $completeness : (class_exists('RecruiterProfileService') ? RecruiterProfileService::calculateCompleteness(Session::userId()) : ['percentage' => 50, 'missing_items' => []]);
$compPercent = $compData['percentage'] ?? 0;
$missingList = $compData['missing_items'] ?? [];

// Map missing items to direct actionable links
$actionableMissing = [];
foreach ($missingList as $mItem) {
    $link = url('/recruiter/profile');
    if (stripos($mItem, 'company') !== false || stripos($mItem, 'industry') !== false || stripos($mItem, 'location') !== false || stripos($mItem, 'address') !== false || stripos($mItem, 'gstin') !== false || stripos($mItem, 'pan') !== false) {
        $link = url('/recruiter/company');
    } elseif (stripos($mItem, 'kyc') !== false) {
        $link = url('/recruiter/approval');
    }
    $actionableMissing[] = ['label' => $mItem, 'link' => $link];
}

// KYC Status details — $kycStatus is the unified status injected by the controller
$kycNotes = $company['company_document_notes'] ?? ($company['owner_document_notes'] ?? '');
$isVerified = ($kycStatus === 'approved');

$accountType = $company['company_type'] ?? $company['account_type'] ?? 'company';
$hiringFor = $company['hiring_for'] ?? 'own_company';

$kycTitle = 'KYC Verification Pending';
$kycDescription = 'Complete your identity and company verification to publish jobs and unlock the verified badge.';
if ($accountType === 'individual') {
    $kycTitle = 'KYC / Identity Verification Pending';
    $kycDescription = 'Complete your identity verification to publish jobs and verify your recruiter profile.';
} elseif ($hiringFor === 'consultancy') {
    $kycTitle = 'KYC / Consultancy Verification Pending';
    $kycDescription = 'Complete your identity and consultancy verification to publish jobs and add the verified badge.';
}
?>

<!-- KYC Status Alerts -->
<div id="recruiter-kyc-container">
<?php if (!$isVerified && $kycStatus !== 'approved'): ?>
    <?php if ($kycStatus === 'not_submitted'): ?>
        <div class="dashboard-card mb-3 rec-kyc-alert rec-kyc-alert--none">
            <div class="nh-flex-min-240">
                <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-4">
                    <i class="fas fa-exclamation-circle nh-c-danger"></i>
                    <strong class="rec-kyc-alert-title"><?= e($kycTitle) ?></strong>
                </div>
                <p class="nh-m-0 nh-fs-13 nh-c-muted"><?= e($kycDescription) ?></p>
            </div>
            <a href="<?= url('/recruiter/approval') ?>" class="btn btn-primary btn-sm nh-fs-13 nh-fw-600">
                <i class="fas fa-upload"></i> Upload KYC Documents
            </a>
        </div>
    <?php elseif ($kycStatus === 'pending'): ?>
        <div class="dashboard-card mb-3 rec-kyc-alert rec-kyc-alert--pending">
            <div class="nh-flex-min-240">
                <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-4">
                    <i class="fas fa-hourglass-half nh-c-warning"></i>
                    <strong class="rec-kyc-alert-title">KYC Documents Under Review</strong>
                </div>
                <p class="nh-m-0 nh-fs-13 nh-c-muted">Your submitted documents are being verified by our compliance team. Reviews typically complete within 2–4 business hours.</p>
            </div>
            <a href="<?= url('/recruiter/approval') ?>" class="btn btn-outline btn-sm nh-fs-13">
                <i class="fas fa-eye"></i> View Submission Status
            </a>
        </div>
    <?php elseif ($kycStatus === 'changes_requested'): ?>
        <div class="dashboard-card mb-3 rec-kyc-alert rec-kyc-alert--changes">
            <div class="nh-flex-min-240">
                <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-4">
                    <i class="fas fa-exclamation-triangle nh-c-warning"></i>
                    <strong class="rec-kyc-alert-title">Action Required: KYC Changes Requested</strong>
                </div>
                <p class="nh-m-0 nh-fs-13 nh-c-muted"><?= !empty($kycNotes) ? 'Moderator Note: ' . e($kycNotes) : 'Our verification team requested corrections on your uploaded documents. Please re-upload clear copies.' ?></p>
            </div>
            <a href="<?= url('/recruiter/approval') ?>" class="btn btn-sm rec-kyc-btn-warning">
                <i class="fas fa-edit"></i> Re-submit Documents
            </a>
        </div>
    <?php elseif ($kycStatus === 'rejected'): ?>
        <div class="dashboard-card mb-3 rec-kyc-alert rec-kyc-alert--rejected">
            <div class="nh-flex-min-240">
                <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-4">
                    <i class="fas fa-times-circle nh-c-danger"></i>
                    <strong class="nh-c-danger nh-fs-14">KYC Verification Rejected</strong>
                </div>
                <p class="nh-m-0 nh-fs-13 nh-c-muted"><?= !empty($kycNotes) ? 'Reason: ' . e($kycNotes) : 'Your verification was not approved. Please upload valid, legible government documents to continue hiring.' ?></p>
            </div>
            <a href="<?= url('/recruiter/approval') ?>" class="btn btn-sm rec-kyc-btn-danger">
                <i class="fas fa-redo"></i> Re-upload Documents
            </a>
        </div>
    <?php endif; ?>
<?php endif; ?>
</div>

<!-- Profile Completeness Tracker -->
<?php if ($compPercent < 100): ?>
    <?php $compWidthCls = 'nh-wp-' . max(0, min(100, (int)round((float)$compPercent))); ?>
    <div class="dashboard-card mb-3 rec-comp-card">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-10 nh-flex-wrap nh-gap-8">
            <div>
                <h2 class="nh-m-0 nh-ff-heading nh-fs-145 nh-fw-700">
                    <i class="fas fa-user-check nh-c-primary nh-mr-6"></i> Recruiter &amp; Employer Profile Completeness
                </h2>
                <p class="rec-comp-desc">Increase your profile completeness across personal, company, and legal KYC records to attract more qualified candidates.</p>
            </div>
            <div class="nh-fw-800 nh-c-primary nh-fs-15"><?= (int)$compPercent ?>% Completed</div>
        </div>
        <div class="rec-comp-track">
            <div class="rec-comp-fill <?= e($compWidthCls) ?>"></div>
        </div>
        <?php if (!empty($actionableMissing)): ?>
        <div class="nh-d-flex nh-gap-8 nh-flex-wrap nh-ai-center">
            <span class="nh-fs-11 nh-fw-700 nh-c-muted nh-tt-upper nh-ls-05">Complete Profile:</span>
            <?php foreach (array_slice($actionableMissing, 0, 5) as $item): ?>
                <a href="<?= e($item['link']) ?>" class="badge rec-missing-pill">
                    <i class="fas fa-plus-circle"></i> <?= e($item['label']) ?>
                </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<!-- Quick Feature Accessibility Hub Bar (Recruiter) -->
<?php if (!empty($nextInterview)): ?>
<div class="dashboard-card mb-3 rec-next-iv-card">
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-14">
        <div class="nh-d-flex nh-ai-center nh-gap-14">
            <div class="rec-next-iv-icon">
                <i class="fas fa-calendar-check"></i>
            </div>
            <div>
                <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-2 nh-flex-wrap">
                    <span class="badge rec-next-iv-badge">Upcoming Interview</span>
                    <strong class="nh-fs-15 nh-c-text"><?= e($nextInterview['job_title']) ?></strong>
                </div>
                <div class="nh-fs-13 nh-c-sec">
                    Candidate: <strong><?= e($nextInterview['seeker_name'] ?? 'Candidate') ?></strong> &bull; <?= e(formatDate((string)$nextInterview['interview_date'])) ?> at <?= e(formatTime((string)$nextInterview['interview_time'])) ?>
                </div>
            </div>
        </div>
        <div class="nh-d-flex nh-ai-center nh-gap-8 nh-flex-wrap">
            <?php if (($nextInterview['type'] ?? '') === 'in_app' && !empty($nextInterview['room_token'])): ?>
                <a href="<?= e(url('/interview/room/' . $nextInterview['room_token'])) ?>" class="btn btn-primary btn-sm nh-p-8-16 nh-fs-13 nh-fw-700 nh-br-10 nh-d-iflex nh-ai-center nh-gap-6">
                    <i class="fas fa-video"></i> Join Call
                </a>
            <?php elseif (!empty($nextInterview['meeting_link'])): ?>
                <a href="<?= e($nextInterview['meeting_link']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-primary btn-sm nh-p-8-16 nh-fs-13 nh-fw-700 nh-br-10 nh-d-iflex nh-ai-center nh-gap-6">
                    <i class="fas fa-external-link-alt"></i> Open Call
                </a>
            <?php endif; ?>
            <?= component('calendar-buttons', ['interview' => $nextInterview, 'fallbackCompany' => $company['name'] ?? ($nextInterview['company_name'] ?? 'Company')]) ?>
            <a href="<?= url('/recruiter/interviews') ?>" class="btn btn-outline btn-sm nh-p-8-14 nh-fs-125 nh-fw-600 nh-br-10">
                All Interviews &rarr;
            </a>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="mb-4 rec-hub-grid">
    <?php if (!function_exists('isModuleEnabled') || isModuleEnabled('module_interviews_enabled')): ?>
    <a href="<?= url('/recruiter/interviews') ?>" class="glass-card rec-hub-tile">
        <div class="rec-hub-tile-icon rec-hub-tile-icon--primary">
            <i class="fas fa-video"></i>
        </div>
        <div>
            <div class="nh-fs-14 nh-fw-700 nh-c-text">Interviews Hub</div>
            <div class="nh-fs-115 nh-c-muted">Schedules &amp; Video Rooms &rarr;</div>
        </div>
    </a>
    <?php endif; ?>

    <?php if (!function_exists('isModuleEnabled') || (isModuleEnabled('module_ads_enabled') && isModuleEnabled('advertising_enabled'))): ?>
    <a href="<?= url('/recruiter/ads') ?>" class="glass-card rec-hub-tile">
        <div class="rec-hub-tile-icon rec-hub-tile-icon--warning">
            <i class="fas fa-bullhorn"></i>
        </div>
        <div>
            <div class="nh-fs-14 nh-fw-700 nh-c-text">Promote &amp; Ads</div>
            <div class="nh-fs-115 nh-c-muted">Featured Banners &rarr;</div>
        </div>
    </a>
    <?php endif; ?>

    <a href="<?= url('/recruiter/talent-search') ?>" class="glass-card rec-hub-tile">
        <div class="rec-hub-tile-icon rec-hub-tile-icon--success">
            <i class="fas fa-search"></i>
        </div>
        <div>
            <div class="nh-fs-14 nh-fw-700 nh-c-text">Talent Search</div>
            <div class="nh-fs-115 nh-c-muted">Verified Candidate Pool &rarr;</div>
        </div>
    </a>

    <a href="<?= url('/recruiter/approval') ?>" class="glass-card rec-hub-tile">
        <div class="rec-hub-tile-icon rec-hub-tile-icon--info">
            <i class="fas fa-id-card"></i>
        </div>
        <div>
            <div class="nh-fs-14 nh-fw-700 nh-c-text">KYC Status</div>
            <div class="nh-fs-115 nh-c-muted"><?= e(ucfirst($kycStatus)) ?> Verification &rarr;</div>
        </div>
    </a>
</div>

<!-- Subscription & Posting Quota Overview Card -->
<?php if (!empty($quota)): 
    $usedJobs = $quota['used_jobs'] ?? 0;
    $limitJobs = $quota['limit_jobs'] ?? 3;
    $isUnlimitedJobs = !empty($quota['is_jobs_unlimited']);
    $pctJobs = (!$isUnlimitedJobs && $limitJobs > 0) ? min(100, round(($usedJobs / $limitJobs) * 100)) : 0;
    $quotaMod = $isUnlimitedJobs ? 'primary' : ($pctJobs >= 100 ? 'danger' : ($pctJobs >= 70 ? 'warning' : 'success'));
    $jobsBarCls = 'nh-wp-' . ($isUnlimitedJobs ? 100 : max(0, min(100, (int)round((float)$pctJobs))));
?>
<div class="dashboard-card mb-4 rec-quota-card">
    <div class="nh-square-160 nh-pe-none rec-quota-glow"></div>
    
    <!-- Header Row -->
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-16 nh-mb-18">
        <div class="nh-d-flex nh-ai-center nh-gap-14">
            <div class="rec-quota-icon">
                <i class="fas fa-crown"></i>
            </div>
            <div>
                <div class="nh-d-flex nh-ai-center nh-gap-10 nh-flex-wrap">
                    <h2 class="nh-m-0 nh-ff-heading nh-fs-17 nh-fw-800 nh-c-text">
                        <?= e($quota['plan_name']) ?> Plan
                    </h2>
                    <span class="rec-quota-active-pill">
                        <i class="fas fa-check-circle rec-quota-active-dot"></i> Active
                    </span>
                    <?php if (!empty($quota['is_trial'])): ?>
                        <span class="rec-quota-trial-pill">
                            Trial
                        </span>
                    <?php endif; ?>
                </div>
                <p class="rec-quota-sub">
                    <?php if (!empty($quota['ends_at'])): ?>
                        <i class="far fa-calendar-alt nh-mr-4"></i> Valid through <strong><?= e(formatDate((string)$quota['ends_at'])) ?></strong>
                    <?php else: ?>
                        <i class="fas fa-shield-alt nh-mr-4"></i> Default tier • Upgrade anytime for elevated job posting quotas
                    <?php endif; ?>
                </p>
            </div>
        </div>
        <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap">
            <a href="<?= url('/recruiter/billing') ?>" class="btn btn-outline btn-sm rec-quota-btn-billing">
                <i class="fas fa-file-invoice-dollar nh-c-sec"></i> Billing & History
            </a>
            <a href="<?= url('/recruiter/plans') ?>" class="btn btn-primary btn-sm rec-quota-btn-upgrade">
                <i class="fas fa-arrow-circle-up"></i> Upgrade Plan
            </a>
        </div>
    </div>

    <!-- Quota Metrics Grid -->
    <div class="rec-quota-grid">
        <!-- Job Postings Usage Card -->
        <div class="rec-quota-box rec-quota-box--jobs">
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-fs-125 nh-mb-8">
                <span class="nh-c-sec nh-fw-600"><i class="fas fa-briefcase nh-c-primary nh-mr-6"></i> Job Postings Usage:</span>
                <span class="nh-fw-800 nh-c-text">
                    <?php if ($isUnlimitedJobs): ?>
                        <?= (int)$usedJobs ?> / Unlimited
                    <?php else: ?>
                        <?= (int)$usedJobs ?> / <?= (int)$limitJobs ?> posts used (<?= (int)$quota['remaining_jobs'] ?> left)
                    <?php endif; ?>
                </span>
            </div>
            <div class="rec-quota-bar-track">
                <div class="rec-quota-bar-fill rec-quota-bar-fill--<?= e($quotaMod) ?> <?= e($jobsBarCls) ?>"></div>
            </div>
            <div class="nh-fs-115 nh-c-muted nh-mt-6 nh-d-flex nh-jc-between">
                <span><?= $isUnlimitedJobs ? 'Unlimited active postings allowed' : (float)$pctJobs . '% quota consumed' ?></span>
                <?php if (!$isUnlimitedJobs): ?>
                    <span class="rec-quota-slots rec-quota-slots--<?= e($quotaMod) ?>"><?= (int)$quota['remaining_jobs'] ?> slots available</span>
                <?php endif; ?>
            </div>
        </div>

        <!-- Resume Views Card -->
        <div class="rec-quota-box rec-quota-box--resumes">
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-fs-125 nh-mb-8">
                <span class="nh-c-sec nh-fw-600"><i class="fas fa-eye nh-c-accent nh-mr-6"></i> Resume Database Views:</span>
                <span class="nh-fw-800 nh-c-text">
                    <?php if (!empty($quota['is_resumes_unlimited'])): ?>
                        <?= (int)$quota['used_resumes'] ?> / Unlimited
                    <?php else: ?>
                        <?= (int)$quota['used_resumes'] ?> / <?= (int)$quota['limit_resumes'] ?> views used
                    <?php endif; ?>
                </span>
            </div>
            <?php 
                $isResUnlimited = !empty($quota['is_resumes_unlimited']);
                $pctRes = (!$isResUnlimited && ($quota['limit_resumes'] ?? 0) > 0) ? min(100, round((($quota['used_resumes'] ?? 0) / $quota['limit_resumes']) * 100)) : 100;
                $resBarCls = 'nh-wp-' . max(0, min(100, (int)$pctRes));
            ?>
            <div class="rec-quota-bar-track">
                <div class="rec-quota-bar-fill rec-quota-bar-fill--resumes <?= e($resBarCls) ?>"></div>
            </div>
            <div class="nh-fs-115 nh-c-muted nh-mt-6 nh-d-flex nh-jc-between">
                <?php if ($isResUnlimited): ?>
                    <span class="nh-c-emerald nh-fw-700"><i class="fas fa-infinity nh-mr-4"></i> Unlimited Candidate Access</span>
                    <span class="nh-c-muted">No view restrictions</span>
                <?php else: ?>
                    <span><?= (int)$pctRes ?>% views consumed</span>
                    <span class="nh-fw-600"><?= max(0, ($quota['limit_resumes'] ?? 0) - ($quota['used_resumes'] ?? 0)) ?> views left</span>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="stats-grid">
    <?= component('stat-card', ['title' => 'Total Jobs', 'value' => $totalJobs, 'valueId' => 'stat-total-jobs', 'icon' => 'fas fa-briefcase', 'variant' => 'primary']) ?>
    <?= component('stat-card', ['title' => 'Active Jobs', 'value' => $activeJobs, 'valueId' => 'stat-active-jobs', 'icon' => 'fas fa-check-circle', 'variant' => 'accent']) ?>
    <?= component('stat-card', ['title' => 'Total Applications', 'value' => $totalApps, 'valueId' => 'stat-total-apps', 'icon' => 'fas fa-users', 'variant' => 'info']) ?>
    <?= component('stat-card', ['title' => 'Other / Inactive', 'value' => max(0, $totalJobs - $activeJobs), 'valueId' => 'stat-pending-jobs', 'icon' => 'fas fa-clock', 'variant' => 'warning']) ?>
</div>

<!-- Help & Support Center Card -->
<div class="dashboard-card mb-3">
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-16">
        <div class="nh-flex-min-240">
            <h2 class="rec-support-title"><i class="fas fa-headset nh-c-primary nh-mr-8"></i> Help & Support Center</h2>
            <p class="nh-c-muted nh-fs-12 nh-m-0">Raise a support ticket, register a complaint, or share feedback on site performance and suggestions.</p>
        </div>
        <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap">
            <button type="button" data-csp-click="openSupportModal" data-csp-arg0="ticket" class="btn btn-primary btn-sm"><i class="fas fa-ticket-alt"></i> Raise Ticket / Complaint</button>
            <button type="button" data-csp-click="openSupportModal" data-csp-arg0="feedback" class="btn btn-secondary btn-sm"><i class="fas fa-comment-alt"></i> Share Site Feedback</button>
        </div>
    </div>
</div>

<div class="dashboard-card">
    <div class="dashboard-card-header">
        <h2 class="dashboard-card-title">Recent Job Postings</h2>
        <a href="<?= url('/recruiter/jobs') ?>" class="dashboard-card-action">View All →</a>
    </div>
    <?php if (empty($recentJobs)): ?>
    <div class="empty-state rec-empty-state">
        <div class="empty-state-icon"><i class="fas fa-plus-circle"></i></div>
        <div class="empty-state-title">No jobs posted yet</div>
        <p class="empty-state-text">Post your first job to start receiving applications.</p>
        <a href="<?= url('/recruiter/jobs/create') ?>" class="btn btn-primary mt-2"><i class="fas fa-plus"></i> Post a Job</a>
    </div>
    <?php else: ?>
    <div class="table-container table-responsive">
        <table class="table">
            <thead><tr><th scope="col">Job Title</th><th scope="col">Status</th><th scope="col">Applications</th><th scope="col">Posted</th><th scope="col">Actions</th></tr></thead>
            <tbody id="recruiter-recent-jobs-tbody">
            <?php foreach ($recentJobs as $job): ?>
            <tr id="recruiter-job-row-<?= (int)$job['id'] ?>">
                <td><strong class="nh-c-text"><?= e($job['title']) ?></strong></td>
                <td><span class="badge <?= e(statusBadgeClass($job['status'])) ?>"><?= e(statusLabel($job['status'])) ?></span></td>
                <td><span id="recruiter-job-apps-<?= (int)$job['id'] ?>"><?= (int)$job['applications_count'] ?></span></td>
                <td><?= timeAgo($job['created_at']) ?></td>
                <td>
                    <div class="nh-d-flex nh-gap-6">
                        <a href="<?= e(url('/recruiter/applicants/' . $job['id'])) ?>" class="btn btn-ghost btn-sm" title="View Applicants"><i class="fas fa-users"></i></a>
                        <a href="<?= e(url('/recruiter/jobs/edit/' . $job['id'])) ?>" class="btn btn-ghost btn-sm" title="Edit"><i class="fas fa-edit"></i></a>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>


<script nonce="<?= cspNonce() ?>">
(function() {
    var bindTab = typeof window.registerTabListener === 'function'
        ? window.registerTabListener
        : function(target, evt, fn, opts) { target.addEventListener(evt, fn, opts); };

    function animateValueChange(el, newVal) {
        if (!el) return;
        const currentVal = parseInt(el.textContent) || 0;
        if (currentVal !== newVal) {
            el.textContent = newVal;
            el.classList.remove('metric-pulse');
            void el.offsetWidth;
            el.classList.add('metric-pulse');
        }
    }

    // 1. Listen for new application submitted in real time
    bindTab(window, 'nexhire:new_application', function(e) {
        const data = e.detail;
        if (!data) return;

        // Increment total applications
        const totalAppsEl = document.getElementById('stat-total-apps');
        if (totalAppsEl) {
            const current = parseInt(totalAppsEl.textContent) || 0;
            animateValueChange(totalAppsEl, current + 1);
        }

        // Increment specific job count
        if (data.job_id) {
            const jobCountEl = document.getElementById('recruiter-job-apps-' + data.job_id);
            if (jobCountEl) {
                const curJobCount = parseInt(jobCountEl.textContent) || 0;
                animateValueChange(jobCountEl, curJobCount + 1);
            }
        }
    });

    // 2. Listen for periodic metrics updates
    bindTab(window, 'nexhire:metrics_updated', function(e) {
        const m = e.detail;
        if (!m) return;

        if (m.total_apps !== undefined) {
            animateValueChange(document.getElementById('stat-total-apps'), m.total_apps);
        }
        if (m.total_jobs !== undefined) {
            animateValueChange(document.getElementById('stat-total-jobs'), m.total_jobs);
        }
        if (m.active_jobs !== undefined) {
            animateValueChange(document.getElementById('stat-active-jobs'), m.active_jobs);
        }
        if (m.pending_paused_jobs !== undefined) {
            animateValueChange(document.getElementById('stat-pending-jobs'), m.pending_paused_jobs);
        }
    });

    // 3. Listen for company verified in real time
    bindTab(window, 'nexhire:company_verified', function() {
        const container = document.getElementById('recruiter-kyc-container');
        if (container) {
            container.innerHTML = `
                <div class="dashboard-card mb-3 animate-fade-in rec-kyc-alert rec-kyc-alert--verified">
                    <div class="rec-kyc-verified-icon"><i class="fas fa-check-circle"></i></div>
                    <div>
                        <h2 class="rec-kyc-verified-title"><i class="fas fa-shield-alt"></i> Verified Employer Account</h2>
                        <p class="rec-kyc-verified-desc">Your company profile has been approved. You now enjoy uninhibited candidate reach and verified trust badges.</p>
                    </div>
                </div>
            `;
        }
    });
})();
</script>
