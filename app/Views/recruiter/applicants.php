<nav aria-label="breadcrumb" class="nh-mb-16">
    <ol class="nh-d-flex nh-gap-8 nh-ai-center nh-list-none nh-p-0 nh-m-0 nh-fs-13 nh-c-muted">
        <li><a href="<?= url('/recruiter/dashboard') ?>" class="nh-c-sec nh-td-none"><i class="fas fa-home"></i> Dashboard</a></li>
        <li><i class="fas fa-chevron-right nh-appl-crumb-sep"></i></li>
        <li><a href="<?= url('/recruiter/jobs') ?>" class="nh-c-sec nh-td-none">Jobs</a></li>
        <li><i class="fas fa-chevron-right nh-appl-crumb-sep"></i></li>
        <li class="nh-c-primary nh-fw-600"><?= e($job['title']) ?> (Applicants)</li>
    </ol>
</nav>

<div class="dashboard-header nh-flex-wrap nh-gap-14 nh-max-w-100">
<?php
$allowedStatuses = ['applied','under_review','shortlisted','interview','offered','selected','interview_missed','offer_rescinded','hired','joined','rejected','withdrawn'];
$currentStatus = isset($_GET['status']) && in_array($_GET['status'], $allowedStatuses, true) ? $_GET['status'] : '';
?>
    <div class="nh-flex-min-240">
        <h1 class="dashboard-title">Applicants</h1>
        <p class="dashboard-subtitle">Hiring pipeline for: <strong class="nh-c-primary-l"><?= e($job['title']) ?></strong></p>
    </div>
    <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap nh-max-w-100">
        <div class="report-export-btn-group nh-d-flex nh-flex-wrap nh-max-w-100 nh-gap-6 nh-ai-center">
            <span class="nh-fs-12 nh-fw-600 nh-c-muted nh-mr-4"><i class="fas fa-download"></i> Export:</span>
            <a href="<?= e(url('/recruiter/applicants/' . $job['id'] . '/export?format=csv' . (!empty($currentStatus) ? '&status=' . urlencode($currentStatus) : ''))) ?>" class="btn btn-outline btn-sm nh-appl-btn-csv"><i class="fas fa-file-csv"></i> CSV</a>
            <a href="<?= e(url('/recruiter/applicants/' . $job['id'] . '/export?format=xlsx' . (!empty($currentStatus) ? '&status=' . urlencode($currentStatus) : ''))) ?>" class="btn btn-outline btn-sm nh-appl-btn-xlsx"><i class="fas fa-file-excel"></i> Excel</a>
            <a href="<?= e(url('/recruiter/applicants/' . $job['id'] . '/export?format=pdf' . (!empty($currentStatus) ? '&status=' . urlencode($currentStatus) : ''))) ?>" class="btn btn-outline btn-sm nh-appl-btn-pdf"><i class="fas fa-file-pdf"></i> PDF</a>
            <a href="<?= e(url('/recruiter/applicants/' . $job['id'] . '/export?format=print' . (!empty($currentStatus) ? '&status=' . urlencode($currentStatus) : ''))) ?>" target="_blank" class="btn btn-secondary btn-sm"><i class="fas fa-print"></i> Print</a>
        </div>
        <a href="<?= e(url('/recruiter/jobs/' . $job['id'] . '/kanban')) ?>" class="btn btn-outline nh-appl-btn-kanban"><i class="fas fa-columns"></i> Kanban View</a>
        <a href="<?= url('/recruiter/jobs') ?>" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Back to Jobs</a>
    </div>
</div>

<!-- Status Tabs/Filters -->
<div class="dashboard-card mb-3 nh-p-10-20">
    <div class="nh-d-flex nh-flex-wrap nh-gap-10 nh-ai-center">
        <span class="nh-fs-14 nh-c-muted nh-fw-600 nh-mr-10">Filter Status:</span>
        <a href="?status=" class="badge <?= empty($currentStatus) ? 'primary' : 'secondary' ?> nh-td-none">
            All (<?= (int)array_sum($statusCounts) ?>)
        </a>
        <?php foreach ([
            'applied' => 'Applied', 
            'under_review' => 'Under Review', 
            'shortlisted' => 'Shortlisted', 
            'interview' => 'Interview', 
            'interview_missed' => 'Interview Missed',
            'offered' => 'Selected / Offered', 
            'offer_rescinded' => 'Offer Rescinded',
            'hired' => 'Hired',
            'joined' => 'Joined',
            'rejected' => 'Rejected',
            'withdrawn' => 'Withdrawn'
        ] as $key => $label):
            $tabCount = ($key === 'offered')
                ? ((int)($statusCounts['offered'] ?? 0) + (int)($statusCounts['selected'] ?? 0))
                : (int)($statusCounts[$key] ?? 0);
        ?>
            <a href="?status=<?= e($key) ?>" class="badge <?= ($currentStatus === $key || ($key === 'offered' && $currentStatus === 'selected')) ? 'primary' : 'secondary' ?> nh-td-none">
                <?= e($label) ?> (<?= $tabCount ?>)
            </a>
        <?php endforeach; ?>
    </div>
</div>

