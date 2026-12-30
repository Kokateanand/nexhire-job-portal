<link rel="stylesheet" href="<?= asset('css/kanban.css') ?>">

<nav aria-label="breadcrumb" class="nh-mb-16">
    <ol class="nh-d-flex nh-gap-8 nh-ai-center nh-list-none nh-p-0 nh-m-0 nh-fs-13 nh-c-muted">
        <li><a href="<?= url('/recruiter/dashboard') ?>" class="nh-c-sec nh-td-none"><i class="fas fa-home"></i> Dashboard</a></li>
        <li><i class="fas fa-chevron-right kanban-crumb-sep"></i></li>
        <li><a href="<?= url('/recruiter/jobs') ?>" class="nh-c-sec nh-td-none">Jobs</a></li>
        <li><i class="fas fa-chevron-right kanban-crumb-sep"></i></li>
        <li class="nh-c-primary nh-fw-600"><?= e($job['title']) ?> (Kanban)</li>
    </ol>
</nav>

<div class="dashboard-header nh-mb-24">
    <div>
        <h1 class="dashboard-title">Hiring Pipeline (Kanban)</h1>
        <p class="dashboard-subtitle">Visual tracking for: <strong class="nh-c-primary-l"><?= e($job['title']) ?></strong></p>
    </div>
    <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap">
        <?php if (!empty($withdrawnCount)): ?>
            <a href="<?= e(url('/recruiter/applicants/' . $job['id'] . '?status=withdrawn')) ?>" class="btn btn-ghost kanban-withdrawn-btn">
                <i class="fas fa-user-minus"></i> Withdrawn (<?= (int)$withdrawnCount ?>)
            </a>
        <?php endif; ?>
        <a href="<?= e(url('/recruiter/applicants/' . $job['id'] . '/export')) ?>" class="btn btn-outline kanban-export-btn"><i class="fas fa-file-csv"></i> Export CSV</a>
        <a href="<?= e(url('/recruiter/applicants/' . $job['id'])) ?>" class="btn btn-outline kanban-table-btn"><i class="fas fa-list"></i> Table View</a>
        <a href="<?= url('/recruiter/jobs') ?>" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Back to Jobs</a>
    </div>
</div>

<!-- Global Loading / Drag state status message -->
<div id="kanban-sync-status" class="toast-notification kanban-sync-toast">
    <span id="kanban-sync-text" class="nh-fs-14 nh-fw-600 nh-d-flex nh-ai-center nh-gap-8">
        <i class="fas fa-spinner fa-spin nh-c-accent"></i> Syncing application stage...
    </span>
</div>

<?php if (!empty($otherStatuses)): ?>
<div class="dashboard-card nh-mb-16" style="padding:14px 18px; border-radius:12px; border:1px solid var(--border-color);">
    <div class="nh-d-flex nh-ai-center nh-flex-wrap nh-gap-10">
        <strong class="nh-fs-13 nh-c-muted"><i class="fas fa-layer-group nh-mr-4"></i> Other Statuses:</strong>
        <?php foreach ($otherStatuses as $oStatus => $oList): ?>
            <a href="<?= e(url('/recruiter/applicants/' . $job['id'] . '?status=' . $oStatus)) ?>" class="badge <?= e(statusBadgeClass((string)$oStatus)) ?> nh-td-none">
                <?= e(statusLabel((string)$oStatus)) ?> (<?= count($oList) ?>)
            </a>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- Kanban Grid -->
<div class="kanban-board-container" tabindex="0">
    <div class="kanban-columns-grid">
        
        <?php 
        $columns = [
            'applied'      => ['label' => 'Applied', 'icon' => 'fa-inbox'],
            'under_review' => ['label' => 'Under Review', 'icon' => 'fa-eye'],
            'shortlisted'  => ['label' => 'Shortlisted', 'icon' => 'fa-award'],
            'interview'    => ['label' => 'Interviewing', 'icon' => 'fa-comments'],
            'offered'      => ['label' => 'Offered', 'icon' => 'fa-gift'],
            'hired'        => ['label' => 'Hired', 'icon' => 'fa-user-check'],
            'joined'       => ['label' => 'Joined', 'icon' => 'fa-user-tie'],
            'rejected'     => ['label' => 'Rejected', 'icon' => 'fa-times-circle']
        ];

        
        foreach ($columns as $statusKey => $col):
            $cards = $grouped[$statusKey] ?? [];
        ?>
            <!-- Kanban Column -->
            <div class="kanban-column kanban-column--<?= e($statusKey) ?>" 
                 data-status="<?= e($statusKey) ?>">
                
                <div class="kanban-column-header">
                    <div class="nh-d-flex nh-ai-center nh-gap-8">
                        <i class="fas <?= e($col['icon']) ?> kanban-column-icon"></i>
                        <span class="kanban-column-title"><?= e($col['label']) ?></span>
                    </div>
                    <span class="kanban-column-count"><?= count($cards) ?></span>
                </div>
                
                <div class="kanban-cards-wrapper" id="column-list-<?= e($statusKey) ?>">
                    <?php if (empty($cards)): ?>
                        <!-- Column Empty State Placeholder -->
                        <div class="kanban-empty-placeholder">
                            <span>Drop here</span>
                        </div>
                    <?php else: ?>
                        <?php foreach ($cards as $app): 
                            $match = calculateJobMatchScore((int)$job['id'], (int)$app['jobseeker_id'], false, $job);
                            $score = $match['score'] ?? 0;
                            
                            // Style calculation for score pill
                            if ($score >= 80) {
                                $scoreClass = 'score-high';
                            } elseif ($score >= 50) {
                                $scoreClass = 'score-med';
                            } else {
                                $scoreClass = 'score-low';
                            }
                        ?>
                            <!-- Candidate Card -->
                            <div class="kanban-card nh-cur-pointer" 
                                 id="card-<?= (int)$app['id'] ?>" 
                                 data-id="<?= (int)$app['id'] ?>" 
                                 draggable="true" 
