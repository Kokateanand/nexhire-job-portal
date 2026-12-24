<div style="padding-top:calc(var(--header-height) + 40px)">
<div class="container">
    <!-- Breadcrumbs -->
    <div class="nh-fs-13 nh-c-muted nh-mb-20">
        <a href="<?= url('/') ?>" class="nh-c-muted nh-td-none">Home</a> · 
        <a href="<?= url('/interview-questions') ?>" class="nh-c-muted nh-td-none">Interview Questions</a> · 
        <span class="nh-c-text"><?= e($company['name']) ?></span>
    </div>

    <!-- Company Header Block -->
    <div class="glass-card mb-4 nh-p-32 nh-d-flex nh-flex-wrap nh-jc-between nh-ai-center nh-gap-20">
        <div class="nh-d-flex nh-ai-center nh-gap-20">
            <div style="width:70px; height:70px; border-radius:18px; background:var(--primary); color:#fff; font-weight:800; font-size:28px; display:flex; align-items:center; justify-content:center; box-shadow:0 8px 25px rgba(108,99,255,0.2)">
                <?= e(substr($company['name'], 0, 1)) ?>
            </div>
            <div>
                <h1 style="font-family:var(--font-heading); font-size:2.2rem; margin-bottom:4px"><?= e($company['name']) ?> Interview Questions & Answers 2026</h1>
                <p class="nh-c-sec nh-m-0"><?= e($company['industry']) ?> · Verified Selection Process & Candidate Insights</p>
            </div>
        </div>
        
        <div class="nh-d-flex nh-gap-16 nh-ai-center">
            <div class="nh-ta-center nh-p-10-16 nh-bg-sec nh-b-border nh-br-10">
                <div class="nh-fs-18 nh-fw-800 nh-c-accent"><?= (int)$questionsCount ?></div>
                <div class="nh-fs-11 nh-c-muted">Questions</div>
            </div>
            <div class="nh-ta-center nh-p-10-16 nh-bg-sec nh-b-border nh-br-10">
                <div class="nh-fs-18 nh-fw-800 nh-c-success">100%</div>
                <div class="nh-fs-11 nh-c-muted">Accuracy</div>
            </div>
        </div>
    </div>

    <!-- Recruitment Process Timeline -->
    <div class="glass-card mb-4 nh-p-24">
        <h2 class="nh-ff-heading nh-fs-18 nh-mb-20"><i class="fas fa-network-wired nh-c-primary"></i> The <?= e($company['name']) ?> Interview Process</h2>
        <div class="grid grid-4 gap-3">
            <div class="nh-p-16 nh-bg-sec nh-b-border nh-br-12 nh-pos-rel">
                <div style="width:28px; height:28px; border-radius:50%; background:var(--primary); color:#fff; display:flex; align-items:center; justify-content:center; font-weight:700; font-size:13px; margin-bottom:10px">1</div>
                <div class="nh-fw-700 nh-fs-14 nh-c-text nh-mb-4">Online Test</div>
                <p class="nh-fs-12 nh-c-sec nh-m-0 nh-lh-15">Cognitive aptitude, verbal ability, and standard logic coding challenges.</p>
            </div>
            <div class="nh-p-16 nh-bg-sec nh-b-border nh-br-12">
                <div style="width:28px; height:28px; border-radius:50%; background:var(--primary); color:#fff; display:flex; align-items:center; justify-content:center; font-weight:700; font-size:13px; margin-bottom:10px">2</div>
                <div class="nh-fw-700 nh-fs-14 nh-c-text nh-mb-4">Technical Round</div>
                <p class="nh-fs-12 nh-c-sec nh-m-0 nh-lh-15">Deep-dive on CS fundamentals, database structures, coding, and projects.</p>
            </div>
            <div class="nh-p-16 nh-bg-sec nh-b-border nh-br-12">
                <div style="width:28px; height:28px; border-radius:50%; background:var(--primary); color:#fff; display:flex; align-items:center; justify-content:center; font-weight:700; font-size:13px; margin-bottom:10px">3</div>
                <div class="nh-fw-700 nh-fs-14 nh-c-text nh-mb-4">Managerial Round</div>
                <p class="nh-fs-12 nh-c-sec nh-m-0 nh-lh-15">Scenario-based questions, team fit, scalability analysis, and logic.</p>
            </div>
            <div class="nh-p-16 nh-bg-sec nh-b-border nh-br-12">
                <div style="width:28px; height:28px; border-radius:50%; background:var(--primary); color:#fff; display:flex; align-items:center; justify-content:center; font-weight:700; font-size:13px; margin-bottom:10px">4</div>
                <div class="nh-fw-700 nh-fs-14 nh-c-text nh-mb-4">HR Interview</div>
                <p class="nh-fs-12 nh-c-sec nh-m-0 nh-lh-15">Verification check, salary negotiation, shifts, and relocation fitment.</p>
            </div>
        </div>
    </div>

    <!-- Main Content Q&A and Sidebar Tips split -->
    <div class="grid responsive-split-sidebar" style="grid-template-columns: 2fr 1fr; gap:30px; margin-bottom:30px">
        <!-- Left Side: Expandable Questions Accordion -->
        <div>
            <div class="glass-card nh-p-24">
                <h2 class="nh-ff-heading nh-fs-18 nh-mb-20"><i class="far fa-comments nh-c-accent"></i> Top Interview Questions with Expert Answers</h2>
                
                <?php if ($questionsCount === 0): ?>
                    <!-- Fallback Seed Questions in case no records match in DB -->
                    <div class="nh-d-flex nh-flex-col nh-gap-16">
                        <div class="nh-p-16 nh-b-border nh-br-10">
                            <div class="nh-d-flex nh-gap-8 nh-mb-8">
                                <span class="badge-status info nh-fs-10">Technical</span>
                                <span class="badge-status success nh-fs-10">Easy</span>
                            </div>
                            <h3 class="nh-fw-700 nh-fs-14 nh-c-text nh-mb-8">Explain OOPs concepts with real-world examples.</h3>
                            <p class="nh-fs-13 nh-c-sec nh-lh-16">OOPs stands for Object-Oriented Programming. The four main pillars are:
