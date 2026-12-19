<div style="padding-top:calc(var(--header-height) + 40px)">
<div class="container container-narrow">
    <a href="<?= url('/tools') ?>" class="auth-back mb-2 nh-d-iflex nh-ai-center nh-gap-8"><i class="fas fa-arrow-left"></i> Back to Tools</a>
    
    <div class="glass-card fade-in-up" style="padding:40px; margin-bottom:30px">
        <div class="nh-d-flex nh-ai-center nh-gap-20 nh-mb-24">
            <div style="width:70px; height:70px; border-radius:18px; background:linear-gradient(135deg,#0077b5,#005c8d); display:flex; align-items:center; justify-content:center; box-shadow:0 8px 25px rgba(0,119,181,0.3)">
                <i class="fab fa-linkedin" style="font-size:32px; color:#fff"></i>
            </div>
            <div>
                <h1 class="nh-ff-heading nh-fs-2r nh-mb-4">LinkedIn Profile Optimizer & AI Review</h1>
                <p class="nh-c-sec nh-m-0">Review your headline, summary, and keywords. Maximize search visibility to recruiters.</p>
            </div>
        </div>

        <div style="text-align:left; margin-bottom:30px">
            <div class="form-group">
                <label for="profileText" class="nh-fw-700 nh-fs-14 nh-mb-8 nh-d-block">📝 Paste Your Headline & About Summary Content</label>
                <textarea id="profileText" class="form-control" style="height:180px; font-size:14px; line-height:1.6; border-radius:10px" placeholder="Paste your current LinkedIn headline and 'About' summary description here to analyze compatibility..."></textarea>
            </div>
            
            <button type="button" class="btn btn-primary btn-block btn-lg nh-mt-16 nh-br-10 nh-fw-600" data-csp-click="runLinkedinAnalysis" id="analyzeBtn">
                <i class="fas fa-magic"></i> Analyze & Optimize Profile
            </button>
        </div>

        <!-- Loading state -->
        <div id="loadingState" style="display:none; text-align:center; padding:40px 0">
            <div class="spinner-border" style="width:3rem; height:3rem; border:4px solid rgba(255,255,255,0.1); border-top-color:var(--primary); border-radius:50%; animation:spin 1s linear infinite; margin:0 auto 16px"></div>
            <h2 style="color:var(--text-primary); font-size:1.1rem">Analyzing profile keywords...</h2>
            <p class="nh-c-muted nh-fs-13">Evaluating headline structure, vocabulary impact, and SEO score.</p>
        </div>

        <!-- Result Content -->
        <div id="optimizerResult" style="display:none; text-align:left; border-top:1px solid var(--border-color); padding-top:30px; animation:fadeIn 0.4s">
            <div class="grid grid-2 gap-4" style="margin-bottom:30px">
                <!-- Score Card -->
                <div class="glass-card text-center nh-p-24 nh-d-flex nh-flex-col nh-ai-center nh-jc-center">
                    <div class="nh-pos-rel nh-square-130 nh-br-50 nh-bg-sec nh-d-flex nh-ai-center nh-jc-center nh-mb-14" style="border:8px solid var(--border-color);" id="scoreWrapper">
                        <span class="nh-fs-36 nh-fw-800 nh-ff-heading" id="scoreValue">0%</span>
                    </div>
                    <h2 class="nh-ff-heading nh-mb-4 nh-fs-18">Optimization Score</h2>
                    <p class="nh-c-muted nh-fs-125 nh-m-0">Based on word count, action verbs, and keyword density.</p>
                </div>

                <!-- Fast Info checklist -->
                <div>
                    <h2 class="nh-ff-heading nh-mb-16 nh-fs-18">Detected Core Skills</h2>
                    <div class="nh-d-flex nh-flex-wrap nh-gap-8 nh-mb-20" id="detectedSkills">
                        <!-- Loaded dynamically -->
                    </div>
                    
                    <div style="padding:14px; background:rgba(0,119,181,0.05); border:1px dashed rgba(0,119,181,0.2); border-radius:10px; display:flex; gap:12px">
                        <i class="fas fa-info-circle" style="color:#0077b5; font-size:18px; margin-top:2px"></i>
                        <p class="nh-fs-125 nh-lh-15 nh-c-sec nh-m-0">Optimizing LinkedIn headlines with specialized tech skills can increase your profiling views by up to <strong>40%</strong> in recruiter searches.</p>
                    </div>
                </div>
            </div>

            <!-- Optimization Checklist -->
            <div class="glass-card" style="padding:20px; margin-bottom:30px">
                <h3 class="nh-ff-heading nh-mb-14 nh-fs-16"><i class="fas fa-tasks nh-c-accent"></i> Recommendations & Warnings</h3>
                <div id="recommendationsList" class="nh-d-flex nh-flex-col nh-gap-12">
                    <!-- Loaded dynamically -->
                </div>
            </div>

            <!-- Copy suggestions row -->
            <div class="grid grid-2 gap-4">
                <!-- Optimized summary -->
                <div class="glass-card nh-p-24 nh-d-flex nh-flex-col nh-jc-between">
                    <div>
                        <h3 class="nh-ff-heading nh-mb-12 nh-fs-16"><i class="far fa-file-alt nh-c-primary"></i> Optimized About Summary</h3>
                        <p style="font-size:13.5px; line-height:1.6; color:var(--text-secondary); white-space:pre-wrap; margin-bottom:16px" id="optimizedSummary">
                            <!-- Loaded dynamically -->
                        </p>
                    </div>
                    <button type="button" class="btn btn-secondary btn-block btn-sm" data-csp-click="copyText" data-csp-arg0="optimizedSummary"><i class="far fa-copy"></i> Copy Summary</button>
                </div>

                <!-- Headline ideas -->
                <div class="glass-card nh-p-24 nh-d-flex nh-flex-col nh-jc-between">
                    <div>
                        <h3 class="nh-ff-heading nh-mb-12 nh-fs-16"><i class="fas fa-heading nh-c-success"></i> Suggested SEO Headlines</h3>
                        <div class="nh-d-flex nh-flex-col nh-gap-12 nh-mb-16" id="suggestedHeadlines">
                            <!-- Loaded dynamically -->
                        </div>
                    </div>
                    <p class="nh-fs-11 nh-c-muted nh-ta-center nh-m-0">Click on any headline above to copy it instantly.</p>
                </div>
            </div>
        </div>
    </div>
