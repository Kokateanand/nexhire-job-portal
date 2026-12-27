<div style="padding:30px 0">
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-24">
        <div>
            <h1 style="font-family:var(--font-heading);font-size:1.8rem;margin-bottom:4px"><i class="fas fa-users-cog nh-c-primary"></i> Talent Search</h1>
            <p class="nh-c-muted nh-fs-14">Search <?= number_format($total) ?> job seekers in our database</p>
        </div>
    </div>

    <!-- Search Filters -->
    <div class="glass-card mb-4">
        <form method="GET" action="<?= url('/recruiter/talent-search') ?>">
            <div class="grid grid-4 gap-2">
                <div class="form-group">
                    <label class="form-label" for="talentSearchQuery">Search (Name / Skills / Headline)</label>
                    <div class="input-icon">
                        <i class="fas fa-search"></i>
                        <input type="text" id="talentSearchQuery" name="search" class="form-control" placeholder="PHP, Marketing, Developer..." value="<?= e($search) ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="talentSearchCity">City</label>
                    <input type="text" id="talentSearchCity" name="city" class="form-control" placeholder="Mumbai, Pune..." value="<?= e($city) ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="talentExpMin">Experience Range (Years)</label>
                    <div class="nh-d-flex nh-gap-8">
                        <input type="number" id="talentExpMin" name="exp_min" class="form-control" placeholder="Min" aria-label="Minimum years of experience" min="0" max="50" value="<?= (int)$expMin ?>">
                        <input type="number" id="talentExpMax" name="exp_max" class="form-control" placeholder="Max" aria-label="Maximum years of experience" min="0" max="99" value="<?= $expMax < 99 ? (int)$expMax : '' ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="talentJobType">Preferred Job Type</label>
                    <select id="talentJobType" name="job_type" class="form-control">
                        <option value="">Any</option>
                        <option value="full_time" <?= $jobType==='full_time'?'selected':'' ?>>Full Time</option>
                        <option value="part_time" <?= $jobType==='part_time'?'selected':'' ?>>Part Time</option>
                        <option value="contract" <?= $jobType==='contract'?'selected':'' ?>>Contract</option>
                        <option value="internship" <?= $jobType==='internship'?'selected':'' ?>>Internship</option>
                        <option value="freelance" <?= $jobType==='freelance'?'selected':'' ?>>Freelance</option>
                    </select>
                </div>
            </div>
            <div class="nh-d-flex nh-gap-10">
                <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> Search Talent</button>
                <a href="<?= url('/recruiter/talent-search') ?>" class="btn btn-ghost"><i class="fas fa-times"></i> Clear</a>
            </div>
        </form>
    </div>

    <!-- Results -->
    <?php if (empty($seekers)): ?>
    <div class="glass-card">
        <div class="empty-state">
            <div class="empty-state-icon"><i class="fas fa-user-slash"></i></div>
            <div class="empty-state-title">No candidates found</div>
            <p>Try adjusting your search filters</p>
        </div>
    </div>
    <?php else: ?>
    <div class="grid grid-3 gap-2 stagger-children">
        <?php foreach ($seekers as $seeker): ?>
        <?php $isBoosted = !empty($seeker['is_boosted']); ?>
        <div class="glass-card fade-in-up" style="position:relative; <?= $isBoosted ? 'border: 2px solid rgba(99, 102, 241, 0.45); background: linear-gradient(135deg, rgba(99, 102, 241, 0.05), rgba(168, 85, 247, 0.05)); box-shadow:0 8px 24px rgba(99, 102, 241, 0.08);' : '' ?>">
            <!-- Profile Completion Badge -->
            <div style="position:absolute;top:14px;right:14px">
                <div style="width:44px;height:44px;border-radius:50%;background:conic-gradient(var(--accent) <?= (float)(($seeker['profile_completion'] ?? 0) * 3.6) ?>deg, var(--bg-input) 0deg);display:flex;align-items:center;justify-content:center">
                    <div style="width:34px;height:34px;border-radius:50%;background:var(--bg-card);display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700"><?= (int)($seeker['profile_completion'] ?? 0) ?>%</div>
                </div>
            </div>

            <!-- Avatar & Name -->
            <div style="display:flex;align-items:center;gap:12px;margin-bottom:14px;padding-right:54px">
                <div style="width:48px;height:48px;border-radius:50%;background:<?= $isBoosted ? 'linear-gradient(135deg, #6366f1, #a855f7)' : 'linear-gradient(135deg,var(--primary),var(--purple))' ?>;display:flex;align-items:center;justify-content:center;font-weight:800;color:#fff;font-size:18px;flex-shrink:0">
                    <?= e(strtoupper(substr($seeker['full_name'], 0, 1))) ?>
                </div>
                <div>
                    <?php if ($isBoosted): ?>
                        <div class="nh-mb-2">
                            <span class="badge" style="background:linear-gradient(135deg, #6366f1, #a855f7); color:#fff; font-size:10px; font-weight:700; border-radius:10px; padding:2px 8px; display:inline-flex; align-items:center; gap:4px;">
                                <i class="fas fa-bolt"></i> FEATURED TALENT
                            </span>
                        </div>
                    <?php endif; ?>
                    <div class="nh-fw-700 nh-fs-15"><?= e($seeker['full_name']) ?></div>
                    <?php if ($seeker['headline']): ?>
                    <div class="nh-fs-13 nh-c-sec"><?= e($seeker['headline']) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Details -->
            <div class="nh-fs-13 nh-c-muted nh-d-flex nh-flex-col nh-gap-6 nh-mb-14">
                <?php if ($seeker['experience_years']): ?>
                <span><i class="fas fa-chart-line"></i> <?= (int)$seeker['experience_years'] ?> years experience</span>
                <?php endif; ?>
                <?php if ($seeker['current_city']): ?>
                <span><i class="fas fa-map-marker-alt"></i> <?= e($seeker['current_city']) ?></span>
                <?php endif; ?>
                <?php if ($seeker['skills']): ?>
                <div class="nh-d-flex nh-gap-4 nh-flex-wrap nh-mt-4">
                    <?php 
                    $skillsList = array_map('trim', explode(',', $seeker['skills']));
                    foreach (array_slice($skillsList, 0, 4) as $skillRaw): 
                        $parts = explode(':', $skillRaw);
                        $skillName = $parts[0] ?? '';
                        $isVerified = isset($parts[1]) && $parts[1] == '1';
                    ?>
                    <span style="background:<?= $isVerified ? 'linear-gradient(135deg, rgba(0, 217, 165, 0.15), rgba(0, 217, 165, 0.05))' : 'rgba(108,99,255,0.1)' ?>;color:<?= $isVerified ? '#047857' : 'var(--primary)' ?>;border:1px solid <?= $isVerified ? 'rgba(4, 120, 87, 0.35)' : 'rgba(108,99,255,0.2)' ?>;border-radius:12px;padding:2px 8px;font-size:11px;font-weight:600;display:inline-flex;align-items:center;gap:4px">
                        <?= e($skillName) ?>
                        <?php if ($isVerified): ?><i class="fas fa-check-circle nh-fs-9" title="Verified Skill Badge"></i><?php endif; ?>
                    </span>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>

            <!-- Actions -->
            <div class="nh-d-flex nh-gap-6 nh-flex-wrap">
                <a href="<?= e(url('/recruiter/candidate/' . $seeker['user_id'])) ?>" class="btn btn-outline btn-sm nh-flex-min-115 nh-ta-center"><i class="fas fa-eye"></i> View Profile</a>
                <?php if (empty($seeker['contact_hidden'])): ?>
                    <a href="mailto:<?= e($seeker['email']) ?>" class="btn btn-ghost btn-sm nh-ta-center"><i class="fas fa-envelope"></i> Email</a>
                <?php else: ?>
                    <span class="btn btn-ghost btn-sm disabled" style="opacity:0.6;cursor:not-allowed;text-align:center" title="Contact information protected by candidate"><i class="fas fa-lock"></i> Protected</span>
                <?php endif; ?>
                <?php if ($seeker['resume_path']): ?>
                    <a href="<?= e(url('/resume/download/' . basename($seeker['resume_path']))) ?>" target="_blank" class="btn btn-ghost btn-sm"><i class="fas fa-file-pdf"></i> Resume</a>
                <?php endif; ?>
                <form method="POST" action="<?= url('/messages/start') ?>" class="nh-flex-min-105">
                    <?= csrf_field() ?>
                    <input type="hidden" name="seeker_id" value="<?= (int)$seeker['user_id'] ?>">
                    <button type="submit" class="btn btn-primary btn-sm nh-w-100"><i class="fas fa-comment"></i> Message</button>
                </form>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Modular Server-Side Pagination with Configurable Page Sizes -->
    <?= component('pagination', [
        'currentPage'    => $currentPage ?? 1,
        'totalPages'     => $totalPages ?? 1,
        'totalRecords'   => $total ?? 0,
        'perPage'        => $perPage ?? 12,
        'perPageOptions' => [12, 24, 48, 96],
        'baseUrl'        => url('/recruiter/talent-search'),
        'queryParams'    => [
            'search'   => $search ?? '',
            'city'     => $city ?? '',
            'exp_min'  => $expMin ?? '',
            'exp_max'  => $expMax < 99 ? $expMax : '',
            'job_type' => $jobType ?? '',
            'per_page' => $perPage ?? 12
        ]
    ]) ?>
    <?php endif; ?>
</div>