1. Inheritance: Child inheriting traits from a parent (e.g. Car class extending Vehicle).
2. Polymorphism: Performing a single action in different ways (e.g., sound() method behaving differently in Dog vs Cat).
3. Encapsulation: Binding data and code together and hiding internal implementation.
4. Abstraction: Hiding complexity and showing only essential features.</p>
                        </div>
                        <div class="nh-p-16 nh-b-border nh-br-10">
                            <div class="nh-d-flex nh-gap-8 nh-mb-8">
                                <span class="badge-status warning nh-fs-10">HR / General</span>
                                <span class="badge-status success nh-fs-10">Easy</span>
                            </div>
                            <h3 class="nh-fw-700 nh-fs-14 nh-c-text nh-mb-8">Why do you want to join our organization?</h3>
                            <p class="nh-fs-13 nh-c-sec nh-lh-16">Highlight company achievements, global footprint, training programs (like TCS Ignite/iON), and stable career progression. Express eagerness to contribute your skills to high-impact projects.</p>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="nh-d-flex nh-flex-col nh-gap-16">
                        <!-- Technical group -->
                        <?php if (!empty($technical)): ?>
                        <div>
                            <h4 style="font-family:var(--font-heading); font-size:14px; color:var(--text-muted); text-transform:uppercase; margin-bottom:10px; border-bottom:1px solid rgba(255,255,255,0.03); padding-bottom:4px">Technical & Programming (<?= count($technical) ?>)</h4>
                            <?php foreach ($technical as $q): ?>
                            <details class="q-accordion-item nh-mb-8">
                                <summary class="q-accordion-summary"><?= e($q['question']) ?></summary>
                                <div class="q-accordion-content"><?= e($q['answer_hint']) ?></div>
                            </details>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>

                        <!-- Behavioral group -->
                        <?php if (!empty($behavioral)): ?>
                        <div class="nh-mt-14">
                            <h4 style="font-family:var(--font-heading); font-size:14px; color:var(--text-muted); text-transform:uppercase; margin-bottom:10px; border-bottom:1px solid rgba(255,255,255,0.03); padding-bottom:4px">Behavioral & Scenario (<?= count($behavioral) ?>)</h4>
                            <?php foreach ($behavioral as $q): ?>
                            <details class="q-accordion-item nh-mb-8">
                                <summary class="q-accordion-summary"><?= e($q['question']) ?></summary>
                                <div class="q-accordion-content"><?= e($q['answer_hint']) ?></div>
                            </details>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>

                        <!-- HR group -->
                        <?php if (!empty($hr)): ?>
                        <div class="nh-mt-14">
                            <h4 style="font-family:var(--font-heading); font-size:14px; color:var(--text-muted); text-transform:uppercase; margin-bottom:10px; border-bottom:1px solid rgba(255,255,255,0.03); padding-bottom:4px">HR & Alignment (<?= count($hr) ?>)</h4>
                            <?php foreach ($hr as $q): ?>
                            <details class="q-accordion-item nh-mb-8">
                                <summary class="q-accordion-summary"><?= e($q['question']) ?></summary>
                                <div class="q-accordion-content"><?= e($q['answer_hint']) ?></div>
                            </details>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Aptitude/Coding group -->
                        <?php if (!empty($aptitude)): ?>
                        <div class="nh-mt-14">
                            <h4 style="font-family:var(--font-heading); font-size:14px; color:var(--text-muted); text-transform:uppercase; margin-bottom:10px; border-bottom:1px solid rgba(255,255,255,0.03); padding-bottom:4px">Aptitude & Coding Tests (<?= count($aptitude) ?>)</h4>
                            <?php foreach ($aptitude as $q): ?>
                            <details class="q-accordion-item nh-mb-8">
                                <summary class="q-accordion-summary"><?= e($q['question']) ?></summary>
                                <div class="q-accordion-content"><?= e($q['answer_hint']) ?></div>
                            </details>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Right Side: Tips and Common Pitfalls -->
        <div>
            <!-- Prep Tips -->
            <div class="glass-card mb-4 nh-p-20">
                <h4 class="nh-ff-heading nh-mb-14 nh-fs-15"><i class="fas fa-lightbulb nh-c-warning"></i> Tips from Past Candidates</h4>
                <ul style="padding-left:16px; margin:0; font-size:12.5px; line-height:1.6; color:var(--text-secondary); display:flex; flex-direction:column; gap:8px">
                    <li>**Emphasize fundamentals:** Keep your syntax, algorithms, database joins, and normalization structures strong.</li>
                    <li>**Describe projects:** Be ready to draw block diagrams of your recent system architectures on a whiteboard.</li>
                    <li>**Communication:** Speak clearly. Interviewers heavily monitor how logically you break down code problems.</li>
                </ul>
            </div>

            <!-- Pitfalls -->
            <div class="glass-card mb-4" style="padding:20px; border-left:4px solid var(--danger)">
                <h4 class="nh-ff-heading nh-mb-14 nh-fs-15"><i class="fas fa-times-circle nh-c-danger"></i> Common Mistakes to Avoid</h4>
                <ul style="padding-left:16px; margin:0; font-size:12.5px; line-height:1.6; color:var(--text-secondary); display:flex; flex-direction:column; gap:8px">
                    <li>Not asking clarifying questions before starting to write coding tests.</li>
                    <li>Stumbling or showing hesitation when asked about project ownership details.</li>
                    <li>Stumbling on basic HR questions regarding location re-routing or shifts compatibility.</li>
                </ul>
            </div>
        </div>
    </div>

    <!-- Target Resume CTA Banner -->
    <div class="glass-card text-center" style="padding:40px; background:linear-gradient(135deg,rgba(108,99,255,0.05),rgba(0,217,165,0.05)); border:1px solid var(--border-color)">
        <h2 style="font-family:var(--font-heading); font-size:1.8rem; margin-bottom:10px; color:var(--text-primary)">Applying to <?= e($company['name']) ?>?</h2>
        <p class="nh-maxw-600" style="color:var(--text-secondary); margin:0 auto 20px; font-size:14px">Get your resume score checked and tailored for the job keywords to cross the ATS screening criteria easily.</p>
        <div class="nh-d-flex nh-jc-center nh-gap-12 nh-flex-wrap">
            <?php if (canViewSeekerCta()): ?>
            <a href="<?= url('/seeker/ai-tailor-wizard') ?>" class="btn btn-primary nh-fw-600"><i class="fas fa-wand-magic-sparkles"></i> Tailor Resume with AI</a>
            <?php endif; ?>
            <a href="<?= e(url('/jobs?company=' . urlencode($company['name']))) ?>" class="btn btn-secondary nh-fw-600">View Open Positions</a>
        </div>
    </div>
</div>
</div>
<div style="height:60px"></div>

<link rel="stylesheet" href="<?= asset('css/pages-interview-questions-company.css') ?>">
