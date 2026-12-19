<div class="dashboard-header nh-mb-24 nh-d-flex nh-jc-between nh-ai-center">
    <div>
        <a href="<?= url('/seeker/assessments') ?>" class="auth-back mb-1"><i class="fas fa-arrow-left"></i> Back to Assessments</a>
        <h1 class="dashboard-title"><?= e($assessment['title']) ?></h1>
        <p class="dashboard-subtitle">Do not refresh or leave this page until you submit your answers.</p>
    </div>
    
    <!-- Visual Timer Panel -->
    <div style="background: rgba(108, 99, 255, 0.1); border: 1px solid var(--primary); padding: 12px 20px; border-radius: 12px; display: flex; align-items: center; gap: 8px;">
        <i class="fas fa-hourglass-half" style="color: var(--primary); font-size: 18px; animation: rotateHourglass 2s infinite"></i>
        <div>
            <div class="nh-fs-10 nh-tt-upper nh-ls-05 nh-c-muted">Remaining Time</div>
            <div id="countdown" class="nh-fs-18 nh-fw-700 nh-c-text nh-ff-mono">05:00</div>
        </div>
    </div>
</div>

<div class="grid grid-3 gap-3">
    <!-- Main Quiz Card -->
    <div class="grid-col-2">
        <form id="assessmentForm" method="POST" action="<?= e(url('/seeker/assessments/submit/' . $assessment['slug'])) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="attempt_token" value="<?= e($attemptToken ?? '') ?>">
            
            <?php foreach ($questions as $index => $q): ?>
                <div class="dashboard-card mb-3 nh-p-24 nh-br-16 nh-b-border nh-bg-card">
                    <div class="nh-d-flex nh-gap-12 nh-ai-start nh-mb-16">
                        <span style="background: var(--primary); color: #fff; width: 26px; height: 26px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 13px; font-weight: 700; flex-shrink: 0;">
                            <?= (int)($index + 1) ?>
                        </span>
                        <h4 style="font-size: 1.05rem; font-weight: 600; margin: 3px 0 0 0; line-height: 1.5; color: var(--text-primary);"><?= e($q['question_text']) ?></h4>
                    </div>
                    
                    <div style="display: flex; flex-direction: column; gap: 10px; margin-left: 38px;">
                        <?php foreach (['A' => 'option_a', 'B' => 'option_b', 'C' => 'option_c', 'D' => 'option_d'] as $key => $col): ?>
                            <label class="option-label nh-d-flex nh-ai-center nh-gap-12 nh-p-12-16 nh-br-8 nh-b-border nh-bg-sec nh-cur-pointer nh-tr-200">
                                <input type="radio" name="answers[<?= (int)$q['id'] ?>]" value="<?= e($key) ?>" required style="accent-color: var(--primary);">
                                <span class="nh-fw-700 nh-c-muted nh-fs-13"><?= e($key) ?>.</span>
                                <span class="nh-c-sec nh-fs-14"><?= e($q[$col]) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
            
            <div style="margin-bottom: 40px; display: flex; justify-content: flex-end;">
                <button type="submit" class="btn btn-primary btn-lg" style="padding: 14px 40px;"><i class="fas fa-check"></i> Submit Assessment</button>
            </div>
        </form>
    </div>
    
    <!-- Sidebar Rules Card -->
    <div class="grid-col-1">
        <div class="glass-card" style="padding: 20px; border-radius: 16px; position: sticky; top: calc(var(--header-height) + 20px);">
            <h4 style="margin: 0 0 12px 0;"><i class="fas fa-info-circle nh-c-primary"></i> Instructions</h4>
            <ul style="padding-left: 20px; margin: 0; font-size: 13px; color: var(--text-secondary); line-height: 1.7;">
                <li>The quiz contains exactly <strong>5 questions</strong>.</li>
                <li>You must score at least <strong><?= (int)$assessment['passing_score'] ?>% (4/5 correct)</strong> to pass and earn the verification badge.</li>
                <li>There is a duration limit of <strong><?= (int)$assessment['duration_minutes'] ?> minutes</strong>.</li>
                <li>Do not click back, refresh, or close the browser tab. Doing so will cancel your test.</li>
                <li>Once submitted, your profile will instantly update with the badge if passed.</li>
            </ul>
        </div>
    </div>
</div>


<script nonce="<?= cspNonce() ?>">
document.addEventListener('DOMContentLoaded', function() {
    let duration = <?= isset($remainingSeconds) ? (int)$remainingSeconds : ((int)$assessment['duration_minutes'] * 60) ?>;
    const timerDisplay = document.getElementById('countdown');
    const form = document.getElementById('assessmentForm');
    
    const interval = setInterval(function() {
        let minutes = Math.floor(duration / 60);
        let seconds = duration % 60;
        
        minutes = minutes < 10 ? '0' + minutes : minutes;
        seconds = seconds < 10 ? '0' + seconds : seconds;
        
        timerDisplay.textContent = minutes + ':' + seconds;
        
        if (duration <= 10) {
            timerDisplay.style.color = 'var(--danger)';
        }
        
        if (duration <= 0) {
            clearInterval(interval);
            alert('Time limit reached! Your assessment will be submitted automatically.');
            form.submit();
        }
        duration--;
    }, 1000);
});
</script>
