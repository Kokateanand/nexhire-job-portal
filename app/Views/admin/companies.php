<?php
$currentStatus = $currentStatus ?? 'all';
$currentType = $currentType ?? 'all';
$typeCounts = $typeCounts ?? ['count_all' => 0, 'count_individual' => 0, 'count_consultancy' => 0, 'count_company' => 0];
?>

<link rel="stylesheet" href="<?= asset('css/admin/companies.css') ?>">

<div class="dashboard-header nh-d-flex nh-jc-between nh-ai-center nh-mb-24">
    <div>
        <h1 class="dashboard-title adm-comp-title">Verification Center</h1>
        <p class="dashboard-subtitle nh-c-muted">Verify recruiter identities and company credentials to build a trusted marketplace.</p>
    </div>
</div>

<div class="dashboard-card adm-comp-tabs-card">
    <div class="nh-d-flex nh-gap-8 nh-ovx-auto nh-p-4">
        <?php
        $tabs = [
            'all' => ['label' => 'All Statuses', 'icon' => 'fa-list'],
            'pending_approval' => ['label' => 'Pending Approval', 'icon' => 'fa-user-clock'],
            'pending_verification' => ['label' => 'Pending Verification', 'icon' => 'fa-building'],
            'approved_accounts' => ['label' => 'Approved Recruiters', 'icon' => 'fa-user-check'],
            'verified_companies' => ['label' => 'Verified Companies', 'icon' => 'fa-check-circle'],
            'rejected' => ['label' => 'Rejected', 'icon' => 'fa-times-circle'],
            'changes_requested' => ['label' => 'Changes Requested', 'icon' => 'fa-exclamation-triangle'],
            'log' => ['label' => 'Verification Logs', 'icon' => 'fa-history']
        ];
        foreach ($tabs as $key => $t):
            $isActive = ($currentStatus === $key);
        ?>
            <a href="?status=<?= e($key) ?>&type=<?= urlencode($currentType) ?>" class="verification-tab adm-comp-tab adm-comp-tab--<?= e($key) ?><?= $isActive ? ' is-active' : '' ?>">
                <i class="fas <?= e($t['icon']) ?> adm-comp-tab-icon"></i>
                <span><?= e($t['label']) ?></span>
            </a>
        <?php endforeach; ?>
    </div>
</div>

