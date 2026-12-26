<div class="dashboard-header" style="margin-bottom:30px">
    <div>
        <h1 class="nh-ff-heading nh-fs-2r nh-mb-6">AI Career Suite</h1>
        <p class="nh-c-sec">Optimize your applications, analyze technical skill gaps, and prepare for interviews with next-gen AI heuristics.</p>
    </div>
</div>

<div class="grid grid-3 gap-3" style="margin-bottom:30px">
    <!-- Profile Completion Card -->
    <div class="glass-card text-center nh-p-24 nh-pos-rel nh-ov-hidden">
        <div class="nh-square-100 nh-pe-none" style="position:absolute; top:-20px; right:-20px; background:radial-gradient(circle, rgba(108, 99, 255, 0.15) 0%, transparent 70%);"></div>
        <h3 style="font-size:15px; text-transform:uppercase; letter-spacing:1px; color:var(--text-secondary); margin-bottom:15px">Profile Completion</h3>
        <div class="progress-ring-container" style="display:inline-flex; align-items:center; justify-content:center; position:relative; margin-bottom:15px">
            <!-- Simulated circular loader or bar -->
            <div class="nh-fs-2r nh-fw-800 nh-c-primary"><?= (int)$completion ?>%</div>
        </div>
        <div class="progress-bar" style="background:var(--bg-input); border:1px solid var(--border-color); height:8px; border-radius:10px; overflow:hidden; margin-bottom:10px">
            <div style="width:<?= (int)$completion ?>%; height:100%; background:linear-gradient(90deg, var(--primary), var(--accent))"></div>
        </div>
        <p class="nh-fs-12 nh-c-muted">Complete education, skills, and experience to hit 100%.</p>
    </div>

    <!-- Resume ATS Match Card -->
    <div class="glass-card text-center nh-p-24 nh-pos-rel nh-ov-hidden">
        <div class="nh-square-100 nh-pe-none" style="position:absolute; top:-20px; right:-20px; background:radial-gradient(circle, rgba(0, 217, 165, 0.15) 0%, transparent 70%);"></div>
        <h3 style="font-size:15px; text-transform:uppercase; letter-spacing:1px; color:var(--text-secondary); margin-bottom:15px">Average ATS Compatibility</h3>
        <?php $hasAtsData = !empty($atsAnalysis); $displayAts = $hasAtsData ? ((int)($avgAtsScore ?? 0) . '%') : 'N/A'; ?>
        <div style="font-size:3rem; font-weight:800; color:<?= ($avgAtsScore ?? 0) >= 70 ? 'var(--badge-success-text, #065F46)' : 'var(--badge-warning-text, #92400E)' ?>; margin:10px 0"><?= e($displayAts) ?></div>
        <div class="flex justify-center gap-1 nh-mb-12">
            <span class="premium-pill" style="font-size:10px; padding:2px 8px; background:rgba(0, 217, 165, 0.1); border:1px solid rgba(0, 217, 165, 0.2); color:var(--badge-success-text, #065F46)"><?= $hasAtsData ? (($avgAtsScore ?? 0) >= 75 ? 'ATS Optimized' : 'Needs Skills') : 'No Active Jobs' ?></span>
        </div>
        <p class="nh-fs-12 nh-c-muted">Average keyword and profile alignment across <?= count($atsAnalysis ?? []) ?> active listings.</p>
    </div>

    <!-- Quick Tools Card -->
    <div class="glass-card nh-p-24">
        <h3 style="font-size:15px; text-transform:uppercase; letter-spacing:1px; color:var(--text-secondary); margin-bottom:15px">Quick Actions</h3>
        <ul class="nh-list-none nh-p-0 nh-m-0">
            <li class="nh-mb-12"><a href="<?= url('/seeker/resume-builder') ?>" class="btn btn-outline btn-block btn-sm nh-ta-left nh-jc-between"><span class="nh-c-text"><i class="fas fa-file-invoice nh-mr-8 nh-c-primary"></i> ATS Resume Builder</span> <i class="fas fa-chevron-right nh-fs-10"></i></a></li>
            <li><a href="<?= url('/jobs') ?>" class="btn btn-outline btn-block btn-sm nh-ta-left nh-jc-between"><span class="nh-c-text"><i class="fas fa-briefcase nh-mr-8 nh-c-accent"></i> Find Tech Jobs</span> <i class="fas fa-chevron-right nh-fs-10"></i></a></li>
        </ul>
    </div>
