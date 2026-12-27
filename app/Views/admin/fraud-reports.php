<div class="dashboard-header nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16 nh-max-w-100">
    <div class="nh-flex-min-240">
        <div class="nh-fs-12 nh-c-muted nh-mb-6 nh-d-flex nh-ai-center nh-gap-6">
            <a href="<?= url('/admin/dashboard') ?>" class="nh-c-muted nh-td-none"><i class="fas fa-th-large"></i> Dashboard</a>
            <span>/</span>
            <span class="nh-c-muted">Trust & Safety</span>
            <span>/</span>
            <span class="nh-c-text nh-fw-600">Fraud & Abuse Reports</span>
        </div>
        <h1 class="dashboard-title"><i class="fas fa-shield-virus nh-c-red"></i> Fraud & Platform Abuse Reports</h1>
        <p class="dashboard-subtitle">Manage and investigate reported fraud, fake jobs, and recruiter misconduct.</p>
    </div>
    <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap nh-max-w-100">
        <a href="<?= url('/admin/jobs') ?>" class="btn btn-outline btn-sm"><i class="fas fa-briefcase"></i> Job Moderation</a>
        <a href="<?= url('/admin/companies') ?>" class="btn btn-outline btn-sm"><i class="fas fa-building"></i> Companies & KYC</a>
        <a href="<?= url('/admin/users') ?>" class="btn btn-outline btn-sm"><i class="fas fa-users"></i> Users</a>
    </div>
</div>

