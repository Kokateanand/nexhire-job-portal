<?php if (Session::isLoggedIn() && Session::isRole(ROLE_JOBSEEKER)): ?>
<!-- One-Click Apply Modal -->
<div id="oneClickApplyModal" class="one-click-modal">
    <div class="one-click-backdrop" data-csp-click="closeOneClickApplyModal"></div>
    <div class="one-click-modal-content nh-modal-panel nh-mw-900">
        <!-- Modal Header -->
        <div class="nh-p-18-24 nh-bb-border nh-d-flex nh-jc-between nh-ai-center nh-bg-sec">
            <div>
                <h3 class="one-click-title">
                    <span class="one-click-title__icon">
                        <i class="fas fa-bolt nh-c-accent nh-fs-16"></i>
                    </span>
                    One-Click Apply
                </h3>
                <div class="nh-fs-12 nh-c-muted nh-mt-3">
                    Applying to: <strong class="nh-c-primary"><?= e($job['title']) ?></strong> at <strong><?= e($job['company_name']) ?></strong>
                </div>
            </div>
            <button type="button" class="one-click-close-btn" data-csp-click="closeOneClickApplyModal" aria-label="Close">&times;</button>
        </div>
        
        <!-- Modal Body & Footer Form -->
        <form id="oneClickApplyForm" class="one-click-form" data-autosave="job_apply_<?= (int)($job['id'] ?? 0) ?>" data-csp-submit="submitOneClickApply" data-csp-args='["__EVENT__"]' enctype="multipart/form-data">
            <?= csrf_field() ?>
            
            <!-- Scrollable Content Area -->
            <div class="one-click-body">
                <?php 
                    $hasQuestions = !empty($screeningQuestions);
                    $stepNum = 1;
                ?>
                <div class="one-click-grid">
                    <!-- Column 1: Candidate Profile & Resume Attachment -->
                    <div class="nh-d-flex nh-flex-col nh-gap-18">
                        <!-- Step 1: Candidate Profile Details -->
                        <div>
                            <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-10">
                                <span class="one-click-step-badge"><?= (int)$stepNum++ ?></span>
                                <h4 class="nh-m-0 nh-fs-14 nh-c-text nh-tt-upper nh-ls-05 nh-fw-800">Profile Details</h4>
                            </div>
                            
                            <div class="nh-bg-sec nh-b-border nh-br-14 nh-p-16">
                                <div class="nh-d-flex nh-ai-center nh-gap-12 nh-mb-12">
                                    <div class="one-click-avatar">
                                        <?= e(strtoupper(substr($seekerUser['full_name'] ?? 'U', 0, 1))) ?>
                                    </div>
                                    <div>
                                        <?php
                                            $applyExpRaw = $seekerProfile['total_experience_years'] ?? null;
                                            $applyExpText = ($applyExpRaw === null || (float)$applyExpRaw <= 0.5)
                                                ? 'Fresher (0 Years)'
                                                : (rtrim(rtrim(number_format((float)$applyExpRaw, 1), '0'), '.') . ' Years Experience');
                                            $applyCity = trim((string)($seekerProfile['city'] ?? ''));
                                            $applyCountry = trim((string)($seekerProfile['country'] ?? 'India'));
                                            $applyLocText = $applyCity !== ''
                                                ? ($applyCity . ($applyCountry === 'Outside India' ? ' (Outside India)' : ''))
                                                : ($applyCountry === 'Outside India' ? 'Outside India' : '');
                                            $applyHeadlineFallback = !empty($seekerProfile['profile_headline'])
                                                ? $seekerProfile['profile_headline']
                                                : ($applyExpText . ($applyCity !== '' ? ' · ' . $applyCity : ''));
                                        ?>
                                        <div class="nh-fw-800 nh-fs-15 nh-c-text"><?= e($seekerUser['full_name'] ?? '') ?></div>
                                        <div class="nh-fs-125 nh-c-sec"><?= e($applyHeadlineFallback) ?></div>
                                    </div>
                                </div>
                                <div class="one-click-meta-list">
                                    <span class="nh-d-flex nh-ai-center nh-gap-8"><i class="far fa-envelope one-click-icon-email"></i> <?php if (!empty($seekerUser['email'])): ?><a href="mailto:<?= e($seekerUser['email']) ?>" class="nh-c-inherit nh-td-none"><?= e($seekerUser['email']) ?></a><?php endif; ?></span>
                                    <span class="nh-d-flex nh-ai-center nh-gap-8"><i class="fas fa-mobile-alt one-click-icon-mobile"></i> <?php if (!empty($seekerUser['mobile'])): ?><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $seekerUser['mobile'])) ?>" class="nh-c-inherit nh-td-none"><?= e($seekerUser['mobile']) ?></a><?php else: ?>Not Provided<?php endif; ?></span>
                                    <span class="nh-d-flex nh-ai-center nh-gap-8"><i class="fas fa-briefcase one-click-icon-exp"></i> <?= e($applyExpText) ?></span>
                                    <?php if ($applyLocText !== ''): ?>
                                    <span class="nh-d-flex nh-ai-center nh-gap-8"><i class="fas fa-map-marker-alt one-click-icon-loc"></i> <?= e($applyLocText) ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Step 2: Resume / CV Attachment -->
                        <div>
                            <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-10">
                                <span class="one-click-step-badge"><?= (int)$stepNum++ ?></span>
                                <h4 class="nh-m-0 nh-fs-14 nh-c-text nh-tt-upper nh-ls-05 nh-fw-800">Resume / CV Attachment</h4>
                            </div>
                            <div class="nh-bg-sec nh-b-border nh-br-14 nh-p-16">
                                <?php if (!empty($seekerProfile['resume_path'])): ?>
                                    <div id="activeResumeContainer" class="one-click-resume-box">
                                        <i class="fas fa-file-pdf nh-fs-24 nh-c-accent"></i>
                                        <div class="nh-flex-1 nh-ov-hidden">
                                            <div class="nh-fw-700 nh-fs-13 nh-c-text nh-ws-nowrap nh-text-ellipsis nh-ov-hidden">
                                                <?= e($seekerProfile['resume_original_name'] ?: basename($seekerProfile['resume_path'])) ?>
                                            </div>
                                            <div class="nh-fs-11 nh-c-accent nh-fw-700 nh-mt-2"><i class="fas fa-check-circle"></i> Active profile resume selected</div>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <div class="one-click-no-resume-box">
                                        <i class="fas fa-exclamation-circle nh-fs-16 nh-shrink-0"></i>
                                        <div><strong>No resume on file.</strong> Please upload your resume below to submit.</div>
                                    </div>
                                <?php endif; ?>
                                
                                <label for="applyResumeFile" class="nh-d-block nh-fs-12 nh-fw-700 nh-c-sec nh-mb-6">Upload / Replace Resume:</label>
                                <input type="file" id="applyResumeFile" name="resume" accept=".pdf,.doc,.docx" class="form-control one-click-file-input">
                                <div class="one-click-file-hint">
                                    <span>PDF, DOC, DOCX</span>
                                    <span>Max <?= function_exists('getMaxResumeMb') ? getMaxResumeMb() : 5 ?> MB</span>
                                </div>
                                
                                <label class="nh-d-flex nh-ai-center nh-gap-8 nh-mt-12 nh-fs-12 nh-c-sec nh-cur-pointer">
                                    <input type="checkbox" name="update_profile_resume" value="1" checked class="one-click-check-sm">
                                    <span>Save as active resume in profile</span>
                                </label>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Column 2: Cover Letter & ATS Match / Screening -->
                    <div class="nh-d-flex nh-flex-col nh-gap-18">
                        <!-- Step 3: Cover Letter & AI Assistance -->
                        <div>
                            <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-10">
                                <span class="one-click-step-badge"><?= (int)$stepNum++ ?></span>
                                <h4 class="nh-m-0 nh-fs-14 nh-c-text nh-tt-upper nh-ls-05 nh-fw-800">Cover Letter & AI Note</h4>
                            </div>
                            
                            <div class="nh-bg-sec nh-b-border nh-br-14 nh-p-16">
                                <div class="one-click-ai-card">
                                    <label class="nh-d-flex nh-ai-center nh-gap-10 nh-fs-13 nh-c-text nh-fw-700 nh-cur-pointer nh-m-0">
                                        <input type="checkbox" id="aiCoverLetterToggle" name="quick_apply" value="1" checked data-csp-change="toggleCoverLetterTextArea" class="one-click-check-md">
                                        <span class="nh-d-flex nh-ai-center nh-gap-6">
                                            <span class="nh-fs-15">🤖</span> Use AI to write a personalized cover letter
                                        </span>
                                    </label>
                                    <div id="aiCoverLetterNote" class="one-click-ai-note">
                                        <i class="fas fa-magic nh-mr-4"></i> Automatically tailored to <strong><?= e($job['title']) ?></strong> and <strong><?= e($job['company_name']) ?></strong> using your career experience.
                                    </div>
                                </div>
                                
                                <div id="customCoverLetterWrapper" class="one-click-cover-wrapper">
                                    <label for="customCoverLetterText" class="nh-d-block nh-fs-12 nh-fw-700 nh-c-sec nh-mb-6">Write / Paste Custom Letter:</label>
                                    <textarea name="cover_letter" id="customCoverLetterText" class="form-control one-click-textarea" rows="4" placeholder="Dear Hiring Manager, ..."></textarea>
                                </div>
                            </div>
                        </div>

                        <!-- Step 4: ATS Compatibility Match -->
                        <div>
                            <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-10">
                                <span class="one-click-step-badge"><?= (int)$stepNum++ ?></span>
                                <h4 class="nh-m-0 nh-fs-14 nh-c-text nh-tt-upper nh-ls-05 nh-fw-800">ATS Match Review</h4>
                            </div>
                            
                            <div class="nh-bg-sec nh-b-border nh-br-14 nh-p-16 nh-d-flex nh-gap-16 nh-ai-center">
                                <div class="ats-gauge-wrap">
                                    <svg width="65" height="65" viewBox="0 0 65 65" class="ats-gauge-svg">
                                        <circle cx="32.5" cy="32.5" r="26" stroke="rgba(108,99,255,0.1)" stroke-width="5" fill="none" />
                                        <circle cx="32.5" cy="32.5" r="26" stroke="<?= $match['score'] >= 80 ? 'var(--accent)' : ($match['score'] >= 50 ? 'var(--warning)' : 'var(--danger)') ?>" stroke-width="5" fill="none" 
                                                 stroke-dasharray="163" stroke-dashoffset="<?= (float)(163 - (163 * $match['score']) / 100) ?>" />
                                    </svg>
                                    <div class="nh-pos-abs nh-fs-15 nh-fw-800 nh-c-text"><?= (int)$match['score'] ?>%</div>
                                </div>
                                <div class="nh-flex-1">
                                    <div class="nh-fs-135 nh-fw-800 nh-c-text">Resume ATS Match: <?= (int)$match['score'] ?>%</div>
                                    <div class="nh-fs-115 nh-c-muted nh-mt-4 nh-lh-14">
                                        <?php if ($match['score'] >= 80): ?>
                                             <span class="nh-c-accent nh-fw-700"><i class="fas fa-check-circle"></i> Excellent match!</span> Profile matches key technical requirements.
                                        <?php else: ?>
                                            Consider highlighting: <strong class="nh-c-primary"><?= e(implode(', ', array_slice($match['missing'], 0, 3))) ?></strong>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Step 5: Optional Screening Questions (if present) -->
                        <?php if ($hasQuestions): ?>
                            <div>
                                <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-10">
                                    <span class="one-click-step-badge"><?= (int)$stepNum++ ?></span>
                                    <h4 class="nh-m-0 nh-fs-14 nh-c-text nh-tt-upper nh-ls-05 nh-fw-800">Recruiter Screening</h4>
                                </div>
                                <div class="nh-bg-sec nh-b-border nh-br-14 nh-p-16">
                                    <?php
                                    $isFresherPrefill = isset($seekerProfile['total_experience_years']) && (float)$seekerProfile['total_experience_years'] <= 0.0;
                                    $expYearsNumeric = isset($seekerProfile['total_experience_years'])
                                        ? ($isFresherPrefill ? '0' : rtrim(rtrim(number_format((float)$seekerProfile['total_experience_years'], 1), '0'), '.'))
                                        : '';
                                    $expHumanPrefill = isset($seekerProfile['total_experience_years'])
                                        ? ($isFresherPrefill ? 'Fresher (0 years)' : ($expYearsNumeric . ' years'))
                                        : '';
                                    $prefWorkMode = strtolower(trim((string)($seekerProfile['work_mode_preference'] ?? '')));
                                    foreach ($screeningQuestions as $sq):
                                        $qLower = strtolower((string)($sq['question_text'] ?? ''));
                                        $qType = (string)($sq['question_type'] ?? 'text');
                                        $prefillAns = '';

                                        if ($qType === 'yesno') {
                                            if (preg_match('/\bfresher|entry\s*level|recent\s*grad|haven\'?t\s*worked\b/', $qLower) && isset($seekerProfile['total_experience_years'])) {
                                                $prefillAns = $isFresherPrefill ? 'Yes' : 'No';
                                            } elseif (preg_match('/\bexperienced|prior\s*experience|work\s*experience\b/', $qLower) && isset($seekerProfile['total_experience_years'])) {
                                                $prefillAns = $isFresherPrefill ? 'No' : 'Yes';
                                            } elseif (preg_match('/\brelocat/', $qLower) && isset($seekerProfile['willing_to_relocate'])) {
                                                $prefillAns = ((int)$seekerProfile['willing_to_relocate'] === 1) ? 'Yes' : 'No';
                                            } elseif (preg_match('/\bimmediate|join\s*immediate/', $qLower) && !empty($seekerProfile['availability_status'])) {
                                                $prefillAns = ($seekerProfile['availability_status'] === 'immediate') ? 'Yes' : 'No';
                                            } elseif (preg_match('/\bremote|work\s*from\s*home|wfh\b/', $qLower) && $prefWorkMode !== '' && $prefWorkMode !== 'any') {
                                                $prefillAns = ($prefWorkMode === 'remote') ? 'Yes' : 'No';
                                            } elseif (preg_match('/\bhybrid\b/', $qLower) && $prefWorkMode !== '' && $prefWorkMode !== 'any') {
                                                $prefillAns = ($prefWorkMode === 'hybrid') ? 'Yes' : 'No';
                                            } elseif (!empty($applyCity) && preg_match('/\b(live|based|located|reside|stay|from)\b/', $qLower) && str_contains($qLower, strtolower($applyCity))) {
                                                $prefillAns = 'Yes';
                                            }
                                        } elseif ($qType === 'choice') {
                                            $optsList = json_decode((string)($sq['options'] ?? '[]'), true);
                                            if (is_array($optsList)) {
                                                $targetNorm = '';
                                                if (preg_match('/\b(work\s*mode|work\s*type|arrangement|remote|hybrid|on[\s-]*site)\b/', $qLower) && $prefWorkMode !== '' && $prefWorkMode !== 'any') {
                                                    $targetNorm = str_replace('_', '-', $prefWorkMode);
                                                } elseif (preg_match('/\b(city|location|preferred\s*location)\b/', $qLower) && !empty($applyCity)) {
                                                    $targetNorm = strtolower($applyCity);
                                                } elseif (preg_match('/\b(experience|level|career\s*stage)\b/', $qLower) && isset($seekerProfile['total_experience_years'])) {
                                                    $targetNorm = $isFresherPrefill ? 'fresher' : $expYearsNumeric;
                                                }
                                                if ($targetNorm !== '') {
                                                    foreach ($optsList as $optItem) {
                                                        $optStr = trim((string)$optItem);
                                                        $optNorm = strtolower(str_replace(['_', ' '], ['-', ''], $optStr));
                                                        $targetCompact = str_replace(['_', ' '], ['-', ''], $targetNorm);
                                                        if ($optNorm === $targetCompact || str_contains(strtolower($optStr), $targetNorm) || ($targetNorm === 'on-site' && str_contains($optNorm, 'onsite'))) {
                                                            $prefillAns = $optStr;
                                                            break;
                                                        }
                                                    }
                                                }
                                            }
                                        } elseif (in_array($qType, ['numeric', 'number'], true)) {
                                            if (preg_match('/\b(experience|years\s*of\s*exp|work\s*experience|how\s*many\s*years)\b/', $qLower) && $expYearsNumeric !== '') {
                                                $prefillAns = $expYearsNumeric;
                                            }
                                        } else {
                                            if (preg_match('/\b(full\s*name|your\s*name|candidate\s*name|applicant\s*name)\b/', $qLower) && !empty($seekerUser['full_name'])) {
                                                $prefillAns = (string)$seekerUser['full_name'];
                                            } elseif (preg_match('/\b(email|e-mail)\b/', $qLower) && !empty($seekerUser['email'])) {
                                                $prefillAns = (string)$seekerUser['email'];
                                            } elseif (preg_match('/\b(mobile|phone|contact\s*number|whatsapp)\b/', $qLower) && !empty($seekerUser['mobile'])) {
                                                $prefillAns = (string)$seekerUser['mobile'];
                                            } elseif (preg_match('/\b(current\s*city|current\s*location|preferred\s*location|city|where\s*are\s*you\s*(located|based))\b/', $qLower) && !empty($applyCity)) {
                                                $prefillAns = $applyLocText;
                                            } elseif (preg_match('/\b(experience|years\s*of\s*exp|work\s*experience|how\s*many\s*years)\b/', $qLower) && $expHumanPrefill !== '') {
                                                $prefillAns = $expHumanPrefill;
                                            } elseif (preg_match('/\b(work\s*mode|remote|hybrid|on[\s-]*site)\b/', $qLower) && $prefWorkMode !== '' && $prefWorkMode !== 'any') {
                                                $prefillAns = ucwords(str_replace('_', '-', $prefWorkMode));
                                            } elseif (preg_match('/\bnotice\s*period\b/', $qLower) && !empty($seekerProfile['notice_period'])) {
                                                $prefillAns = (string)$seekerProfile['notice_period'];
                                            } elseif (preg_match('/\blinkedin\b/', $qLower) && !empty($seekerProfile['linkedin_url'])) {
                                                $prefillAns = (string)$seekerProfile['linkedin_url'];
                                            } elseif (preg_match('/\bgithub\b/', $qLower) && !empty($seekerProfile['github_url'])) {
                                                $prefillAns = (string)$seekerProfile['github_url'];
                                            } elseif (preg_match('/\b(portfolio|website)\b/', $qLower) && !empty($seekerProfile['portfolio_url'])) {
                                                $prefillAns = (string)$seekerProfile['portfolio_url'];
                                            }
                                        }
                                    ?>
                                        <div class="nh-mb-12">
                                            <label class="nh-d-block nh-fs-12 nh-fw-700 nh-c-sec nh-mb-6">
                                                <?= e($sq['question_text']) ?>
                                                <?php if ($sq['is_required']): ?><span class="nh-c-danger">*</span><?php endif; ?>
                                            </label>
                                            <?php if ($qType === 'yesno'): ?>
                                                <select name="answers[<?= (int)$sq['id'] ?>]" <?= $sq['is_required'] ? 'required' : '' ?> class="form-control one-click-select">
                                                    <option value="">Select Yes/No</option>
                                                    <option value="Yes" <?= $prefillAns === 'Yes' ? 'selected' : '' ?>>Yes</option>
                                                    <option value="No" <?= $prefillAns === 'No' ? 'selected' : '' ?>>No</option>
                                                </select>
                                            <?php elseif ($qType === 'choice'): ?>
                                                <select name="answers[<?= (int)$sq['id'] ?>]" <?= $sq['is_required'] ? 'required' : '' ?> class="form-control one-click-select">
                                                    <option value="">Select Option</option>
                                                    <?php foreach (json_decode((string)$sq['options'], true) ?? [] as $opt): ?>
                                                        <option value="<?= e($opt) ?>" <?= $prefillAns === trim((string)$opt) ? 'selected' : '' ?>><?= e($opt) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            <?php else: ?>
                                                <input type="<?= in_array($qType, ['numeric', 'number'], true) ? 'number' : 'text' ?>" <?= in_array($qType, ['numeric', 'number'], true) ? 'step="any" min="0"' : '' ?> name="answers[<?= (int)$sq['id'] ?>]" value="<?= e($prefillAns) ?>" <?= $sq['is_required'] ? 'required' : '' ?> placeholder="Your answer" class="form-control one-click-select">
                                            <?php endif; ?>
                                            <?php if ($prefillAns !== ''): ?>
                                            <div class="nh-fs-11 nh-c-accent nh-mt-3"><i class="fas fa-magic"></i> Pre-filled from your profile (editable)</div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="nh-mt-16">
                    <?= CaptchaService::renderWidget('job_apply') ?>
                </div>
                <div id="oneClickApplyError" class="one-click-error"></div>
            </div>
            
            <!-- Sticky Bottom Action Footer -->
            <div class="one-click-footer">
                <button type="button" class="btn btn-outline one-click-cancel-btn" data-csp-click="closeOneClickApplyModal">Cancel</button>
                <button type="submit" id="submitOneClickBtn" class="btn btn-primary one-click-submit-btn">
                    <i class="fas fa-paper-plane"></i> Submit Application
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Success Splash Modal -->
<div id="applySuccessSplash" class="one-click-modal apply-splash-modal" data-csp-click="closeApplySuccessSplashBackdrop" data-csp-args='["__EVENT__"]'>
    <div class="nh-modal-panel nh-mw-450 nh-ta-center apply-splash-panel">
        <button type="button" class="modal-close-btn apply-splash-close" data-csp-click="closeApplySuccessSplash" aria-label="Close dialog" title="Close">
            <i class="fas fa-times"></i>
        </button>
        <div class="apply-splash-icon">
            <i class="fas fa-check nh-fs-36 nh-c-accent"></i>
        </div>
        <h2 class="apply-splash-title">Application Submitted!</h2>
        <p class="apply-splash-copy">
            Your application for <strong><?= e($job['title']) ?></strong> at <strong><?= e($job['company_name']) ?></strong> has been successfully delivered. The recruiter has been notified!
        </p>
        <button type="button" data-reload="1" class="btn btn-primary btn-lg nh-w-100">Awesome!</button>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
window.__NEXHIRE_JOB_DETAILS_CFG__ = window.__NEXHIRE_JOB_DETAILS_CFG__ || {};
window.__NEXHIRE_JOB_DETAILS_CFG__.urls = Object.assign(window.__NEXHIRE_JOB_DETAILS_CFG__.urls || {}, <?= safeJson(['apply' => url('/seeker/apply/' . $job['id'])]) ?>);
</script>
<?php endif; ?>