</div>

<div class="glass-card" style="padding:0; overflow:hidden; margin-bottom:40px">
    <!-- Tabs Header -->
    <div class="nh-d-flex nh-bb-border nh-bg-glass nh-flex-wrap">
        <button type="button" class="ai-tab-btn active" data-csp-click="switchAITab" data-csp-arg0="ats" style="flex:1 1 160px; min-height:44px; padding:14px 16px; background:transparent; border:none; color:var(--text-primary); font-family:var(--font-heading); font-size:15px; font-weight:600; cursor:pointer; transition:0.3s; border-bottom:2px solid transparent">
            <i class="fas fa-spider nh-mr-8 nh-c-primary"></i> ATS Scanner & Skill Gaps
        </button>
        <button type="button" class="ai-tab-btn" data-csp-click="switchAITab" data-csp-arg0="cover" style="flex:1 1 160px; min-height:44px; padding:14px 16px; background:transparent; border:none; color:var(--text-secondary); font-family:var(--font-heading); font-size:15px; font-weight:600; cursor:pointer; transition:0.3s; border-bottom:2px solid transparent">
            <i class="fas fa-file-signature nh-mr-8 nh-c-accent"></i> AI Cover Letter
        </button>
        <button type="button" class="ai-tab-btn" data-csp-click="switchAITab" data-csp-arg0="tailor" style="flex:1 1 160px; min-height:44px; padding:14px 16px; background:transparent; border:none; color:var(--text-secondary); font-family:var(--font-heading); font-size:15px; font-weight:600; cursor:pointer; transition:0.3s; border-bottom:2px solid transparent">
            <i class="fas fa-magic nh-mr-8 nh-c-warning"></i> Resume Tailoring
        </button>
        <button type="button" class="ai-tab-btn" data-csp-click="switchAITab" data-csp-arg0="prep" style="flex:1 1 160px; min-height:44px; padding:14px 16px; background:transparent; border:none; color:var(--text-secondary); font-family:var(--font-heading); font-size:15px; font-weight:600; cursor:pointer; transition:0.3s; border-bottom:2px solid transparent">
            <i class="fas fa-microphone-alt nh-mr-8 nh-c-danger"></i> Interview Practice
        </button>
    </div>

    <!-- Tab Contents -->
    <div style="padding:30px">
        <!-- 1. ATS & SKILL GAPS -->
        <div id="ai-tab-ats" class="ai-tab-content active">
            <h3 class="nh-mb-10 nh-ff-heading">Job Matching & Keyword Analysis</h3>
            <p class="nh-c-muted nh-fs-14 nh-mb-24">Compare your active profile skills with registered system openings to locate qualification gaps.</p>
            
            <div class="grid grid-2 gap-3">
                <?php foreach (array_slice($atsAnalysis, 0, 4) as $item): ?>
                <div class="glass-card" style="padding:20px; border:1px solid rgba(255,255,255,0.04)">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:15px">
                        <div>
                            <h4 class="nh-fs-16 nh-c-text nh-m-0"><?= e($item['job']['title']) ?></h4>
                            <span class="nh-fs-12 nh-c-sec"><?= e($item['job']['company_name']) ?></span>
                        </div>
                        <div style="font-size:18px; font-weight:800; color:<?= $item['score'] >= 80 ? 'var(--badge-success-text, #065F46)' : 'var(--badge-warning-text, #92400E)' ?>">
                            <?= (int)$item['score'] ?>% Match
                        </div>
                    </div>
                    
                    <div class="nh-mb-12">
                        <div class="nh-fs-12 nh-c-muted nh-mb-6">Matched Keywords</div>
                        <div class="flex flex-wrap gap-1">
                            <?php foreach ($item['matched'] as $s): ?>
                            <span class="premium-pill" style="font-size:10px; padding:2px 8px; background:rgba(0, 217, 165, 0.06); border:1px solid rgba(0, 217, 165, 0.15); color:var(--badge-success-text, #065F46)"><?= e($s) ?></span>
                            <?php endforeach; ?>
                            <?php if (empty($item['matched'])): ?>
                            <span class="nh-fs-11 nh-c-muted">None matched yet</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div>
                        <div class="nh-fs-12 nh-c-muted nh-mb-6">Suggested Additions (Skill Gaps)</div>
                        <div class="flex flex-wrap gap-1">
                            <?php foreach ($item['missing'] as $s): ?>
                            <span class="premium-pill" style="font-size:10px; padding:2px 8px; background:rgba(239, 68, 68, 0.06); border:1px solid rgba(239, 68, 68, 0.15); color:var(--badge-danger-text, #B91C1C)">Learn <?= e($s) ?></span>
                            <?php endforeach; ?>
                            <?php if (empty($item['missing'])): ?>
                            <span class="premium-pill" style="font-size:10px; padding:2px 8px; background:rgba(0, 217, 165, 0.06); border:1px solid rgba(0, 217, 165, 0.15); color:var(--badge-success-text, #065F46)">100% matched!</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- 2. AI COVER LETTER -->
        <div id="ai-tab-cover" class="ai-tab-content" style="display:none">
            <div class="grid grid-2 gap-4">
                <div>
                    <h3 class="nh-mb-10 nh-ff-heading">AI Cover Letter Generator</h3>
                    <p class="nh-c-muted nh-fs-14 nh-mb-20">Fill in the fields below, and the AI agent will draft a custom cover letter matching your professional experience.</p>
                    
                    <form id="coverLetterForm" data-csp-submit="triggerCoverLetter" data-csp-prevent="1">
                        <div class="form-group">
                            <label for="targetJobTitle">Target Job Title</label>
                            <input type="text" id="targetJobTitle" class="form-control" placeholder="e.g. PHP Developer" required>
                        </div>
                        <div class="form-group">
                            <label for="targetCompanyName">Company Name</label>
                            <input type="text" id="targetCompanyName" class="form-control" placeholder="e.g. Acme Corp" required>
                        </div>
                        <div class="form-group">
                            <label for="targetSkills">Your Core Skills</label>
                            <?php $prefSkillsText = implode(', ', array_filter(array_map(fn($s) => trim((string)($s['skill_name'] ?? '')), $skills ?? []))); ?>
                            <input type="text" id="targetSkills" class="form-control" value="<?= e($prefSkillsText) ?>" placeholder="e.g. PHP, JavaScript, SQL">
                        </div>
                        <div class="form-group">
                            <label for="targetExperience">Experience Duration</label>
                            <?php
                                $prefExpVal = '';
                                if (isset($profile['total_experience_years']) && $profile['total_experience_years'] !== null) {
                                    $expF = (float)$profile['total_experience_years'];
                                    $prefExpVal = $expF <= 0.0 ? 'Fresher (0 years)' : (rtrim(rtrim(number_format($expF, 1), '0'), '.') . ' years');
                                }
                            ?>
                            <input type="text" id="targetExperience" class="form-control" value="<?= e($prefExpVal) ?>" placeholder="e.g. Fresher (0 years) or 3 years">
                        </div>
                        <button type="submit" class="btn btn-primary btn-block" style="min-height:44px;"><i class="fas fa-wand-magic-sparkles"></i> Generate Cover Letter</button>
                    </form>
                </div>
                
                <div>
                    <label for="coverLetterResult" class="nh-ff-heading nh-d-block nh-mb-10">Generated Output</label>
                    <textarea id="coverLetterResult" class="form-control" style="height:310px; font-family:monospace; font-size:13px; line-height:1.6; background:var(--bg-input); border:1px solid var(--border-color)" placeholder="Your generated cover letter will appear here..."></textarea>
                    <div class="nh-mt-10 nh-d-flex nh-jc-end nh-gap-8 nh-flex-wrap">
                        <button type="button" class="btn btn-secondary btn-sm" style="min-height:44px;" data-csp-click="copyText" data-csp-arg0="coverLetterResult" data-csp-arg1-type="this"><i class="far fa-copy"></i> <span>Copy Output</span></button>
                        <button type="button" class="btn btn-primary btn-sm" style="min-height:44px;" data-csp-click="downloadCoverLetterPDF"><i class="fas fa-file-pdf"></i> Download PDF</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- 3. RESUME TAILORING -->
        <div id="ai-tab-tailor" class="ai-tab-content" style="display:none">
            <div class="grid grid-2 gap-4">
                <div>
                    <h3 class="nh-mb-10 nh-ff-heading">Resume optimization (ATS Scan)</h3>
                    <p class="nh-c-muted nh-fs-14 nh-mb-20">Paste the targeted Job Description below. AI will scan for missing ATS keywords and suggest changes to your Profile Summary.</p>
                    
                    <form id="tailorForm" data-csp-submit="triggerTailor" data-csp-prevent="1">
                        <div class="form-group">
                            <label for="tailorJobTitle">Job Title</label>
                            <input type="text" id="tailorJobTitle" class="form-control" placeholder="e.g. Lead Developer" required>
                        </div>
                        <div class="form-group">
                            <label for="tailorDesc">Job Description</label>
                            <textarea id="tailorDesc" class="form-control" style="height:150px" placeholder="Paste the job requirements description here..." required></textarea>
                        </div>
                        <button type="submit" class="btn btn-warning btn-block" style="color:#0f172a; min-height:44px;"><i class="fas fa-magic"></i> Tailor My Resume</button>
                    </form>
                </div>
                
                <div>
                    <label for="tailorSummaryResult" class="nh-ff-heading nh-d-block nh-mb-10">ATS Keyword Match & Optimized Profile Summary</label>
                    <div class="glass-card" style="padding:15px; margin-bottom:15px; background:var(--bg-glass); border:1px solid var(--border-color)">
                        <h5 class="nh-fs-13 nh-tt-upper nh-mb-8" style="color:#047857;">Suggested Keywords</h5>
                        <div id="tailorKeywords" class="flex flex-wrap gap-1 nh-fs-12 nh-c-sec">
                            <span class="nh-c-muted">Keywords will be recommended upon scan.</span>
                        </div>
                    </div>
                    
                    <textarea id="tailorSummaryResult" class="form-control" style="height:120px; font-size:13px; line-height:1.5" placeholder="Your tailored profile summary recommendation will appear here..."></textarea>
                    <div class="nh-mt-10 nh-d-flex nh-jc-end">
                        <button type="button" class="btn btn-secondary btn-sm" style="min-height:44px;" data-csp-click="copyText" data-csp-arg0="tailorSummaryResult" data-csp-arg1-type="this"><i class="far fa-copy"></i> <span>Copy Summary</span></button>
                    </div>
                </div>
            </div>
        </div>

        <!-- 4. INTERVIEW PREP -->
        <div id="ai-tab-prep" class="ai-tab-content" style="display:none">
            <h3 class="nh-mb-10 nh-ff-heading">Mock Practice Interview Prep</h3>
            <p class="nh-c-muted nh-fs-14 nh-mb-20">Select your career domain to generate specialized practice questions.</p>
            
            <div style="display:flex; gap:12px; margin-bottom:30px; flex-wrap:wrap; align-items:flex-end;">
                <div>
                    <label for="prepCategory" class="sr-only">Career Domain</label>
                    <select id="prepCategory" aria-label="Career Domain" class="form-control nh-maxw-300" style="min-height:44px;">
                        <?php if (!empty($categories)): ?>
                            <?php foreach ($categories as $catOpt): ?>
                                <option value="<?= e($catOpt['name']) ?>" <?= ($primaryCategoryName ?? '') === $catOpt['name'] ? 'selected' : '' ?>><?= e($catOpt['name']) ?></option>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <option value="Information Technology">Information Technology</option>
                            <option value="Design">Design &amp; UI/UX</option>
                            <option value="Marketing &amp; Sales">Marketing &amp; Sales</option>
                            <option value="HR &amp; Management">HR &amp; Management</option>
                        <?php endif; ?>
                    </select>
                </div>
                <button type="button" class="btn btn-danger" style="min-height:44px;" data-csp-click="triggerPrep"><i class="fas fa-paper-plane"></i> Generate Prep Questions</button>
            </div>
            
            <div id="prepResultContainer" class="stagger-children">
                <!-- Interview cards injected dynamically -->
                <div class="glass-card text-center" style="padding:40px; color:var(--text-muted)">
                    <i class="fas fa-comments-dollar" style="font-size:3rem; color:var(--border-color); margin-bottom:15px"></i>
                    <p>Select your category above and click Generate to start your mock practice prep.</p>
                </div>
            </div>
        </div>
    </div>