<?php if ($currentStatus !== 'log'): ?>
<div class="dashboard-card adm-comp-types-card">
    <div class="nh-d-flex nh-ai-center nh-jc-between nh-flex-wrap nh-gap-16">
        <div class="nh-d-flex nh-gap-8 nh-ovx-auto nh-p-4">
            <?php
            $typeFilters = [
                'all' => ['label' => 'All Types', 'count' => $typeCounts['count_all'] ?? 0, 'icon' => 'fa-users'],
                'individual' => ['label' => 'Individuals', 'count' => $typeCounts['count_individual'] ?? 0, 'icon' => 'fa-user-tie'],
                'consultancy' => ['label' => 'Consultancies', 'count' => $typeCounts['count_consultancy'] ?? 0, 'icon' => 'fa-handshake'],
                'company' => ['label' => 'Direct Companies', 'count' => $typeCounts['count_company'] ?? 0, 'icon' => 'fa-building']
            ];
            foreach ($typeFilters as $tkey => $tVal):
                $isTypeActive = ($currentType === $tkey);
            ?>
                <a href="?status=<?= urlencode($currentStatus) ?>&type=<?= e($tkey) ?>" class="type-filter-tab adm-comp-type-tab adm-comp-type-tab--<?= e($tkey) ?><?= $isTypeActive ? ' is-active' : '' ?>">
                    <i class="fas <?= e($tVal['icon']) ?> adm-comp-type-icon"></i>
                    <span><?= e($tVal['label']) ?> (<?= (int)$tVal['count'] ?>)</span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($currentStatus === 'log'): ?>
    <!-- Verification history logs table -->
    <?php
    $logs = $verificationLogs ?? [];
    ?>
    <div class="dashboard-card">
        <h3 class="nh-ff-heading nh-mb-16 nh-fs-16"><i class="fas fa-history nh-c-primary-l"></i> KYC & Verification Audit Trail</h3>
        <?php if (empty($logs)): ?>
            <div class="adm-comp-empty-logs">
                <i class="far fa-clock adm-comp-empty-logs-icon"></i>
                <div>No verification logs available yet.</div>
            </div>
        <?php else: ?>
            <div class="nh-ovx-auto">
                <table class="table nh-w-100 nh-b-collapse nh-ta-left">
                    <thead>
                        <tr class="nh-bb-border nh-c-muted">
                            <th scope="col" class="nh-p-12">Timestamp</th>
                            <th scope="col" class="nh-p-12">Administrator</th>
                            <th scope="col" class="nh-p-12">Action</th>
                            <th scope="col" class="nh-p-12">Target Entity ID</th>
                            <th scope="col" class="nh-p-12">Details / Reviewer Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($logs as $l): 
                            $badgeMod = match($l['action']) {
                                'recruiter_approved', 'company_verified' => 'approved',
                                'recruiter_rejected', 'company_rejected', 'company_verification_rejected' => 'rejected',
                                default => 'info'
                            };
                            $actionLabel = match($l['action']) {
                                'recruiter_approved' => 'Approved Recruiter ID',
                                'recruiter_rejected' => 'Rejected Recruiter ID',
                                'company_verified' => 'Verified Company Doc',
                                'company_rejected', 'company_verification_rejected' => 'Rejected Company Doc',
                                'recruiter_changes_requested' => 'Changes Requested (Recruiter)',
                                'company_changes_requested' => 'Changes Requested (Company)',
                                default => $l['action']
                            };
                        ?>
                            <tr class="nh-bb-border nh-fs-13">
                                <td class="nh-p-12 nh-c-muted"><?= e(formatDateTime((string)$l['created_at'])) ?></td>
                                <td class="nh-p-12"><strong><?= e($l['admin_name'] ?: 'System') ?></strong></td>
                                <td class="nh-p-12"><span class="badge adm-comp-log-badge adm-comp-log-badge--<?= e($badgeMod) ?>"><?= e($actionLabel) ?></span></td>
                                <td class="nh-p-12 nh-c-muted">#<?= (int)$l['entity_id'] ?> (<?= e($l['entity_type']) ?>)</td>
                                <td class="nh-p-12 nh-c-sec"><?= e($l['description']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php else: ?>
    <!-- Companies list table -->
    <div class="dashboard-card">
        <?php if (empty($companies['data'])): ?>
            <div class="empty-state adm-comp-empty">
                <div class="empty-state-icon adm-comp-empty-icon"><i class="fas fa-user-shield"></i></div>
                <div class="empty-state-title adm-comp-empty-title">No records found</div>
                <p class="empty-state-text nh-c-muted">There are currently no verification records in this category.</p>
            </div>
        <?php else: ?>
            <div class="nh-ovx-auto">
                <table class="table nh-w-100 nh-b-collapse nh-ta-left adm-comp-table">
                    <thead>
                        <tr class="nh-bb-border nh-c-muted">
                            <th scope="col">Recruiter details</th>
                            <th scope="col">Company Profile</th>
                            <th scope="col">Location</th>
                            <th scope="col">Documents & Status</th>
                            <th scope="col">Verification Badge</th>
                            <th scope="col" class="nh-ta-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($companies['data'] as $c): ?>
                            <tr id="row-recruiter-<?= (int)$c['recruiter_user_id'] ?>" data-company-id="<?= !empty($c['company_id']) ? (int)$c['company_id'] : '' ?>" class="adm-comp-row">
                                <!-- Recruiter Details -->
                                <td class="adm-comp-cell">
                                    <div class="nh-d-flex nh-flex-col nh-gap-4">
                                        <strong class="adm-comp-entity-name"><?= e($c['recruiter_name']) ?></strong>
                                        <span class="nh-fs-12 nh-c-muted"><i class="fas fa-envelope"></i> <?= e($c['recruiter_email']) ?></span>
                                        
                                        <!-- Recruiter Account Type Badge -->
                                        <div class="nh-mt-2 nh-mb-4">
                                            <?php 
                                            $atype = $c['account_type'] ?? 'company';
                                            $hfor = $c['hiring_for'] ?? 'own_company';
                                            
                                            if ($atype === 'individual') {
                                                echo '<span class="badge adm-comp-role-badge adm-comp-role-badge--ind"><i class="fas fa-user-tie"></i> Individual Recruiter</span>';
                                            } elseif ($hfor === 'consultancy') {
                                                echo '<span class="badge adm-comp-role-badge adm-comp-role-badge--cons"><i class="fas fa-handshake"></i> Consultancy Agency</span>';
                                            } else {
                                                echo '<span class="badge adm-comp-role-badge adm-comp-role-badge--comp"><i class="fas fa-building"></i> Direct Company</span>';
                                            }
                                            ?>
                                        </div>

                                        <!-- Chat Option -->
                                        <div class="nh-mt-4">
                                            <form action="<?= url('/messages/start') ?>" method="POST" class="nh-d-inline nh-m-0">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="recruiter_id" value="<?= (int)$c['recruiter_user_id'] ?>">
                                                <button type="submit" class="btn btn-ghost btn-sm nh-c-primary nh-p-0 nh-fs-12 nh-d-iflex nh-ai-center nh-gap-6 nh-b-none nh-bg-none nh-cur-pointer" title="Start Chat">
                                                    <i class="fas fa-comment-dots"></i> Chat with Recruiter
                                                </button>
                                            </form>
                                        </div>

                                        <!-- Owner Document Badge Wrapper -->
                                        <div class="owner-status-badge nh-mt-6">
                                            <?php if ($c['owner_document_status'] === 'approved'): ?>
                                                <span class="badge adm-comp-status-pill adm-comp-status-pill--approved"><i class="fas fa-user-check"></i> Account Approved</span>
                                            <?php elseif ($c['owner_document_status'] === 'pending'): ?>
                                                <span class="badge adm-comp-status-pill adm-comp-status-pill--pending"><i class="fas fa-hourglass-half"></i> Pending Account Approval</span>
                                            <?php elseif ($c['owner_document_status'] === 'rejected'): ?>
                                                <span class="badge adm-comp-status-pill adm-comp-status-pill--rejected"><i class="fas fa-times-circle"></i> Account Rejected</span>
                                            <?php elseif ($c['owner_document_status'] === 'changes_requested'): ?>
                                                <span class="badge adm-comp-status-pill adm-comp-status-pill--changes"><i class="fas fa-exclamation-triangle"></i> Account Changes Requested</span>
                                            <?php else: ?>
                                                <span class="badge nh-bg-sec nh-c-muted nh-fs-11 nh-p-4-8 nh-br-20">Not Submitted</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>

                                <!-- Company Profile -->
                                <td class="adm-comp-cell">
                                    <?php if (!empty($c['company_id'])): ?>
                                        <div class="nh-d-flex nh-ai-start nh-gap-10">
                                            <div class="company-logo nh-w-36 nh-h-36 nh-br-6 nh-ov-hidden nh-bg-sec nh-d-flex nh-ai-center nh-jc-center nh-b-border nh-shrink-0">
                                                <?php if (!empty($c['logo_path'])): ?>
                                                    <img loading="lazy" decoding="async" src="<?= e(asset('uploads/' . $c['logo_path'])) ?>" alt="<?= e($c['company_name']) ?> logo" width="36" height="36" class="nh-w-100 nh-h-100 nh-obj-cover">
                                                <?php else: ?>
                                                    <span class="nh-fw-700 nh-fs-12 nh-c-primary"><?= e(mb_substr((string)$c['company_name'], 0, 1)) ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="nh-d-flex nh-flex-col">
                                                <strong class="adm-comp-entity-name"><?= e($c['company_name']) ?></strong>
                                                <span class="nh-fs-11 nh-c-muted nh-mt-2"><?= e($c['company_industry'] ?? 'Not Specified') ?> • Size: <?= e($c['company_employee_count'] ?? 'N/A') ?></span>
                                                <?php if (!empty($c['company_website'])): ?>
                                                    <a href="<?= e($c['company_website']) ?>" target="_blank" class="nh-c-primary nh-td-none nh-fs-11 nh-mt-4">
                                                        <i class="fas fa-external-link-alt"></i> Website
                                                    </a>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php else: ?>
                                        <span class="adm-comp-muted-italic">No Company Profile Created</span>
                                    <?php endif; ?>
                                </td>

                                <!-- Location -->
                                <td class="adm-comp-cell adm-comp-cell--loc">
                                    <?php if (!empty($c['company_id'])): ?>
                                        <div><?= e($c['company_city'] ?? 'N/A') ?><?= !empty($c['company_district']) ? ', ' . e($c['company_district']) : '' ?></div>
                                        <div class="nh-fs-11 nh-c-muted nh-mt-2"><?= e($c['company_state'] ?? 'N/A') ?> (<?= e($c['company_country'] ?? 'India') ?>)</div>
                                    <?php else: ?>
                                        <span class="nh-c-muted">N/A</span>
                                    <?php endif; ?>
                                </td>

                                <!-- Documents & Status -->
                                <td class="adm-comp-cell">
                                    <div class="nh-d-flex nh-flex-col nh-gap-8">
                                        <!-- Owner Doc link -->
                                        <div class="nh-d-flex nh-ai-center nh-gap-6">
                                            <span class="adm-comp-doc-label">Owner Doc:</span>
                                            <?php if (!empty($c['owner_document_path'])): ?>
                                                <?php
                                                    $ownerDocUrl = secureDocumentUrl($c['owner_document_path'], 'owner');
                                                    $ownerDocReady = secureDocumentExists($c['owner_document_path'], 'owner');
                                                ?>
                                                <?php if ($ownerDocReady): ?>
                                                    <a href="<?= e($ownerDocUrl) ?>" target="_blank" class="btn btn-secondary btn-sm nh-p-2-8 nh-fs-11 nh-td-none" title="View Document">
                                                        <i class="fas fa-file-pdf"></i> View
                                                    </a>
                                                <?php else: ?>
                                                    <span class="badge adm-comp-missing-badge" title="File missing from private storage">
                                                        <i class="fas fa-exclamation-circle"></i> Missing File
                                                    </span>
                                                <?php endif; ?>
                                                <?php if ($c['owner_document_status'] === 'pending'): ?>
                                                    <button type="button" class="btn btn-primary btn-sm nh-p-2-8 nh-fs-11 nh-cur-pointer" data-csp-click="openReviewModal" data-csp-arg0="recruiter" data-csp-arg1="<?= (int)$c['recruiter_user_id'] ?>" data-csp-arg1-type="number" data-csp-arg2="<?= e($c['recruiter_name']) ?>" data-csp-arg3="<?= e($ownerDocReady ? $ownerDocUrl : '') ?>">Review</button>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="adm-comp-doc-none">None</span>
                                            <?php endif; ?>
                                        </div>

                                        <!-- Company Doc link -->
                                        <div class="nh-d-flex nh-ai-center nh-gap-6">
                                            <span class="adm-comp-doc-label">Company Doc:</span>
                                            <?php if (!empty($c['company_document_path'])): ?>
                                                <?php
                                                    $compDocUrl = secureDocumentUrl($c['company_document_path'], 'company');
                                                    $compDocReady = secureDocumentExists($c['company_document_path'], 'company');
                                                ?>
                                                <?php if ($compDocReady): ?>
                                                    <a href="<?= e($compDocUrl) ?>" target="_blank" class="btn btn-secondary btn-sm nh-p-2-8 nh-fs-11 nh-td-none" title="View Document">
                                                        <i class="fas fa-file-invoice"></i> View
                                                    </a>
                                                <?php else: ?>
                                                    <span class="badge adm-comp-missing-badge" title="File missing from private storage">
                                                        <i class="fas fa-exclamation-circle"></i> Missing File
                                                    </span>
                                                <?php endif; ?>
                                                <?php if ($c['company_document_status'] === 'pending'): ?>
                                                    <button type="button" class="btn btn-primary btn-sm nh-p-2-8 nh-fs-11 nh-cur-pointer" data-csp-click="openReviewModal" data-csp-arg0="company" data-csp-arg1="<?= (int)$c['company_id'] ?>" data-csp-arg1-type="number" data-csp-arg2="<?= e($c['company_name']) ?>" data-csp-arg3="<?= e($compDocReady ? $compDocUrl : '') ?>">Review</button>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="adm-comp-doc-none">None</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>

                                <!-- Verification Badge Column -->
                                <td class="company-status-badge adm-comp-cell">
                                    <?php if (!empty($c['company_id'])): ?>
                                        <?php if ($c['company_is_verified'] || $c['company_document_status'] === 'verified'): ?>
                                            <span class="badge adm-comp-status-pill adm-comp-status-pill--verified"><i class="fas fa-check-circle"></i> Verified Company</span>
                                        <?php elseif ($c['company_document_status'] === 'pending'): ?>
                                            <span class="badge adm-comp-status-pill adm-comp-status-pill--pending"><i class="fas fa-hourglass-half"></i> Pending Verification</span>
                                        <?php elseif ($c['company_document_status'] === 'rejected'): ?>
                                            <span class="badge adm-comp-status-pill adm-comp-status-pill--rejected"><i class="fas fa-times-circle"></i> Verification Rejected</span>
                                        <?php elseif ($c['company_document_status'] === 'changes_requested'): ?>
                                            <span class="badge adm-comp-status-pill adm-comp-status-pill--changes"><i class="fas fa-exclamation-triangle"></i> Changes Requested</span>
                                        <?php else: ?>
                                            <span class="badge nh-bg-sec nh-c-muted nh-fs-11 nh-p-4-8 nh-br-20">Not Verified</span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="nh-c-muted">N/A</span>
                                    <?php endif; ?>
                                </td>

                                <!-- Actions -->
                                <td class="adm-comp-cell adm-comp-cell--actions">
                                    <div class="nh-d-iflex nh-gap-6 nh-ai-center">
                                        <!-- Edit Company details -->
                                        <?php if (!empty($c['company_id'])): ?>
                                            <button type="button" class="btn btn-ghost btn-sm nh-c-primary nh-p-6 adm-comp-action-btn" aria-label="Edit Company Details" data-csp-click="openEditCompanyModal" data-csp-arg0="<?= e(json_encode([
                                                'id' => $c['company_id'],
                                                'name' => $c['company_name'],
                                                'industry' => $c['company_industry'],
                                                'employee_count' => $c['company_employee_count'],
                                                'website' => $c['company_website'],
                                                'city' => $c['company_city'],
                                                'state' => $c['company_state'],
                                                'district' => $c['company_district'],
                                                'country' => $c['company_country'],
                                                'is_verified' => $c['company_is_verified'],
                                                'status' => $c['company_status'] ?? 'active',
                                                'updated_at' => $c['company_updated_at'] ?? ''
                                            ])) ?>" data-csp-arg0-type="json" title="Edit Company Details">
                                                <i class="fas fa-edit" aria-hidden="true"></i>
                                            </button>
                                        <?php endif; ?>

                                        <!-- Delete Company -->
                                        <?php if (!empty($c['company_id'])): ?>
                                            <form action="<?= e(url('/admin/companies/delete/' . $c['company_id'])) ?>" method="POST" class="nh-m-0" data-confirm="Are you sure you want to delete this company profile?">
                                                <?= csrf_field() ?>
                                                <button type="submit" class="btn btn-ghost btn-sm nh-c-danger nh-p-6 adm-comp-action-btn" title="Delete Company" aria-label="Delete Company">
                                                    <i class="fas fa-trash-alt" aria-hidden="true"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Pagination -->
            <?php if ($companies['total_pages'] > 1): ?>
                <div class="nh-d-flex nh-jc-between nh-ai-center nh-mt-20 nh-p-16">
                    <span class="nh-c-muted nh-fs-14">
                        Page <?= (int)$companies['current_page'] ?> of <?= (int)$companies['total_pages'] ?>
                    </span>
                    <div class="nh-d-flex nh-gap-8">
                        <?php if ($companies['has_prev']): ?>
                            <a href="?status=<?= urlencode($currentStatus) ?>&type=<?= urlencode($currentType) ?>&page=<?= (int)$companies['current_page'] - 1 ?>" class="btn btn-secondary btn-sm">Previous</a>
                        <?php else: ?>
                            <button type="button" class="btn btn-secondary btn-sm" disabled>Previous</button>
                        <?php endif; ?>
                        
                        <?php if ($companies['has_next']): ?>
                            <a href="?status=<?= urlencode($currentStatus) ?>&type=<?= urlencode($currentType) ?>&page=<?= (int)$companies['current_page'] + 1 ?>" class="btn btn-secondary btn-sm">Next</a>
                        <?php else: ?>
                            <button type="button" class="btn btn-secondary btn-sm" disabled>Next</button>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
