<div class="dashboard-header">
    <div>
        <h1 class="dashboard-title">Manage Jobs</h1>
        <p class="dashboard-subtitle">Track, edit, toggle, and view applicants for your active and draft job listings.</p>
    </div>
    <a href="<?= url('/recruiter/jobs/create') ?>" class="btn btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> Post a Job</a>
</div>

<?php
$kycStatus = $kycStatus ?? 'approved';
if ($kycStatus !== 'approved'):
    $kycMsg = match ($kycStatus) {
        'pending'           => 'Your KYC documents are under compliance review. Jobs you post or edit stay saved as drafts until verification is approved.',
        'changes_requested' => 'KYC corrections were requested. New or updated jobs will remain drafts until updated verification documents are approved.',
        'rejected'          => 'Your KYC verification was rejected. Jobs remain saved as drafts until valid verification documents are approved.',
        default             => 'Complete your employer KYC verification to publish jobs live. Until verified, new jobs are saved as drafts only.',
    };
?>
    <div class="dashboard-card mb-3" role="status" style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px; padding:16px 20px; border:1px solid #f59e0b; background:#fffbeb; color:#92400e; border-radius:14px;">
        <div style="display:flex; align-items:flex-start; gap:10px; min-width:0; flex:1 1 260px;">
            <i class="fas fa-shield-alt" style="margin-top:3px; color:#92400e;" aria-hidden="true"></i>
            <div>
                <strong style="display:block; margin-bottom:2px;">KYC Verification <?= e(ucwords(str_replace('_', ' ', $kycStatus))) ?> — Draft-Only Mode</strong>
                <span class="nh-fs-13"><?= e($kycMsg) ?></span>
            </div>
        </div>
        <a href="<?= url('/recruiter/approval') ?>" class="btn btn-sm" style="background:#92400e; color:#ffffff; border-radius:8px; font-weight:600; text-decoration:none; white-space:nowrap;">
            <?= $kycStatus === 'pending' ? 'View KYC Status' : 'Complete KYC Verification' ?>
        </a>
    </div>
<?php endif; ?>

<?php if (!empty($quota)):
    $usedJobs      = (int)($quota['used_jobs'] ?? 0);
    $limitJobs     = $quota['limit_jobs'];
    $isUnlimited   = !empty($quota['is_jobs_unlimited']) || $limitJobs === null;
    $remainingJobs = $isUnlimited ? null : max(0, (int)$limitJobs - $usedJobs);
    $atLimit       = !$isUnlimited && $remainingJobs <= 0;
?>
    <div class="dashboard-card mb-3" style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px; padding:14px 20px; border:1px solid <?= $atLimit ? '#fca5a5' : 'var(--border-color)' ?>; background:<?= $atLimit ? '#fef2f2' : 'var(--bg-card)' ?>; border-radius:14px;">
        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <span class="badge" style="background:#eef2ff; color:#4338ca; font-weight:700;"><?= e((string)($quota['plan_name'] ?? 'Free Starter')) ?></span>
            <span class="nh-fs-135" style="color:<?= $atLimit ? '#991b1b' : 'var(--text-primary)' ?>; font-weight:600;">
                <?php if ($isUnlimited): ?>
                    <?= $usedJobs ?> posts used &bull; Unlimited postings available
                <?php else: ?>
                    <?= $usedJobs ?> / <?= (int)$limitJobs ?> posts used (<?= (int)$remainingJobs ?> remaining)
                <?php endif; ?>
            </span>
        </div>
        <a href="<?= url('/recruiter/plans') ?>" class="btn btn-sm <?= $atLimit ? 'btn-primary' : 'btn-outline' ?>" style="<?= $atLimit ? '' : 'color:#4338ca; border-color:#4338ca;' ?> font-weight:600;">
            <?= $atLimit ? 'Upgrade Plan to Post More' : 'Manage / Upgrade Plan' ?>
        </a>
    </div>
<?php endif; ?>