</div>


<script nonce="<?= cspNonce() ?>">
function escapeHtml(text) {
    return String(text || '')
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#039;");
}

function switchAITab(tab) {
    document.querySelectorAll('.ai-tab-btn').forEach(btn => {
        btn.classList.remove('active');
        btn.style.color = 'var(--text-secondary)';
    });
    document.querySelectorAll('.ai-tab-content').forEach(cnt => cnt.style.display = 'none');
    const activeBtn = document.querySelector('.ai-tab-btn[data-csp-arg0="' + tab + '"]');
    if (activeBtn) {
        activeBtn.classList.add('active');
        activeBtn.style.color = 'var(--text-primary)';
    }
    const tabPanel = document.getElementById('ai-tab-' + tab);
    if (tabPanel) {
        tabPanel.style.display = 'block';
    }
}

function copyText(elementId, btn) {
    const el = document.getElementById(elementId);
    if (!el) return;
    const text = el.value !== undefined ? el.value : el.innerText;
    const fallbackTarget = (typeof event !== 'undefined' && event && event.target) ? event.target : null;
    window.copyToClipboard(text, btn || fallbackTarget, { successMessage: 'Copied to clipboard!' });
}

function triggerCoverLetter() {
    const btn = ((typeof event !== 'undefined' && event && event.submitter) ? event.submitter : null) || document.querySelector('#coverLetterForm button[type="submit"]');
    if (!btn) return;
    const origText = btn.innerHTML;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Generating...';
    btn.disabled = true;
    
    const fd = new FormData();
    fd.append('job_title', document.getElementById('targetJobTitle').value);
    fd.append('company_name', document.getElementById('targetCompanyName').value);
    fd.append('skills', document.getElementById('targetSkills').value);
    fd.append('experience', document.getElementById('targetExperience').value);
    
    fetch('<?= url('/api/v1/seeker/ai-tools/generate-cover-letter') ?>', {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: fd
    })
    .then(r => r.json())
    .then(res => {
        btn.innerHTML = origText;
        btn.disabled = false;
        if (res.success) {
            document.getElementById('coverLetterResult').value = res.cover_letter;
            if (typeof window.showToast === 'function') {
                window.showToast('Cover letter generated successfully!', 'success');
            }
        } else {
            const errMsg = res.error || 'Failed to generate cover letter. Please try again.';
            if (typeof window.showToast === 'function') {
                window.showToast(errMsg, 'error');
            } else {
                alert(errMsg);
            }
        }
    })
    .catch(() => {
        btn.innerHTML = origText;
        btn.disabled = false;
        if (typeof window.showToast === 'function') {
            window.showToast('Network error while generating cover letter. Please try again.', 'error');
        }
    });
}