<!-- Applicants Grid -->
<div class="dashboard-card" id="applicantsCardContainer">
    <?php if (empty($applicants['data'])): ?>
        <div class="empty-state nh-appl-empty">
            <div class="empty-state-icon"><i class="fas fa-users-slash"></i></div>
            <div class="empty-state-title">No applicants found</div>
            <p class="empty-state-text">No applications match your selected status filter.</p>
        </div>
    <?php else: ?>
        <!-- Batch Action Bar -->
        <div id="batchActionBar" class="nh-appl-batch-bar">
            <div class="nh-d-flex nh-ai-center nh-gap-10">
                <label class="nh-d-flex nh-ai-center nh-gap-8 nh-cur-pointer nh-fw-700 nh-fs-13 nh-c-text nh-m-0">
                    <input type="checkbox" id="selectAllApplicants" class="nh-appl-check-all" data-csp-change="toggleSelectAll" data-csp-arg0-type="this">
                    <span>Select All (<span id="selectedCount">0</span> selected)</span>
                </label>
            </div>
            <div id="batchActionButtons" class="nh-d-flex nh-gap-8 nh-ai-center nh-flex-wrap">
                <button type="button" class="btn btn-secondary btn-sm nh-fs-12" data-csp-click="runBatchStatus" data-csp-arg0="under_review"><i class="fas fa-eye"></i> Under Review</button>
                <button type="button" class="btn btn-secondary btn-sm nh-appl-batch-shortlist" data-csp-click="runBatchStatus" data-csp-arg0="shortlisted"><i class="fas fa-award"></i> Shortlist</button>
                <button type="button" class="btn btn-secondary btn-sm nh-appl-batch-reject" data-csp-click="runBatchStatus" data-csp-arg0="rejected"><i class="fas fa-times-circle"></i> Reject Selected</button>
            </div>
        </div>

        <div class="grid grid-2 gap-3" id="applicantsGrid">
            <?php foreach ($applicants['data'] as $app): ?>
                <div class="applicant-card nh-bg-sec nh-b-border nh-br-16 nh-p-20 nh-d-flex nh-flex-col nh-pos-rel nh-gap-12" id="applicant-card-<?= (int)$app['id'] ?>">
                    <!-- Header: Checkbox, Avatar, Name, and Status -->
                    <div class="nh-appl-card-head">
                        <div class="nh-d-flex nh-gap-12 nh-ai-center">
                            <label class="nh-d-iflex nh-ai-center nh-jc-center nh-m-0 nh-cur-pointer nh-touch-check-wrap">
                                <input type="checkbox" class="applicant-checkbox nh-appl-item-check" aria-label="Select applicant <?= e($app['full_name']) ?>" value="<?= (int)$app['id'] ?>" data-csp-change="updateSelectedCount">
                            </label>
                            <div class="applicant-avatar nh-appl-avatar">
                                <?php if (!empty($app['profile_photo'])): ?>
                                    <img loading="lazy" decoding="async" src="<?= e(asset('uploads/' . $app['profile_photo'])) ?>" alt="<?= e($app['full_name']) ?> profile photo" width="48" height="48" class="nh-w-100 nh-h-100 nh-obj-cover">
                                <?php else: ?>
                                    <span class="nh-fw-700"><?= e(getInitials($app['full_name'])) ?></span>
                                <?php endif; ?>
                            </div>
                            <div>
                                <h3 class="nh-appl-name"><?= e($app['full_name']) ?></h3>
                                <div class="nh-d-flex nh-ai-center nh-gap-8">
                                    <p class="nh-fs-12 nh-c-muted nh-m-0">Applied <?= timeAgo($app['applied_at']) ?></p>
                                    <?php if (!empty($app['rating'])): ?>
                                        <span class="nh-fs-11 nh-c-amber nh-fw-700" title="Rating: <?= (int)$app['rating'] ?>/5">
                                            <?= str_repeat('★', (int)$app['rating']) ?><?= str_repeat('☆', 5 - (int)$app['rating']) ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <span class="badge <?= e(statusBadgeClass($app['status'])) ?>"><?= e(statusLabel($app['status'])) ?></span>
                    </div>
                    
                    <!-- Candidate Details -->
                    <div class="nh-fs-13 nh-c-muted">
                        <p class="nh-mb-4"><i class="fas fa-envelope nh-appl-meta-icon"></i> <a href="mailto:<?= e($app['email']) ?>" class="nh-c-inherit nh-td-none"><?= e($app['email']) ?></a></p>
                        <p class="nh-mb-4"><i class="fas fa-phone nh-appl-meta-icon"></i> <?php if (!empty($app['mobile'])): ?><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $app['mobile'])) ?>" class="nh-c-inherit nh-td-none"><?= e($app['mobile']) ?></a><?php else: ?>Not Provided<?php endif; ?></p>
                        <p class="nh-mb-4"><i class="fas fa-briefcase nh-appl-meta-icon"></i> <?= e($app['current_designation'] ?? 'Fresh Graduate') ?> <?= !empty($app['current_company']) ? 'at ' . e($app['current_company']) : '' ?></p>
                        <p class="nh-mb-0"><i class="fas fa-history nh-appl-meta-icon"></i> Experience: <strong><?= e($app['total_experience_years'] ?? '0') ?> years</strong></p>
                    </div>
                    
                    <!-- Withdrawal Banner (if candidate withdrew) -->
                    <?php if ($app['status'] === 'withdrawn'): ?>
                        <div class="nh-appl-fraud-box">
                            <div class="nh-d-flex nh-ai-center nh-gap-8 nh-c-danger nh-fw-700 nh-fs-13">
                                <i class="fas fa-user-slash"></i> Application Withdrawn by Candidate
                            </div>
                            <div class="nh-mt-6 nh-fs-125 nh-c-sec">
                                Reason: <strong class="nh-c-text"><?= e($app['withdrawal_reason'] ?? 'Candidate is no longer interested') ?></strong>
                            </div>
                            <?php if (!empty($app['recruiter_notes'])): ?>
                                <div class="nh-appl-fraud-note">
                                    <?= e($app['recruiter_notes']) ?>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($app['withdrawn_at'])): ?>
                                <div class="nh-mt-4 nh-fs-11 nh-c-muted">
                                    <i class="far fa-clock"></i> Withdrawn on <?= e(formatDateTime((string)$app['withdrawn_at'])) ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($app['cover_letter'])): ?>
                        <div class="nh-appl-cover-box">
                            <strong>Cover Letter:</strong><br>
                            <?= nl2br(e($app['cover_letter'])) ?>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($screeningAnswers[$app['id']])): ?>
                        <div class="nh-appl-screen-box">
                            <strong class="nh-c-accent"><i class="fas fa-check-double"></i> Screening Answers:</strong>
                            <div class="nh-mt-6 nh-d-flex nh-flex-col nh-gap-6">
                                <?php foreach ($screeningAnswers[$app['id']] as $ans): ?>
                                    <div>
                                        <div class="nh-fw-600 nh-c-text"><?= e($ans['question_text']) ?></div>
                                        <div class="nh-c-sec nh-ml-8">&raquo; <?= e($ans['answer_text'] ?: '(no answer)') ?></div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Scheduled Interview Info -->
                    <?php if (!empty($app['interview_date'])): ?>
                        <div class="nh-appl-iv-box">
                            <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-8">
                                <span class="nh-fw-700 nh-c-primary-l"><i class="far fa-calendar-check"></i> Interview Details</span>
                                <span class="badge nh-appl-iv-badge"><?= e(ucfirst(e($app['interview_status']))) ?></span>
                            </div>
                            <p class="nh-mb-4">📅 Date: <strong><?= e(formatDate((string)$app['interview_date'])) ?></strong></p>
                            <p class="nh-mb-4">⏰ Time: <strong><?= e(formatTime((string)$app['interview_time'])) ?></strong></p>
                            <p class="nh-mb-4">🏷️ Mode: <strong class="nh-appl-iv-mode"><?= e(str_replace('_', ' ', $app['interview_type'])) ?></strong></p>
                            
                            <?php if ($app['interview_type'] === 'in_app'): ?>
                                <?php if (in_array($app['interview_status'], ['scheduled', 'rescheduled'], true)): ?>
                                    <div class="nh-mt-10">
                                        <a href="<?= e($app['interview_link']) ?>" class="btn btn-primary btn-sm nh-d-iblock nh-w-100 nh-ta-center nh-p-6-12 nh-fs-12">
                                            <i class="fas fa-video"></i> Join <?= e(function_exists('siteBrandName') ? siteBrandName() : 'Video') ?> Call Room
                                        </a>
                                    </div>
                                <?php endif; ?>
                            <?php elseif ($app['interview_type'] === 'online' && !empty($app['interview_link']) && preg_match('#^https?://#i', (string)$app['interview_link'])): ?>
                                <div class="nh-mt-10">
                                    <a href="<?= e($app['interview_link']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-secondary btn-sm nh-d-iblock nh-w-100 nh-ta-center nh-p-6-12 nh-fs-12">
                                        <i class="fas fa-external-link-alt"></i> Open Meeting Link
                                    </a>
                                </div>
                            <?php elseif ($app['interview_type'] === 'offline' && !empty($app['interview_location'])): ?>
                                <p class="nh-appl-iv-loc">📍 Location: <strong><?= e($app['interview_location']) ?></strong></p>
                            <?php endif; ?>
                            
                            <?php if (!empty($app['interview_notes'])): ?>
                                <div class="nh-appl-iv-note">
                                    <strong>Notes:</strong> <?= e($app['interview_notes']) ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Actions -->
                    <div class="nh-appl-card-foot">
                        <!-- Download Resume -->
                        <?php if (!empty($app['resume_path'])): ?>
                            <a href="<?= e(url('/resume/download/' . basename($app['resume_path']))) ?>" target="_blank" class="btn btn-secondary btn-sm">
                                <i class="far fa-file-pdf"></i> Resume CV
                            </a>
                        <?php elseif (!empty($app['profile_resume'])): ?>
                            <a href="<?= e(url('/resume/download/' . basename($app['profile_resume']))) ?>" target="_blank" class="btn btn-secondary btn-sm">
                                <i class="far fa-file-pdf"></i> Profile CV
                            </a>
                        <?php else: ?>
                            <span class="nh-fs-12 nh-c-danger"><i class="fas fa-times-circle"></i> No CV uploaded</span>
                        <?php endif; ?>
                        
                        <!-- Actions Dropdown / Quick Tools -->
                        <?php if ($app['status'] === 'withdrawn'): ?>
                            <div class="nh-d-flex nh-ai-center nh-gap-8">
                                <span class="nh-appl-rejected-pill">
                                    <i class="fas fa-ban"></i> Withdrawn (Final)
                                </span>
                            </div>
                        <?php else: ?>
                            <div class="nh-d-flex nh-gap-6">
                                <button type="button" data-csp-click="openInterviewModal" data-csp-arg0="<?= (int)$app['id'] ?>" data-csp-arg0-type="number" data-csp-arg1="<?= e($app['full_name']) ?>" class="btn btn-ghost btn-sm nh-c-accent" title="Schedule Interview">
                                    <i class="far fa-calendar-alt"></i> Interview
                                </button>
                                <button type="button" data-csp-click="openStatusModal" data-csp-arg0="<?= (int)$app['id'] ?>" data-csp-arg0-type="number" data-csp-arg1="<?= e($app['status']) ?>" class="btn btn-ghost btn-sm nh-c-primary" title="Update Status">
                                    <i class="fas fa-user-cog"></i> Status
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        
        <!-- Pagination -->
        <?php if ($applicants['total_pages'] > 1): ?>
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-mt-20 nh-p-16">
                <span class="nh-c-muted nh-fs-14">
                    Page <?= (int)$applicants['current_page'] ?> of <?= (int)$applicants['total_pages'] ?>
                </span>
                <div class="nh-d-flex nh-gap-8">
                    <?php 
                    $prevParams = array_merge($_GET, ['page' => $applicants['current_page'] - 1]);
                    $nextParams = array_merge($_GET, ['page' => $applicants['current_page'] + 1]);
                    ?>
                    <?php if ($applicants['has_prev']): ?>
                        <a href="?<?= e(http_build_query($prevParams)) ?>" class="btn btn-secondary btn-sm">Previous</a>
                    <?php else: ?>
                        <button type="button" class="btn btn-secondary btn-sm" disabled>Previous</button>
                    <?php endif; ?>
                    
                    <?php if ($applicants['has_next']): ?>
                        <a href="?<?= e(http_build_query($nextParams)) ?>" class="btn btn-secondary btn-sm">Next</a>
                    <?php else: ?>
                        <button type="button" class="btn btn-secondary btn-sm" disabled>Next</button>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<!-- Modal: Update Applicant Status -->
