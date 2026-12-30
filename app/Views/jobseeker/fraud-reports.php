<div class="dashboard-header">
    <div>
        <h1 class="dashboard-title"><i class="fas fa-shield-alt text-primary"></i> My Safety & Fraud Reports</h1>
        <p class="dashboard-subtitle">Track the status of suspicious listings, fee demands, or policy violations you have reported.</p>
    </div>
</div>

<div class="grid grid-4 nh-gap-16 nh-mb-24">
    <?php
    $items = $reports['data'] ?? [];
    $totalCount = $reports['total'] ?? count($items);
    $sc = $reports['status_counts'] ?? null;
    if (is_array($sc)) {
        $openCount = (int)($sc['open'] ?? 0) + (int)($sc['investigating'] ?? 0);
        $resolvedCount = (int)($sc['resolved'] ?? 0) + (int)($sc['action_taken'] ?? 0);
        $dismissedCount = (int)($sc['dismissed'] ?? 0);
    } else {
        $openCount = count(array_filter($items, fn($r) => in_array($r['status'], ['open', 'investigating'])));
        $resolvedCount = count(array_filter($items, fn($r) => $r['status'] === 'resolved'));
        $dismissedCount = count(array_filter($items, fn($r) => $r['status'] === 'dismissed'));
    }
    ?>
    <div class="dashboard-card nh-p-18 nh-d-flex nh-ai-center nh-gap-16">
        <div style="width:44px; height:44px; border-radius:12px; background:rgba(108,99,255,0.1); color:var(--primary); display:flex; align-items:center; justify-content:center; font-size:20px;">
            <i class="fas fa-file-shield"></i>
        </div>
        <div>
            <div class="nh-fs-22 nh-fw-800 nh-c-text"><?= (int)$totalCount ?></div>
            <div class="nh-fs-12 nh-c-muted">Total Filed</div>
        </div>
    </div>
    <div class="dashboard-card nh-p-18 nh-d-flex nh-ai-center nh-gap-16">
        <div style="width:44px; height:44px; border-radius:12px; background:rgba(245,158,11,0.12); color:#92400e; display:flex; align-items:center; justify-content:center; font-size:20px;">
            <i class="fas fa-search-dollar"></i>
        </div>
        <div>
            <div class="nh-fs-22 nh-fw-800 nh-c-text"><?= (int)$openCount ?></div>
            <div class="nh-fs-12 nh-c-muted">Under Investigation</div>
        </div>
    </div>
    <div class="dashboard-card nh-p-18 nh-d-flex nh-ai-center nh-gap-16">
        <div style="width:44px; height:44px; border-radius:12px; background:rgba(4,120,87,0.12); color:#047857; display:flex; align-items:center; justify-content:center; font-size:20px;">
            <i class="fas fa-check-double"></i>
        </div>
        <div>
            <div class="nh-fs-22 nh-fw-800 nh-c-text"><?= (int)$resolvedCount ?></div>
            <div class="nh-fs-12 nh-c-muted">Action Taken</div>
        </div>
    </div>
    <div class="dashboard-card nh-p-18 nh-d-flex nh-ai-center nh-gap-16">
        <div style="width:44px; height:44px; border-radius:12px; background:rgba(71,85,105,0.12); color:#475569; display:flex; align-items:center; justify-content:center; font-size:20px;">
            <i class="fas fa-archive"></i>
        </div>
        <div>
            <div class="nh-fs-22 nh-fw-800 nh-c-text"><?= (int)$dismissedCount ?></div>
            <div class="nh-fs-12 nh-c-muted">Concluded</div>
        </div>
    </div>
</div>

