<div class="page-shell-20">
<div class="container">
    <!-- Semantic Visual Breadcrumb Navigation -->
    <nav aria-label="Breadcrumb" class="site-breadcrumbs comp-breadcrumbs">
        <ol class="nh-d-flex nh-flex-wrap nh-ai-center nh-gap-8 nh-list-none nh-p-0 nh-m-0">
            <li><a href="<?= url('/') ?>" class="nh-c-muted nh-td-none"><i class="fas fa-home" aria-hidden="true"></i> Home</a></li>
            <li aria-hidden="true" class="breadcrumbs-sep">/</li>
            <li><a href="<?= url('/companies') ?>" class="nh-c-muted nh-td-none">Companies</a></li>
            <li aria-hidden="true" class="breadcrumbs-sep">/</li>
            <li aria-current="page" class="nh-c-text nh-fw-600"><?= e($company['name'] ?? 'Company Profile') ?></li>
        </ol>
    </nav>

    <div class="grid responsive-split-sidebar nh-split-sidebar-340 nh-gap-30">
        <!-- Main -->
        <div>
            <!-- Company Header -->
            <div class="glass-card mb-3">
                <?php if (!empty($company['cover_path'])): ?>
                <div class="comp-cover-banner">
                    <img src="<?= e(webpAsset('uploads/' . $company['cover_path'])) ?>" alt="<?= e($company['name'] ?? 'Company') ?> Cover Banner" width="800" height="160" class="nh-w-100 nh-h-100 nh-obj-cover" loading="lazy" decoding="async">
                </div>
                <?php endif; ?>

                <div class="nh-d-flex nh-ai-start nh-gap-20 nh-flex-wrap">
                    <div class="comp-logo-box">
                        <?php if (!empty($company['logo_path'])): ?>
                        <img src="<?= e(webpAsset('uploads/' . $company['logo_path'])) ?>" width="72" height="72" class="nh-w-100 nh-h-100 nh-obj-cover" alt="<?= e($company['name'] ?? 'Company') ?> Logo" loading="lazy" decoding="async">
                        <?php else: ?>
                        <i class="fas fa-building comp-logo-placeholder"></i>
                        <?php endif; ?>
                    </div>
                    <div class="nh-flex-1">
                        <div class="nh-d-flex nh-ai-center nh-gap-10 nh-flex-wrap nh-mb-6">
                            <h1 class="comp-name-h1"><?= e($company['name'] ?? '') ?></h1>
                            <?php if (!empty($company['is_verified'])): ?><span class="comp-verified-pill"><i class="fas fa-check-circle"></i> Verified Employer</span><?php endif; ?>
                            <button type="button" class="btn btn-outline btn-sm nh-br-20 nh-fs-12 nh-c-muted nh-ml-auto" data-csp-click="openReportCompanyModal" title="Report this company profile">
                                <i class="fas fa-flag"></i> Report
                            </button>
                        </div>
                        <div class="nh-d-flex nh-gap-16 nh-fs-13 nh-c-muted nh-flex-wrap">
                            <?php if (!empty($company['industry'])): ?><span><i class="fas fa-industry"></i> <?= e($company['industry']) ?></span><?php endif; ?>
                            <?php if (!empty($company['employee_count'])): ?><span><i class="fas fa-users"></i> <?= e($company['employee_count']) ?> employees</span><?php endif; ?>
                            <?php if (!empty($company['city'])): ?><span><i class="fas fa-map-marker-alt"></i> <?= e($company['city']) ?><?= !empty($company['state']) ? ', ' . e($company['state']) : '' ?></span><?php endif; ?>
                            <?php if (!empty($company['phone'])): ?><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $company['phone'])) ?>" class="nh-c-primary nh-td-none"><i class="fas fa-phone-alt"></i> <?= e($company['phone']) ?></a><?php endif; ?>
                            <?php if (!empty($company['website'])): ?><a href="<?= e($company['website']) ?>" target="_blank" rel="noopener noreferrer" class="nh-c-primary"><i class="fas fa-globe"></i> Website</a><?php endif; ?>
                        </div>
                        <div class="nh-d-flex nh-gap-24 nh-mt-14">
                            <div class="text-center"><div class="comp-stat-val-jobs"><?= (int)($company['open_jobs'] ?? 0) ?></div><div class="nh-fs-11 nh-c-muted">Open Jobs</div></div>
                            <?php if (!empty($company['review_count']) && $company['review_count'] > 0): ?>
                            <div class="text-center"><div class="comp-stat-val-rating">⭐ <?= number_format($company['avg_rating'], 1) ?></div><div class="nh-fs-11 nh-c-muted"><?= (int)$company['review_count'] ?> Reviews</div></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php if (!empty($company['description'])): ?>
                <div class="comp-desc-block">
                    <?= nl2br(e($company['description'])) ?>
                </div>
                <?php endif; ?>

                <?php if (!empty($company['mission']) || !empty($company['culture']) || !empty($company['benefits'])): ?>
                <div class="comp-values-grid">
                    <?php if (!empty($company['mission'])): ?>
                        <div class="nh-bg-sec nh-b-border nh-br-12 nh-p-16">
                            <h2 class="nh-mb-8 nh-fs-13 nh-tt-upper nh-ls-05 nh-c-primary"><i class="fas fa-bullseye"></i> Mission &amp; Vision</h2>
                            <div class="nh-fs-13 nh-c-sec nh-lh-16"><?= nl2br(e($company['mission'])) ?></div>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($company['culture'])): ?>
                        <div class="nh-bg-sec nh-b-border nh-br-12 nh-p-16">
                            <h2 class="nh-mb-8 nh-fs-13 nh-tt-upper nh-ls-05 nh-c-accent"><i class="fas fa-heart"></i> Workplace Culture</h2>
                            <div class="nh-fs-13 nh-c-sec nh-lh-16"><?= nl2br(e($company['culture'])) ?></div>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($company['benefits'])): ?>
                        <div class="nh-bg-sec nh-b-border nh-br-12 nh-p-16">
                            <h2 class="nh-mb-8 nh-fs-13 nh-tt-upper nh-ls-05 nh-c-amber"><i class="fas fa-gift"></i> Benefits &amp; Perks</h2>
                            <div class="nh-fs-13 nh-c-sec nh-lh-16"><?= nl2br(e($company['benefits'])) ?></div>
                        </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>

            <!-- Open Jobs -->
            <div class="glass-card mb-3">
                <h2 class="comp-sec-h2--mb"><i class="fas fa-briefcase nh-c-primary"></i> Open Positions (<?= count($jobs) ?>)</h2>
                <?php if (empty($jobs)): ?>
                <div class="empty-state"><div class="empty-state-icon"><i class="fas fa-briefcase"></i></div><div class="empty-state-title">No open positions right now</div></div>
                <?php else: ?>
                <div class="nh-d-flex nh-flex-col nh-gap-12">
                    <?php foreach ($jobs as $job): ?>
                    <a href="<?= e(jobUrl($job)) ?>" class="company-open-job-card nh-td-none nh-d-flex nh-jc-between nh-ai-center nh-p-14 nh-bg-sec nh-b-border nh-br-12 nh-tr-all-200">
                        <div>
                            <div class="nh-fw-600 nh-c-text nh-mb-4"><?= e($job['title']) ?></div>
                            <div class="nh-fs-12 nh-c-muted nh-d-flex nh-gap-10 nh-flex-wrap">
                                <?php if (!empty($job['city'])): ?><span><i class="fas fa-map-marker-alt"></i> <?= e($job['city']) ?></span><?php endif; ?>
                                <span><i class="fas fa-clock"></i> <?= e(ucfirst(str_replace('_',' ', $job['work_type'] ?? 'full_time'))) ?></span>
                                <span><i class="fas fa-layer-group"></i> <?= e(ucfirst(str_replace('_',' ', $job['job_type'] ?? 'direct'))) ?></span>
                            </div>
                        </div>
                        <div class="nh-ta-right">
                            <?php if (!empty($job['salary_min']) || !empty($job['salary_max'])): ?>
                            <div class="nh-fw-700 nh-c-accent nh-fs-13"><?= formatSalaryRange($job['salary_min'] ?? null, $job['salary_max'] ?? null) ?></div>
                            <?php endif; ?>
                            <div class="nh-fs-11 nh-c-muted"><?= timeAgo($job['created_at']) ?></div>
                        </div>
                    </a>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>

            <!-- Reviews Section -->
            <div class="glass-card">
                <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-20">
                    <h2 class="comp-sec-h2"><i class="fas fa-star nh-c-warning"></i> Employee Reviews</h2>
                    <?php if (Session::isLoggedIn() && !$hasReviewed): ?>
                    <button type="button" data-toggle-display="reviewForm" class="btn btn-outline btn-sm"><i class="fas fa-plus"></i> Write Review</button>
                    <?php endif; ?>
                </div>

                <!-- Review Form (hidden by default) -->
                <?php if (Session::isLoggedIn() && !$hasReviewed): ?>
                <div id="reviewForm" class="comp-review-form">
                    <h3 class="comp-review-form-title">Share Your Experience at <?= e($company['name']) ?></h3>
                    <form method="POST" action="<?= e(url('/companies/' . $company['id'] . '/review')) ?>">
                        <?= csrf_field() ?>
                        <div class="grid grid-2 gap-2">
                            <div class="form-group">
                                <label class="form-label">Overall Rating</label>
                                <div class="nh-d-flex nh-gap-8">
                                    <?php for ($i=1; $i<=5; $i++): ?>
                                    <label class="nh-cur-pointer"><input type="radio" name="overall_rating" value="<?= (int)$i ?>" required class="comp-rating-radio"><span class="star-btn comp-star-btn" data-val="<?= (int)$i ?>">⭐</span></label>
                                    <?php endfor; ?>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Designation / Role</label>
                                <input type="text" name="designation" class="form-control" placeholder="Software Engineer, Manager...">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Review Title</label>
                                <input type="text" name="title" class="form-control" placeholder="Great company with good culture">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Employment Type</label>
                                <select name="employment_type" class="form-control">
                                    <option value="full_time">Full Time</option><option value="part_time">Part Time</option>
                                    <option value="contract">Contract</option><option value="intern">Intern</option>
                                    <option value="former">Former Employee</option>
                                </select>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">✅ Pros (What's good)</label>
                            <textarea name="pros" class="form-control" rows="3" placeholder="Good work-life balance, friendly team..."></textarea>
                        </div>
                        <div class="form-group">
                            <label class="form-label">❌ Cons (What could improve)</label>
                            <textarea name="cons" class="form-control" rows="3" placeholder="Long hours, limited growth..."></textarea>
                        </div>
                        <?= CaptchaService::renderWidget('company_review') ?>
                        <div class="nh-d-flex nh-ai-center nh-gap-12">
                            <label class="nh-d-flex nh-ai-center nh-gap-8 nh-fs-14 nh-cur-pointer">
                                <input type="checkbox" name="is_anonymous" value="1"> Post anonymously
                            </label>
                            <button type="submit" class="btn btn-primary">Submit Review</button>
                        </div>
                    </form>
                </div>
                <?php elseif (!Session::isLoggedIn()): ?>
                <div class="nh-bg-sec nh-br-12 nh-p-16 nh-mb-20 nh-ta-center">
                    <a href="<?= url('/login') ?>" class="btn btn-outline btn-sm"><i class="fas fa-sign-in-alt"></i> Login to write a review</a>
                </div>
                <?php endif; ?>

                <!-- Approved Reviews -->
                <?php if (empty($reviews)): ?>
                <div class="empty-state comp-reviews-empty"><div class="empty-state-icon"><i class="fas fa-star"></i></div><div class="empty-state-title">No reviews yet. Be the first!</div></div>
                <?php else: ?>
                <div class="nh-d-flex nh-flex-col nh-gap-16">
                    <?php foreach ($reviews as $review): ?>
                    <div class="nh-bg-sec nh-b-border nh-br-12 nh-p-16">
                        <div class="nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-8 nh-mb-10">
                            <div>
                                <div class="nh-fw-700"><?= $review['is_anonymous'] ? 'Anonymous' : e($review['full_name']) ?></div>
                                <?php if (!empty($review['designation'])): ?><div class="nh-fs-12 nh-c-muted"><?= e($review['designation']) ?></div><?php endif; ?>
                            </div>
                            <div class="nh-d-flex nh-ai-center nh-gap-6">
                                <div class="nh-fs-18"><?= str_repeat('⭐', (int)($review['overall_rating'] ?? 5)) ?><?= str_repeat('☆', max(0, 5 - (int)($review['overall_rating'] ?? 5))) ?></div>
                                <span class="nh-fw-700 nh-c-warning"><?= (int)($review['overall_rating'] ?? 5) ?>/5</span>
                            </div>
                        </div>
                        <?php if (!empty($review['title'])): ?><div class="nh-fw-600 nh-mb-8"><?= e($review['title']) ?></div><?php endif; ?>
                        <?php if (!empty($review['pros'])): ?><div class="nh-mb-6 nh-fs-14"><span class="nh-c-accent nh-fw-600">✅ Pros: </span><?= e($review['pros']) ?></div><?php endif; ?>
                        <?php if (!empty($review['cons'])): ?><div class="nh-fs-14"><span class="nh-c-danger nh-fw-600">❌ Cons: </span><?= e($review['cons']) ?></div><?php endif; ?>
                        <div class="nh-fs-12 nh-c-muted nh-mt-8"><?= timeAgo($review['created_at']) ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Sidebar -->
        <aside>
            <div class="glass-card comp-sidebar-sticky">
                <h2 class="comp-sidebar-title">Company Details</h2>
                <div class="nh-d-flex nh-flex-col nh-gap-12 nh-fs-14">
                    <?php if (!empty($company['website'])): ?>
                    <a href="<?= e($company['website']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline btn-block"><i class="fas fa-globe"></i> Visit Website</a>
                    <?php endif; ?>
                    <?php if (!empty($company['phone'])): ?>
                    <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $company['phone'])) ?>" class="btn btn-secondary btn-block nh-td-none"><i class="fas fa-phone-alt"></i> Call <?= e($company['phone']) ?></a>
                    <?php endif; ?>
                    <a href="<?= e(url('/jobs?search=' . urlencode($company['name'] ?? ''))) ?>" class="btn btn-primary btn-block"><i class="fas fa-briefcase"></i> View All <?= (int)($company['open_jobs'] ?? 0) ?> Jobs</a>
                    <?php if (!empty($company['industry'])): ?>
                    <div class="nh-d-flex nh-jc-between"><span class="nh-c-muted">Industry</span><span><?= e($company['industry']) ?></span></div>
                    <?php endif; ?>
                    <?php if (!empty($company['employee_count'])): ?>
                    <div class="nh-d-flex nh-jc-between"><span class="nh-c-muted">Employees</span><span><?= e($company['employee_count']) ?></span></div>
                    <?php endif; ?>
                    <?php 
                    $dispAddress = !empty($company['address']) ? $company['address'] : (!empty($company['headquarters']) ? $company['headquarters'] : trim((!empty($company['city']) ? $company['city'] : '') . (!empty($company['state']) ? ', ' . $company['state'] : ''), ', '));
                    ?>
                    <?php if (!empty($dispAddress)): ?>
                    <div class="nh-d-flex nh-jc-between"><span class="nh-c-muted">Address</span><span class="nh-ta-right nh-maxw-180"><?= e($dispAddress) ?></span></div>
                    <?php endif; ?>

                    <?php if (Session::isLoggedIn() && Session::isRole(ROLE_JOBSEEKER)): ?>
                        <?php if (!empty($isBlocked)): ?>
                            <form method="POST" action="<?= e(url('/seeker/unblock-company/' . $company['id'])) ?>" class="nh-m-0">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-outline btn-block nh-fs-13" title="Unblock this company to see their jobs again">
                                    <i class="fas fa-unlock"></i> Unblock Company
                                </button>
                            </form>
                        <?php else: ?>
                            <form method="POST" action="<?= e(url('/seeker/block-company/' . $company['id'])) ?>" data-confirm="Block <?= e($company['name']) ?>? Their jobs will be hidden from your search results and their recruiters cannot view your profile." data-confirm-type="danger" data-confirm-title="Block Company" data-confirm-text="Block Company" class="nh-m-0">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-outline btn-block nh-fs-13 nh-c-danger" title="Hide jobs and block recruiters from this company">
                                    <i class="fas fa-ban"></i> Block this Company
                                </button>
                            </form>
                        <?php endif; ?>
                    <?php endif; ?>

                    <button type="button" class="btn btn-ghost btn-block comp-report-trigger" data-csp-click="openReportCompanyModal">
                        <i class="fas fa-flag"></i> Report this Company
                    </button>
                </div>
            </div>
        </aside>
    </div>