<?php endif; ?>

<!-- Modal: Review Document (Premium Landscape Split-Panel Layout) -->
<div id="reviewDocModal" class="adm-comp-modal-overlay adm-comp-modal-overlay--review" role="dialog" aria-modal="true" aria-labelledby="reviewTitle">
    <div class="nh-modal-panel nh-mw-1000 adm-comp-modal-card adm-comp-modal-card--review">
        <!-- Modal Header -->
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-16 nh-shrink-0">
            <h3 class="adm-comp-modal-title" id="reviewTitle">Review Document</h3>
            <button type="button" data-csp-click="closeReviewModal" class="review-modal-close-btn nh-modal-close-44" aria-label="Close review document dialog"><i class="fas fa-times" aria-hidden="true"></i></button>
        </div>
        
        <!-- Modal Body Content in Split-Panel layout -->
        <div class="adm-comp-review-split">
            <!-- Left Column: Document Viewer (60%) -->
            <div class="adm-comp-review-viewer-col">
                <div class="nh-d-flex nh-jc-between nh-ai-center">
                    <span class="nh-fs-125 nh-c-muted"><i class="fas fa-eye"></i> Document Preview</span>
                    
                    <!-- Zoom & Rotate controls -->
                    <div class="nh-d-iflex nh-gap-6">
                        <button type="button" data-csp-click="rotatePreview" data-csp-arg0="-90" data-csp-arg0-type="number" class="btn btn-secondary btn-sm nh-p-4-8 nh-fs-115"><i class="fas fa-undo"></i> Rotate L</button>
                        <button type="button" data-csp-click="rotatePreview" data-csp-arg0="90" data-csp-arg0-type="number" class="btn btn-secondary btn-sm nh-p-4-8 nh-fs-115"><i class="fas fa-redo"></i> Rotate R</button>
                        <a id="reviewDocLink" href="#" target="_blank" data-empty-href-toast="No document selected yet." class="btn btn-ghost btn-sm nh-p-4-8 nh-fs-115 nh-c-primary-l"><i class="fas fa-external-link-alt"></i> External Tab</a>
                    </div>
                </div>
                
                <div class="adm-comp-preview-box">
                    <iframe id="reviewDocPreview" src="about:blank" class="adm-comp-preview-iframe"></iframe>
                    <div id="reviewDocMissingMsg" class="adm-comp-preview-missing">
                        <i class="fas fa-file-excel nh-fs-36 nh-c-amber"></i>
                        <div class="nh-fs-14 nh-fw-600 nh-c-white">Document File Unavailable</div>
                        <div class="nh-maxw-340 adm-comp-preview-missing-desc">The referenced verification file is not present in private storage. Request re-upload or approve/reject based on verification records.</div>
                    </div>
                </div>
            </div>
            
            <!-- Right Column: Form Controls (40%) -->
            <div class="adm-comp-review-actions-col">
                <div id="reviewModalFeedback" role="alert" style="display:none; padding:10px 12px; border-radius:8px; font-size:13px; background:rgba(239,68,68,0.1); color:#b91c1c; border:1px solid rgba(239,68,68,0.35);"></div>
                <!-- Approve Section -->
                <div>
                    <h4 class="nh-fs-135 nh-fw-700 nh-tt-upper nh-ls-05 nh-c-muted nh-mb-8">Actions</h4>
                    <!-- Approve Form -->
                    <form id="approveForm" method="POST" class="nh-m-0">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-success nh-w-100 nh-p-12 nh-fw-700 nh-br-10 nh-d-iflex nh-ai-center nh-jc-center nh-gap-8"><i class="fas fa-check-circle"></i> Approve & Verify</button>
                    </form>
                </div>
                
                <hr class="adm-comp-hr">
                
                <!-- Reject / Correction Section -->
                <form id="rejectOrChangesForm" method="POST" class="nh-m-0">
                    <?= csrf_field() ?>
                    <input type="hidden" name="target_type" id="formTargetType">
                    <input type="hidden" name="target_id" id="formTargetId">
                    
                    <div class="form-group nh-mb-12">
                        <label for="presetTemplates" class="adm-comp-review-label">Review Explanations Presets</label>
                        <select id="presetTemplates" class="adm-comp-review-select" data-csp-change="applyPresetTemplate" data-csp-arg0-type="value">
                            <option value="">-- Choose quick explanation preset --</option>
                            <option value="blurry">🔴 Documents are blurry or unreadable</option>
                            <option value="name_mismatch">🔴 Uploaded name does not match profile name</option>
                            <option value="invalid_format">🔴 Invalid document format / certificate expired</option>
                        </select>
                    </div>
                    
                    <div class="form-group nh-mb-16">
                        <label for="reviewNotes" class="adm-comp-review-label">Custom Feedback Notes <span class="nh-c-danger">*</span></label>
                        <textarea name="notes" id="reviewNotes" rows="4" required placeholder="Explain clearly why this is being rejected or what corrections are required..." class="adm-comp-review-textarea"></textarea>
                    </div>
                    
                    <div class="adm-comp-two-col">
                        <button type="submit" id="btnRejectAction" class="btn btn-danger nh-p-10 nh-fw-600 nh-fs-13"><i class="fas fa-times-circle"></i> Reject</button>
                        <button type="submit" id="btnRequestChangesAction" class="btn btn-info nh-p-10 nh-fw-600 nh-fs-13"><i class="fas fa-exclamation-triangle"></i> Request Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Edit Company Details -->