<div class="dashboard-card">
    <?php if (empty($jobs['data'])): ?>
        <div class="empty-state" style="padding:60px 20px">
            <div class="empty-state-icon"><i class="fas fa-briefcase"></i></div>
            <div class="empty-state-title">No jobs posted yet</div>
            <p class="empty-state-text">Get started by creating your first job posting to attract applicants!</p>
            <a href="<?= url('/recruiter/jobs/create') ?>" class="btn btn-primary mt-2"><i class="fas fa-plus"></i> Create Your First Job</a>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-stacked nh-w-100 nh-b-collapse nh-ta-left">
                <thead>
                    <tr class="nh-bb-border nh-c-muted">
                        <th scope="col" class="nh-p-16">Job Title</th>
                        <th scope="col" class="nh-p-16">Date Posted</th>
                        <th scope="col" class="nh-p-16">Applicants</th>
                        <th scope="col" class="nh-p-16">Status</th>
                        <th scope="col" class="nh-p-16 nh-ta-right">Actions</th>
                    </tr>
                </thead>
                <tbody id="recruiterManageJobsTbody">
                    <?php foreach ($jobs['data'] as $job): ?>
                        <tr class="nh-bb-border">
                            <td class="nh-p-16" data-label="Job Title">
                                <div>
                                    <a href="<?= e(jobUrl($job)) ?>" target="_blank" class="nh-fw-600 nh-c-primary-l nh-td-none">
                                        <?= e($job['title']) ?>
                                    </a>
                                    <?php if (!empty($job['is_featured'])): ?>
                                        <span class="badge warning nh-fs-10 nh-ml-6 nh-p-2-6"><i class="fas fa-bolt"></i> Featured</span>
                                    <?php endif; ?>
                                    <div class="nh-fs-12 nh-c-muted nh-mt-2">
                                        <?= e(ucwords(str_replace('_', ' ', (string)$job['job_type']))) ?> · <?= e(ucwords(str_replace('_', ' ', (string)$job['work_type']))) ?>
                                        <?php if (!empty($job['deadline'])): ?>
                                            · Deadline: <?= e(formatDate((string)$job['deadline'])) ?>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($job['status'] === 'rejected' && !empty($job['rejection_reason'])): ?>
                                        <div class="nh-fs-12 nh-mt-4" style="color:#b91c1c; font-weight:600;">
                                            <i class="fas fa-exclamation-circle" aria-hidden="true"></i> Reason: <?= e((string)$job['rejection_reason']) ?>
                                        </div>
                                    <?php elseif ($job['status'] === 'expired'): ?>
                                        <div class="nh-fs-12 nh-mt-4" style="color:#92400e; font-weight:600;">
                                            <i class="fas fa-hourglass-end" aria-hidden="true"></i> Expired — edit deadline to renew
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="nh-p-16" data-label="Date Posted"><?= e(formatDate((string)$job['created_at'])) ?></td>
                            <td class="nh-p-16" id="recruiter-manage-job-apps-<?= (int)$job['id'] ?>" data-label="Applicants">
                                <?php $appCnt = (int)$job['applications_count']; ?>
                                <a href="<?= e(url('/recruiter/applicants/' . $job['id'])) ?>" class="badge info nh-td-none nh-fw-600" aria-label="<?= $appCnt ?> <?= $appCnt === 1 ? 'Applicant' : 'Applicants' ?>">
                                    <i class="fas fa-users"></i> <span class="app-count-num"><?= $appCnt ?></span> <?= $appCnt === 1 ? 'Applicant' : 'Applicants' ?>
                                </a>
                            </td>
                            <td class="nh-p-16" data-label="Status">
                                <span class="badge <?= match($job['status']) {
                                    'active' => 'success',
                                    'pending_review', 'paused' => 'warning',
                                    'draft' => 'secondary',
                                    default => 'error'
                                } ?>">
                                    <?= e($job['status'] === 'pending_review' ? 'Pending Review' : ucfirst($job['status'])) ?>
                                </span>
                            </td>
                            <td class="nh-p-16 nh-ta-right" data-label="Actions">
                                <div class="rec-job-actions">
                                    <?php if ($job['status'] === 'active'): ?>
                                        <a href="<?= e(url('/recruiter/ads/promote?job_id=' . $job['id'])) ?>" class="btn btn-ghost nh-p-6-12 nh-fs-13 nh-c-primary" title="Promote Job" aria-label="Promote Job">
                                            <i class="fas fa-rocket"></i> Promote
                                        </a>
                                    <?php endif; ?>
                                    <a href="<?= e(url('/recruiter/applicants/' . $job['id'])) ?>" class="btn btn-ghost nh-p-6-12 nh-fs-13" title="View Applicants">
                                        <i class="fas fa-eye" aria-hidden="true"></i> Applicants
                                    </a>

                                    <a href="<?= e(url('/recruiter/applicants/' . $job['id'] . '/export')) ?>" class="btn btn-ghost nh-p-6-12 nh-fs-13 nh-c-green" title="Export Applicants (CSV)" aria-label="CSV export applicants">
                                        <i class="fas fa-file-csv" aria-hidden="true"></i> CSV
                                    </a>
                                    
                                    <a href="<?= e(url('/recruiter/jobs/' . $job['id'] . '/kanban')) ?>" class="btn btn-ghost nh-p-6-12 nh-fs-13 nh-c-primary" title="Kanban Pipeline" aria-label="Kanban Pipeline">
                                        <i class="fas fa-columns" aria-hidden="true"></i> Kanban
                                    </a>
                                    
                                    <a href="<?= e(url('/recruiter/jobs/edit/' . $job['id'])) ?>" class="btn btn-ghost nh-p-6-12 nh-fs-13 nh-c-accent" title="Edit Job" aria-label="Edit Job">
                                        <i class="fas fa-edit"></i> Edit
                                    </a>
                                    
                                    <!-- Toggle status (Pause/Resume) -->
                                    <?php if (in_array($job['status'], ['draft', 'pending_review', 'rejected', 'expired', 'closed'], true)): ?>
                                        <button type="button" class="btn btn-ghost" style="color:var(--text-muted); cursor:not-allowed;" title="<?= e(match($job['status']) {
                                            'pending_review' => 'Pending Admin Review — Awaiting Approval',
                                            'rejected' => 'Rejected by Admin — Edit & Resubmit',
                                            'expired' => 'Expired — Edit deadline to renew',
                                            'closed' => 'Closed — Duplicate or edit to reopen',
                                            default => 'Draft — Edit & Submit when ready'
                                        }) ?>" disabled aria-label="Status Locked">
                                            <i class="fas <?= in_array($job['status'], ['rejected', 'closed'], true) ? 'fa-ban' : 'fa-hourglass-start' ?>"></i>
                                        </button>
                                    <?php else: ?>
                                        <form action="<?= e(url('/recruiter/jobs/toggle/' . $job['id'])) ?>" method="POST" class="nh-m-0">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-ghost nh-p-6-12 nh-fs-13 nh-c-warning" title="<?= $job['status'] === 'active' ? 'Pause Job' : 'Activate Job' ?>" aria-label="<?= $job['status'] === 'active' ? 'Pause Job' : 'Activate Job' ?>">
                                                <i class="fas <?= $job['status'] === 'active' ? 'fa-pause' : 'fa-play' ?>"></i>
                                            </button>
                                        </form>
                                        <form action="<?= e(url('/recruiter/jobs/close/' . $job['id'])) ?>" method="POST" class="nh-m-0" data-confirm="Close this job? It will stop accepting new applications while keeping existing applicants intact.">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-ghost nh-p-6-12 nh-fs-13 nh-c-danger" title="Close Job" aria-label="Close Job">
                                                <i class="fas fa-lock"></i> Close
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <!-- Duplicate job -->
                                    <form action="<?= e(url('/recruiter/jobs/duplicate/' . $job['id'])) ?>" method="POST" class="nh-m-0">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-ghost nh-p-6-12 nh-fs-13" title="Duplicate Job as Draft" aria-label="Duplicate Job">
                                            <i class="fas fa-copy"></i>
                                        </button>
                                    </form>
                                    
                                    <!-- Delete job -->
                                    <form action="<?= e(url('/recruiter/jobs/delete/' . $job['id'])) ?>" method="POST" class="nh-m-0" data-confirm="Are you sure you want to delete and archive this job listing? Existing candidate applications remain preserved in your records." data-confirm-type="danger" data-confirm-title="Delete Job Listing" data-confirm-text="Delete Listing">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-ghost nh-p-6-12 nh-fs-13 nh-c-danger" title="Delete Job" aria-label="Delete Job">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Pagination -->
        <?php if ($jobs['total_pages'] > 1): ?>
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-mt-20 nh-p-16">
                <span class="nh-c-muted nh-fs-14">
                    Page <?= (int)$jobs['current_page'] ?> of <?= (int)$jobs['total_pages'] ?>
                </span>
                <div class="nh-d-flex nh-gap-8">
                    <?php 
                    $prevParams = array_merge($_GET, ['page' => $jobs['current_page'] - 1]);
                    $nextParams = array_merge($_GET, ['page' => $jobs['current_page'] + 1]);
                    ?>
                    <?php if ($jobs['has_prev']): ?>
                        <a href="?<?= e(http_build_query($prevParams)) ?>" class="btn btn-secondary btn-sm">Previous</a>
                    <?php else: ?>
                        <button type="button" class="btn btn-secondary btn-sm" disabled>Previous</button>
                    <?php endif; ?>
                    
                    <?php if ($jobs['has_next']): ?>
                        <a href="?<?= e(http_build_query($nextParams)) ?>" class="btn btn-secondary btn-sm">Next</a>
                    <?php else: ?>
                        <button type="button" class="btn btn-secondary btn-sm" disabled>Next</button>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<script nonce="<?= cspNonce() ?>">