</div>
</div>
<div class="page-spacer-60"></div>

<!-- Report Company Modal -->
<div id="reportCompanyModal" class="modal-overlay comp-report-overlay" role="dialog" aria-modal="true" aria-label="Report Company" data-csp-click="closeReportCompanyBackdrop" data-csp-args='["__EVENT__"]'>
    <div class="modal-content nh-modal-panel nh-mw-500 comp-report-card">
        <button type="button" class="modal-close comp-report-close" data-csp-click="closeReportCompanyModal" aria-label="Close">&times;</button>
        <h2 class="comp-report-heading"><i class="fas fa-flag nh-c-danger"></i> Report Company</h2>
        <p class="nh-fs-13 nh-c-sec nh-mb-18">Help us maintain platform security. Please specify why you are reporting <?= e($company['name']) ?>.</p>

        <div id="companyReportError" class="alert alert-error comp-report-alert"></div>
        <div id="companyReportSuccess" class="alert alert-success comp-report-alert"></div>

        <form id="companyReportForm" data-csp-submit="submitCompanyReport" data-csp-args='["__EVENT__"]'>
            <?= csrf_field() ?>
            <div class="form-group nh-mb-14">
                <label class="nh-fw-600 nh-fs-13 nh-mb-6 nh-d-block">Reason <span class="nh-c-danger">*</span></label>
                <select name="reason" id="companyReportReason" required class="form-control nh-w-100">
                    <option value="">Select a reason...</option>
                    <option value="fake_profile">Fake Company / Identity Theft</option>
                    <option value="demanding_money">Demanding Registration or Application Fees</option>
                    <option value="misleading_info">Misleading Job Offers or Fake Salary</option>
                    <option value="harassment">Unprofessional Conduct or Harassment</option>
                    <option value="other">Other Suspicious Activity</option>
                </select>
            </div>
            <div class="form-group nh-mb-18">
                <label class="nh-fw-600 nh-fs-13 nh-mb-6 nh-d-block">Additional Details</label>
                <textarea name="details" id="companyReportDetails" rows="3" class="form-control nh-w-100" placeholder="Provide extra details to help our trust &amp; safety team investigate..."></textarea>
            </div>
            <div class="nh-d-flex nh-jc-end nh-gap-10">
                <button type="button" class="btn btn-secondary" data-csp-click="closeReportCompanyModal">Cancel</button>
                <button type="submit" id="btnSubmitCompanyReport" class="btn btn-danger"><i class="fas fa-flag"></i> Submit Report</button>
            </div>
        </form>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