<!-- Status Filter Tabs -->
<div id="fraudReportsLiveWrap">
<div class="card mb-3">
    <div class="card-body">
        <div class="d-flex gap-2 flex-wrap">
            <a href="<?= url('/admin/fraud-reports') ?>" class="btn btn-sm <?= empty($statusFilter) ? 'btn-primary' : 'btn-secondary' ?>">
                All (<?= (int)array_sum($statusCounts ?? []) ?>)
            </a>
            <?php 
            $statusInfo = [
                'open' => ['icon' => 'fa-exclamation-circle', 'class' => 'btn-danger'],
                'investigating' => ['icon' => 'fa-search', 'class' => 'btn-warning'],
                'resolved' => ['icon' => 'fa-check-circle', 'class' => 'btn-success'],
                'dismissed' => ['icon' => 'fa-times-circle', 'class' => 'btn-secondary'],
            ];
            foreach ($statusInfo as $st => $info): ?>
                <a href="<?= url('/admin/fraud-reports') ?>?status=<?= e($st) ?>" 
                   class="btn btn-sm <?= $statusFilter === $st ? e($info['class']) : 'btn-outline' ?>">
                    <i class="fas <?= e($info['icon']) ?>"></i>
                    <?= e(ucfirst($st)) ?> (<?= (int)($statusCounts[$st] ?? 0) ?>)
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- Reports Table -->
<div class="card">
    <div class="card-header">
        <h3><i class="fas fa-flag"></i> Reports (<?= (int)$total ?>)</h3>
    </div>
    <div class="card-body">
        <?php if (empty($reports)): ?>
            <div class="empty-state">
                <i class="fas fa-check-circle fa-3x text-success mb-2"></i>
                <p>No fraud reports found. The platform is clean!</p>
            </div>
        <?php else: ?>
            <?php foreach ($reports as $r): ?>
            <div class="card mb-2" style="border-left: 4px solid <?= match($r['status']) {
                'open' => 'var(--danger, #e74c3c)',
                'investigating' => 'var(--warning, #f39c12)',
                'resolved' => 'var(--success, #27ae60)',
                'dismissed' => 'var(--text-muted, #95a5a6)',
                default => '#ccc'
            } ?>;">
                <div class="card-body">
                    <div class="d-flex justify-between align-center mb-2">
                        <div>
                            <strong>#<?= (int)$r['id'] ?></strong> — 
                            <span class="badge badge-<?= match($r['category']) {
                                'fake_job' => 'danger',
                                'money_demand' => 'danger',
                                'harassment' => 'warning',
                                'spam' => 'info',
                                'impersonation' => 'warning',
                                default => 'secondary'
                            } ?>"><?= e(ucwords(str_replace('_', ' ', $r['category']))) ?></span>
                            
                            <?php
                            $statusBadge = match($r['status']) {
                                'open' => 'badge-danger',
                                'investigating' => 'badge-warning',
                                'resolved' => 'badge-success',
                                'dismissed' => 'badge-secondary',
                                default => 'badge-info'
                            };
                            ?>
                            <span class="badge <?= e($statusBadge) ?>"><?= e(ucfirst($r['status'])) ?></span>
                        </div>
                        <small class="text-muted"><?= e(formatDateTime((string)$r['created_at'])) ?></small>
                    </div>
                    
                    <p class="mb-1"><?= nl2br(htmlspecialchars($r['description'])) ?></p>
                    
                    <div class="text-sm text-muted mb-2">
                        <strong>Reported by:</strong> <?= htmlspecialchars($r['reporter_name']) ?> (<?= htmlspecialchars($r['reporter_email']) ?>)
                        <?php if ($r['reported_user_name']): ?>
                            <br><strong>Reported User:</strong> <?= htmlspecialchars($r['reported_user_name']) ?>
                        <?php endif; ?>
                        <?php if ($r['reported_company_name']): ?>
                            <br><strong>Reported Company:</strong> <?= htmlspecialchars($r['reported_company_name']) ?>
                        <?php endif; ?>
                        <?php if ($r['reported_job_title']): ?>
                            <br><strong>Related Job:</strong> <?= htmlspecialchars($r['reported_job_title']) ?>
                        <?php endif; ?>
                        <?php if (!empty($r['action_taken'])): ?>
                            <br><strong>Enforcement Applied:</strong>
                            <span class="badge badge-danger"><?= e(ucfirst((string)$r['action_taken'])) ?></span>
                            <?php if (!empty($r['enforcement_scope'])): ?>
                                <span class="badge badge-secondary">Scope: <?= e(ucfirst((string)$r['enforcement_scope'])) ?></span>
                            <?php endif; ?>
                        <?php endif; ?>
                        <?php if ($r['admin_notes']): ?>
                            <br><strong>Admin Notes:</strong> <?= nl2br(htmlspecialchars($r['admin_notes'])) ?>
                        <?php endif; ?>
                        <?php if ($r['resolver_name']): ?>
                            <br><strong>Resolved by:</strong> <?= htmlspecialchars($r['resolver_name']) ?>
                            at <?= e(formatDateTime((string)$r['resolved_at'])) ?>
                        <?php endif; ?>
                    </div>
                    
                    <?php if (in_array($r['status'], ['open', 'investigating'])): ?>
                    <div class="nh-d-flex nh-flex-col nh-gap-10 nh-mt-10">
                        <form method="POST" action="<?= e(url('/admin/fraud-reports/status/' . $r['id'])) ?>" class="d-flex gap-2 align-center flex-wrap">
                            <?= csrf_field() ?>
                            <select name="status" aria-label="Update fraud report status" class="form-control form-control-sm nh-w-auto">
                                <option value="investigating" <?= $r['status'] === 'investigating' ? 'selected' : '' ?>>Investigating</option>
                                <option value="resolved">Resolved</option>
                                <option value="dismissed">Dismissed</option>
                            </select>
                            <input type="text" name="admin_notes" aria-label="Admin notes for report" class="form-control form-control-sm" placeholder="Admin notes..." value="<?= htmlspecialchars($r['admin_notes'] ?? '') ?>">
                            <button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-save"></i> Update Status</button>
                        </form>
                        <form method="POST" action="<?= e(url('/admin/fraud-reports/enforce/' . $r['id'])) ?>" class="d-flex gap-2 align-center flex-wrap nh-p-10 nh-br-8 nh-bg-sec nh-b-border" data-confirm="Apply this moderation enforcement action? Sanctions (Suspend/Ban) immediately lock target sessions and remove active listings." data-confirm-type="danger" data-confirm-title="Confirm Enforcement Action" data-confirm-text="Apply Enforcement">
                            <?= csrf_field() ?>
                            <span class="nh-fs-12 nh-fw-700 nh-c-danger"><i class="fas fa-gavel"></i> Enforce:</span>
                            <select name="action" aria-label="Enforcement action" class="form-control form-control-sm nh-w-auto" required>
                                <option value="warn">Issue Warning</option>
                                <option value="restrict">Restrict Posting</option>
                                <option value="suspend">Suspend</option>
                                <option value="ban">Permanent Ban</option>
                                <option value="dismiss">Dismiss Report</option>
                            </select>
                            <select name="scope" aria-label="Enforcement target scope" class="form-control form-control-sm nh-w-auto">
                                <?php if (!empty($r['reported_user_id'])): ?>
                                    <option value="user">Target User</option>
                                <?php endif; ?>
                                <?php if (!empty($r['reported_company_id'])): ?>
                                    <option value="company">Entire Company &amp; Jobs</option>
                                <?php endif; ?>
                                <?php if (!empty($r['reported_job_id'])): ?>
                                    <option value="job">Reported Job Only</option>
                                <?php endif; ?>
                            </select>
                            <input type="text" name="admin_notes" aria-label="Enforcement reason" class="form-control form-control-sm" placeholder="Enforcement reason / audit note..." value="<?= htmlspecialchars($r['admin_notes'] ?? '') ?>">
                            <button type="submit" class="btn btn-sm btn-danger"><i class="fas fa-shield-alt"></i> Enforce Action</button>
                        </form>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
            
            <!-- Pagination -->
            <?php if ($totalPages > 1):
                $fraudQueryBase = array_filter([
                    'status' => $statusFilter ?: null,
                    'category' => $categoryFilter ?: null,
                    'date_from' => ($filters['date_from'] ?? '') !== '' ? $filters['date_from'] : null,
                    'date_to' => ($filters['date_to'] ?? '') !== '' ? $filters['date_to'] : null,
                ], static fn($v) => $v !== null && $v !== '');
            ?>
            <div class="pagination-wrap mt-3">
                <?php for ($p = 1; $p <= $totalPages; $p++):
                    $pageQs = http_build_query(array_merge($fraudQueryBase, ['page' => (int)$p]));
                ?>
                    <a href="<?= url('/admin/fraud-reports') ?>?<?= e($pageQs) ?>" 
                       class="btn btn-sm <?= $p == $page ? 'btn-primary' : 'btn-secondary' ?>"><?= (int)$p ?></a>
                <?php endfor; ?>
            </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