</div>
</div>
<div style="height:60px"></div>

<link rel="stylesheet" href="<?= asset('css/tools/linkedin-optimizer.css') ?>">

<script nonce="<?= cspNonce() ?>">
function runLinkedinAnalysis() {
    const text = document.getElementById('profileText').value.trim();
    if (!text) {
        alert('Please paste some LinkedIn profile or summary text first.');
        return;
    }

    const btn = document.getElementById('analyzeBtn');
    const loading = document.getElementById('loadingState');
    const result = document.getElementById('optimizerResult');

    btn.disabled = true;
    loading.style.display = 'block';
    result.style.display = 'none';

    // Call Controller endpoint
    fetch('<?= url('/api/v1/tools/linkedin-optimizer/analyze') ?>', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: new URLSearchParams({
            'profile_text': text,
            '<?= CSRF_TOKEN_NAME ?>': '<?= csrf_token() ?>'
        })
    })
    .then(res => {
        if (!res.ok) throw new Error('Analysis request failed.');
        return res.json();
    })
    .then(data => {
        loading.style.display = 'none';
        btn.disabled = false;
        
        // Render Score
        document.getElementById('scoreValue').textContent = data.score + '%';
        const scoreWrapper = document.getElementById('scoreWrapper');
        const color = data.score >= 75 ? 'var(--accent)' : data.score >= 45 ? 'var(--warning)' : 'var(--danger)';
        scoreWrapper.style.borderColor = color;
        document.getElementById('scoreValue').style.color = color;

        // Render detected skills
        const skillsDiv = document.getElementById('detectedSkills');
        skillsDiv.textContent = '';
        data.technical_skills.forEach(s => {
            const pill = document.createElement('span');
            pill.style.cssText = 'background:rgba(108,99,255,0.1); color:var(--primary-light); padding:4px 10px; border-radius:6px; font-size:12px; font-weight:600; display:inline-flex; align-items:center; gap:5px;';
            const icon = document.createElement('i');
            icon.className = 'fas fa-tag';
            pill.appendChild(icon);
            pill.appendChild(document.createTextNode(' ' + String(s)));
            skillsDiv.appendChild(pill);
        });
        if (data.technical_skills.length === 0) {
            skillsDiv.innerHTML = '<span style="color:var(--text-muted); font-size:13px">No technical skills detected.</span>';
        }

        // Render Recommendations
        const recList = document.getElementById('recommendationsList');
        recList.innerHTML = '';
        data.recommendations.forEach(r => {
            const row = document.createElement('div');
            row.style.cssText = 'display:flex; gap:10px; align-items:start; font-size:13.5px';
            row.innerHTML = `<span style="color:var(--warning)"><i class="fas fa-exclamation-triangle"></i></span>`;
            const textSpan = document.createElement('span');
            textSpan.style.cssText = 'color:var(--text-secondary); line-height:1.4';
            textSpan.textContent = r;
            row.appendChild(textSpan);
            recList.appendChild(row);
        });

        // Render Summary Recommendation
        document.getElementById('optimizedSummary').textContent = data.optimized_summary;

        // Render Suggested Headlines
        const headlinesDiv = document.getElementById('suggestedHeadlines');
        headlinesDiv.innerHTML = '';
        data.headline_suggestions.forEach(h => {
            const hDiv = document.createElement('div');
            hDiv.className = 'headline-row';
            hDiv.onclick = function() { copyTextDirect(this); };
            hDiv.title = 'Click to copy';
            hDiv.textContent = h;
            headlinesDiv.appendChild(hDiv);
        });

        result.style.display = 'block';
    })
    .catch(err => {
        loading.style.display = 'none';
        btn.disabled = false;
        alert(err.message);
    });
}

function copyText(elementId) {
    const text = document.getElementById(elementId).textContent;
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(() => {
            showOptimizerToast('Text copied to clipboard!');
        }).catch(() => {
            showOptimizerToast('Could not copy automatically. Please copy manually.');
        });
    }
}

function copyTextDirect(el) {
    const text = el.textContent;
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(() => {
            showOptimizerToast('Headline copied to clipboard!');
        }).catch(() => {
            showOptimizerToast('Could not copy automatically. Please copy manually.');
        });
    }
}

function showOptimizerToast(msg) {
    const t = document.createElement('div');
    t.textContent = msg;
    t.style.cssText = 'position:fixed;bottom:24px;right:24px;background:var(--accent);color:#000;padding:12px 20px;border-radius:12px;font-weight:600;z-index:99999;animation:fadeIn 0.3s';
    document.body.appendChild(t);
    setTimeout(()=>t.remove(), 2500);
}
if (window.NexHireActions) {
    window.NexHireActions.register({
        runLinkedinAnalysis: runLinkedinAnalysis,
        copyText: copyText
    });
}
</script>
