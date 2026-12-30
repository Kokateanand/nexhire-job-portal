<div class="dashboard-header">
    <div>
        <h1 class="dashboard-title">My Applications</h1>
        <p class="dashboard-subtitle">Track the status of all your submitted job applications.</p>
    </div>
</div>

<div class="dashboard-card">
    <?php if (empty($applications['data'])): ?>
        <div class="empty-state" style="padding:60px 20px">
            <div class="empty-state-icon"><i class="fas fa-file-invoice"></i></div>
            <div class="empty-state-title">No applications yet</div>
            <p class="empty-state-text">You haven't applied to any jobs yet. Start exploring active job posts!</p>
            <a href="<?= url('/jobs') ?>" class="btn btn-primary mt-2"><i class="fas fa-search"></i> Search Jobs</a>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-stacked nh-w-100 nh-b-collapse nh-ta-left">
                <thead>
                    <tr class="nh-bb-border nh-c-muted">
                        <th scope="col" class="nh-p-16">Job Title</th>
                        <th scope="col" class="nh-p-16">Company</th>
                        <th scope="col" class="nh-p-16">Applied Date</th>
                        <th scope="col" class="nh-p-16">Work Type</th>
                        <th scope="col" class="nh-p-16">Status</th>
                        <th scope="col" class="nh-p-16 nh-ta-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($applications['data'] as $app): ?>
                        <tr class="nh-bb-border" id="app-row-<?= (int)$app['id'] ?>" data-app-id="<?= (int)$app['id'] ?>">
                            <td class="nh-p-16" data-label="Job Title">
                                <a href="<?= e(jobUrl($app)) ?>" class="nh-fw-600 nh-c-primary-l nh-td-none">
                                    <?= e($app['job_title']) ?>
                                </a>
                                <?php 
                                $jobData = [
                                    'id' => (int)$app['job_id'],
                                    'title' => $app['job_title'],
                                    'description' => $app['job_description'] ?? '',
                                    'requirements' => $app['job_requirements'] ?? '',
                                    'skills_required' => $app['job_skills_required'] ?? '[]',
                                    'qualification' => $app['job_qualification'] ?? '',
                                    'experience_min' => $app['job_experience_min'] ?? 0,
                                    'experience_max' => $app['job_experience_max'] ?? 0,
                                ];
                                $match = calculateJobMatchScore((int)$app['job_id'], null, false, $jobData); 
                                ?>
                                <div class="nh-mt-6">
                                    <span class="badge" style="font-size:10px; font-weight:700; background:<?= $match['score'] >= 80 ? 'rgba(0,217,165,0.12)' : 'rgba(245,158,11,0.14)' ?>; color:<?= $match['score'] >= 80 ? '#047857' : '#92400E' ?>; border:1px solid <?= $match['score'] >= 80 ? 'rgba(4,120,87,0.28)' : 'rgba(146,64,14,0.28)' ?>"><i class="fas fa-circle-notch fa-spin-slow" style="font-size:9px; margin-right:2px"></i> <?= (int)$match['score'] ?>% Match</span>
                                </div>
                                <div id="interview-container-<?= (int)$app['id'] ?>">
                                <?php if (!empty($app['interview_date'])): ?>
                                    <div class="nh-maxw-280" style="margin-top:8px; font-size:12px; background:rgba(108,99,255,0.08); padding:8px 12px; border-radius:8px; border:1px solid rgba(108,99,255,0.2)">
                                        <div class="nh-fw-700 nh-c-primary-l nh-mb-4">
                                            <i class="far fa-calendar-check"></i> Interview Scheduled
                                        </div>
                                        <p style="margin:2px 0; color:var(--text-primary)">📅 <?= e(formatDate((string)$app['interview_date'])) ?></p>
                                        <p style="margin:2px 0; color:var(--text-primary)">⏰ <?= e(formatTime((string)$app['interview_time'])) ?></p>
                                        <p style="margin:2px 0; color:var(--text-muted)">🏷️ Mode: <strong style="text-transform:capitalize; color:var(--text-primary)"><?= e(str_replace('_', ' ', $app['interview_type'])) ?></strong></p>
                                        <?php if ($app['interview_type'] === 'in_app' && in_array($app['interview_status'], ['scheduled', 'rescheduled'], true)): ?>
                                            <a href="<?= e($app['interview_link']) ?>" class="btn btn-primary btn-sm nh-d-iblock nh-mt-8 nh-p-4-8 nh-fs-11 nh-w-100 nh-ta-center">
                                                <i class="fas fa-video"></i> Join <?= e(function_exists('siteBrandName') ? siteBrandName() : 'Video') ?> Call
                                            </a>
                                        <?php elseif ($app['interview_type'] === 'online' && !empty($app['interview_link'])): ?>
                                            <a href="<?= e($app['interview_link']) ?>" target="_blank" class="btn btn-secondary btn-sm nh-d-iblock nh-mt-8 nh-p-4-8 nh-fs-11 nh-w-100 nh-ta-center">
                                                <i class="fas fa-external-link-alt"></i> Join Online Meet
                                            </a>
                                        <?php elseif ($app['interview_type'] === 'offline' && !empty($app['interview_location'])): ?>
                                            <p style="margin:4px 0 0; font-size:11px; color:var(--text-muted)">📍 Location: <?= e($app['interview_location']) ?></p>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                                </div>
                            </td>
                            <td class="nh-p-16" data-label="Company">
                                <div class="nh-d-flex nh-ai-center nh-gap-8">
                                    <div class="company-logo-mini" style="width:24px; height:24px; border-radius:4px; overflow:hidden; background:var(--bg-secondary); border:1px solid var(--border-color); display:flex; align-items:center; justify-content:center">
                                        <?php if (!empty($app['company_logo'])): ?>
                                            <img loading="lazy" decoding="async" src="<?= e(asset('uploads/' . $app['company_logo'])) ?>" alt="<?= e($app['company_name'] ?? 'Company') ?> logo" width="24" height="24" class="nh-w-100 nh-h-100 nh-obj-cover">
                                        <?php else: ?>
                                            <span class="nh-fs-10 nh-fw-700 nh-c-primary"><?= e(mb_substr((string)$app['company_name'], 0, 1)) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <span><?= e($app['company_name']) ?></span>
                                </div>
                            </td>
                            <td class="nh-p-16" data-label="Applied Date"><?= e(formatDate((string)$app['applied_at'])) ?></td>
                            <td class="nh-p-16" data-label="Work Type">
                                <span style="text-transform:capitalize; font-size:13px; color:var(--text-muted)">
                                    <?= e(str_replace('_', ' ', $app['work_type'])) ?>
                                </span>
                            </td>
                            <td class="nh-p-16" data-label="Status">
                                <span class="badge <?= e(statusBadgeClass($app['status'])) ?>" id="status-badge-<?= (int)$app['id'] ?>">
                                    <?= e(statusLabel($app['status'])) ?>
                                </span>
                            </td>
                            <td class="nh-p-16 nh-ta-right" data-label="Actions">
                                <div class="nh-d-iflex nh-gap-8 nh-flex-wrap nh-jc-end">
                                    <?php if (!empty($app['resume_path'])): ?>
                                        <a href="<?= e(url('/resume/download/' . basename($app['resume_path']))) ?>" target="_blank" class="btn btn-ghost nh-p-6-12 nh-fs-13" title="View Submitted Resume" aria-label="View Submitted Resume">
                                            <i class="far fa-file-pdf"></i> Resume
                                        </a>
                                    <?php endif; ?>
                                    <?php $existingProof = !empty($app['submission_screenshot_path']) ? url('secure-document/screenshots/' . basename((string)$app['submission_screenshot_path'])) : ''; ?>
                                    <?php if ($existingProof !== ''): ?>
                                        <a href="<?= e($existingProof) ?>" target="_blank" class="btn btn-ghost nh-p-6-12 nh-fs-13 nh-c-accent" title="View Submission Screenshot">
                                            <i class="fas fa-image"></i> View Proof
                                        </a>
                                    <?php endif; ?>
                                    <?php if (!in_array($app['status'], ['withdrawn', 'rejected'], true)): ?>
                                        <button type="button" data-csp-click="openScreenshotModal" data-csp-arg0="<?= (int)$app['id'] ?>" data-csp-arg0-type="number" data-csp-arg1="<?= e($app['job_title']) ?>" class="btn btn-ghost nh-p-6-12 nh-fs-13" title="<?= $existingProof !== '' ? 'Update Submission Proof Screenshot' : 'Upload Submission Proof Screenshot' ?>">
                                            <i class="fas fa-camera"></i> <?= $existingProof !== '' ? 'Update Proof' : 'Proof' ?>
                                        </button>
                                    <?php endif; ?>
                                    <?php
                                        $stVal = strtolower((string)($app['status'] ?? 'applied'));
                                        $safeStatusDetail = match ($stVal) {
                                            'applied'          => 'Your application has been received and is awaiting recruiter review.',
                                            'under_review'     => 'Your application is currently under review by the hiring team.',
                                            'shortlisted'      => 'Great news! You have been shortlisted for this role.',
                                            'interview'        => 'Your application has progressed to the interview stage. Check your Interviews page for schedule details.',
                                            'interview_missed' => 'A scheduled interview was marked as missed. Contact the recruiter if you need to reschedule.',
                                            'offered'          => 'Congratulations! An offer has been extended for this position.',
                                            'hired'            => 'You have been marked as hired for this position.',
                                            'joined'           => 'Congratulations! You have joined this organization.',
                                            'rejected'         => 'Thank you for applying. Unfortunately, your application was not selected to move forward for this role.',
                                            'withdrawn'        => 'You withdrew this application'
                                                . (!empty($app['withdrawn_at']) ? ' on ' . formatDate((string)$app['withdrawn_at']) : '')
                                                . (!empty($app['withdrawal_reason']) ? '. Reason: ' . (string)$app['withdrawal_reason'] : '.'),
                                            default            => 'Current status: ' . statusLabel($stVal) . '.',
                                        };
                                        if (!empty($app['applied_at'])) {
                                            $safeStatusDetail = 'Status: ' . statusLabel($stVal) . "\nApplied on: " . formatDate((string)$app['applied_at']) . "\n\n" . $safeStatusDetail;
                                        }
                                    ?>
                                    <button type="button" data-csp-click="viewNotes" data-csp-arg0="<?= e(json_encode($safeStatusDetail)) ?>" data-csp-arg1="<?= e($app['job_title']) ?>" class="btn btn-ghost nh-p-6-12 nh-fs-13" title="View Application Details" aria-label="View Application Details">
                                        <i class="far fa-comment-dots"></i> Details
                                    </button>
                                    <?php if (in_array($app['status'], ['applied', 'under_review', 'shortlisted', 'interview_missed'], true)): ?>
                                        <button type="button" data-csp-click="openWithdrawModal" data-csp-arg0="<?= (int)$app['id'] ?>" data-csp-arg0-type="number" data-csp-arg1="<?= e($app['job_title']) ?>" data-csp-arg2="<?= e($app['company_name']) ?>" class="btn btn-ghost nh-p-6-12 nh-fs-13 nh-c-danger" title="Withdraw Application" aria-label="Withdraw Application">
                                            <i class="fas fa-times-circle"></i> Withdraw
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>

                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Pagination -->
        <?php if ($applications['total_pages'] > 1): ?>
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-mt-20 nh-p-16">
                <span class="nh-c-muted nh-fs-14">
                    Page <?= (int)$applications['current_page'] ?> of <?= (int)$applications['total_pages'] ?>
                </span>
                <div class="nh-d-flex nh-gap-8">
                    <?php 
                    $prevParams = array_merge($_GET, ['page' => $applications['current_page'] - 1]);
                    $nextParams = array_merge($_GET, ['page' => $applications['current_page'] + 1]);
                    ?>
                    <?php if ($applications['has_prev']): ?>
                        <a href="?<?= e(http_build_query($prevParams)) ?>" class="btn btn-secondary btn-sm">Previous</a>
                    <?php else: ?>
                        <button type="button" class="btn btn-secondary btn-sm" disabled>Previous</button>
                    <?php endif; ?>
                    
                    <?php if ($applications['has_next']): ?>
                        <a href="?<?= e(http_build_query($nextParams)) ?>" class="btn btn-secondary btn-sm">Next</a>
                    <?php else: ?>
                        <button type="button" class="btn btn-secondary btn-sm" disabled>Next</button>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<!-- Simple Modal for recruiter notes / details -->