function openReportCompanyModal() {
    <?php if (!Session::isLoggedIn()): ?>
        if (typeof showAuthPromptModal === 'function') {
            showAuthPromptModal('Report Company', 'Please log in to report suspicious companies or recruiters.');
            return;
        }
        window.location.href = '<?= url('/login') ?>';
        return;
    <?php endif; ?>
    const modal = document.getElementById('reportCompanyModal');
    if (modal) {
        modal.style.display = 'flex';
        modal.classList.add('active');
    }
}
function closeReportCompanyModal() {
    const modal = document.getElementById('reportCompanyModal');
    if (modal) {
        modal.classList.remove('active');
        modal.style.display = 'none';
    }
}
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeReportCompanyModal();
    }
});
function submitCompanyReport(e) {
    e.preventDefault();
    const btn = document.getElementById('btnSubmitCompanyReport');
    const err = document.getElementById('companyReportError');
    const succ = document.getElementById('companyReportSuccess');
    const form = document.getElementById('companyReportForm');

    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Submitting...';
    err.style.display = 'none';
    succ.style.display = 'none';

    const formData = new FormData(form);

    fetch('<?= url('/companies/report/' . $company['id']) ?>', {
        method: 'POST',
        body: formData,
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(r => r.json())
    .then(data => {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-flag"></i> Submit Report';
        if (data.success) {
            if (typeof window.showFormSuccess === 'function') {
                window.showFormSuccess(form, {
                    title: 'Report Submitted Successfully',
                    message: data.message || 'Report submitted successfully. Our trust & safety team will review this.',
                    resetBtnText: null,
                    autoResetMs: 2500,
                    onReset: closeReportCompanyModal
                });
            } else {
                succ.innerText = data.message || 'Report submitted successfully. Our trust & safety team will review this.';
                succ.style.display = 'block';
            }
            setTimeout(closeReportCompanyModal, 2500);
        } else {
            err.innerText = data.error || 'Failed to submit report.';
            err.style.display = 'block';
        }
    })
    .catch(() => {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-flag"></i> Submit Report';
        err.innerText = 'Network error. Please try again.';
        err.style.display = 'block';
    });
}
function closeReportCompanyBackdrop(e) {
    const modal = document.getElementById('reportCompanyModal');
    if (e && modal && e.target === modal) closeReportCompanyModal();
}
if (window.NexHireActions) {
    window.NexHireActions.register({
        openReportCompanyModal: openReportCompanyModal,
        closeReportCompanyModal: closeReportCompanyModal,
        closeReportCompanyBackdrop: closeReportCompanyBackdrop,
        submitCompanyReport: submitCompanyReport
    });
}
</script>