<div id="editCompanyModal" class="adm-comp-modal-overlay adm-comp-modal-overlay--edit" role="dialog" aria-modal="true" aria-labelledby="editCompanyModalTitle">
    <div class="nh-modal-panel nh-mw-550 adm-comp-modal-card adm-comp-modal-card--edit">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-12">
            <h3 id="editCompanyModalTitle" class="nh-ff-heading adm-comp-modal-title">Edit Company Profile</h3>
            <button type="button" data-csp-click="closeEditCompanyModal" class="review-modal-close-btn nh-modal-close-44" aria-label="Close edit company dialog"><i class="fas fa-times" aria-hidden="true"></i></button>
        </div>
        <hr class="adm-comp-hr adm-comp-hr--lg">
        
        <form id="editCompanyForm" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="expected_updated_at" id="editCompExpectedUpdatedAt" value="">
            
            <div class="form-group nh-mb-16">
                <label for="editCompName" class="form-label">Company Name</label>
                <input type="text" name="name" id="editCompName" class="form-control adm-comp-input" required>
            </div>
            
            <div class="adm-comp-form-grid">
                <div class="form-group nh-mb-0">
                    <label for="editCompIndustry" class="form-label">Industry</label>
                    <input type="text" name="industry" id="editCompIndustry" class="form-control adm-comp-input" placeholder="e.g. Technology">
                </div>
                <div class="form-group nh-mb-0">
                    <label for="editCompSize" class="form-label">Employee Count / Size</label>
                    <input type="text" name="employee_count" id="editCompSize" class="form-control adm-comp-input" placeholder="e.g. 50-100">
                </div>
            </div>

            <div class="form-group nh-mb-16">
                <label for="editCompWebsite" class="form-label">Website URL</label>
                <input type="text" name="website" id="editCompWebsite" class="form-control adm-comp-input" placeholder="e.g. https://google.com">
            </div>

            <!-- Cascading Address Hierarchy -->
            <div class="adm-comp-form-grid">
                <div class="form-group nh-mb-0">
                    <label for="editCompCountrySelect" class="form-label nh-d-flex nh-jc-between nh-ai-center">
                        <span>Country</span>
                        <a href="#" role="button" id="backToEditCountrySelect" class="adm-comp-back-link">(list)</a>
                    </label>
                    <select id="editCompCountrySelect" name="country" data-required="true" class="form-control adm-comp-input adm-comp-input--full">
                        <option value="India">India</option>
                        <option value="other">Other (Type custom...)</option>
                    </select>
                    <input type="text" id="editCompCountryCustom" placeholder="Type Country..." class="form-control adm-comp-input adm-comp-input--full adm-comp-hidden">
                </div>
                <div class="form-group nh-mb-0">
                    <label for="editCompStateSelect" class="form-label nh-d-flex nh-jc-between nh-ai-center">
                        <span>State</span>
                        <a href="#" role="button" id="backToEditStateSelect" class="adm-comp-back-link">(list)</a>
                    </label>
                    <select id="editCompStateSelect" name="state" data-required="true" class="form-control adm-comp-input adm-comp-input--full">
                        <option value="">Select State</option>
                    </select>
                    <input type="text" id="editCompStateCustom" placeholder="Type State..." class="form-control adm-comp-input adm-comp-input--full adm-comp-hidden">
                </div>
            </div>

            <div class="adm-comp-form-grid">
                <div class="form-group nh-mb-0">
                    <label for="editCompDistrictSelect" class="form-label nh-d-flex nh-jc-between nh-ai-center">
                        <span>District</span>
                        <a href="#" role="button" id="backToEditDistrictSelect" class="adm-comp-back-link">(list)</a>
                    </label>
                    <select id="editCompDistrictSelect" name="district" class="form-control adm-comp-input adm-comp-input--full">
                        <option value="">Select District</option>
                    </select>
                    <input type="text" id="editCompDistrictCustom" placeholder="Type District..." class="form-control adm-comp-input adm-comp-input--full adm-comp-hidden">
                </div>
                <div class="form-group nh-mb-0">
                    <label for="editCompCitySelect" class="form-label nh-d-flex nh-jc-between nh-ai-center">
                        <span>City / Village</span>
                        <a href="#" role="button" id="backToEditCitySelect" class="adm-comp-back-link">(list)</a>
                    </label>
                    <select id="editCompCitySelect" name="city" data-required="true" class="form-control adm-comp-input adm-comp-input--full">
                        <option value="">Select City/Village</option>
                    </select>
                    <input type="text" id="editCompCityCustom" placeholder="Type City/Village..." class="form-control adm-comp-input adm-comp-input--full adm-comp-hidden">
                </div>
            </div>

            <div class="adm-comp-form-grid">
                <div class="form-group nh-mb-0">
                    <label for="editCompStatus" class="form-label">Status</label>
                    <select name="status" id="editCompStatus" class="form-control adm-comp-input">
                        <option value="active">Active</option>
                        <option value="pending">Pending Approval</option>
                        <option value="inactive">Inactive / Archived</option>
                    </select>
                </div>
                <div class="form-group adm-comp-verify-wrap">
                    <label class="nh-d-flex nh-ai-center nh-gap-8 nh-cur-pointer nh-fs-14">
                        <input type="checkbox" name="is_verified" id="editCompVerified" value="1"> Employer Verification Badge
                    </label>
                </div>
            </div>
            
            <div class="nh-d-flex nh-jc-end nh-gap-10 nh-mt-24">
                <button type="button" data-csp-click="closeEditCompanyModal" class="btn btn-secondary">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