>
                                
                                <div class="kanban-card-top">
                                    <div class="kanban-card-candidate">
                                        <div class="kanban-avatar">
                                            <?php if (!empty($app['profile_photo'])): ?>
                                                <img loading="lazy" decoding="async" src="<?= e(asset('uploads/' . $app['profile_photo'])) ?>" alt="<?= e($app['full_name']) ?>'s profile photo" width="32" height="32">
                                            <?php else: ?>
                                                <span><?= e(getInitials($app['full_name'])) ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <div>
                                            <h4 class="kanban-candidate-name"><?= e($app['full_name']) ?></h4>
                                            <p class="kanban-candidate-title"><?= e($app['current_designation'] ?? 'Fresh Graduate') ?></p>
                                        </div>
                                    </div>
                                    <!-- Score indicator badge -->
                                    <div class="kanban-score-badge <?= e($scoreClass) ?>" title="ATS Match Score">
                                        <i class="fas fa-robot nh-fs-10"></i> <?= (int)$score ?>%
                                    </div>
                                </div>
                                
                                <div class="kanban-card-body">
                                    <p class="kanban-card-exp"><i class="fas fa-briefcase"></i> Experience: <?= e($app['total_experience_years'] ?? '0') ?> years</p>
                                    <p class="nh-m-0"><i class="far fa-clock"></i> Applied <?= timeAgo($app['applied_at']) ?></p>
                                    
                                    <?php if (!empty($app['interview_date'])): ?>
                                        <div class="kanban-iv-strip">
                                            <span><i class="far fa-calendar-alt"></i> <?= e(formatDate((string)$app['interview_date'])) ?>, <?= e(formatTime((string)$app['interview_time'])) ?></span>
                                            <?php if (($app['interview_type'] ?? '') === 'in_app' && !empty($app['interview_link'])): ?>
                                                <a href="<?= e($app['interview_link']) ?>" target="_blank" class="kanban-action-btn kanban-iv-chip kanban-iv-chip--call" title="Join In-App Call Room">
                                                    <i class="fas fa-video"></i> Call Room
                                                </a>
                                            <?php elseif (($app['interview_type'] ?? '') === 'online' && !empty($app['interview_link'])): ?>
                                                <a href="<?= e(safeExternalUrl($app['interview_link'])) ?>" target="_blank" rel="noopener noreferrer" class="kanban-action-btn kanban-iv-chip kanban-iv-chip--online" title="Open Online Meeting Link">
                                                    <i class="fas fa-external-link-alt"></i> Online Link
                                                </a>
                                            <?php elseif (!empty($app['interview_type'])): ?>
                                                <span class="kanban-action-btn kanban-iv-chip kanban-iv-chip--other" title="<?= e(!empty($app['interview_location']) ? $app['interview_location'] : ucfirst(str_replace('_', ' ', $app['interview_type']))) ?>">
                                                    <i class="fas <?= $app['interview_type'] === 'phone' ? 'fa-phone' : 'fa-map-marker-alt' ?>"></i> <?= e(ucfirst(str_replace('_', ' ', $app['interview_type']))) ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="kanban-card-footer">
                                    <?php 
                                    $activeResume = !empty($app['resume_path']) ? $app['resume_path'] : ($app['profile_resume'] ?? '');
                                    if (!empty($activeResume)): 
                                    ?>
                                        <a href="<?= e(url('/resume/download/' . rawurlencode(basename((string)$activeResume)))) ?>" target="_blank" class="kanban-action-btn" title="View Resume">
                                            <i class="fas fa-file-pdf"></i> Resume
                                        </a>
                                    <?php else: ?>
                                        <span class="kanban-action-btn disabled" title="No Resume"><i class="fas fa-file-pdf"></i> N/A</span>
                                    <?php endif; ?>
                                    
                                    <a href="mailto:<?= e($app['email']) ?>" class="kanban-action-btn" title="Email Candidate">
                                        <i class="far fa-envelope"></i> Email
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
        
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
// Kanban board Drag & Drop Actions
let draggedCardId = null;

function kanbanDragStart(e, cardId) {
    draggedCardId = cardId;
    const cardEl = document.getElementById('card-' + cardId);
    cardEl.classList.add('dragging');
    e.dataTransfer.setData('text/plain', cardId);
    e.dataTransfer.effectAllowed = 'move';
}

function kanbanAllowDrop(e) {
    e.preventDefault();
}

function kanbanDragEnter(e) {
    e.preventDefault();
    const column = e.currentTarget;
    column.classList.add('drag-over');
}

function kanbanDragLeave(e) {
    const column = e.currentTarget;
    column.classList.remove('drag-over');
}

function kanbanDrop(e, targetStatus) {
    e.preventDefault();
    const column = e.currentTarget;
    column.classList.remove('drag-over');
    
    const cardId = e.dataTransfer.getData('text/plain') || draggedCardId;
    if (!cardId) return;
    
    const cardEl = document.getElementById('card-' + cardId);
    if (!cardEl) return;
    
    // Remove "dragging" class
    cardEl.classList.remove('dragging');
    
    // Get column wrapper
    const wrapper = document.getElementById('column-list-' + targetStatus);
    
    // Remove empty placeholder if it exists in target status
    const placeholder = wrapper.querySelector('.kanban-empty-placeholder');
    if (placeholder) {
        placeholder.remove();
    }
    
    // Check if card is dropped on the same column
    const originalColumn = cardEl.closest('.kanban-column');
    const sourceStatus = originalColumn ? originalColumn.getAttribute('data-status') : '';
    if (originalColumn && sourceStatus === targetStatus) {
        return;
    }
    
    // Append the card element to the target wrapper
    wrapper.appendChild(cardEl);
    
    // If the original column becomes empty, show the empty placeholder
    const originalWrapper = originalColumn ? originalColumn.querySelector('.kanban-cards-wrapper') : null;
    if (originalWrapper && originalWrapper.querySelectorAll('.kanban-card').length === 0) {
        originalWrapper.innerHTML = `<div class="kanban-empty-placeholder"><span>Drop here</span></div>`;
    }
    
    // Update headers counts
    updateKanbanCounts();
    
    // Screen reader accessible notification
    const announcer = document.getElementById('a11y-status-announcer');
    if (announcer) {
        announcer.textContent = 'Candidate application #' + cardId + ' moved to ' + targetStatus.replace(/_/g, ' ') + ' stage.';
    }
    
    // AJAX sync request with revert on rejection
    syncApplicantStatus(cardEl.getAttribute('data-id'), targetStatus, sourceStatus, cardEl);
}

function updateKanbanCounts() {
    document.querySelectorAll('.kanban-column').forEach(col => {
        const status = col.getAttribute('data-status');
        const cardsWrapper = document.getElementById('column-list-' + status);
        const countSpan = col.querySelector('.kanban-column-count');
        
        // Count child cards excluding placeholders
        const cardsCount = cardsWrapper ? cardsWrapper.querySelectorAll('.kanban-card').length : 0;
        if (countSpan) countSpan.textContent = cardsCount;
    });
}

function revertKanbanCard(cardEl, sourceStatus) {
    if (!cardEl || !sourceStatus) return;
    const targetCol = cardEl.closest('.kanban-column');
    const srcWrapper = document.getElementById('column-list-' + sourceStatus);
    if (!srcWrapper) return;
    const placeholder = srcWrapper.querySelector('.kanban-empty-placeholder');
    if (placeholder) placeholder.remove();
    srcWrapper.appendChild(cardEl);
    if (targetCol) {
        const tgtWrapper = targetCol.querySelector('.kanban-cards-wrapper');
        if (tgtWrapper && tgtWrapper.querySelectorAll('.kanban-card').length === 0) {
            tgtWrapper.innerHTML = `<div class="kanban-empty-placeholder"><span>Drop here</span></div>`;
        }
    }
    updateKanbanCounts();
}

