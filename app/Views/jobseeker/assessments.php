<div class="dashboard-header nh-mb-24">
    <div>
        <h1 class="dashboard-title"><i class="fas fa-graduation-cap nh-c-primary"></i> Skill Assessments</h1>
        <p class="dashboard-subtitle">Validate your coding and professional skills by completing structured quizzes. Earn verified badges to attract top recruiters.</p>
    </div>
</div>

<div class="grid grid-3 gap-3">
    <?php foreach ($assessments as $a): 
        $userAttempts = $attemptsBySlug[$a['slug']] ?? [];
        $passed = false;
        $bestAttempt = null;
        
        foreach ($userAttempts as $att) {
            if ($att['passed']) {
                $passed = true;
            }
            if ($bestAttempt === null || $att['score'] > $bestAttempt['score']) {
                $bestAttempt = $att;
            }
        }
    ?>
        <div class="glass-card fade-in-up" style="border: 1px solid var(--border-color); border-radius: 18px; padding: 24px; display: flex; flex-direction: column; justify-content: space-between; transition: all 0.25s; position: relative; overflow: hidden; background: var(--bg-card);">
            <!-- Status Badge -->
            <div style="position: absolute; top: 16px; right: 16px;">
                <?php if ($passed): ?>
                    <span style="background: linear-gradient(135deg, #00d9a5, #00b386); color: #fff; font-size: 11px; font-weight: 700; padding: 4px 10px; border-radius: 20px; display: inline-flex; align-items: center; gap: 4px;">
                        <i class="fas fa-check-circle"></i> VERIFIED BADGE
                    </span>
                <?php elseif (!empty($userAttempts)): ?>
                    <span style="background: rgba(231, 76, 60, 0.1); border: 1px solid rgba(231, 76, 60, 0.3); color: #b91c1c; font-size: 11px; font-weight: 700; padding: 4px 10px; border-radius: 20px;">
                        FAILED (<?= (int)$bestAttempt['score'] ?>%)
                    </span>
                <?php else: ?>
                    <span class="nh-bg-sec nh-c-muted nh-fs-11 nh-fw-600 nh-p-4-10 nh-br-20 nh-b-border">
                        NOT ATTEMPTED
                    </span>
                <?php endif; ?>
            </div>

            <div>
                <!-- Assessment Icon -->
                <div style="width: 50px; height: 50px; border-radius: 12px; background: linear-gradient(135deg, rgba(108, 99, 255, 0.15), rgba(108, 99, 255, 0.05)); display: flex; align-items: center; justify-content: center; margin-bottom: 16px;">
                    <i class="fas <?= match($a['slug']) {
                        'php-core-basics' => 'fa-laptop-code',
                        'javascript-fundamentals' => 'fa-code',
                        'sql-database-design' => 'fa-database',
                        default => 'fa-award'
                    } ?> nh-c-primary nh-fs-22"></i>
                </div>

                <h3 style="font-size: 1.15rem; font-weight: 700; margin: 0 0 8px 0; color: var(--text-primary); padding-right: 110px;"><?= e($a['title']) ?></h3>
                <p style="color: var(--text-secondary); font-size: 13.5px; line-height: 1.6; margin: 0 0 16px 0; min-height: 70px;"><?= e($a['description']) ?></p>

                <!-- Details Row -->
                <div style="display: flex; gap: 16px; font-size: 12.5px; color: var(--text-muted); margin-bottom: 20px; border-top: 1px solid var(--border-color); padding-top: 14px;">
                    <span><i class="fas fa-clock"></i> <?= (int)$a['duration_minutes'] ?> mins</span>
                    <span><i class="fas fa-tasks"></i> 5 MCQ Questions</span>
                    <span><i class="fas fa-percentage"></i> Passing: <?= (int)$a['passing_score'] ?>%</span>
                </div>
            </div>

            <div>
                <?php if ($passed): ?>
                    <button type="button" class="btn btn-outline btn-block" style="border-color: #00d9a5; color: #00d9a5; font-weight: 600;" disabled>
                        <i class="fas fa-check-double"></i> Skill Badge Earned
                    </button>
                <?php else: ?>
                    <a href="<?= e(url('/seeker/assessments/take/' . $a['slug'])) ?>" class="btn btn-primary btn-block">
                        <i class="fas fa-play"></i> <?= !empty($userAttempts) ? 'Retake Assessment' : 'Start Assessment' ?>
                    </a>
                <?php endif; ?>

                <?php if ($bestAttempt): ?>
                    <div class="nh-fs-11 nh-ta-center nh-c-muted nh-mt-8">
                        Best score: <strong><?= (int)$bestAttempt['score'] ?>%</strong> (taken on <?= e(formatDate((string)$bestAttempt['taken_at'])) ?>)
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>