<div id="statusModal" class="nh-appl-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="statusModalHeading" data-csp-click="closeStatusModalBackdrop" data-csp-args='["__EVENT__"]'>
    <div class="nh-modal-panel nh-mw-480 nh-appl-modal-panel">
        <button type="button" class="nh-appl-modal-close" data-csp-click="closeStatusModal" aria-label="Close">&times;</button>
        
        <div class="nh-d-flex nh-ai-center nh-gap-12 nh-mb-6">
            <div class="nh-appl-modal-icon nh-appl-modal-icon--primary">
                <i class="fas fa-tasks"></i>
            </div>
            <div>
                <h3 id="statusModalHeading" class="nh-m-0 nh-fs-18 nh-ff-heading nh-c-text nh-fw-800">Update Application Status</h3>
                <p class="nh-appl-modal-sub">Progress applicant through your hiring pipeline</p>
            </div>
        </div>
        
        <hr class="nh-appl-modal-hr">
        
        <form action="<?= url('/recruiter/applicants/status') ?>" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="application_id" id="statusAppId">
            <input type="hidden" name="expected_status" id="statusExpectedStatus" value="">
            <input type="hidden" name="status" id="candidateStatus" value="applied" required>
            
            <div class="form-group nh-mb-18">
                <label class="nh-fw-700 nh-fs-13 nh-c-text nh-mb-10 nh-d-flex nh-jc-between nh-ai-center">
                    <span>Choose Pipeline Status <span class="nh-c-danger">*</span></span>
                    <span id="currentStatusBadge" class="nh-appl-status-badge"></span>
                </label>
                
                <!-- Modern Interactive Status Cards (Zero native black select / Zero popover glitch) -->
                <div class="nh-appl-status-grid">
                    <div data-csp-click="selectStatusOption" data-csp-arg0="applied" id="statusCard_applied" class="status-card-item nh-appl-status-card" data-val="applied">
                        <span class="nh-fs-22">📥</span>
                        <div class="nh-flex-1">
                            <div class="nh-fw-700 nh-fs-125 nh-c-text">Applied</div>
                            <div class="nh-fs-11 nh-c-muted">Fresh application</div>
                        </div>
                        <span class="status-check nh-appl-status-check"><i class="fas fa-check"></i></span>
                    </div>
                    
                    <div data-csp-click="selectStatusOption" data-csp-arg0="under_review" id="statusCard_under_review" class="status-card-item nh-appl-status-card" data-val="under_review">
                        <span class="nh-fs-22">🔍</span>
                        <div class="nh-flex-1">
                            <div class="nh-fw-700 nh-fs-125 nh-c-text">Under Review</div>
                            <div class="nh-fs-11 nh-c-muted">Profile evaluation</div>
                        </div>
                        <span class="status-check nh-appl-status-check"><i class="fas fa-check"></i></span>
                    </div>

                    <div data-csp-click="selectStatusOption" data-csp-arg0="shortlisted" id="statusCard_shortlisted" class="status-card-item nh-appl-status-card" data-val="shortlisted">
                        <span class="nh-fs-22">⭐</span>
                        <div class="nh-flex-1">
                            <div class="nh-fw-700 nh-fs-125 nh-c-text">Shortlisted</div>
                            <div class="nh-fs-11 nh-c-muted">Passed screening</div>
                        </div>
                        <span class="status-check nh-appl-status-check"><i class="fas fa-check"></i></span>
                    </div>

                    <div data-csp-click="selectStatusOption" data-csp-arg0="interview" id="statusCard_interview" class="status-card-item nh-appl-status-card" data-val="interview">
                        <span class="nh-fs-22">📅</span>
                        <div class="nh-flex-1">
                            <div class="nh-fw-700 nh-fs-125 nh-c-text">Interview</div>
                            <div class="nh-fs-11 nh-c-muted">Interview round</div>
                        </div>
                        <span class="status-check nh-appl-status-check"><i class="fas fa-check"></i></span>
                    </div>

                    <div data-csp-click="selectStatusOption" data-csp-arg0="selected" id="statusCard_selected" class="status-card-item nh-appl-status-card" data-val="selected">
                        <span class="nh-fs-22">🎉</span>
                        <div class="nh-flex-1">
                            <div class="nh-fw-700 nh-fs-125 nh-c-text">Selected / Offered</div>
                            <div class="nh-fs-11 nh-c-muted">Job offer issued</div>
                        </div>
                        <span class="status-check nh-appl-status-check"><i class="fas fa-check"></i></span>
                    </div>

                    <div data-csp-click="selectStatusOption" data-csp-arg0="hired" id="statusCard_hired" class="status-card-item nh-appl-status-card" data-val="hired">
                        <span class="nh-fs-22">🤝</span>
                        <div class="nh-flex-1">
                            <div class="nh-fw-700 nh-fs-125 nh-c-text">Hired</div>
                            <div class="nh-fs-11 nh-c-muted">Offer accepted</div>
                        </div>
                        <span class="status-check nh-appl-status-check"><i class="fas fa-check"></i></span>
                    </div>

                    <div data-csp-click="selectStatusOption" data-csp-arg0="joined" id="statusCard_joined" class="status-card-item nh-appl-status-card" data-val="joined">
                        <span class="nh-fs-22">🏢</span>
                        <div class="nh-flex-1">
                            <div class="nh-fw-700 nh-fs-125 nh-c-text">Joined</div>
                            <div class="nh-fs-11 nh-c-muted">Onboarded & active</div>
                        </div>
                        <span class="status-check nh-appl-status-check"><i class="fas fa-check"></i></span>
                    </div>

                    <div data-csp-click="selectStatusOption" data-csp-arg0="rejected" id="statusCard_rejected" class="status-card-item nh-appl-status-card" data-val="rejected">
                        <span class="nh-fs-22">❌</span>
                        <div class="nh-flex-1">
                            <div class="nh-fw-700 nh-fs-125 nh-c-text">Rejected</div>
                            <div class="nh-fs-11 nh-c-muted">Not moving forward</div>
                        </div>
                        <span class="status-check nh-appl-status-check nh-appl-status-check--danger"><i class="fas fa-check"></i></span>
                    </div>
                </div>
            </div>
            
            <div class="form-group nh-mb-18" id="offeredSalaryGroup" style="display:none;">
                <label for="statusOfferedSalary" class="nh-fw-700 nh-fs-13 nh-c-text nh-mb-6 nh-d-block">
                    Offered Salary (Optional)
                </label>
                <input type="number" name="offered_salary" id="statusOfferedSalary" class="form-control nh-appl-input" min="0" step="0.01" placeholder="e.g. 850000">
            </div>

            <div class="form-group nh-mb-24">
                <label for="statusNotes" class="nh-fw-700 nh-fs-13 nh-c-text nh-mb-8 nh-d-block">
                    Evaluation Notes / Comments
                </label>
                <textarea name="notes" id="statusNotes" class="form-control nh-appl-textarea" rows="4" placeholder="Add interview feedback, reasons for status update, or internal team notes..."></textarea>
            </div>
            
            <div class="nh-d-flex nh-jc-end nh-gap-12">
                <button type="button" data-csp-click="closeStatusModal" class="btn btn-outline nh-appl-btn-cancel">Cancel</button>
                <button type="submit" class="btn btn-primary nh-appl-btn-submit">
                    <i class="fas fa-check"></i> Save Status
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Schedule Interview -->
<div id="interviewModal" class="nh-appl-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="interviewModalHeading" data-csp-click="closeInterviewModalBackdrop" data-csp-args='["__EVENT__"]'>
    <div class="nh-modal-panel nh-mw-520 nh-appl-modal-panel">
        <button type="button" class="nh-appl-modal-close" data-csp-click="closeInterviewModal" aria-label="Close">&times;</button>
        
        <div class="nh-d-flex nh-ai-center nh-gap-12 nh-mb-6">
            <div class="nh-appl-modal-icon nh-appl-modal-icon--accent">
                <i class="fas fa-calendar-alt"></i>
            </div>
            <div>
                <h3 id="interviewModalHeading" class="nh-m-0 nh-fs-18 nh-ff-heading nh-c-text nh-fw-800">Schedule Interview</h3>
                <p class="nh-appl-modal-sub">Candidate: <strong id="candidateName" class="nh-c-primary"></strong></p>
            </div>
        </div>
        
        <hr class="nh-appl-modal-hr">
        
        <form action="<?= url('/recruiter/interview/schedule') ?>" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="application_id" id="interviewAppId">
            <input type="hidden" name="interview_type" id="interviewType" value="in_app" required>
            
            <div class="grid grid-2 gap-2 nh-appl-iv-grid2">
                <div class="form-group">
                    <label for="interviewDate" class="nh-fw-700 nh-fs-13 nh-c-text nh-mb-6 nh-d-block">Date <span class="nh-c-danger">*</span></label>
                    <input type="date" name="interview_date" id="interviewDate" class="form-control nh-appl-input" required>
                </div>
                
                <div class="form-group">
                    <label for="interviewTime" class="nh-fw-700 nh-fs-13 nh-c-text nh-mb-6 nh-d-block">Time <span class="nh-c-danger">*</span></label>
                    <input type="time" name="interview_time" id="interviewTime" class="form-control nh-appl-input" required>
                </div>
            </div>

            <div class="form-group nh-mb-16">
                <label for="interviewDuration" class="nh-fw-700 nh-fs-13 nh-c-text nh-mb-6 nh-d-block">Duration</label>
                <select name="duration_minutes" id="interviewDuration" class="form-control nh-appl-input">
                    <option value="15">15 minutes</option>
                    <option value="30">30 minutes</option>
                    <option value="45" selected>45 minutes</option>
                    <option value="60">60 minutes</option>
                    <option value="90">90 minutes</option>
                </select>
            </div>
            
            <!-- Modern Interactive Interview Mode Cards (Zero native black select) -->
            <div class="form-group nh-mb-16">
                <label class="nh-fw-700 nh-fs-13 nh-c-text nh-mb-8 nh-d-block">Interview Mode</label>
                <div class="nh-appl-mode-grid">
                    <div data-csp-click="selectInterviewMode" data-csp-arg0="in_app" id="modeCard_in_app" class="nh-appl-mode-card is-selected">
                        <div class="nh-fs-20 nh-mb-4">📹</div>
                        <div class="nh-appl-mode-label">In-App Room</div>
                        <div class="nh-fs-105 nh-c-muted nh-mt-3"><?= e(function_exists('siteBrandName') ? siteBrandName() : 'Video') ?> Meet</div>
                        <span class="mode-check nh-appl-mode-check is-selected"><i class="fas fa-check"></i></span>
                    </div>
                    <div data-csp-click="selectInterviewMode" data-csp-arg0="online" id="modeCard_online" class="nh-appl-mode-card">
                        <div class="nh-fs-20 nh-mb-4">🔗</div>
                        <div class="nh-appl-mode-label">Online Link</div>
                        <div class="nh-fs-105 nh-c-muted nh-mt-3">Google Meet/Zoom</div>
                        <span class="mode-check nh-appl-mode-check"><i class="fas fa-check"></i></span>
                    </div>
                    <div data-csp-click="selectInterviewMode" data-csp-arg0="offline" id="modeCard_offline" class="nh-appl-mode-card">
                        <div class="nh-fs-20 nh-mb-4">🏢</div>
                        <div class="nh-appl-mode-label">In-Person</div>
                        <div class="nh-fs-105 nh-c-muted nh-mt-3">Office Visit</div>
                        <span class="mode-check nh-appl-mode-check"><i class="fas fa-check"></i></span>
                    </div>
                </div>
            </div>
            
            <div class="form-group nh-appl-cond-group" id="meetingLinkGroup">
                <label for="meetingLink" class="nh-fw-700 nh-fs-13 nh-c-text nh-mb-6 nh-d-block">Online Meeting Link</label>
                <input type="url" name="meeting_link" id="meetingLink" class="form-control nh-appl-input" placeholder="e.g. https://meet.google.com/abc-defg-hij">
            </div>
            
            <div class="form-group nh-appl-cond-group" id="locationGroup">
                <label for="location" class="nh-fw-700 nh-fs-13 nh-c-text nh-mb-6 nh-d-block">Office Location / Address</label>
                <input type="text" name="location" id="location" class="form-control nh-appl-input" placeholder="e.g. Acme HQ, 5th Floor, Mumbai" value="<?= e(implode(', ', array_filter([trim((string)($job['city'] ?? '')), trim((string)($job['state'] ?? ''))]))) ?>">
            </div>
            
            <div class="form-group nh-mb-24">
                <label for="interviewNotes" class="nh-fw-700 nh-fs-13 nh-c-text nh-mb-6 nh-d-block">Instructions / Notes for Candidate</label>
                <textarea name="notes" id="interviewNotes" class="form-control nh-appl-textarea" rows="3" placeholder="e.g. Please bring a laptop and portfolio. Be prepared for a technical assessment round..."></textarea>
            </div>
            
            <div class="nh-d-flex nh-jc-end nh-gap-12">
                <button type="button" data-csp-click="closeInterviewModal" class="btn btn-outline nh-appl-btn-cancel">Cancel</button>
                <button type="submit" class="btn btn-primary nh-appl-btn-submit">
                    <i class="fas fa-calendar-check"></i> Schedule Interview
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Batch Rejection Reason -->
<div id="batchRejectModal" class="nh-appl-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="batchRejectHeading" data-csp-click="closeBatchRejectBackdrop" data-csp-args='["__EVENT__"]'>
    <div class="nh-modal-panel nh-mw-480 nh-appl-modal-panel">
        <button type="button" class="nh-appl-modal-close" data-csp-click="closeBatchRejectModal" aria-label="Close">&times;</button>
        <div class="nh-d-flex nh-ai-center nh-gap-12 nh-mb-6">
            <div class="nh-appl-modal-icon nh-appl-modal-icon--primary">
                <i class="fas fa-user-times"></i>
            </div>
            <div>
                <h3 id="batchRejectHeading" class="nh-m-0 nh-fs-18 nh-ff-heading nh-c-text nh-fw-800">Reject Selected Applicants</h3>
                <p class="nh-appl-modal-sub">Optionally include feedback notes (<span id="batchRejectCountLabel">0</span> selected)</p>
            </div>
        </div>
        <hr class="nh-appl-modal-hr">
        <div class="form-group nh-mb-20">
            <label for="batchRejectNotes" class="nh-fw-700 nh-fs-13 nh-c-text nh-mb-6 nh-d-block">Rejection Reason / Feedback Notes</label>
            <textarea id="batchRejectNotes" class="form-control nh-appl-textarea" rows="3" placeholder="e.g. Does not match current criteria"></textarea>
        </div>
        <div class="nh-d-flex nh-jc-end nh-gap-12">
            <button type="button" data-csp-click="closeBatchRejectModal" class="btn btn-outline nh-appl-btn-cancel">Cancel</button>
            <button type="button" data-csp-click="submitBatchRejectModal" class="btn btn-danger nh-appl-btn-submit">Confirm Reject</button>
        </div>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