<div id="notesModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.6); backdrop-filter:blur(5px); z-index:9999; align-items:center; justify-content:center" data-backdrop-hide="notesModal">
    <div class="nh-modal-panel nh-mw-450" style="background:var(--bg-card); border:1px solid var(--border-color); border-radius:16px; padding:24px; box-shadow:0 10px 40px rgba(0,0,0,0.2); position:relative;">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-12">
            <h2 id="modalTitle" class="nh-m-0 nh-ff-heading nh-c-text">Application Info</h2>
            <button type="button" class="modal-close-btn" data-csp-click="closeModal" aria-label="Close dialog" title="Close (Esc)" style="min-width:44px; min-height:44px; display:inline-flex; align-items:center; justify-content:center; font-size:22px; line-height:1;">
                &times;
            </button>
        </div>
        <hr style="border:0; border-top:1px solid var(--border-color); margin-bottom:16px">
        <p class="nh-fs-14 nh-c-muted nh-mb-6">Status Updates/Recruiter Notes:</p>
        <div id="modalBody" style="background:var(--bg-secondary); border:1px solid var(--border-color); color:var(--text-primary); padding:14px; border-radius:10px; font-size:14px; min-height:80px; white-space:pre-wrap; margin-bottom:20px">
            No notes from recruiter yet.
        </div>
        <div class="nh-ta-right">
            <button type="button" data-csp-click="closeModal" class="btn btn-primary nh-br-8">Close</button>
        </div>
    </div>