function syncApplicantStatus(appId, newStatus, sourceStatus = null, cardEl = null) {
    const statusModal = document.getElementById('kanban-sync-status');
    const statusText = document.getElementById('kanban-sync-text');
    
    // Show loading status
    statusModal.style.display = 'block';
    statusText.innerHTML = `<i class="fas fa-spinner fa-spin kanban-c-accent"></i> Saving changes...`;
    
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '<?= csrf_token() ?>';
    
    const formData = new URLSearchParams();
    formData.append('application_id', appId);
    formData.append('status', newStatus);
    if (sourceStatus) {
        formData.append('expected_status', sourceStatus);
    }
    formData.append('<?= CSRF_TOKEN_NAME ?>', csrfToken);
    formData.append('csrf_token', csrfToken);
    
    fetch('<?= url('/api/v1/recruiter/applicants/status') ?>', {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': csrfToken,
            'Content-Type': 'application/x-www-form-urlencoded'
        },
        body: formData.toString()
    })
    .then(async response => {
        const data = await response.json().catch(() => ({}));
        if (!response.ok || !data.success) {
            const errMsg = data.error || ('HTTP ' + response.status + ' transition rejected');
            revertKanbanCard(cardEl, sourceStatus);
            if (activeDrawerAppId == appId && sourceStatus) {
                highlightDrawerStage(sourceStatus);
                activeDrawerCurrentStage = sourceStatus;
            }
            if (typeof showToast === 'function') {
                showToast(errMsg, 'error');
            }
            statusText.innerHTML = `<i class="fas fa-exclamation-circle kanban-c-err"></i> ${escapeHtml(errMsg)}`;
            setTimeout(() => { statusModal.style.display = 'none'; }, 4500);
            return;
        }
        if (activeDrawerAppId == appId) {
            activeDrawerCurrentStage = newStatus;
        }
        statusText.innerHTML = `<i class="fas fa-check-circle kanban-c-accent"></i> Stage updated successfully!`;
        setTimeout(() => { statusModal.style.display = 'none'; }, 2000);
    })
    .catch(err => {
        console.error(err);
        revertKanbanCard(cardEl, sourceStatus);
        if (activeDrawerAppId == appId && sourceStatus) {
            highlightDrawerStage(sourceStatus);
            activeDrawerCurrentStage = sourceStatus;
        }
        statusText.innerHTML = `<i class="fas fa-exclamation-circle kanban-c-err"></i> Error: ${escapeHtml(err.message || 'Connection error')}`;
        setTimeout(() => { statusModal.style.display = 'none'; }, 4000);
    });
}

document.addEventListener('dragend', function() {
    document.querySelectorAll('.kanban-card').forEach(card => card.classList.remove('dragging'));
});
if (!window.__nhKanbanEscBound) {
    window.__nhKanbanEscBound = true;
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            var d = document.getElementById('candidateDetailsDrawer');
            if (d && d.classList.contains('active') && typeof closeCandidateDetailsDrawer === 'function') {
                closeCandidateDetailsDrawer();
            }
        }
    });
}
</script>

<!-- Drawer Backdrop (Placed outside sliding drawer for clean viewport stacking) -->
<div id="drawerBackdrop" data-csp-click="closeCandidateDetailsDrawer" class="kanban-drawer-backdrop"></div>

