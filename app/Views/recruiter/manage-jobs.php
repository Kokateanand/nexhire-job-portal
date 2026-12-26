<div class="dashboard-header">
    <div>
        <h1 class="dashboard-title">Manage Jobs</h1>
        <p class="dashboard-subtitle">Track, edit, toggle, and view applicants for your active and draft job listings.</p>
    </div>
    <a href="<?= url('/recruiter/jobs/create') ?>" class="btn btn-primary"><i class="fas fa-plus"></i> Post a Job</a>
</div>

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
                                        <?= e(ucfirst($job['job_type'])) ?> · <?= e(ucfirst($job['work_type'])) ?>
                                    </div>
                                </div>
                            </td>
                            <td class="nh-p-16" data-label="Date Posted"><?= e(formatDate((string)$job['created_at'])) ?></td>
                            <td class="nh-p-16" id="recruiter-manage-job-apps-<?= (int)$job['id'] ?>" data-label="Applicants">
                                <a href="<?= e(url('/recruiter/applicants/' . $job['id'])) ?>" class="badge info nh-td-none nh-fw-600" aria-label="<?= (int)$job['applications_count'] ?> Applicants">
                                    <i class="fas fa-users"></i> <span class="app-count-num"><?= (int)$job['applications_count'] ?></span> Applicants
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
                                <div class="nh-d-iflex nh-gap-8">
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
                                    <?php if (in_array($job['status'], ['draft', 'pending_review', 'rejected', 'expired'], true)): ?>
                                        <button type="button" class="btn btn-ghost" style="padding:6px 12px; font-size:13px; color:var(--text-muted); cursor:not-allowed;" title="<?= e(match($job['status']) {
                                            'pending_review' => 'Pending Admin Approval',
                                            'rejected' => 'Rejected by Admin',
                                            'expired' => 'Expired — Edit deadline to renew',
                                            default => 'Draft — Complete KYC & Save to Submit'
                                        }) ?>" disabled aria-label="Status Locked">
                                            <i class="fas <?= $job['status'] === 'rejected' ? 'fa-ban' : 'fa-hourglass-start' ?>"></i>
                                        </button>
                                    <?php else: ?>
                                        <form action="<?= e(url('/recruiter/jobs/toggle/' . $job['id'])) ?>" method="POST" class="nh-m-0">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-ghost nh-p-6-12 nh-fs-13 nh-c-warning" title="<?= $job['status'] === 'active' ? 'Pause Job' : 'Activate Job' ?>" aria-label="<?= $job['status'] === 'active' ? 'Pause Job' : 'Activate Job' ?>">
                                                <i class="fas <?= $job['status'] === 'active' ? 'fa-pause' : 'fa-play' ?>"></i>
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
                                    <form action="<?= e(url('/recruiter/jobs/delete/' . $job['id'])) ?>" method="POST" class="nh-m-0" data-confirm="Are you sure you want to delete this job listing? All applicant history will be lost." data-confirm-type="danger" data-confirm-title="Delete Job Listing" data-confirm-text="Delete Listing">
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