(function() {
    var bindTab = typeof window.registerTabListener === 'function'
        ? window.registerTabListener
        : function(target, evt, fn, opts) { target.addEventListener(evt, fn, opts); };
    var lastJobStateSig = null;
    var jobsRefreshTimer = null;

    function refreshManageJobsTable() {
        var tbody = document.getElementById('recruiterManageJobsTbody');
        if (!tbody) return;
        fetch(window.location.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, cache: 'no-store' })
            .then(function(r) { return r.ok ? r.text() : ''; })
            .then(function(html) {
                if (!html) return;
                var doc = new DOMParser().parseFromString(html, 'text/html');
                var nextTbody = doc.getElementById('recruiterManageJobsTbody');
                var curTbody = document.getElementById('recruiterManageJobsTbody');
                if (nextTbody && curTbody) curTbody.innerHTML = nextTbody.innerHTML;
            })
            .catch(function() {});
    }

    bindTab(window, 'nexhire:new_application', function(e) {
        const data = e.detail;
        if (!data || !data.job_id) return;

        const cell = document.getElementById('recruiter-manage-job-apps-' + data.job_id);
        if (cell) {
            const countNumEl = cell.querySelector('.app-count-num');
            if (countNumEl) {
                const current = parseInt(countNumEl.textContent) || 0;
                countNumEl.textContent = current + 1;
                cell.classList.remove('metric-pulse');
                void cell.offsetWidth;
                cell.classList.add('metric-pulse');
            }
        }
    });

    bindTab(window, 'nexhire:new_notification', function(e) {
        var n = e.detail;
        if (!n) return;
        var title = String(n.title || '').toLowerCase();
        var link = String(n.link || '').toLowerCase();
        if (title.includes('job') || link.includes('/recruiter/jobs')) {
            clearTimeout(jobsRefreshTimer);
            jobsRefreshTimer = setTimeout(refreshManageJobsTable, 300);
        }
    });

    bindTab(window, 'nexhire:metrics_updated', function(e) {
        var m = e.detail;
        if (!m || m.active_jobs === undefined) return;
        var sig = String(m.total_jobs || '') + '|' + String(m.active_jobs || '') + '|' + String(m.pending_paused_jobs || '');
        if (lastJobStateSig !== null && lastJobStateSig !== sig) {
            clearTimeout(jobsRefreshTimer);
            jobsRefreshTimer = setTimeout(refreshManageJobsTable, 400);
        }
        lastJobStateSig = sig;
    });

    bindTab(document, 'tab:unload', function() { clearTimeout(jobsRefreshTimer); });
})();
</script>