</div>

<!-- Modal: Withdraw Application -->
<div id="withdrawModal" role="dialog" aria-modal="true" aria-label="Withdraw Application" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,0.65); backdrop-filter:blur(8px); z-index:99999; align-items:center; justify-content:center" data-backdrop-hide="withdrawModal">
    <div class="nh-modal-panel nh-mw-480" style="background:var(--bg-card, #ffffff); border:1px solid var(--border-color); border-radius:20px; padding:28px; box-shadow:0 25px 60px rgba(0,0,0,0.25); position:relative">
        <button type="button" data-csp-click="closeWithdrawModal" style="position:absolute; top:12px; right:12px; width:44px; height:44px; display:inline-flex; align-items:center; justify-content:center; background:none; border:none; color:var(--text-muted); font-size:22px; cursor:pointer; line-height:1" aria-label="Close">&times;</button>
        
        <div class="nh-d-flex nh-ai-center nh-gap-12 nh-mb-6">
            <div style="width:40px; height:40px; border-radius:10px; background:rgba(231,76,60,0.12); color:var(--danger); display:flex; align-items:center; justify-content:center; font-size:18px">
                <i class="fas fa-user-minus"></i>
            </div>
            <div>
                <h3 class="nh-m-0 nh-fs-18 nh-ff-heading nh-c-text nh-fw-800">Withdraw Application</h3>
                <p id="withdrawModalJob" style="margin:2px 0 0; font-size:12.5px; color:var(--text-muted)">Role: <strong class="nh-c-primary"></strong></p>
            </div>
        </div>
        
        <hr style="border:0; border-top:1px solid var(--border-color); margin:16px 0 20px">
        
        <div style="background:rgba(231,76,60,0.06); border:1px solid rgba(231,76,60,0.2); border-radius:10px; padding:12px 14px; margin-bottom:18px; font-size:12.5px; color:var(--text-secondary); line-height:1.45">
            <strong class="nh-c-danger"><i class="fas fa-exclamation-triangle"></i> Important:</strong> Withdrawing will remove you from active consideration for this position and notify the recruiter. This action cannot be undone.
        </div>
        
        <form id="withdrawForm" action="" method="POST">
            <?= csrf_field() ?>
            
            <div class="form-group nh-mb-16">
                <label for="withdrawReasonSelect" class="nh-fw-700 nh-fs-13 nh-c-text nh-mb-8 nh-d-block">
                    Reason for Withdrawal <span class="nh-c-danger">*</span>
                </label>
                <select id="withdrawReasonSelect" name="withdrawal_reason" class="form-control" style="width:100%; height:44px; border-radius:10px; font-size:13.5px; font-weight:600; padding:8px 12px; border:1px solid var(--border-color); background:var(--bg-input, #fff); color:var(--text-primary)" required>
                    <option value="Accepted another job offer">🎉 Accepted another job offer</option>
                    <option value="No longer interested in this role">👋 No longer interested in this role</option>
                    <option value="Salary expectation mismatch">💰 Salary / compensation mismatch</option>
                    <option value="Location or remote work mismatch">📍 Location or commute mismatch</option>
                    <option value="Personal or family circumstances">🏡 Personal or family circumstances</option>
                    <option value="Applied by mistake">⚠️ Applied by mistake</option>
                    <option value="Other reason">📝 Other reason</option>
                </select>
            </div>
            
            <div class="form-group nh-mb-24">
                <label for="withdrawNotesTextarea" class="nh-fw-700 nh-fs-13 nh-c-text nh-mb-8 nh-d-block">
                    Optional Note for the Recruiter
                </label>
                <textarea id="withdrawNotesTextarea" name="withdrawal_notes" class="form-control" rows="3" style="width:100%; border-radius:10px; font-size:13px; padding:12px; border:1px solid var(--border-color); background:var(--bg-input, #fff); color:var(--text-primary); resize:vertical; font-family:inherit" placeholder="e.g. Thank you for your consideration, but I have decided to accept an offer elsewhere..."></textarea>
            </div>
            
            <div class="nh-d-flex nh-jc-end nh-gap-12">
                <button type="button" data-csp-click="closeWithdrawModal" class="btn btn-outline" style="padding:9px 18px; border-radius:10px; font-weight:700; font-size:13px">Keep Application</button>
                <button type="submit" class="btn btn-danger" style="padding:9px 24px; border-radius:10px; font-weight:700; font-size:13px; display:inline-flex; align-items:center; gap:8px; background:var(--danger); color:#fff; border:none; cursor:pointer">
                    <i class="fas fa-user-minus"></i> Confirm Withdrawal
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Upload Submission Screenshot Proof -->
<div id="screenshotModal" role="dialog" aria-modal="true" aria-label="Upload Application Proof Screenshot" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,0.65); backdrop-filter:blur(6px); z-index:99999; align-items:center; justify-content:center" data-backdrop-hide="screenshotModal">
    <div class="nh-modal-panel nh-mw-480" style="background:var(--bg-card, #ffffff); border:1px solid var(--border-color); border-radius:20px; padding:28px; box-shadow:0 25px 60px rgba(0,0,0,0.25); position:relative">
        <button type="button" data-csp-click="closeScreenshotModal" style="position:absolute; top:12px; right:12px; width:44px; height:44px; display:inline-flex; align-items:center; justify-content:center; background:none; border:none; color:var(--text-muted); font-size:22px; cursor:pointer; line-height:1" aria-label="Close">&times;</button>
        <h3 class="nh-m-0 nh-fs-18 nh-ff-heading nh-c-text nh-fw-800"><i class="fas fa-camera nh-c-primary nh-mr-6"></i> Application Submission Proof</h3>
        <p id="screenshotModalJob" class="nh-fs-13 nh-c-muted nh-mt-4 nh-mb-16"></p>
        <div id="screenshotFeedback" class="nh-mb-14" style="display:none"></div>
        <form id="screenshotUploadForm" enctype="multipart/form-data" data-csp-submit="submitScreenshotUpload" data-csp-arg0-type="event" data-csp-prevent="1">
            <?= csrf_field() ?>
            <input type="hidden" name="application_id" id="screenshotAppId" value="">
            <div class="form-group nh-mb-18">
                <label for="screenshotFileInput" class="nh-fw-700 nh-fs-13 nh-c-text nh-mb-8 nh-d-block">Upload Screenshot (JPG, PNG, WEBP) <span class="nh-c-danger">*</span></label>
                <input type="file" id="screenshotFileInput" name="screenshot" accept="image/jpeg,image/png,image/webp" class="form-control" required>
                <small class="nh-fs-115 nh-c-muted nh-mt-6 nh-d-block">Attach confirmation proof (e.g. external portal submission confirmation).</small>
            </div>
            <div class="nh-d-flex nh-jc-end nh-gap-10">
                <button type="button" data-csp-click="closeScreenshotModal" class="btn btn-outline btn-sm">Cancel</button>
                <button type="submit" id="btnSubmitScreenshot" class="btn btn-primary btn-sm"><i class="fas fa-upload"></i> Upload Proof</button>
            </div>
        </form>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