// Pipeline Status Definitions
const pipelineStatuses = {
    'applied': { emoji: '📥', label: 'Applied (New Applicant)' },
    'under_review': { emoji: '🔍', label: 'Under Review' },
    'shortlisted': { emoji: '⭐', label: 'Shortlisted' },
    'interview': { emoji: '📅', label: 'Scheduled for Interview' },
    'selected': { emoji: '🎉', label: 'Selected / Offered' },
    'hired': { emoji: '🤝', label: 'Hired (Offer Accepted)' },
    'joined': { emoji: '🏢', label: 'Joined Company' },
    'rejected': { emoji: '❌', label: 'Rejected' },
    'withdrawn': { emoji: '🚫', label: 'Withdrawn' }
};

// Status Modal Open/Close & Selection
function openStatusModal(appId, currentStatus) {
    document.getElementById('statusAppId').value = appId;
    var expEl = document.getElementById('statusExpectedStatus');
    if (expEl) expEl.value = currentStatus || '';
    var salEl = document.getElementById('statusOfferedSalary');
    if (salEl) salEl.value = '';
    selectStatusOption(currentStatus || 'applied');
    document.getElementById('statusModal').style.display = 'flex';
}
function closeStatusModal() {
    document.getElementById('statusModal').style.display = 'none';
}
function closeStatusModalBackdrop(e) {
    const m = document.getElementById('statusModal');
    if (e && m && e.target === m) closeStatusModal();
}