let currentRotation = 0;

function rotatePreview(degrees) {
    currentRotation = (currentRotation + degrees) % 360;
    const preview = document.getElementById('reviewDocPreview');
    preview.style.transform = `rotate(${currentRotation}deg)`;
}

function applyPresetTemplate(preset) {
    const notes = document.getElementById('reviewNotes');
    const templates = {
        'blurry': 'The uploaded document is blurry, cut off, or unreadable. Please upload a high-quality scan or clear photo of your document.',
        'name_mismatch': 'The name printed on the uploaded verification document does not match your registered recruiter profile name. Please upload a document displaying your correct legal name.',
        'invalid_format': 'The uploaded certificate format is invalid or the document has expired. Please upload a current, valid certificate (such as a recent GST certificate or MCA incorporation document).'
    };
    if (templates[preset]) {
        notes.value = templates[preset];
    }
}

function openReviewModal(type, id, name, docUrl) {
    document.getElementById('reviewTitle').textContent = 'Review ' + (type === 'recruiter' ? 'Owner' : 'Company') + ' Document for ' + name;
    const linkEl = document.getElementById('reviewDocLink');
    const preview = document.getElementById('reviewDocPreview');
    const missingMsg = document.getElementById('reviewDocMissingMsg');
    document.getElementById('reviewNotes').value = '';
    document.getElementById('presetTemplates').value = '';
    const feedbackEl = document.getElementById('reviewModalFeedback');
    if (feedbackEl) {
        feedbackEl.style.display = 'none';
        feedbackEl.textContent = '';
    }
    
    currentRotation = 0;
    rotatePreview(0);
    
    if (docUrl && String(docUrl).trim() !== '') {
        linkEl.href = docUrl;
        linkEl.style.display = 'inline-flex';
        preview.src = docUrl;
        preview.style.display = 'block';
        if (missingMsg) missingMsg.style.display = 'none';
    } else {
        linkEl.href = '#';
        linkEl.style.display = 'none';
        preview.src = 'about:blank';
        preview.style.display = 'none';
        if (missingMsg) missingMsg.style.display = 'flex';
    }

    if (type === 'recruiter') {
        document.getElementById('approveForm').action = '<?= url('/admin/recruiter/approve/') ?>' + id;
        document.getElementById('rejectOrChangesForm').action = '<?= url('/admin/recruiter/reject/') ?>' + id;
    } else {
        document.getElementById('approveForm').action = '<?= url('/admin/companies/verify-doc/') ?>' + id;
        document.getElementById('rejectOrChangesForm').action = '<?= url('/admin/companies/reject-doc/') ?>' + id;
    }

    document.getElementById('formTargetType').value = type;
    document.getElementById('formTargetId').value = id;

    document.getElementById('reviewDocModal').style.display = 'flex';
}