function viewNotes(notes, jobTitle) {
    const cleanNotes = JSON.parse(notes);
    document.getElementById('modalTitle').innerText = jobTitle + ' - Status Details';
    document.getElementById('modalBody').innerText = cleanNotes ? cleanNotes : 'Your application has been received and is currently under review by the hiring team.';
    document.getElementById('notesModal').style.display = 'flex';
}
function closeModal() {
    document.getElementById('notesModal').style.display = 'none';
}

function openScreenshotModal(appId, jobTitle) {
    document.getElementById('screenshotAppId').value = String(appId);
    document.getElementById('screenshotModalJob').textContent = 'Role: ' + (jobTitle || '');
    const fb = document.getElementById('screenshotFeedback');
    if (fb) { fb.style.display = 'none'; fb.className = 'nh-mb-14'; fb.textContent = ''; }
    const fInput = document.getElementById('screenshotFileInput');
    if (fInput) fInput.value = '';
    document.getElementById('screenshotModal').style.display = 'flex';
}
function closeScreenshotModal() {
    document.getElementById('screenshotModal').style.display = 'none';
}
async function submitScreenshotUpload(e) {
    if (e && e.preventDefault) e.preventDefault();
    const form = document.getElementById('screenshotUploadForm');
    const btn = document.getElementById('btnSubmitScreenshot');
    const fb = document.getElementById('screenshotFeedback');
    if (!form || !btn) return;
    btn.disabled = true;
    const orig = btn.innerHTML;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Uploading...';
    if (fb) fb.style.display = 'none';
    try {
        const res = await fetch('<?= url('/seeker/applications/screenshot') ?>', {
            method: 'POST',
            body: new FormData(form),
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await res.json().catch(() => ({}));
        if (res.ok && data.success) {
            if (fb) {
                fb.className = 'alert alert-success nh-mb-14';
                fb.textContent = data.message || 'Screenshot uploaded successfully!';
                fb.style.display = 'block';
            }
            setTimeout(() => window.location.reload(), 900);
        } else {
            if (fb) {
                fb.className = 'alert alert-error nh-mb-14';
                fb.textContent = data.error || data.message || 'Upload failed.';
                fb.style.display = 'block';
            }
            btn.disabled = false;
            btn.innerHTML = orig;
        }
    } catch (err) {
        if (fb) {
            fb.className = 'alert alert-error nh-mb-14';
            fb.textContent = 'Network error while uploading proof.';
            fb.style.display = 'block';
        }
        btn.disabled = false;
        btn.innerHTML = orig;
    }
}

function openWithdrawModal(appId, jobTitle, companyName) {
    document.getElementById('withdrawForm').action = '<?= url('/seeker/applications/withdraw/') ?>' + encodeURIComponent(appId);
    const jobEl = document.getElementById('withdrawModalJob');
    jobEl.textContent = '';
    jobEl.appendChild(document.createTextNode('Role: '));
    const s1 = document.createElement('strong');
    s1.style.color = 'var(--primary)';
    s1.textContent = jobTitle;
    jobEl.appendChild(s1);
    jobEl.appendChild(document.createTextNode(' at '));
    const s2 = document.createElement('strong');
    s2.textContent = companyName;
    jobEl.appendChild(s2);
    document.getElementById('withdrawModal').style.display = 'flex';
}
function closeWithdrawModal() {
    document.getElementById('withdrawModal').style.display = 'none';
}
if (window.NexHireActions) {
    window.NexHireActions.register({
        viewNotes: viewNotes,
        closeModal: closeModal,
        openScreenshotModal: openScreenshotModal,
        closeScreenshotModal: closeScreenshotModal,
        submitScreenshotUpload: submitScreenshotUpload,
        openWithdrawModal: openWithdrawModal,
        closeWithdrawModal: closeWithdrawModal
    });
}

// Real-Time Event Listener for Candidate Applications (cleaned up on PJAX tab unload)
(function() {
var bindTab = typeof window.registerTabListener === 'function'
    ? window.registerTabListener
    : function(target, evt, fn, opts) { target.addEventListener(evt, fn, opts); };
bindTab(document, 'keydown', function(e) {
    if (e.key === 'Escape') {
        closeModal();
        closeWithdrawModal();
        closeScreenshotModal();
    }
});
function escAppHtml(v) {
    return String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}
function safeAppUrl(u) {
    var s = String(u || '').trim();
    return /^(\/|https?:\/\/)/i.test(s) ? s : '';
}

bindTab(window, 'nexhire:status_changed', function(e) {
    const data = e.detail;
    if (!data || !data.application_id) return;
    
    const badge = document.getElementById('status-badge-' + data.application_id);
    const row = document.getElementById('app-row-' + data.application_id);
    
    if (badge) {
        badge.className = 'badge ' + (data.status_class || 'badge-primary');
        badge.innerText = data.status_label || data.status || '';
        badge.style.transition = 'all 0.35s cubic-bezier(0.4, 0, 0.2, 1)';
        badge.style.transform = 'scale(1.2)';
        badge.style.boxShadow = '0 0 14px rgba(108, 99, 255, 0.4)';
        setTimeout(() => {
            badge.style.transform = 'scale(1)';
            badge.style.boxShadow = 'none';
        }, 500);
    }
    
    if (row) {
        row.style.transition = 'background 0.5s ease';
        row.style.background = 'rgba(108, 99, 255, 0.12)';
        setTimeout(() => {
            row.style.background = '';
        }, 3000);
    }
});

bindTab(window, 'nexhire:interview_scheduled', function(e) {
    const data = e.detail;
    if (!data || !data.application_id) return;

    const container = document.getElementById('interview-container-' + data.application_id);
    const badge = document.getElementById('status-badge-' + data.application_id);
    const row = document.getElementById('app-row-' + data.application_id);

    if (badge) {
        badge.className = 'badge badge-warning';
        badge.innerText = 'Interview';
    }

    if (row) {
        row.style.transition = 'background 0.5s ease';
        row.style.background = 'rgba(0, 217, 165, 0.12)';
        setTimeout(() => {
            row.style.background = '';
        }, 3500);
    }

    if (container) {
        let actionBtn = '';
        const safeLink = safeAppUrl(data.meeting_link);
        if (data.interview_type === 'in_app' && safeLink) {
            actionBtn = `<a href="${escAppHtml(safeLink)}" class="btn btn-primary btn-sm" style="display:inline-block; margin-top:8px; padding:4px 8px; font-size:11px; width:100%; text-align:center"><i class="fas fa-video"></i> Join <?= e(function_exists('siteBrandName') ? siteBrandName() : 'Video') ?> Call</a>`;
        } else if (data.interview_type === 'online' && safeLink) {
            actionBtn = `<a href="${escAppHtml(safeLink)}" target="_blank" rel="noopener noreferrer" class="btn btn-secondary btn-sm" style="display:inline-block; margin-top:8px; padding:4px 8px; font-size:11px; width:100%; text-align:center"><i class="fas fa-external-link-alt"></i> Join Online Meet</a>`;
        } else if (data.location) {
            actionBtn = `<p style="margin:4px 0 0; font-size:11px; color:var(--text-muted)">📍 Location: ${escAppHtml(data.location)}</p>`;
        }

        container.innerHTML = `
            <div class="nh-maxw-280" style="margin-top:8px; font-size:12px; background:rgba(108,99,255,0.08); padding:8px 12px; border-radius:8px; border:2px solid var(--primary); box-shadow: 0 0 16px rgba(108,99,255,0.25); animation: fadeInDown 0.4s ease-out">
                <div style="font-weight:700; color:var(--primary-light); margin-bottom:4px">
                    <i class="far fa-calendar-check"></i> Interview Scheduled
                </div>
                <p style="margin:2px 0; color:var(--text-primary)">📅 ${escAppHtml(data.date)}</p>
                <p style="margin:2px 0; color:var(--text-primary)">⏰ ${escAppHtml(data.time)}</p>
                <p style="margin:2px 0; color:var(--text-muted)">🏷️ Mode: <strong style="text-transform:capitalize; color:var(--text-primary)">${escAppHtml(data.interview_type_label)}</strong></p>
                ${actionBtn}
            </div>
        `;
    }
});
})();
</script>