function selectStatusOption(statusVal) {
    document.getElementById('candidateStatus').value = statusVal;
    
    const badge = document.getElementById('currentStatusBadge');
    if (badge) {
        const info = pipelineStatuses[statusVal] || { emoji: '', label: statusVal };
        badge.innerText = info.emoji + ' ' + info.label;
    }

    const salaryGroup = document.getElementById('offeredSalaryGroup');
    const salaryInput = document.getElementById('statusOfferedSalary');
    const isOfferStage = ['selected', 'offered', 'hired'].includes(statusVal);
    if (salaryGroup) {
        salaryGroup.style.display = isOfferStage ? 'block' : 'none';
    }
    if (!isOfferStage && salaryInput) {
        salaryInput.value = '';
    }
    
    // Update active card styling
    document.querySelectorAll('.status-card-item').forEach(el => {
        const check = el.querySelector('.status-check');
        const val = el.getAttribute('data-val');
        if (val === statusVal) {
            el.style.borderColor = val === 'rejected' ? 'var(--danger)' : 'var(--primary)';
            el.style.background = val === 'rejected' ? 'rgba(231,76,60,0.08)' : 'rgba(108,99,255,0.08)';
            if (check) check.style.display = 'flex';
        } else {
            el.style.borderColor = 'var(--border-color)';
            el.style.background = 'var(--bg-secondary)';
            if (check) check.style.display = 'none';
        }
    });
}