function triggerTailor() {
    const btn = ((typeof event !== 'undefined' && event && event.submitter) ? event.submitter : null) || document.querySelector('#tailorForm button[type="submit"]');
    if (!btn) return;
    const origText = btn.innerHTML;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Tailoring...';
    btn.disabled = true;
    
    const fd = new FormData();
    fd.append('job_title', document.getElementById('tailorJobTitle').value);
    fd.append('job_desc', document.getElementById('tailorDesc').value);
    
    fetch('<?= url('/api/v1/seeker/ai-tools/tailor-resume') ?>', {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: fd
    })
    .then(r => r.json())
    .then(res => {
        btn.innerHTML = origText;
        btn.disabled = false;
        if (res.success) {
            document.getElementById('tailorSummaryResult').value = res.tailored_summary;
            
            // Render keywords safely
            const kwContainer = document.getElementById('tailorKeywords');
            kwContainer.innerHTML = '';
            const suggestions = (res.suggestions && typeof res.suggestions === 'object') ? res.suggestions : {};
            const verbs = Array.isArray(suggestions['Action Verbs to Include']) ? suggestions['Action Verbs to Include'] : [];
            const techs = Array.isArray(suggestions['Technical Keywords']) ? suggestions['Technical Keywords'] : [];

            verbs.forEach(verb => {
                kwContainer.innerHTML += `<span class="premium-pill" style="font-size:10px; padding:2px 8px; background:rgba(108, 99, 255, 0.08); border:1px solid rgba(108, 99, 255, 0.2); color:var(--primary)">${escapeHtml(verb)}</span>`;
            });
            techs.forEach(tech => {
                kwContainer.innerHTML += `<span class="premium-pill" style="font-size:10px; padding:2px 8px; background:rgba(4, 120, 87, 0.08); border:1px solid rgba(4, 120, 87, 0.25); color:#047857">${escapeHtml(tech)}</span>`;
            });
            if (typeof window.showToast === 'function') {
                window.showToast('Resume summary tailored successfully!', 'success');
            }
        } else {
            const errMsg = res.error || 'Failed to tailor resume. Please try again.';
            if (typeof window.showToast === 'function') {
                window.showToast(errMsg, 'error');
            } else {
                alert(errMsg);
            }
        }
    })
    .catch(() => {
        btn.innerHTML = origText;
        btn.disabled = false;
        if (typeof window.showToast === 'function') {
            window.showToast('Network error while tailoring resume. Please try again.', 'error');
        }
    });
}