<!-- Candidate Details Sliding Drawer -->
<div id="candidateDetailsDrawer" class="candidate-drawer candidate-drawer-panel" role="dialog" aria-modal="true" aria-label="Candidate Details">
    
    <!-- Drawer Header -->
    <div class="kanban-drawer-head">
        <div class="nh-d-flex nh-jc-between nh-ai-start">
            <div>
                <h3 id="drawerCandidateName" class="kanban-drawer-name">Candidate Name</h3>
                <p id="drawerCandidateHeadline" class="kanban-drawer-headline">Candidate Headline</p>
            </div>
            <button type="button" data-csp-click="closeCandidateDetailsDrawer" class="kanban-drawer-close" aria-label="Close">&times;</button>
        </div>
        <!-- Contact Info Chips -->
        <div id="drawerContactChips" class="nh-d-flex nh-flex-wrap nh-gap-12 nh-mt-10 nh-fs-12 nh-c-sec">
            <span id="drawerEmailChip"><i class="far fa-envelope nh-c-primary"></i> <a id="drawerEmailLink" class="nh-c-inherit nh-td-none"><span id="drawerEmailText"></span></a></span>
            <span id="drawerMobileChip"><i class="fas fa-phone nh-c-accent"></i> <a id="drawerMobileLink" class="nh-c-inherit nh-td-none"><span id="drawerMobileText"></span></a></span>
            <span id="drawerLocationChip"><i class="fas fa-map-marker-alt kanban-c-pin"></i> <span id="drawerLocationText"></span></span>
            <span id="drawerAppliedChip"><i class="far fa-clock nh-c-muted"></i> Applied <span id="drawerAppliedText"></span></span>
        </div>
    </div>
    
    <!-- Drawer Body -->
    <div id="drawerBodyContent" class="nh-flex-1 nh-ovy-auto nh-p-24">
        <!-- Loading Skeleton -->
        <div id="drawerLoadingSkeleton" role="status" aria-busy="true" aria-label="Loading candidate profile details...">
            <div class="nh-d-flex nh-gap-16 nh-mb-24 nh-ai-center">
                <div class="skeleton skeleton-profile-avatar kanban-skel-avatar"></div>
                <div class="nh-flex-1">
                    <div class="skeleton skeleton-line kanban-skel-w60"></div>
                    <div class="skeleton skeleton-line kanban-skel-w40"></div>
                </div>
            </div>
            <div class="skeleton skeleton-card kanban-skel-card80"></div>
            <div class="skeleton skeleton-line kanban-skel-w90"></div>
            <div class="skeleton skeleton-line kanban-skel-w70"></div>
            <div class="skeleton skeleton-card kanban-skel-card120"></div>
        </div>
        
        <!-- Main Drawer Content (Initially Hidden) -->
        <div id="drawerMainContent" class="kanban-hidden">
            <!-- Withdrawal Alert (Visible only if applicant withdrew) -->
            <div id="drawerWithdrawalAlert" class="kanban-withdraw-alert">
                <div class="nh-d-flex nh-ai-center nh-gap-8 nh-c-danger nh-fw-700 nh-fs-135">
                    <i class="fas fa-user-slash"></i> Application Withdrawn by Candidate
                </div>
                <div class="nh-mt-6 nh-fs-125 nh-c-sec">
                    Reason: <strong id="drawerWithdrawalReason" class="nh-c-text">Candidate is no longer interested</strong>
                </div>
                <div id="drawerWithdrawalNoteRow" class="kanban-withdraw-note">
                    <span id="drawerWithdrawalNote"></span>
                </div>
                <div id="drawerWithdrawnAtRow" class="nh-mt-6 nh-fs-115 nh-c-muted">
                    <i class="far fa-clock"></i> <span id="drawerWithdrawnAt"></span>
                </div>
            </div>

            <!-- In-Drawer Pipeline Stage Switcher -->
            <div class="nh-bg-sec nh-b-border nh-br-12 nh-p-14 nh-mb-18">
                <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-10">
                    <span class="nh-fw-700 nh-fs-125 nh-c-text"><i class="fas fa-stream nh-c-primary"></i> Pipeline Stage:</span>
                    <span id="drawerStageName" class="kanban-stage-badge">APPLIED</span>
                </div>
                <div class="nh-d-flex nh-flex-wrap nh-gap-6" id="drawerStageButtons">
                    <?php 
                    $stageList = [
                        'applied'      => ['label' => 'Applied', 'icon' => 'fa-inbox'],
                        'under_review' => ['label' => 'Under Review', 'icon' => 'fa-eye'],
                        'shortlisted'  => ['label' => 'Shortlisted', 'icon' => 'fa-award'],
                        'interview'    => ['label' => 'Interview', 'icon' => 'fa-comments'],
                        'offered'      => ['label' => 'Offered', 'icon' => 'fa-gift'],
                        'hired'        => ['label' => 'Hired', 'icon' => 'fa-user-check'],
                        'joined'       => ['label' => 'Joined', 'icon' => 'fa-user-tie'],
                        'rejected'     => ['label' => 'Rejected', 'icon' => 'fa-times-circle']
                    ];
                    foreach ($stageList as $stKey => $stVal):
                    ?>
                        <button type="button" class="drawer-stage-pill kanban-stage-pill" data-stage="<?= e($stKey) ?>" data-csp-click="moveStageFromDrawer" data-csp-arg0="<?= e($stKey) ?>">
                            <i class="fas <?= e($stVal['icon']) ?>"></i> <?= e($stVal['label']) ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Scheduled Interview Banner (if interview is scheduled) -->
            <div id="drawerInterviewBanner" class="kanban-iv-banner">
                <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-6">
                    <span class="nh-fw-700 nh-fs-13 nh-c-accent nh-d-flex nh-ai-center nh-gap-8">
                        <i class="far fa-calendar-check"></i> Interview Scheduled
                    </span>
                    <span id="drawerInterviewBadge" class="kanban-iv-badge">SCHEDULED</span>
                </div>
                <div class="nh-fs-125 nh-c-sec nh-mb-10">
                    <div>📅 Date: <strong id="drawerInterviewDate" class="nh-c-text"></strong> &bull; ⏰ Time: <strong id="drawerInterviewTime" class="nh-c-text"></strong></div>
                    <div class="nh-mt-2">🏷️ Mode: <strong id="drawerInterviewMode" class="nh-c-text"></strong></div>
                    <div id="drawerInterviewLocationRow" class="kanban-iv-loc-row">📍 <span id="drawerInterviewLocationLabel">Location</span>: <strong id="drawerInterviewLocation" class="nh-c-text"></strong></div>
                </div>
                <div id="drawerInterviewActionRow">
                    <a id="drawerJoinCallBtn" href="#" target="_blank" rel="noopener noreferrer" data-unavailable-msg="Call room link is not available yet." class="btn btn-primary btn-sm nh-d-iflex nh-ai-center nh-gap-6 nh-fw-700 nh-p-6-14 nh-fs-12">
                        <i class="fas fa-video"></i> Join <?= e(function_exists('siteBrandName') ? siteBrandName() : 'Video') ?> Call Room
                    </a>
                </div>
            </div>

            <!-- ATS Match Highlight & Actions -->
            <div class="nh-d-flex nh-ai-center nh-gap-20 nh-bg-sec nh-b-border nh-br-12 nh-p-16 nh-mb-20">
                <!-- Circular Mini Gauge -->
                <div class="kanban-gauge-wrap">
                    <svg width="65" height="65" viewBox="0 0 65 65" class="kanban-gauge-svg">
                        <circle cx="32.5" cy="32.5" r="26" stroke="var(--border-color)" stroke-width="5" fill="none" />
                        <circle id="drawerGaugeArc" cx="32.5" cy="32.5" r="26" stroke="var(--accent)" stroke-width="5" fill="none" 
                                stroke-dasharray="163" stroke-dashoffset="163" class="kanban-gauge-arc" />
                    </svg>
                    <div id="drawerGaugeText" class="nh-pos-abs nh-fs-16 nh-fw-800 nh-c-text">0%</div>
                </div>
                <div class="nh-flex-1">
                    <div class="nh-fs-14 nh-fw-700 nh-c-text">ATS Compatibility Match</div>
                    <div id="drawerAtsStatusText" class="nh-fs-11 nh-c-muted nh-mt-2">Scanning...</div>
                    <div class="nh-d-flex nh-gap-8 nh-mt-10">
                        <a id="drawerResumeLink" href="#" target="_blank" data-unavailable-msg="No resume uploaded by candidate." class="btn btn-outline btn-xs kanban-cv-btn"><i class="fas fa-file-pdf"></i> View CV</a>
                        <a id="drawerActionEmailBtn" href="#" data-unavailable-msg="Candidate email address is not available." class="btn btn-ghost btn-xs nh-br-12 nh-p-4-10 nh-fs-11"><i class="far fa-envelope"></i> Email Seeker</a>
                    </div>
                </div>
            </div>
            
            <!-- Tabs Navigation -->
            <div class="nh-d-flex nh-bb-border nh-mb-20 nh-gap-4">
                <button type="button" class="drawer-tab-btn active kanban-tab-btn kanban-tab-btn--active" data-csp-click="switchDrawerTab" data-csp-arg0="tab-profile">Profile & Skills</button>
                <button type="button" class="drawer-tab-btn kanban-tab-btn" data-csp-click="switchDrawerTab" data-csp-arg0="tab-history">Experience</button>
                <button type="button" class="drawer-tab-btn kanban-tab-btn" data-csp-click="switchDrawerTab" data-csp-arg0="tab-screening">Screening</button>
            </div>
            
            <!-- Tab contents -->
            <!-- Tab 1: Profile & Skills -->
            <div id="tab-profile" class="drawer-tab-content">
                <!-- Cover Letter Card (If provided) -->
                <div id="drawerCoverLetterSection" class="kanban-cover-card">
                    <h5 class="kanban-sec-h5"><i class="fas fa-file-alt"></i> Candidate Cover Letter</h5>
                    <p id="drawerCoverLetterText" class="nh-m-0 nh-fs-125 nh-c-sec nh-lh-16 nh-ws-preline"></p>
                </div>

                <div class="nh-mb-20">
                    <h5 class="kanban-sec-h5">About Candidate</h5>
                    <p id="drawerCandidateSummary" class="nh-m-0 nh-fs-13 nh-c-sec nh-lh-16">Summary goes here...</p>
                </div>
                <div>
                    <h5 class="kanban-sec-h5 kanban-sec-h5--lg">Candidate Skills</h5>
                    <div id="drawerSkillsGrid" class="nh-d-flex nh-flex-wrap nh-gap-8">
                        <!-- Skills Pills -->
                    </div>
                </div>
            </div>
            
            <!-- Tab 2: Work Experience & Education -->
            <div id="tab-history" class="drawer-tab-content kanban-hidden">
                <div class="nh-mb-20">
                    <h5 class="kanban-sec-h5 kanban-sec-h5--xl">Work History</h5>
                    <div id="drawerExperienceTimeline" class="kanban-exp-timeline">
                        <!-- Experience Items -->
                    </div>
                </div>
                <div>
                    <h5 class="kanban-sec-h5 kanban-sec-h5--xl">Education</h5>
                    <div id="drawerEducationTimeline" class="nh-d-flex nh-flex-col nh-gap-12">
                        <!-- Education Items -->
                    </div>
                </div>
            </div>
            
            <!-- Tab 3: Screening Questions -->
            <div id="tab-screening" class="drawer-tab-content kanban-hidden">
                <div id="drawerScreeningQuestionsList" class="nh-d-flex nh-flex-col nh-gap-16">
                    <!-- Question & Answer items -->
                </div>
            </div>
            
            <!-- Recruiter Evaluation & Rating Section -->
            <div class="kanban-eval-section">
                <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-10">
                    <h5 class="nh-m-0 nh-fs-12 nh-c-muted nh-tt-upper nh-ls-05"><i class="far fa-edit"></i> Recruiter Evaluation</h5>
                    <!-- 5-Star Rating Component -->
                    <div id="drawerRatingStars" class="nh-d-flex nh-gap-4 nh-ai-center">
                        <input type="hidden" id="drawerRatingInput" value="0">
                        <span class="star-rating-icon kanban-star-icon" data-val="1" data-csp-click="setDrawerRating" data-csp-arg0="1" data-csp-arg0-type="number">☆</span>
                        <span class="star-rating-icon kanban-star-icon" data-val="2" data-csp-click="setDrawerRating" data-csp-arg0="2" data-csp-arg0-type="number">☆</span>
                        <span class="star-rating-icon kanban-star-icon" data-val="3" data-csp-click="setDrawerRating" data-csp-arg0="3" data-csp-arg0-type="number">☆</span>
                        <span class="star-rating-icon kanban-star-icon" data-val="4" data-csp-click="setDrawerRating" data-csp-arg0="4" data-csp-arg0-type="number">☆</span>
                        <span class="star-rating-icon kanban-star-icon" data-val="5" data-csp-click="setDrawerRating" data-csp-arg0="5" data-csp-arg0-type="number">☆</span>
                        <span id="drawerRatingLabel" class="nh-fs-12 nh-c-warning nh-fw-700 nh-ml-6"></span>
                    </div>
                </div>
                <textarea id="drawerRecruiterNotes" rows="4" placeholder="Enter interview feedback, technical ratings, or evaluation notes here..." class="kanban-eval-textarea"></textarea>
                
                <div class="nh-d-flex nh-jc-between nh-ai-center nh-mt-10">
                    <span id="notesSyncStatus" class="nh-fs-11 nh-c-accent"></span>
                    <button type="button" data-csp-click="saveCandidateNotes" class="btn btn-primary btn-sm kanban-save-eval-btn"><i class="far fa-save"></i> Save Evaluation</button>
                </div>
            </div>
        </div>
    </div>