// Interview Modal
function openInterviewModal(appId, name) {
    document.getElementById('interviewAppId').value = appId;
    document.getElementById('candidateName').innerText = name;
    var durEl = document.getElementById('interviewDuration');
    if (durEl) durEl.value = '45';
    selectInterviewMode('in_app');
    document.getElementById('interviewModal').style.display = 'flex';
}
function closeInterviewModal() {
    document.getElementById('interviewModal').style.display = 'none';
}
function closeInterviewModalBackdrop(e) {
    const m = document.getElementById('interviewModal');
    if (e && m && e.target === m) closeInterviewModal();
}
function closeBatchRejectModal() {
    const m = document.getElementById('batchRejectModal');
    if (m) m.style.display = 'none';
}
function closeBatchRejectBackdrop(e) {
    const m = document.getElementById('batchRejectModal');
    if (e && m && e.target === m) closeBatchRejectModal();
}
if (!window.__nhApplEscBound) {
    window.__nhApplEscBound = true;
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            const sm = document.getElementById('statusModal');
            if (sm && sm.style.display === 'flex') closeStatusModal();
            const im = document.getElementById('interviewModal');
            if (im && im.style.display === 'flex') closeInterviewModal();
            const bm = document.getElementById('batchRejectModal');
            if (bm && bm.style.display === 'flex') closeBatchRejectModal();
        }
    });
}