function closeReviewModal() {
    document.getElementById('reviewDocModal').style.display = 'none';
}

// AJAX Form Handler for Approve
document.getElementById('approveForm').addEventListener('submit', function(e) {
    e.preventDefault();
    submitAjaxVerification(this.action, 'approved');
});

// AJAX Form Handler for Reject / Request Changes
document.getElementById('rejectOrChangesForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const action = e.submitter ? e.submitter.id : '';
    const status = (action === 'btnRequestChangesAction') ? 'changes_requested' : 'rejected';
    
    const notesVal = document.getElementById('reviewNotes').value;
    submitAjaxVerification(this.action, status, notesVal);
});

function showReviewError(msg) {
    const feedbackEl = document.getElementById('reviewModalFeedback');
    if (feedbackEl) {
        feedbackEl.textContent = msg;
        feedbackEl.style.display = 'block';
    }
    if (typeof showToast === 'function') {
        showToast(msg, 'error');
    }
}

function submitAjaxVerification(actionUrl, newStatus, notes = '') {
    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';
    const feedbackEl = document.getElementById('reviewModalFeedback');
    if (feedbackEl) {
        feedbackEl.style.display = 'none';
        feedbackEl.textContent = '';
    }
    
    const targetType = document.getElementById('formTargetType').value;
    const targetId = document.getElementById('formTargetId').value;
    
    // Fallback URL if we need to call request changes directly
    let finalUrl = actionUrl;
    if (newStatus === 'changes_requested') {
        finalUrl = '<?= url('/admin/verification/request-changes') ?>';
    }
    
    const bodyData = new URLSearchParams();
    bodyData.append('notes', notes);
    bodyData.append('target_type', targetType);
    bodyData.append('target_id', targetId);
    bodyData.append('csrf_token', csrfToken);
    
    fetch(finalUrl, {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': csrfToken,
            'Content-Type': 'application/x-www-form-urlencoded'
        },
        body: bodyData.toString()
    })
    .then(async (response) => {
        const data = await response.json().catch(() => ({}));
        return { ok: response.ok, data };
    })
    .then(({ ok, data }) => {
        if (ok && data.success) {
            closeReviewModal();
            if (typeof showToast === 'function') {
                showToast(data.message || 'Verification updated successfully.', 'success');
            }
            
            // Dynamically locate and update row
            let row;
            if (targetType === 'recruiter') {
                row = document.getElementById('row-recruiter-' + targetId);
            } else {
                row = document.querySelector(`tr[data-company-id="${targetId}"]`);
            }
            
            if (row) {
                updateRowBadge(row, targetType, newStatus);
            } else {
                setTimeout(() => window.location.reload(), 1000);
            }
        } else {
            showReviewError(data.error || data.message || 'Failed to update verification.');
        }
    })
    .catch(err => {
        console.error('AJAX verification error:', err);
        showReviewError('Network error or server error, please try again.');
    });
}