function triggerPrep() {
    const btn = ((typeof event !== 'undefined' && event && event.currentTarget) ? event.currentTarget : null) || document.querySelector('#ai-tab-prep button[data-csp-click="triggerPrep"]');
    if (!btn) return;
    const origText = btn.innerHTML;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Loading...';
    btn.disabled = true;
    
    const category = document.getElementById('prepCategory').value;
    const fd = new FormData();
    fd.append('category', category);
    
    fetch('<?= url('/api/v1/seeker/ai-tools/generate-interview-prep') ?>', {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: fd
    })
    .then(r => r.json())
    .then(res => {
        btn.innerHTML = origText;
        btn.disabled = false;
        if (res.success && res.questions) {
            const container = document.getElementById('prepResultContainer');
            container.innerHTML = '';
            
            res.questions.forEach((q, idx) => {
                const safeType = escapeHtml(q.type || 'General');
                const safeColor = (q.type === 'Technical') ? 'var(--primary)' : 'var(--accent)';
                container.innerHTML += `
                    <div class="glass-card" style="padding:18px; margin-bottom:12px; border-left:4px solid ${safeColor}">
                        <div style="display:flex; justify-content:space-between; margin-bottom:8px">
                            <span style="font-size:11px; text-transform:uppercase; font-weight:700; color:${safeColor}">${safeType} Question</span>
                            <span style="font-size:11px; color:var(--text-muted)">Q${idx+1}</span>
                        </div>
                        <h4 style="font-size:15px; color:var(--text-primary); line-height:1.4; margin:0">${escapeHtml(q.q)}</h4>
                    </div>
                `;
            });
            if (typeof window.showToast === 'function') {
                window.showToast('Interview prep questions generated!', 'success');
            }
        } else {
            const errMsg = res.error || 'Failed to generate prep questions. Please try again.';
            if (typeof window.showToast === 'function') {
                window.showToast(errMsg, 'error');
            } else {
                alert(errMsg);
            }
        }
    })
    .catch(() => {
        btn.innerHTML = origText;
        btn.disabled = false;
        if (typeof window.showToast === 'function') {
            window.showToast('Network error while generating prep questions. Please try again.', 'error');
        }
    });
}