function selectInterviewMode(val) {
    document.getElementById('interviewType').value = val;
    const modes = ['in_app', 'online', 'offline'];
    modes.forEach(m => {
        const card = document.getElementById('modeCard_' + m);
        const check = card ? card.querySelector('.mode-check') : null;
        if (m === val) {
            card.style.border = '2px solid var(--primary)';
            card.style.background = 'rgba(108,99,255,0.08)';
            if (check) check.style.display = 'flex';
        } else {
            card.style.border = '2px solid var(--border-color)';
            card.style.background = 'var(--bg-secondary)';
            if (check) check.style.display = 'none';
        }
    });
    
    if (val === 'in_app') {
        document.getElementById('meetingLinkGroup').style.display = 'none';
        document.getElementById('locationGroup').style.display = 'none';
    } else if (val === 'online') {
        document.getElementById('meetingLinkGroup').style.display = 'block';
        document.getElementById('locationGroup').style.display = 'none';
    } else {
        document.getElementById('meetingLinkGroup').style.display = 'none';
        document.getElementById('locationGroup').style.display = 'block';
    }
}

// Real-Time New Applicant Event Listener (cleaned up on PJAX tab unload)
(function() {
var bindTab = typeof window.registerTabListener === 'function'
    ? window.registerTabListener
    : function(target, evt, fn, opts) { target.addEventListener(evt, fn, opts); };
bindTab(window, 'nexhire:new_application', function(e) {
    const app = e.detail;
    if (!app) return;
    const currentJobId = <?= (int)$job['id'] ?>;
    if (app.job_id !== currentJobId) return;

    // Avoid duplicate insertions
    if (document.getElementById('applicant-card-' + app.application_id)) return;

    // If empty-state is currently shown, clear it and create the grid
    const emptyState = document.querySelector('.empty-state');
    let grid = document.getElementById('applicantsGrid');
    if (emptyState && !grid) {
        emptyState.remove();
        grid = document.createElement('div');
        grid.className = 'grid grid-2 gap-3';
        grid.id = 'applicantsGrid';
        const container = document.getElementById('applicantsCardContainer');
        if (container) container.appendChild(grid);
    }
    if (!grid) return;

    const esc = (v) => String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    const appId = parseInt(app.application_id, 10) || 0;
    const candidateId = parseInt(app.candidate_id, 10) || 0;

    // Build applicant card
    const card = document.createElement('div');
    card.className = 'applicant-card nh-appl-live-card';
    card.id = 'applicant-card-' + appId;

    card.innerHTML = `
        <div class="nh-appl-live-pill">
            <i class="fas fa-bolt"></i> Just Applied
        </div>
        <div class="nh-appl-card-head">
            <div class="nh-appl-card-left">
                <input type="checkbox" class="applicant-checkbox nh-appl-item-check" aria-label="Select applicant" value="${appId}">
                <div class="applicant-avatar nh-appl-avatar">
                    ${app.profile_photo ? `<img src="${esc(app.profile_photo)}" width="48" height="48" class="nh-appl-avatar-img" loading="lazy" decoding="async" alt="Profile photo">` : `<span class="nh-appl-avatar-init">${esc(app.initials)}</span>`}
                </div>
                <div>
                    <h3 class="nh-appl-name">${esc(app.candidate_name)}</h3>
                    <p class="nh-appl-applied-meta">Applied just now</p>
                </div>
            </div>
            <span class="badge ${esc(app.status_class)}">${esc(app.status_label)}</span>
        </div>
        
        <div class="nh-appl-meta-list">
            <p class="nh-appl-meta-p"><i class="fas fa-envelope nh-appl-meta-icon"></i> <a href="mailto:${esc(app.candidate_email)}" class="nh-appl-meta-link">${esc(app.candidate_email)}</a></p>
            <p class="nh-appl-meta-p"><i class="fas fa-phone nh-appl-meta-icon"></i> <a href="tel:${esc((app.candidate_mobile || '').replace(/[^0-9+]/g, ''))}" class="nh-appl-meta-link">${esc(app.candidate_mobile)}</a></p>
            <p class="nh-appl-meta-p"><i class="fas fa-briefcase nh-appl-meta-icon"></i> ${esc(app.designation)} ${app.company ? 'at ' + esc(app.company) : ''}</p>
            <p class="nh-appl-meta-p--last"><i class="fas fa-history nh-appl-meta-icon"></i> Experience: <strong>${esc(app.experience)} years</strong></p>
        </div>

        <div class="nh-appl-card-foot--live">
            ${candidateId > 0
                ? `<a href="<?= url('/recruiter/candidate/') ?>${candidateId}" class="btn btn-primary btn-sm nh-appl-flex-1"><i class="fas fa-eye"></i> Profile</a>`
                : `<a href="<?= url('/recruiter/jobs/' . $job['id'] . '/kanban') ?>" class="btn btn-primary btn-sm nh-appl-flex-1"><i class="fas fa-columns"></i> Kanban View</a>`
            }
            <button type="button" class="btn btn-secondary btn-sm btn-rt-status" title="Change Status">
                <i class="fas fa-tasks"></i> Status
            </button>
            <button type="button" class="btn btn-outline btn-sm btn-rt-interview" title="Schedule Interview">
                <i class="fas fa-calendar-plus"></i> Interview
            </button>
        </div>
    `;
    card.querySelector('.applicant-checkbox')?.addEventListener('change', updateSelectedCount);
    card.querySelector('.btn-rt-status')?.addEventListener('click', () => openStatusModal(appId, String(app.status || '')));
    card.querySelector('.btn-rt-interview')?.addEventListener('click', () => openInterviewModal(appId, String(app.candidate_name || '')));

    grid.insertBefore(card, grid.firstChild);

    // Increment status badge counters
    const allBadge = document.querySelector('a[href="?status="]');
    if (allBadge) {
        const m = allBadge.innerText.match(/All \((\d+)\)/);
        if (m) allBadge.innerText = `All (${parseInt(m[1]) + 1})`;
    }
    const appliedBadge = document.querySelector('a[href="?status=applied"]');
    if (appliedBadge) {
        const m = appliedBadge.innerText.match(/Applied \((\d+)\)/);
        if (m) appliedBadge.innerText = `Applied (${parseInt(m[1]) + 1})`;
    }
});
})();