function updateRowBadge(row, type, status) {
    const badges = {
        'approved': { text: 'Approved', mod: 'approved', icon: 'fa-check-circle' },
        'verified': { text: 'Verified Company', mod: 'verified', icon: 'fa-check-circle' },
        'rejected': { text: 'Rejected', mod: 'rejected', icon: 'fa-times-circle' },
        'changes_requested': { text: 'Correction Needed', mod: 'changes', icon: 'fa-exclamation-triangle' }
    };
    
    // Map company verify status
    let badgeKey = status;
    if (type === 'company' && status === 'approved') {
        badgeKey = 'verified';
    }
    if (status === 'verified') {
        badgeKey = 'verified';
    }
    
    const info = badges[badgeKey] || { text: 'Not Submitted', mod: 'muted', icon: 'fa-upload' };
    
    if (type === 'recruiter') {
        const badgeEl = row.querySelector('.owner-status-badge');
        if (badgeEl) {
            badgeEl.innerHTML = `<span class="badge adm-comp-rt-badge adm-comp-rt-badge--${info.mod}"><i class="fas ${info.icon}"></i> ${info.text}</span>`;
        }
    } else {
        const badgeEl = row.querySelector('.company-status-badge');
        if (badgeEl) {
            badgeEl.innerHTML = `<span class="badge adm-comp-rt-badge adm-comp-rt-badge--${info.mod}"><i class="fas ${info.icon}"></i> ${info.text}</span>`;
        }
    }
}

function setupEditFieldToggle(selectEl, customEl, backBtn, fieldName) {
    if (!selectEl || !customEl || !backBtn) return;
    selectEl.dataset.fieldName = fieldName;

    const getCustomWrap = () => selectEl.id ? document.getElementById(selectEl.id + '_custom_wrap') : null;

    const toCustom = (prefillValue = '') => {
        selectEl.removeAttribute('name');
        selectEl.style.display = 'none';
        const wrap = getCustomWrap();
        if (wrap) {
            wrap.classList.add('is-hidden-wrap');
            wrap.style.setProperty('display', 'none', 'important');
        }
        customEl.setAttribute('name', fieldName);
        if (prefillValue !== undefined && prefillValue !== null && prefillValue !== 'other') {
            customEl.value = prefillValue;
        }
        customEl.style.display = 'block';
        backBtn.style.display = 'inline';
    };

    const toSelect = () => {
        customEl.removeAttribute('name');
        customEl.style.display = 'none';
        selectEl.setAttribute('name', fieldName);
        selectEl.style.display = 'block';
        const wrap = getCustomWrap();
        if (wrap) {
            wrap.classList.remove('is-hidden-wrap');
            wrap.style.removeProperty('display');
        }
        if (typeof selectEl._rebuildModernSelect === 'function') selectEl._rebuildModernSelect();
        backBtn.style.display = 'none';
    };

    selectEl._toCustom = toCustom;
    selectEl._toSelect = toSelect;

    backBtn.onclick = function(e) {
        if (e) e.preventDefault();
        selectEl.value = '';
        toSelect();
        selectEl.dispatchEvent(new Event('change'));
    };

    if (!selectEl.dataset.customToggleWired) {
        selectEl.dataset.customToggleWired = '1';
        selectEl.addEventListener('change', function() {
            if (selectEl.value === 'other') {
                toCustom('');
            }
        });
    }
}

async function initEditCompanyLocationCascade(c) {
    const countrySel = document.getElementById('editCompCountrySelect');
    const countryCus = document.getElementById('editCompCountryCustom');
    const backCountry = document.getElementById('backToEditCountrySelect');

    const stateSel = document.getElementById('editCompStateSelect');
    const stateCus = document.getElementById('editCompStateCustom');
    const backState = document.getElementById('backToEditStateSelect');

    const distSel = document.getElementById('editCompDistrictSelect');
    const distCus = document.getElementById('editCompDistrictCustom');
    const backDist = document.getElementById('backToEditDistrictSelect');

    const citySel = document.getElementById('editCompCitySelect');
    const cityCus = document.getElementById('editCompCityCustom');
    const backCity = document.getElementById('backToEditCitySelect');

    setupEditFieldToggle(countrySel, countryCus, backCountry, 'country');
    setupEditFieldToggle(stateSel, stateCus, backState, 'state');
    setupEditFieldToggle(distSel, distCus, backDist, 'district');
    setupEditFieldToggle(citySel, cityCus, backCity, 'city');

    countrySel._toSelect();
    stateSel._toSelect();
    distSel._toSelect();
    citySel._toSelect();

    const fillSelect = (sel, placeholder, items) => {
        sel.innerHTML = '';
        const ph = document.createElement('option');
        ph.value = '';
        ph.textContent = placeholder;
        sel.appendChild(ph);
        (items || []).forEach(it => {
            const opt = document.createElement('option');
            opt.value = it.name;
            opt.textContent = it.name;
            if (it.id) opt.dataset.id = String(it.id);
            sel.appendChild(opt);
        });
        const oth = document.createElement('option');
        oth.value = 'other';
        oth.textContent = 'Other (Type custom...)';
        sel.appendChild(oth);
    };

    const loadCitiesForDistrict = async (districtId, selectedCity = '') => {
        if (!districtId) {
            fillSelect(citySel, 'Select City/Village', []);
            if (selectedCity) citySel._toCustom(selectedCity);
            return;
        }
        try {
            const rows = await fetch('<?= url('/api/talukas') ?>?district_id=' + encodeURIComponent(districtId)).then(r => r.json());
            fillSelect(citySel, 'Select City/Village', Array.isArray(rows) ? rows : []);
            if (selectedCity) {
                const match = [...citySel.options].find(o => o.value.toLowerCase() === selectedCity.toLowerCase());
                if (match) citySel.value = match.value;
                else citySel._toCustom(selectedCity);
            }
        } catch (e) {
            fillSelect(citySel, 'Select City/Village', []);
            if (selectedCity) citySel._toCustom(selectedCity);
        }
    };

    const loadDistrictsForState = async (stateId, selectedDist = '', selectedCity = '') => {
        if (!stateId) {
            fillSelect(distSel, 'Select District', []);
            fillSelect(citySel, 'Select City/Village', []);
            if (selectedDist) distSel._toCustom(selectedDist);
            if (selectedCity) citySel._toCustom(selectedCity);
            return;
        }
        try {
            const rows = await fetch('<?= url('/api/districts') ?>?state_id=' + encodeURIComponent(stateId)).then(r => r.json());
            fillSelect(distSel, 'Select District', Array.isArray(rows) ? rows : []);
            let chosenDistId = '';
            if (selectedDist) {
                const match = [...distSel.options].find(o => o.value.toLowerCase() === selectedDist.toLowerCase());
                if (match) {
                    distSel.value = match.value;
                    chosenDistId = match.dataset.id || '';
                } else {
                    distSel._toCustom(selectedDist);
                }
            }
            await loadCitiesForDistrict(chosenDistId, selectedCity);
        } catch (e) {
            fillSelect(distSel, 'Select District', []);
            if (selectedDist) distSel._toCustom(selectedDist);
            if (selectedCity) citySel._toCustom(selectedCity);
        }
    };

    const origCountryChange = countrySel.onchange;
    countrySel.onchange = function() {
        if (origCountryChange) origCountryChange();
    };
    const origStateChange = stateSel.onchange;
    stateSel.onchange = function() {
        if (stateSel.value === 'other') {
            if (origStateChange) origStateChange();
            return;
        }
        const opt = stateSel.options[stateSel.selectedIndex];
        loadDistrictsForState(opt?.dataset?.id || '', '', '');
    };
    const origDistChange = distSel.onchange;
    distSel.onchange = function() {
        if (distSel.value === 'other') {
            if (origDistChange) origDistChange();
            return;
        }
        const opt = distSel.options[distSel.selectedIndex];
        loadCitiesForDistrict(opt?.dataset?.id || '', '');
    };
    const origCityChange = citySel.onchange;
    citySel.onchange = function() {
        if (origCityChange) origCityChange();
    };

    const initCountry = (c.country || 'India').trim();
    if (initCountry && initCountry.toLowerCase() !== 'india') {
        countrySel._toCustom(initCountry);
    } else {
        countrySel.value = 'India';
    }

    try {
        const states = await fetch('<?= url('/api/states') ?>').then(r => r.json());
        fillSelect(stateSel, 'Select State', Array.isArray(states) ? states : []);
        const initState = (c.state || '').trim();
        let chosenStateId = '';
        if (initState) {
            const match = [...stateSel.options].find(o => o.value.toLowerCase() === initState.toLowerCase());
            if (match) {
                stateSel.value = match.value;
                chosenStateId = match.dataset.id || '';
            } else {
                stateSel._toCustom(initState);
            }
        }
        await loadDistrictsForState(chosenStateId, (c.district || '').trim(), (c.city || '').trim());
    } catch (e) {
        fillSelect(stateSel, 'Select State', []);
        if (c.state) stateSel._toCustom(c.state);
        if (c.district) distSel._toCustom(c.district);
        if (c.city) citySel._toCustom(c.city);
    }
}