function downloadCoverLetterPDF() {
    const text = document.getElementById('coverLetterResult').value;
    if (!text || !text.trim()) {
        alert('Please generate a cover letter first.');
        return;
    }
    const printWindow = window.open('', '_blank', 'width=800,height=900');
    printWindow.document.open();
    printWindow.document.write(`
        <!DOCTYPE html>
        <html>
        <head>
            <title>Cover Letter</title>
            
        </head>
        <body>
            <div class="content">${escapeHtml(text)}</div>
            <script nonce="<?= cspNonce() ?>">
                window.onload = function() {
                    window.print();
                    setTimeout(function() { window.close(); }, 500);
                };
                function escapeHtml(text) {
                    return text
                        .replace(/&/g, "&amp;")
                        .replace(/</g, "&lt;")
                        .replace(/>/g, "&gt;")
                        .replace(/"/g, "&quot;")
                        .replace(/'/g, "&#039;");
                }
            <\/script>
        </body>
        </html>
    `);
    printWindow.document.close();
}
if (window.NexHireActions) {
    window.NexHireActions.register({
        switchAITab: switchAITab,
        triggerCoverLetter: triggerCoverLetter,
        copyText: copyText,
        downloadCoverLetterPDF: downloadCoverLetterPDF,
        triggerTailor: triggerTailor,
        triggerPrep: triggerPrep
    });
}
</script>