// Batch Actions Functionality
function toggleSelectAll(master) {
    document.querySelectorAll('.applicant-checkbox').forEach(cb => cb.checked = master.checked);
    updateSelectedCount();
}

function updateSelectedCount() {
    const selected = document.querySelectorAll('.applicant-checkbox:checked').length;
    const countSpan = document.getElementById('selectedCount');
    if (countSpan) countSpan.innerText = selected;
}

var pendingBatchIds = [];
function notifyBatch(msg, type) {
    if (typeof window.showToast === 'function') {
        window.showToast(msg, type || 'info');
    } else if (typeof window.showNotification === 'function') {
        window.showNotification(msg, type || 'info');
    }
}

async function executeBatchUpdate(checked, targetStatus, reason) {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '<?= csrf_token() ?>';
    const formData = new URLSearchParams();
    formData.append('action', targetStatus === 'rejected' ? 'reject' : 'status_update');
    formData.append('status', targetStatus);
    formData.append('notes', reason || '');
    checked.forEach(id => formData.append('application_ids[]', id));
    formData.append('<?= CSRF_TOKEN_NAME ?>', csrfToken);
    formData.append('csrf_token', csrfToken);

    try {
        const res = await fetch('<?= url('/api/v1/recruiter/applicants/batch-action') ?>', {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
                'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: formData.toString()
        });
        const data = await res.json().catch(() => ({}));
        if (data.success) {
            notifyBatch(data.message || 'Applicants updated successfully.', 'success');
            window.location.reload();
        } else {
            notifyBatch('Batch update error: ' + (data.error || (data.errors ? data.errors.join(', ') : 'Action failed')), 'error');
        }
    } catch (err) {
        notifyBatch('Connection error during batch update.', 'error');
    }
}

async function runBatchStatus(targetStatus) {
    const checked = Array.from(document.querySelectorAll('.applicant-checkbox:checked')).map(cb => parseInt(cb.value, 10)).filter(Boolean);
    if (checked.length === 0) {
        notifyBatch('Please select at least one candidate first.', 'warning');
        return;
    }

    if (targetStatus === 'rejected') {
        pendingBatchIds = checked;
        const cntEl = document.getElementById('batchRejectCountLabel');
        if (cntEl) cntEl.textContent = String(checked.length);
        const notesEl = document.getElementById('batchRejectNotes');
        if (notesEl) notesEl.value = 'Does not match current criteria';
        const modal = document.getElementById('batchRejectModal');
        if (modal) modal.style.display = 'flex';
        return;
    }

    const label = targetStatus.replace(/_/g, ' ');
    const confirmed = typeof window.confirmModal === 'function'
        ? await window.confirmModal({
            title: 'Confirm Batch Status Update',
            message: `Update ${checked.length} selected candidate(s) to "${label}"?`,
            confirmText: 'Update Selected',
            cancelText: 'Cancel',
            type: targetStatus === 'shortlisted' ? 'success' : 'primary'
        })
        : true;
    if (!confirmed) return;

    await executeBatchUpdate(checked, targetStatus, '');
}

async function submitBatchRejectModal() {
    const notesEl = document.getElementById('batchRejectNotes');
    const reason = notesEl ? notesEl.value.trim() : '';
    const ids = pendingBatchIds.slice();
    closeBatchRejectModal();
    if (ids.length === 0) return;
    await executeBatchUpdate(ids, 'rejected', reason);
}
if (window.NexHireActions) {
    window.NexHireActions.register({
        openStatusModal: openStatusModal,
        closeStatusModal: closeStatusModal,
        closeStatusModalBackdrop: closeStatusModalBackdrop,
        selectStatusOption: selectStatusOption,
        openInterviewModal: openInterviewModal,
        closeInterviewModal: closeInterviewModal,
        closeInterviewModalBackdrop: closeInterviewModalBackdrop,
        closeBatchRejectModal: closeBatchRejectModal,
        closeBatchRejectBackdrop: closeBatchRejectBackdrop,
        submitBatchRejectModal: submitBatchRejectModal,
        selectInterviewMode: selectInterviewMode,
        toggleSelectAll: toggleSelectAll,
        updateSelectedCount: updateSelectedCount,
        runBatchStatus: runBatchStatus
    });
}
</script>