<div class="dashboard-card">
    <?php if (empty($items)): ?>
        <div class="empty-state" style="padding:60px 20px; text-align:center;">
            <div class="empty-state-icon" style="font-size:48px; color:var(--accent); margin-bottom:16px;">
                <i class="fas fa-shield-heart"></i>
            </div>
            <div class="empty-state-title nh-fs-18 nh-fw-700 nh-mb-8">No reports filed</div>
            <p class="empty-state-text nh-maxw-440" style="color:var(--text-secondary); margin:0 auto 20px">
                You haven't submitted any fraud or trust reports. If you ever encounter anyone asking for fees, deposits, or suspicious credentials, report them immediately.
            </p>
            <a href="<?= url('/jobs') ?>" class="btn btn-outline" style="border-radius:24px; padding:8px 22px;">
                <i class="fas fa-search"></i> Browse Safe Jobs
            </a>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-stacked nh-w-100 nh-b-collapse nh-ta-left">
                <thead>
                    <tr class="nh-bb-border nh-c-muted nh-fs-125">
                        <th scope="col" class="nh-p-16">Reference #</th>
                        <th scope="col" class="nh-p-16">Target</th>
                        <th scope="col" class="nh-p-16">Category</th>
                        <th scope="col" class="nh-p-16">Reported Date</th>
                        <th scope="col" class="nh-p-16">Status</th>
                        <th scope="col" class="nh-p-16">Resolution</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $rep): ?>
                        <tr class="nh-bb-border nh-fs-135">
                            <td class="nh-p-16" data-label="Reference #">
                                <strong class="nh-ff-mono nh-c-primary nh-fs-13">
                                    <?= e($rep['report_reference'] ?: ('FR-' . $rep['id'])) ?>
                                </strong>
                            </td>
                            <td class="nh-p-16" data-label="Target">
                                <?php if ($rep['target_type'] === 'job'): ?>
                                    <div>
                                        <span class="badge" style="font-size:10px; background:rgba(108,99,255,0.1); color:var(--primary); padding:2px 6px; border-radius:4px;">JOB</span>
                                        <strong><?= e($rep['job_title'] ?: ('Job #' . $rep['target_id'])) ?></strong>
                                    </div>
                                    <?php if (!empty($rep['company_name'])): ?>
                                        <div class="nh-fs-12 nh-c-muted"><?= e($rep['company_name']) ?></div>
                                    <?php endif; ?>
                                <?php elseif ($rep['target_type'] === 'company'): ?>
                                    <div>
                                        <span class="badge" style="font-size:10px; background:rgba(4,120,87,0.12); color:#047857; padding:2px 6px; border-radius:4px;">EMPLOYER</span>
                                        <strong><?= e($rep['company_name'] ?: ('Company #' . $rep['target_id'])) ?></strong>
                                    </div>
                                <?php elseif ($rep['target_type'] === 'message'): ?>
                                    <div>
                                        <span class="badge" style="font-size:10px; background:rgba(146,64,14,0.12); color:#92400e; padding:2px 6px; border-radius:4px;">MESSAGE</span>
                                        <span>Direct Chat #<?= (int)$rep['target_id'] ?></span>
                                    </div>
                                <?php else: ?>
                                    <span><?= e(ucfirst($rep['target_type'])) ?> #<?= (int)$rep['target_id'] ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="nh-p-16" data-label="Category">
                                <span style="text-transform:capitalize; font-weight:500;">
                                    <?= e(str_replace('_', ' ', (string)($rep['category'] ?? ''))) ?>
                                </span>
                            </td>
                            <td class="nh-p-16 nh-c-muted" data-label="Reported Date">
                                <?= e(formatDateTime((string)$rep['created_at'])) ?>
                            </td>
                            <td class="nh-p-16" data-label="Status">
                                <?php if ($rep['status'] === 'open'): ?>
                                    <span class="badge" style="background:rgba(245,158,11,0.16); color:#92400e; padding:4px 10px; border-radius:12px; font-weight:600; font-size:11px;">
                                        <i class="fas fa-clock"></i> Received
                                    </span>
                                <?php elseif ($rep['status'] === 'investigating'): ?>
                                    <span class="badge" style="background:rgba(29,78,216,0.14); color:#1d4ed8; padding:4px 10px; border-radius:12px; font-weight:600; font-size:11px;">
                                        <i class="fas fa-spinner fa-spin"></i> Investigating
                                    </span>
                                <?php elseif ($rep['status'] === 'resolved'): ?>
                                    <span class="badge" style="background:rgba(4,120,87,0.14); color:#047857; padding:4px 10px; border-radius:12px; font-weight:600; font-size:11px;">
                                        <i class="fas fa-check-circle"></i> Resolved
                                    </span>
                                <?php else: ?>
                                    <span class="badge" style="background:rgba(71,85,105,0.14); color:#475569; padding:4px 10px; border-radius:12px; font-weight:600; font-size:11px;">
                                        <i class="fas fa-times-circle"></i> Closed
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="nh-p-16" data-label="Resolution">
                                <?php if (!empty($rep['action_taken'])): ?>
                                    <span style="font-weight:600; text-transform:capitalize; color:<?= ($rep['action_taken'] === 'ban' || $rep['action_taken'] === 'suspend') ? '#b91c1c' : 'var(--text-primary)' ?>;">
                                        <?= e($rep['action_taken']) ?> Applied
                                    </span>
                                <?php elseif ($rep['status'] === 'resolved'): ?>
                                    <span style="color:#047857; font-weight:600;">Policy Enforced</span>
                                <?php else: ?>
                                    <span class="nh-c-muted nh-fs-12">Under Review</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if (($reports['total_pages'] ?? 1) > 1): ?>
            <div class="nh-d-flex nh-jc-center nh-gap-8 nh-mt-20">
                <?php for ($p = 1; $p <= $reports['total_pages']; $p++): ?>
                    <a href="<?= e(url('/seeker/fraud-reports?page=' . $p)) ?>" 
                       class="btn <?= ($p === (int)$reports['page']) ? 'btn-primary' : 'btn-outline' ?> nh-p-6-14 nh-fs-12 nh-br-8"
>
                        <?= (int)$p ?>
                    </a>
                <?php endfor; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
