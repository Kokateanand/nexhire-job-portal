<div class="dashboard-header nh-mb-24">
    <div>
        <h1 class="dashboard-title">Assessment Result</h1>
        <p class="dashboard-subtitle">Results are calculated and saved immediately to your <?= e(function_exists('siteBrandName') ? siteBrandName() : 'platform') ?> seeker profile.</p>
    </div>
</div>

<div class="dashboard-card nh-maxw-600" style="margin: 40px auto; padding: 40px; border-radius: 20px; border: 1px solid var(--border-color); text-align: center; background: var(--bg-card)">
    <?php if ($passed): ?>
        <!-- Success Case -->
        <div style="width: 80px; height: 80px; border-radius: 50%; background: linear-gradient(135deg, rgba(4, 120, 87, 0.16), rgba(4, 120, 87, 0.05)); display: inline-flex; align-items: center; justify-content: center; margin-bottom: 24px;">
            <i class="fas fa-check-double" style="color: #047857; font-size: 36px; animation: bounceSuccess 1.5s infinite"></i>
        </div>
        
        <h2 style="font-size: 1.8rem; font-weight: 800; margin: 0 0 10px 0; color: #047857;">Congratulations! You Passed!</h2>
        <p style="color: var(--text-secondary); font-size: 14.5px; line-height: 1.6; margin: 0 0 24px 0;">
            You scored <strong><?= (int)$score ?>%</strong> (<?= (int)$correctCount ?>/<?= (int)$totalQuestions ?> correct answers) on the <strong><?= e($assessment['title']) ?></strong> assessment. 
            A verified skill badge has been added to your profile!
        </p>
        
        <div style="background: var(--bg-secondary); border: 1px solid var(--border-color); border-radius: 12px; padding: 16px; display: inline-flex; align-items: center; gap: 10px; margin-bottom: 30px;">
            <i class="fas fa-check-circle" style="color: #047857; font-size: 20px;"></i>
            <span class="nh-fw-700 nh-c-text nh-fs-14 nh-ls-05">VERIFIED <?= e(strtoupper(match($assessment['slug']) {
                'php-core-basics' => 'PHP',
                'javascript-fundamentals' => 'JavaScript',
                'sql-database-design' => 'SQL',
                default => ucwords(str_replace('-', ' ', $assessment['slug']))
            })) ?> EXPERT</span>
        </div>
    <?php else: ?>
        <!-- Fail Case -->
        <div style="width: 80px; height: 80px; border-radius: 50%; background: rgba(231, 76, 60, 0.1); display: inline-flex; align-items: center; justify-content: center; margin-bottom: 24px;">
            <i class="fas fa-times" style="color: #e74c3c; font-size: 36px;"></i>
        </div>
        
        <h2 style="font-size: 1.8rem; font-weight: 800; margin: 0 0 10px 0; color: #e74c3c;">Assessment Not Passed</h2>
        <p style="color: var(--text-secondary); font-size: 14.5px; line-height: 1.6; margin: 0 0 24px 0;">
            You scored <strong><?= (int)$score ?>%</strong> (<?= (int)$correctCount ?>/<?= (int)$totalQuestions ?> correct). The passing score for <strong><?= e($assessment['title']) ?></strong> is <strong><?= (int)$assessment['passing_score'] ?>%</strong>.
            Keep learning and try again!
        </p>
    <?php endif; ?>
    
    <!-- Action Buttons -->
    <div class="nh-d-flex nh-gap-12 nh-jc-center">
        <a href="<?= url('/seeker/assessments') ?>" class="btn btn-outline" style="padding: 12px 24px;"><i class="fas fa-arrow-left"></i> Assessments Hub</a>
        <?php if ($passed): ?>
            <a href="<?= url('/seeker/profile') ?>" class="btn btn-primary" style="padding: 12px 24px;"><i class="fas fa-user"></i> View Profile</a>
        <?php else: ?>
            <a href="<?= e(url('/seeker/assessments/take/' . $assessment['slug'])) ?>" class="btn btn-primary" style="padding: 12px 24px;"><i class="fas fa-sync-alt"></i> Try Again</a>
        <?php endif; ?>
    </div>
</div>