function openEditCompanyModal(c) {
    document.getElementById('editCompanyForm').action = '<?= url('/admin/companies/edit/') ?>' + c.id;
    var expCompEl = document.getElementById('editCompExpectedUpdatedAt');
    if (expCompEl) expCompEl.value = c.updated_at || '';
    document.getElementById('editCompName').value = c.name || '';
    document.getElementById('editCompIndustry').value = c.industry || '';
    document.getElementById('editCompSize').value = c.employee_count || '';
    document.getElementById('editCompWebsite').value = c.website || '';
    document.getElementById('editCompStatus').value = c.status || 'active';
    document.getElementById('editCompVerified').checked = parseInt(c.is_verified) === 1;

    document.getElementById('editCompanyModal').style.display = 'flex';
    initEditCompanyLocationCascade(c);
}

function closeEditCompanyModal() {
    document.getElementById('editCompanyModal').style.display = 'none';
}

(function initAdminCompanyModalDismiss() {
    const revOverlay = document.getElementById('reviewDocModal');
    const editOverlay = document.getElementById('editCompanyModal');
    if (revOverlay && !revOverlay.dataset.backdropBound) {
        revOverlay.dataset.backdropBound = '1';
        revOverlay.addEventListener('click', (e) => {
            if (e.target === revOverlay) closeReviewModal();
        });
    }
    if (editOverlay && !editOverlay.dataset.backdropBound) {
        editOverlay.dataset.backdropBound = '1';
        editOverlay.addEventListener('click', (e) => {
            if (e.target === editOverlay) closeEditCompanyModal();
        });
    }
    const onEsc = (e) => {
        if (e.key !== 'Escape') return;
        const rModal = document.getElementById('reviewDocModal');
        const eModal = document.getElementById('editCompanyModal');
        if (rModal && rModal.style.display === 'flex') closeReviewModal();
        if (eModal && eModal.style.display === 'flex') closeEditCompanyModal();
    };
    if (typeof window.registerTabListener === 'function') {
        window.registerTabListener(document, 'keydown', onEsc);
    } else if (!window.__nhCompEscBound) {
        window.__nhCompEscBound = true;
        document.addEventListener('keydown', onEsc);
    }
})();

(function initAdminKycRealtime() {
    const showLiveQueueNotice = (text) => {
        if (document.getElementById('adminKycLiveBanner')) return;
        const header = document.querySelector('.dashboard-header');
        if (!header) return;
        const banner = document.createElement('div');
        banner.id = 'adminKycLiveBanner';
        banner.className = 'live-card-highlight adm-comp-live-banner';
        banner.innerHTML = `
            <span class="adm-comp-live-text"><i class="fas fa-bolt adm-comp-live-icon"></i>${text}</span>
            <button type="button" class="btn btn-primary btn-sm" data-reload="1"><i class="fas fa-sync-alt"></i> Load Latest Queue</button>
        `;
        header.insertAdjacentElement('afterend', banner);
    };

    const onKycOrRecruiter = (e) => {
        const d = e.detail || {};
        if (e.type === 'nexhire:user_registered' && d.role !== 'recruiter') return;
        const label = e.type === 'nexhire:new_kyc_submission'
            ? ((d.user_name || 'A recruiter') + ' submitted KYC verification documents.')
            : ((d.full_name || 'A new recruiter') + ' registered for verification.');
        showLiveQueueNotice(label);
    };

    if (typeof window.registerTabListener === 'function') {
        window.registerTabListener(window, 'nexhire:new_kyc_submission', onKycOrRecruiter);
        window.registerTabListener(window, 'nexhire:user_registered', onKycOrRecruiter);
    } else {
        window.addEventListener('nexhire:new_kyc_submission', onKycOrRecruiter);
        window.addEventListener('nexhire:user_registered', onKycOrRecruiter);
    }
})();

if (window.NexHireActions && typeof window.NexHireActions.register === 'function') {
    window.NexHireActions.register({
        openReviewModal: openReviewModal,
        closeReviewModal: closeReviewModal,
        rotatePreview: rotatePreview,
        applyPresetTemplate: applyPresetTemplate,
        openEditCompanyModal: openEditCompanyModal,
        closeEditCompanyModal: closeEditCompanyModal
    });
}
</script>