</div>
<script nonce="<?= cspNonce() ?>">
(function() {
    var bindTab = typeof window.registerTabListener === 'function'
        ? window.registerTabListener
        : function(target, evt, fn, opts) { target.addEventListener(evt, fn, opts); };
    var lastOpenFraud = <?= (int)($statusCounts['open'] ?? 0) ?>;
    var refreshTimer = null;

    function isEditingFraudForm() {
        var active = document.activeElement;
        if (!active) return false;
        var wrap = document.getElementById('fraudReportsLiveWrap');
        return wrap && wrap.contains(active) && ['INPUT', 'SELECT', 'TEXTAREA'].includes(active.tagName);
    }

    function refreshFraudReports() {
        if (isEditingFraudForm()) return;
        fetch(window.location.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, cache: 'no-store' })
            .then(function(r) { return r.ok ? r.text() : ''; })
            .then(function(html) {
                if (!html || isEditingFraudForm()) return;
                var doc = new DOMParser().parseFromString(html, 'text/html');
                var nextWrap = doc.getElementById('fraudReportsLiveWrap');
                var curWrap = document.getElementById('fraudReportsLiveWrap');
                if (nextWrap && curWrap) curWrap.innerHTML = nextWrap.innerHTML;
            })
            .catch(function() {});
    }

    bindTab(window, 'nexhire:metrics_updated', function(e) {
        var m = e.detail;
        if (!m || m.open_fraud === undefined) return;
        var nextOpen = parseInt(m.open_fraud, 10);
        if (nextOpen !== lastOpenFraud) {
            lastOpenFraud = nextOpen;
            clearTimeout(refreshTimer);
            refreshTimer = setTimeout(refreshFraudReports, 350);
        }
    });
    bindTab(document, 'tab:unload', function() { clearTimeout(refreshTimer); });
})();
</script>
