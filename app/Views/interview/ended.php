<?php
/**
 * NexHire — Google Meet-Style "Interview Concluded" Screen
 */
$isRecruiterView = !empty($isRecruiter);
$isSeekerView = !empty($isSeeker);
?>
<link rel="stylesheet" href="<?= asset('css/interview-ended.css') ?>">

<div class="meeting-ended-wrapper">
    <div class="ended-card">
        <div class="ended-icon-wrap">
            <i class="fas fa-check-circle"></i>
        </div>
        
        <h1 class="ended-title">The Meeting Has Ended</h1>
        <p class="ended-subtitle">
            <?php if ($isSeekerView): ?>
                Thank you for attending the interview for <strong><?= e($interview['job_title']) ?></strong>. The hiring team has concluded the meeting and will review your evaluation shortly.
            <?php elseif ($isRecruiterView): ?>
                You have concluded the interview call for <strong><?= e($interview['seeker_name']) ?></strong>. Your evaluation notes and feedback have been logged.
            <?php else: ?>
                This interview conference session has been concluded by the host.
            <?php endif; ?>
        </p>

        <div class="ended-info-box">
            <div class="ended-info-row">
                <span class="info-label">Role</span>
                <span class="info-value"><?= e($interview['job_title']) ?></span>
            </div>
            <div class="ended-info-row">
                <span class="info-label">Company</span>
                <span class="info-value"><?= e($interview['company_name'] ?? APP_NAME) ?></span>
            </div>
            <div class="ended-info-row">
                <span class="info-label">Candidate</span>
                <span class="info-value"><?= e($interview['seeker_name']) ?></span>
            </div>
            <div class="ended-info-row">
                <span class="info-label">Interviewer</span>
                <span class="info-value"><?= e($interview['recruiter_name']) ?></span>
            </div>
            <div class="ended-info-row">
                <span class="info-label">Status</span>
                <span class="status-badge-ended"><i class="fas fa-check-circle"></i> <?= e(ucwords(str_replace('_', ' ', (string)($interview['status'] ?? 'completed')))) ?></span>
            </div>
        </div>

        <div class="ended-actions">
            <?php if ($isRecruiterView): ?>
                <a href="<?= e(url('/recruiter/applicants/' . $interview['job_id'])) ?>" class="btn-ended-primary">
                    <i class="fas fa-users"></i> Return to Applicants Pipeline
                </a>
                <a href="<?= url('/recruiter/dashboard') ?>" class="btn-ended-secondary">
                    <i class="fas fa-home"></i> Recruiter Dashboard
                </a>
            <?php else: ?>
                <a href="<?= url('/seeker/applications') ?>" class="btn-ended-primary">
                    <i class="fas fa-briefcase"></i> Return to My Applications
                </a>
                <?php if (($interview['status'] ?? '') !== 'cancelled'): ?>
                    <button type="button" class="btn-ended-secondary" data-csp-click="openCandidateFeedbackModal" data-csp-arg0-type="this" data-iv-id="<?= (int)$interview['id'] ?>" data-iv-title="<?= e($interview['job_title']) ?>" data-iv-company="<?= e($interview['company_name'] ?? APP_NAME) ?>">
                        <i class="fas fa-comment-dots"></i> Share Interview Feedback
                    </button>
                <?php endif; ?>
                <a href="<?= url('/jobs') ?>" class="btn-ended-secondary">
                    <i class="fas fa-search"></i> Browse More Opportunities
                </a>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php if (!empty($isSeekerView) || !empty($isSeeker)): ?>
<?php require APP_PATH . '/Views/interview/partials/candidate_feedback_modal.php'; ?>
<?php endif; ?>