</div>



<script nonce="<?= cspNonce() ?>">
var activeDrawerAppId = null;
var activeDrawerCurrentStage = null;

function openCandidateDetails(appId) {
    activeDrawerAppId = appId;
    const drawer = document.getElementById('candidateDetailsDrawer');
    const backdrop = document.getElementById('drawerBackdrop');
    
    // Show drawer and backdrop
    backdrop.style.display = 'block';
    drawer.classList.add('active');
    document.body.style.overflow = 'hidden';
    
    // Show loading, hide content
    const drawerLoadingEl = document.getElementById('drawerLoadingSkeleton');
    if (drawerLoadingEl) {
        drawerLoadingEl.style.display = 'block';
        drawerLoadingEl.setAttribute('aria-busy', 'true');
    }
    document.getElementById('drawerMainContent').style.display = 'none';
    
    // Fetch details via AJAX
    fetch('<?= url('/api/v1/recruiter/applicants/details/') ?>' + appId, {
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(res => {
        if (!res.ok) throw new Error('Failed to fetch details.');
        return res.json();
    })
    .then(res => {
        if (!res.success) throw new Error(res.error || 'Failed to load details.');
        renderDrawerDetails(res);
    })
    .catch(err => {
        console.error(err);
        const drawerLoadingEl = document.getElementById('drawerLoadingSkeleton');
        if (drawerLoadingEl) {
            drawerLoadingEl.style.display = 'none';
            drawerLoadingEl.setAttribute('aria-busy', 'false');
        }
        document.getElementById('drawerBodyContent').innerHTML = `
            <div class="kanban-err-box">
                <i class="fas fa-exclamation-triangle kanban-err-icon"></i>
                <p class="kanban-err-msg">${err.message}</p>
                <button type="button" data-csp-click="openCandidateDetails" data-csp-arg0="${Number(appId)}" data-csp-arg0-type="number" class="btn btn-primary btn-sm kanban-retry-btn">Try Again</button>
            </div>
        `;
    });
}

function closeCandidateDetailsDrawer() {
    const drawer = document.getElementById('candidateDetailsDrawer');
    const backdrop = document.getElementById('drawerBackdrop');
    
    drawer.classList.remove('active');
    backdrop.style.display = 'none';
    document.body.style.overflow = '';
    activeDrawerAppId = null;
}

function renderDrawerDetails(data) {
    const candidate = data.candidate;
    const application = data.application;
    const screeningQA = data.screening_qa;
    const atsMatch = data.ats_match;
    
    // Set headers & contact info
    document.getElementById('drawerCandidateName').innerText = candidate.full_name;
    document.getElementById('drawerCandidateHeadline').innerText = candidate.headline || (candidate.current_designation ? candidate.current_designation + (candidate.current_company ? ' at ' + candidate.current_company : '') : 'Job Seeker');
    
    const drawerActionEmailBtn = document.getElementById('drawerActionEmailBtn');
    const hasEmail = candidate.email && candidate.email !== 'N/A';
    if (hasEmail) {
        document.getElementById('drawerEmailLink').href = 'mailto:' + encodeURIComponent(candidate.email);
        document.getElementById('drawerEmailText').innerText = candidate.email;
        if (drawerActionEmailBtn) {
            drawerActionEmailBtn.href = 'mailto:' + encodeURIComponent(candidate.email);
            drawerActionEmailBtn.dataset.available = '1';
            drawerActionEmailBtn.onclick = null;
        }
    } else {
        document.getElementById('drawerEmailLink').removeAttribute('href');
        document.getElementById('drawerEmailText').innerText = 'N/A';
        if (drawerActionEmailBtn) {
            drawerActionEmailBtn.href = '#';
            delete drawerActionEmailBtn.dataset.available;
            drawerActionEmailBtn.onclick = function(e) {
                e.preventDefault();
                if (typeof showToast === 'function') { showToast('Candidate email address is not available.', 'warning'); }
            };
        }
    }
    if (candidate.mobile && candidate.mobile !== 'N/A') {
        const cleanMobile = candidate.mobile.replace(/[^0-9+]/g, '');
        document.getElementById('drawerMobileLink').href = 'tel:' + cleanMobile;
        document.getElementById('drawerMobileText').innerText = candidate.mobile;
    } else {
        document.getElementById('drawerMobileLink').removeAttribute('href');
        document.getElementById('drawerMobileText').innerText = 'N/A';
    }
    const loc = (candidate.city ? candidate.city : '') + (candidate.state ? (candidate.city ? ', ' : '') + candidate.state : '');
    document.getElementById('drawerLocationText').innerText = loc || 'Not specified';
    document.getElementById('drawerAppliedText').innerText = application.applied_at ? new Date(application.applied_at).toLocaleDateString() : 'Recently';
    
    // Withdrawal status banner
    const withdrawAlert = document.getElementById('drawerWithdrawalAlert');
    if (application.status === 'withdrawn' || application.withdrawal_reason) {
        withdrawAlert.style.display = 'block';
        document.getElementById('drawerWithdrawalReason').innerText = application.withdrawal_reason || 'Candidate is no longer interested';
        if (application.withdrawal_notes || (application.recruiter_notes && /candidate note:|withdrawal/i.test(application.recruiter_notes))) {
            document.getElementById('drawerWithdrawalNoteRow').style.display = 'block';
            document.getElementById('drawerWithdrawalNote').innerText = application.withdrawal_notes || application.recruiter_notes;
        } else {
            document.getElementById('drawerWithdrawalNoteRow').style.display = 'none';
        }
        if (application.withdrawn_at) {
            document.getElementById('drawerWithdrawnAtRow').style.display = 'block';
            document.getElementById('drawerWithdrawnAt').innerText = 'Withdrawn on ' + new Date(application.withdrawn_at).toLocaleString();
        } else {
            document.getElementById('drawerWithdrawnAtRow').style.display = 'none';
        }
    } else {
        withdrawAlert.style.display = 'none';
    }
    
    // Highlight stage in drawer
    const normStage = application.status === 'selected' ? 'offered' : application.status;
    activeDrawerCurrentStage = normStage;
    highlightDrawerStage(normStage);
    
    // Cover letter display
    const coverSection = document.getElementById('drawerCoverLetterSection');
    if (application.cover_letter && application.cover_letter.trim().length > 0) {
        coverSection.style.display = 'block';
        document.getElementById('drawerCoverLetterText').innerText = application.cover_letter;
    } else {
        coverSection.style.display = 'none';
    }
    
    // Scheduled Interview details
    const interviewBanner = document.getElementById('drawerInterviewBanner');
    if (data.interview) {
        interviewBanner.style.display = 'block';
        document.getElementById('drawerInterviewBadge').innerText = data.interview.status || 'Scheduled';
        document.getElementById('drawerInterviewDate').innerText = data.interview.interview_date ? new Date(data.interview.interview_date).toLocaleDateString() : 'N/A';
        document.getElementById('drawerInterviewTime').innerText = data.interview.interview_time ? data.interview.interview_time.substring(0, 5) : 'N/A';
        const ivType = data.interview.type || 'in_app';
        const modeLabels = {
            in_app: 'In-App Video Call',
            online: 'Online Meeting',
            offline: 'In-Person / Offline',
            phone: 'Phone Interview'
        };
        document.getElementById('drawerInterviewMode').innerText = modeLabels[ivType] || ivType.replace(/_/g, ' ');

        const locRow = document.getElementById('drawerInterviewLocationRow');
        const locVal = document.getElementById('drawerInterviewLocation');
        const locLbl = document.getElementById('drawerInterviewLocationLabel');
        if (locRow && locVal && data.interview.location && (ivType === 'offline' || ivType === 'phone')) {
            if (locLbl) locLbl.innerText = ivType === 'phone' ? 'Dial / Instructions' : 'Venue / Location';
            locVal.innerText = data.interview.location;
            locRow.style.display = 'block';
        } else if (locRow) {
            locRow.style.display = 'none';
        }
        
        const joinBtn = document.getElementById('drawerJoinCallBtn');
        const inAppUrl = data.interview.meeting_link || (data.interview.room_token ? <?= json_encode(url('/interview/room/')) ?> + encodeURIComponent(data.interview.room_token) : '');
        if (ivType === 'in_app' && inAppUrl) {
            joinBtn.href = inAppUrl;
            joinBtn.dataset.available = '1';
            joinBtn.innerHTML = '<i class="fas fa-video"></i> Join ' + <?= json_encode(function_exists('siteBrandName') ? siteBrandName() : 'Video') ?> + ' Call Room';
            joinBtn.style.display = 'inline-flex';
        } else if (ivType === 'online' && data.interview.meeting_link) {
            joinBtn.href = data.interview.meeting_link;
            joinBtn.dataset.available = '1';
            joinBtn.innerHTML = '<i class="fas fa-external-link-alt"></i> Open Meeting Link';
            joinBtn.style.display = 'inline-flex';
        } else {
            delete joinBtn.dataset.available;
            joinBtn.href = '#';
            joinBtn.style.display = 'none';
        }
    } else {
        interviewBanner.style.display = 'none';
    }
    
    // ATS Gauge
    const score = atsMatch.score || 0;
    document.getElementById('drawerGaugeText').innerText = score + '%';
    const circle = document.getElementById('drawerGaugeArc');
    const offset = 163 - (163 * score) / 100;
    circle.style.strokeDashoffset = offset;
    
    // Gauge color
    let strokeColor = 'var(--danger)';
    let statusText = 'Low Match';
    if (score >= 80) {
        strokeColor = 'var(--accent)';
        statusText = 'High Match (Great Fit)';
    } else if (score >= 50) {
        strokeColor = 'var(--warning)';
        statusText = 'Medium Match';
    }
    circle.style.stroke = strokeColor;
    document.getElementById('drawerAtsStatusText').innerText = 'ATS Match Score: ' + score + '% (' + statusText + ')';
    
    // Resume & Email Actions
    const resumeBtn = document.getElementById('drawerResumeLink');
    if (application.resume_path) {
        resumeBtn.href = '<?= url('/resume/download/') ?>' + application.resume_path.split('/').pop();
        resumeBtn.dataset.available = '1';
        resumeBtn.style.display = 'inline-flex';
    } else if (candidate.profile_resume) {
        resumeBtn.href = '<?= url('/resume/download/') ?>' + candidate.profile_resume.split('/').pop();
        resumeBtn.dataset.available = '1';
        resumeBtn.style.display = 'inline-flex';
    } else {
        delete resumeBtn.dataset.available;
        resumeBtn.href = '#';
        resumeBtn.style.display = 'none';
    }
    if (hasEmail) {
        document.getElementById('drawerEmailLink').href = 'mailto:' + encodeURIComponent(candidate.email);
        if (drawerActionEmailBtn) {
            drawerActionEmailBtn.href = 'mailto:' + encodeURIComponent(candidate.email);
            drawerActionEmailBtn.dataset.available = '1';
            drawerActionEmailBtn.onclick = null;
        }
    }
    
    // Tab 1: Summary & Skills
    document.getElementById('drawerCandidateSummary').innerText = candidate.summary || 'No summary provided.';
    
    // Skills grid
    const skillsGrid = document.getElementById('drawerSkillsGrid');
    skillsGrid.innerHTML = '';
    if (candidate.skills && candidate.skills.length > 0) {
        candidate.skills.forEach(sk => {
            const isVerified = sk.is_verified == 1;
            const pill = document.createElement('span');
            pill.style.cssText = 'font-size:11px; padding:4px 10px; border-radius:12px; font-weight:600; display:inline-flex; align-items:center; gap:4px;';
            if (isVerified) {
                pill.style.background = 'rgba(0, 217, 165, 0.1)';
                pill.style.color = 'var(--accent)';
                pill.style.border = '1px solid rgba(0, 217, 165, 0.2)';
                pill.innerHTML = `<i class="fas fa-check-circle"></i> ${sk.skill_name}`;
            } else {
                pill.style.background = 'rgba(255, 255, 255, 0.04)';
                pill.style.color = 'var(--text-secondary)';
                pill.style.border = '1px solid rgba(255, 255, 255, 0.06)';
                pill.innerText = sk.skill_name;
            }
            skillsGrid.appendChild(pill);
        });
    } else {
        skillsGrid.innerHTML = '<span class="kanban-muted-note">No skills listed.</span>';
    }
    
    // Tab 2: History (Experience & Education)
    const expTimeline = document.getElementById('drawerExperienceTimeline');
    expTimeline.innerHTML = '';
    if (candidate.experience && candidate.experience.length > 0) {
        candidate.experience.forEach(exp => {
            const item = document.createElement('div');
            item.className = 'timeline-item kanban-tl-item';
            
            const dateRange = exp.from_date + ' to ' + (exp.is_current == 1 ? 'Present' : exp.to_date);
            
            item.innerHTML = `
                <div class="kanban-exp-role">${escapeHtml(exp.designation)}</div>
                <div class="kanban-exp-comp">${escapeHtml(exp.company_name)}</div>
                <div class="kanban-exp-date"><i class="far fa-calendar-alt"></i> ${dateRange}</div>
                ${exp.description ? `<p class="kanban-exp-desc">${escapeHtml(exp.description)}</p>` : ''}
            `;
            expTimeline.appendChild(item);
        });
    } else {
        expTimeline.innerHTML = '<div class="kanban-muted-note kanban-pl-8">No work experience listed.</div>';
    }
    
    const eduTimeline = document.getElementById('drawerEducationTimeline');
    eduTimeline.innerHTML = '';
    if (candidate.education && candidate.education.length > 0) {
        candidate.education.forEach(edu => {
            const item = document.createElement('div');
            item.className = 'kanban-edu-card';
            item.innerHTML = `
                <div class="kanban-edu-deg">${escapeHtml(edu.degree)} in ${escapeHtml(edu.field_of_study)}</div>
                <div class="kanban-edu-inst">${escapeHtml(edu.institution)} (Passing: ${edu.year_of_passing})</div>
                ${edu.percentage ? `<div class="kanban-edu-grade">Grade/Percentage: ${edu.percentage}%</div>` : ''}
            `;
            eduTimeline.appendChild(item);
        });
    } else {
        eduTimeline.innerHTML = '<div class="kanban-muted-note">No education details listed.</div>';
    }
    
    // Tab 3: Screening
    const qaList = document.getElementById('drawerScreeningQuestionsList');
    qaList.innerHTML = '';
    if (screeningQA && screeningQA.length > 0) {
        screeningQA.forEach(qa => {
            const qItem = document.createElement('div');
            qItem.className = 'kanban-qa-card';
            
            let ansMod = 'default';
            let ansTextStr = qa.answer_text ? qa.answer_text : 'N/A';
            
            if (qa.question_type === 'yesno') {
                if (qa.answer_text === 'Yes') {
                    ansMod = 'yes';
                } else if (qa.answer_text === 'No') {
                    ansMod = 'no';
                }
            }
            
            qItem.innerHTML = `
                <div class="kanban-qa-q">Q: ${escapeHtml(qa.question_text)}</div>
                <div class="kanban-qa-ans kanban-qa-ans--${ansMod}">
                    ${escapeHtml(ansTextStr)}
                </div>
            `;
            qaList.appendChild(qItem);
        });
    } else {
        qaList.innerHTML = '<div class="kanban-qa-empty">No screening questions defined for this job.</div>';
    }
    
    // Recruiter Notes & Rating
    document.getElementById('drawerRecruiterNotes').value = application.recruiter_notes || '';
    setDrawerRating(application.rating || 0);
    document.getElementById('notesSyncStatus').innerText = '';
    
    // Switch to first tab & show main content
    switchDrawerTab('tab-profile');
    const drawerLoadingEl = document.getElementById('drawerLoadingSkeleton');
    if (drawerLoadingEl) {
        drawerLoadingEl.style.display = 'none';
        drawerLoadingEl.setAttribute('aria-busy', 'false');
    }
    document.getElementById('drawerMainContent').style.display = 'block';
}

function switchDrawerTab(tabId) {
    // Hide all contents
    document.querySelectorAll('.drawer-tab-content').forEach(el => el.style.display = 'none');
    
    // Deactivate all buttons
    document.querySelectorAll('.drawer-tab-btn').forEach(btn => {
        btn.classList.remove('active', 'kanban-tab-btn--active');
        btn.style.color = 'var(--text-muted)';
        btn.style.borderColor = 'transparent';
    });
    
    // Show selected
    const targetContent = document.getElementById(tabId);
    if (targetContent) targetContent.style.display = 'block';
    
    // Find matching button via CSP data attribute
    const activeBtn = Array.from(document.querySelectorAll('.drawer-tab-btn')).find(btn => {
        const arg0 = btn.getAttribute('data-csp-arg0') || '';
        return arg0 === tabId;
    });
    if (activeBtn) {
        activeBtn.classList.add('active', 'kanban-tab-btn--active');
        activeBtn.style.color = 'var(--primary)';
        activeBtn.style.borderColor = 'var(--primary)';
    }
}

function moveStageFromDrawer(newStage) {
    if (!activeDrawerAppId) return;

    const currentCard = document.getElementById('card-' + activeDrawerAppId);
    const originalCol = currentCard ? currentCard.closest('.kanban-column') : null;
    const prevStage = (originalCol ? originalCol.getAttribute('data-status') : '') || activeDrawerCurrentStage || '';
    if (prevStage === newStage) return;

    // Move DOM card to new column smoothly
    const targetWrapper = document.getElementById('column-list-' + newStage);
    if (currentCard && targetWrapper) {
        const placeholder = targetWrapper.querySelector('.kanban-empty-placeholder');
        if (placeholder) placeholder.remove();
        
        targetWrapper.appendChild(currentCard);
        
        if (originalCol) {
            const origWrapper = originalCol.querySelector('.kanban-cards-wrapper');
            if (origWrapper && origWrapper.querySelectorAll('.kanban-card').length === 0) {
                origWrapper.innerHTML = `<div class="kanban-empty-placeholder"><span>Drop here</span></div>`;
            }
        }
        updateKanbanCounts();
    }
    
    highlightDrawerStage(newStage);
    syncApplicantStatus(activeDrawerAppId, newStage, prevStage, currentCard);
}

function highlightDrawerStage(currentStage) {
    const stageNameEl = document.getElementById('drawerStageName');
    if (stageNameEl) {
        stageNameEl.innerText = currentStage.replace(/_/g, ' ').toUpperCase();
    }
    document.querySelectorAll('.drawer-stage-pill').forEach(btn => {
        const stage = btn.getAttribute('data-stage');
        if (stage === currentStage) {
            btn.style.borderColor = 'var(--primary)';
            btn.style.background = 'rgba(108,99,255,0.15)';
            btn.style.color = 'var(--primary-light)';
        } else {
            btn.style.borderColor = 'var(--border-color)';
            btn.style.background = 'var(--bg-card)';
            btn.style.color = 'var(--text-secondary)';
        }
    });
}

function setDrawerRating(val) {
    val = parseInt(val) || 0;
    const input = document.getElementById('drawerRatingInput');
    if (input) input.value = val;
    const stars = document.querySelectorAll('#drawerRatingStars .star-rating-icon');
    stars.forEach(s => {
        const starVal = parseInt(s.getAttribute('data-val'));
        if (starVal <= val) {
            s.style.color = '#f59e0b';
            s.textContent = '★';
        } else {
            s.style.color = 'var(--text-muted)';
            s.textContent = '☆';
        }
    });
    const label = document.getElementById('drawerRatingLabel');
    if (label) {
        label.textContent = val > 0 ? `${val} / 5` : '';
    }
}

function saveCandidateNotes() {
    if (!activeDrawerAppId) return;
    
    const notesText = document.getElementById('drawerRecruiterNotes').value;
    const ratingVal = document.getElementById('drawerRatingInput')?.value || 0;
    const syncStatus = document.getElementById('notesSyncStatus');
    
    syncStatus.style.color = 'var(--accent)';
    syncStatus.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving evaluation...';
    
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '<?= csrf_token() ?>';
    
    const formData = new URLSearchParams();
    formData.append('application_id', activeDrawerAppId);
    formData.append('notes', notesText);
    formData.append('rating', ratingVal);
    formData.append('<?= CSRF_TOKEN_NAME ?>', csrfToken);
    formData.append('csrf_token', csrfToken);
    
    fetch('<?= url('/api/v1/recruiter/applicants/save-notes') ?>', {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': csrfToken,
            'Content-Type': 'application/x-www-form-urlencoded'
        },
        body: formData.toString()
    })
    .then(res => {
        if (!res.ok) throw new Error('Network response was not ok');
        return res.json();
    })
    .then(data => {
        if (data.success) {
            syncStatus.style.color = 'var(--accent)';
            syncStatus.innerHTML = '<i class="fas fa-check-circle"></i> Evaluation saved!';
            setTimeout(() => {
                syncStatus.innerHTML = '';
            }, 3000);
        } else {
            throw new Error(data.error || 'Failed to save evaluation.');
        }
    })
    .catch(err => {
        console.error(err);
        syncStatus.style.color = '#e74c3c';
        syncStatus.innerHTML = '<i class="fas fa-exclamation-circle"></i> Error saving evaluation';
    });
}

function escapeHtml(str) {
    if (!str) return '';
    return str.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
}

// Real-Time New Application Listener for Kanban (cleaned up on PJAX tab unload)
(function() {
var bindKanbanTab = typeof window.registerTabListener === 'function'
    ? window.registerTabListener
    : function(target, evt, fn, opts) { target.addEventListener(evt, fn, opts); };
bindKanbanTab(window, 'nexhire:new_application', function(e) {
    const app = e.detail;
    if (!app) return;
    const currentJobId = <?= (int)$job['id'] ?>;
    if (app.job_id !== currentJobId) return;

    if (document.getElementById('card-' + app.application_id)) return;

    const colList = document.getElementById('column-list-applied');
    if (!colList) return;

    const placeholder = colList.querySelector('.kanban-empty-placeholder');
    if (placeholder) placeholder.remove();

    const card = document.createElement('div');
    card.className = 'kanban-card';
    card.id = 'card-' + app.application_id;
    card.dataset.id = app.application_id;
    card.draggable = true;
    card.style = 'cursor:pointer; border: 2px solid #00d9a5; box-shadow: 0 0 15px rgba(0,217,165,0.25); animation: fadeInDown 0.4s ease-out;';
    card.ondragstart = (event) => kanbanDragStart(event, app.application_id);
    card.onclick = (event) => {
        if (!event.target.closest('.kanban-action-btn')) openCandidateDetails(app.application_id);
    };

    card.innerHTML = `
        <div class="kanban-card-top">
            <div class="kanban-card-candidate">
                <div class="kanban-avatar">
                    ${app.profile_photo ? `<img src="${escapeHtml(app.profile_photo)}" width="32" height="32" loading="lazy" alt="Profile photo">` : `<span>${escapeHtml(app.initials)}</span>`}
                </div>
                <div>
                    <h4 class="kanban-candidate-name">${escapeHtml(app.candidate_name)}</h4>
                    <p class="kanban-candidate-title">${escapeHtml(app.designation)}</p>
                </div>
            </div>
            <div class="kanban-score-badge score-med" title="ATS Match Score">
                <i class="fas fa-bolt kanban-bolt-icon"></i> New
            </div>
        </div>
        <div class="kanban-card-body">
            <p class="kanban-card-exp"><i class="fas fa-briefcase"></i> Experience: ${escapeHtml(app.experience)} years</p>
            <p class="nh-m-0"><i class="far fa-clock"></i> Applied just now</p>
        </div>
        <div class="kanban-card-footer kanban-rt-footer">
            <button type="button" class="kanban-action-btn kanban-rt-btn" data-csp-click="openCandidateDetails" data-csp-arg0="${Number(app.application_id)}" data-csp-arg0-type="number" title="View Details">
                <i class="fas fa-eye"></i> Quick View
            </button>
            <button type="button" class="kanban-action-btn kanban-rt-btn" data-csp-click="openCandidateDetails" data-csp-arg0="${Number(app.application_id)}" data-csp-arg0-type="number" title="Review & Manage Pipeline">
                <i class="fas fa-sliders-h"></i> Manage Stage
            </button>
        </div>
    `;

    colList.insertBefore(card, colList.firstChild);

    // Increment count badge on Applied column
    const appliedCol = document.querySelector('.kanban-column[data-status="applied"] .kanban-column-count');
    if (appliedCol) {
        appliedCol.innerText = parseInt(appliedCol.innerText || '0') + 1;
    }
});
document.querySelectorAll('.kanban-column[data-status]').forEach(function (col) {
    const st = col.dataset.status;
    col.addEventListener('dragover', kanbanAllowDrop);
    col.addEventListener('drop', function (e) { kanbanDrop(e, st); });
    col.addEventListener('dragenter', kanbanDragEnter);
    col.addEventListener('dragleave', kanbanDragLeave);
});
document.querySelectorAll('.kanban-card[data-id]').forEach(function (card) {
    const id = card.dataset.id;
    card.addEventListener('dragstart', function (e) { kanbanDragStart(e, id); });
    card.addEventListener('click', function (e) {
        if (!e.target.closest('.kanban-action-btn')) openCandidateDetails(id);
    });
});
['drawerJoinCallBtn', 'drawerResumeLink', 'drawerActionEmailBtn'].forEach(function (btnId) {
    const el = document.getElementById(btnId);
    if (el) {
        el.addEventListener('click', function (e) {
            if (!this.dataset.available) {
                e.preventDefault();
                if (typeof showToast === 'function') {
                    showToast(this.dataset.unavailableMsg || 'Not available yet.', 'warning');
                }
            }
        });
    }
});
if (window.NexHireActions) {
    window.NexHireActions.register({
        openCandidateDetails: openCandidateDetails,
        closeCandidateDetailsDrawer: closeCandidateDetailsDrawer,
        moveStageFromDrawer: moveStageFromDrawer,
        switchDrawerTab: switchDrawerTab,
        setDrawerRating: setDrawerRating,
        saveCandidateNotes: saveCandidateNotes
    });
}
})();
</script>
