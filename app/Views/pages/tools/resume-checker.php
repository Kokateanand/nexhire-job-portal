<div style="padding-top:calc(var(--header-height) + 30px); padding-bottom:60px">
<div class="container container-medium">
    
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-20 nh-flex-wrap nh-gap-10">
        <a href="<?= url('/tools') ?>" class="auth-back nh-d-iflex nh-ai-center nh-gap-8 nh-td-none nh-c-sec nh-fs-14 nh-fw-600">
            <i class="fas fa-arrow-left"></i> Back to Tools
        </a>
        <div style="display:inline-flex; align-items:center; gap:8px; background:rgba(0,217,165,0.1); border:1px solid rgba(0,217,165,0.25); color:var(--badge-success-text, #065F46); padding:6px 14px; border-radius:30px; font-size:12px; font-weight:600">
            <i class="fas fa-check-double"></i> AI & Heuristic ATS Scoring Engine · Industry Keyword Matching
        </div>
    </div>
    
    <!-- Header -->
    <div class="nh-maxw-760" style="text-align:center; margin:0 auto 35px">
        <div style="width:72px; height:72px; border-radius:20px; background:linear-gradient(135deg,#00d9a5,#007d5f); display:flex; align-items:center; justify-content:center; margin:0 auto 18px; box-shadow:0 10px 25px rgba(0,217,165,0.3)">
            <i class="fas fa-file-contract" style="font-size:34px; color:#fff"></i>
        </div>
        <h1 style="font-family:var(--font-heading); font-size:2.2rem; font-weight:800; color:var(--text-primary); margin-bottom:8px">
            ATS Resume Checker & Keyword Matcher
        </h1>
        <p class="nh-c-sec nh-fs-15 nh-lh-15">
            Optimize your resume against any target job description. Identify missing recruiter keywords, formatting red flags, and searchability metrics to pass automated ATS filters.
        </p>
    </div>

    <div class="resume-checker-layout">
        <!-- Input Panel (Left, 420px on desktop) -->
        <div class="glass-card fade-in-up" style="padding:28px; border:1px solid var(--border-color); border-radius:18px; box-shadow:var(--shadow-lg)">
            <h2 style="font-family:var(--font-heading); font-size:1.25rem; font-weight:700; margin-bottom:18px; color:var(--text-primary); display:flex; align-items:center; gap:10px">
                <i class="fas fa-upload nh-c-accent"></i> 1. Upload Resume
            </h2>
            
            <form id="atsUploadForm" data-csp-submit="startScanning" data-csp-prevent="1" enctype="multipart/form-data">
                <!-- Drag and drop zone -->
                <div id="dropZone" style="border:2px dashed var(--border-color); border-radius:14px; padding:28px 18px; text-align:center; cursor:pointer; background:var(--bg-secondary); transition:all 0.3s ease; margin-bottom:18px">
                    <input type="file" id="resumeFile" name="resume_file" accept=".pdf,.docx,.txt" style="display:none" data-csp-change="handleFileSelect" data-csp-arg0-type="event">
                    <div style="width:50px; height:50px; border-radius:50%; background:rgba(0,217,165,0.1); color:var(--accent); display:flex; align-items:center; justify-content:center; margin:0 auto 12px; font-size:22px">
                        <i class="fas fa-cloud-upload-alt" id="uploadIcon"></i>
                    </div>
                    <span id="uploadLabel" class="nh-fs-14 nh-c-text nh-fw-700 nh-d-block nh-mb-4">Drop Resume here or click to browse</span>
                    <span class="nh-fs-11 nh-c-muted nh-d-block">PDF, DOCX, or TXT (Max 5MB)</span>
                </div>
                
                <div id="fileDetail" style="display:none; background:var(--bg-card); border:1px solid var(--border-color); border-radius:10px; padding:12px 14px; margin-bottom:18px; align-items:center; justify-content:space-between">
                    <div class="nh-d-flex nh-ai-center nh-gap-10 nh-ov-hidden">
                        <i class="fas fa-file-pdf nh-fs-20 nh-c-accent" id="fileIcon"></i>
                        <div class="nh-ov-hidden">
                            <div id="fileName" class="nh-fs-13 nh-fw-700 nh-ws-nowrap nh-ov-hidden nh-text-ellipsis nh-c-text">resume.pdf</div>
                            <div id="fileSize" class="nh-fs-11 nh-c-muted">1.2 MB</div>
                        </div>
                    </div>
                    <button type="button" class="btn-close nh-bg-none nh-b-none nh-c-muted nh-cur-pointer nh-fs-15" data-csp-click="clearSelectedFile" aria-label="Close"><i class="fas fa-times"></i></button>
                </div>

                <!-- Textarea fallback -->
                <div class="nh-ta-right nh-mb-14">
                    <a href="#pasteArea" data-csp-click="togglePasteArea" data-csp-prevent="1" id="pasteToggle" style="font-size:12px; color:var(--badge-success-text, #065F46); text-decoration:none; font-weight:700">
                        <i class="fas fa-edit"></i> Paste Text Instead
                    </a>
                </div>

                <div id="pasteArea" style="display:none; margin-bottom:18px">
                    <label for="resumeText" class="nh-fs-12 nh-fw-700 nh-c-sec nh-mb-6 nh-d-block">Resume Plain Text</label>
                    <textarea id="resumeText" class="form-control" style="height:140px; font-size:12px; background:var(--bg-input); border:1px solid var(--border-color); color:var(--text-primary)" placeholder="Paste your resume content here..."></textarea>
                </div>

                <h2 style="font-family:var(--font-heading); font-size:1.25rem; font-weight:700; margin-bottom:14px; color:var(--text-primary); display:flex; align-items:center; gap:10px">
                    <i class="fas fa-briefcase nh-c-primary"></i> 2. Target Job Description
                </h2>
                
                <div class="form-group nh-mb-20">
                    <label for="jobDesc" class="nh-fs-12 nh-fw-700 nh-c-sec nh-mb-6 nh-d-block">Job Description (Paste requirements & responsibilities)</label>
                    <textarea id="jobDesc" class="form-control" style="height:170px; font-size:12px; background:var(--bg-input); border:1px solid var(--border-color); color:var(--text-primary); line-height:1.5" placeholder="Paste the target job description here to analyze matched & missing keywords..."></textarea>
                </div>

                <button type="submit" class="btn btn-primary btn-block btn-lg nh-fw-800 nh-fs-15 nh-p-12" id="scanBtn">
                    <i class="fas fa-sync nh-mr-6" id="btnIcon"></i> <span id="btnText">Scan & Match Resume</span>
                </button>
            </form>
        </div>

        <!-- Result Dashboard (Right, expansive 1fr) -->
        <div id="resultsWrapper" class="nh-min-w-0">
            <!-- Initial Empty State -->
            <div class="glass-card" id="emptyState" style="padding:60px 40px; text-align:center; height:100%; display:flex; flex-direction:column; align-items:center; justify-content:center">
                <div style="font-size:64px;color:var(--border-color);margin-bottom:20px">
                    <i class="fas fa-chart-line"></i>
                </div>
                <h2 style="color:var(--text-primary);font-family:var(--font-heading);font-size:1.4rem;margin-bottom:10px">Scan Results Dashboard</h2>
                <p class="nh-maxw-400" style="color:var(--text-muted);margin:0 auto">Fill in your resume and the target job description on the left, then click Scan to analyze formatting, keyword match, and searchability metrics.</p>
            </div>

            <!-- Loading Spinner State -->
            <div class="glass-card" id="loadingState" style="display:none; padding:80px 40px; text-align:center; height:100%; align-items:center; justify-content:center; flex-direction:column">
                <div class="loading-spinner" style="width:70px;height:70px;border:5px solid rgba(0,217,165,0.1);border-top:5px solid var(--accent);border-radius:50%;margin-bottom:25px;animation:spin 1s linear infinite"></div>
                <h2 style="color:var(--text-primary);font-family:var(--font-heading);font-size:1.25rem;margin-bottom:8px">Running AI Match Engine...</h2>
                <p class="nh-maxw-320" style="color:var(--text-muted);font-size:14px">Extracting text layout, calculating keyword matching density, and parsing recruiter visibility checkmarks.</p>
            </div>

            <!-- Actual Result Content -->
            <div id="resultContent" style="display:none" class="fade-in">
                <!-- Score Header Glass Panel -->
                <div class="glass-card" style="padding:40px;margin-bottom:30px;background:var(--bg-secondary);border:1px solid var(--border-color)">
                    <div style="display:flex;align-items:center;gap:35px;flex-wrap:wrap">
                        
                        <!-- Circular Progress Gauge -->
                        <div class="nh-pos-rel nh-square-150 nh-d-flex nh-ai-center nh-jc-center">
                            <svg width="150" height="150" viewBox="0 0 150 150" style="transform:rotate(-90deg)">
                                <circle cx="75" cy="75" r="62" stroke="var(--border-color)" stroke-width="12" fill="none" />
                                <circle cx="75" cy="75" r="62" id="gaugeProgress" stroke="var(--accent)" stroke-width="12" fill="none" 
                                        stroke-dasharray="390" stroke-dashoffset="390" style="transition:stroke-dashoffset 1.5s cubic-bezier(0.1, 0.8, 0.25, 1)" />
                            </svg>
                            <div class="nh-pos-abs nh-ta-center">
                                <div id="displayScore" style="font-size:42px;font-weight:800;color:var(--text-primary);line-height:1">0%</div>
                                <div class="nh-fs-10 nh-tt-upper nh-c-muted nh-ls-1 nh-mt-4">ATS Score</div>
                            </div>
                        </div>

                        <!-- Score info -->
                        <div class="nh-flex-min-240">
                            <div class="nh-d-flex nh-ai-center nh-gap-12 nh-mb-12">
                                <span id="matchLevelBadge" style="background:var(--accent-glow);color:var(--accent);padding:6px 14px;border-radius:30px;font-size:12px;font-weight:700">Excellent Fit</span>
                                <span class="nh-fs-13 nh-c-muted"><i class="fas fa-robot"></i> <span id="scanMethod">Heuristic engine</span></span>
                            </div>
                            <h2 style="font-family:var(--font-heading);font-size:1.8rem;font-weight:800;color:var(--text-primary);margin-bottom:8px">ATS Compatibility Report</h2>
                            <p style="color:var(--text-secondary);font-size:14px;margin-bottom:15px;line-height:1.5" id="overallSummary">Your resume is heavily optimized but lacks a few job-specific keywords. Add them to cross the recommended 80% mark.</p>
                            
                            <div style="display:flex;gap:15px">
                                <button type="button" class="btn btn-outline btn-sm" data-print="1"><i class="fas fa-print"></i> Print Report</button>
                                <?php if (canViewSeekerCta()): ?>
                                <a href="<?= url('/seeker/resume-builder') ?>" class="btn btn-accent btn-sm"><i class="fas fa-tools"></i> Tailor in Builder</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 6 Section Breakdown Grid -->
                <h3 style="font-family:var(--font-heading);font-size:1.4rem;color:var(--text-primary);margin-bottom:20px">ATS Core Assessment Categories</h3>
                <div class="grid grid-2 gap-3" style="margin-bottom:40px" id="breakdownGrid">
                    <!-- Cards will be populated dynamically -->
                </div>

                <!-- Keyword Match Density Map -->
                <div class="glass-card" style="padding:30px;margin-bottom:30px">
                    <h3 style="font-family:var(--font-heading);font-size:1.3rem;color:var(--text-primary);margin-bottom:10px;display:flex;align-items:center;gap:10px">
                        <i class="fas fa-fire" style="color:#e28743"></i> Target Keyword Density Heatmap
                    </h3>
                    <p class="nh-c-sec nh-fs-13 nh-mb-20">ATS systems search for these terms exactly. The numbers indicate the occurrences in your resume.</p>
                    
                    <div class="nh-d-flex nh-gap-20 nh-mb-20 nh-flex-wrap">
                        <div style="background:rgba(0,217,165,0.05);border:1px solid rgba(0,217,165,0.2);border-radius:10px;padding:12px 18px">
                            <span class="nh-fs-11 nh-c-muted nh-tt-upper">Matched Keywords</span>
                            <div class="nh-fs-20 nh-fw-700 nh-c-accent" id="matchedCount">0</div>
                        </div>
                        <div style="background:rgba(231,76,60,0.05);border:1px solid rgba(231,76,60,0.2);border-radius:10px;padding:12px 18px">
                            <span class="nh-fs-11 nh-c-muted nh-tt-upper">Missing Keywords</span>
                            <div class="nh-fs-20 nh-fw-700 nh-c-danger" id="missingCount">0</div>
                        </div>
                    </div>

                    <div style="margin-bottom:15px">
                        <h4 class="nh-fs-12 nh-tt-upper nh-c-accent nh-mb-10 nh-fw-700">✓ Present in Your Resume</h4>
                        <div class="nh-d-flex nh-flex-wrap nh-gap-8" id="matchedTags">
                            <!-- Tags -->
                        </div>
                    </div>

                    <div>
                        <h4 class="nh-fs-12 nh-tt-upper nh-c-danger nh-mb-10 nh-fw-700">+ Recommended to Add</h4>
                        <div class="nh-d-flex nh-flex-wrap nh-gap-8" id="missingTags">
                            <!-- Tags -->
                        </div>
                    </div>
                </div>

                <!-- Actionable Checklist -->
                <div class="glass-card" style="padding:30px">
                    <h3 style="font-family:var(--font-heading);font-size:1.3rem;color:var(--text-primary);margin-bottom:10px;display:flex;align-items:center;gap:10px">
                        <i class="fas fa-tasks nh-c-accent"></i> Strategic Fixes & Improvement Steps
                    </h3>
                    <div id="recommendationsList" class="nh-d-flex nh-flex-col nh-gap-12">
                        <!-- Dynamic content -->
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
</div>
<div style="height:80px"></div>

<link rel="stylesheet" href="<?= asset('css/tools/resume-checker.css') ?>">

<script nonce="<?= cspNonce() ?>">
let selectedFile = null;

function togglePasteArea() {
    const pasteArea = document.getElementById('pasteArea');
    const pasteToggle = document.getElementById('pasteToggle');
    if (pasteArea.style.display === 'none') {
        pasteArea.style.display = 'block';
        pasteToggle.innerHTML = '<i class="fas fa-file"></i> Use Upload File';
    } else {
        pasteArea.style.display = 'none';
        pasteToggle.innerHTML = '<i class="fas fa-edit"></i> Paste Text Instead';
    }
}

// Drag & Drop event handlers
function handleDragOver(e) {
    e.preventDefault();
    const zone = document.getElementById('dropZone');
    zone.style.borderColor = 'var(--accent)';
    zone.style.background = 'rgba(0,217,165,0.05)';
    document.getElementById('uploadIcon').style.transform = 'scale(1.15)';
}

function handleDragLeave(e) {
    e.preventDefault();
    const zone = document.getElementById('dropZone');
    zone.style.borderColor = 'rgba(255,255,255,0.15)';
    zone.style.background = 'rgba(255,255,255,0.02)';
    document.getElementById('uploadIcon').style.transform = 'scale(1)';
}

function handleDrop(e) {
    e.preventDefault();
    handleDragLeave(e);
    if (e.dataTransfer.files && e.dataTransfer.files.length > 0) {
        setFile(e.dataTransfer.files[0]);
    }
}

function handleFileSelect(e) {
    if (e.target.files && e.target.files.length > 0) {
        setFile(e.target.files[0]);
    }
}

function setFile(file) {
    const validTypes = ['.pdf', '.docx', '.txt'];
    const ext = file.name.substring(file.name.lastIndexOf('.')).toLowerCase();
    if (!validTypes.includes(ext)) {
        alert('Invalid file format. Please upload PDF, DOCX, or TXT.');
        return;
    }
    
    selectedFile = file;
    document.getElementById('dropZone').style.display = 'none';
    document.getElementById('fileDetail').style.display = 'flex';
    document.getElementById('fileName').innerText = file.name;
    document.getElementById('fileSize').innerText = (file.size / (1024 * 1024)).toFixed(2) + ' MB';
    
    // Choose icon
    const fileIcon = document.getElementById('fileIcon');
    fileIcon.className = '';
    if (ext === '.pdf') {
        fileIcon.className = 'fas fa-file-pdf';
        fileIcon.style.color = '#e74c3c';
    } else if (ext === '.docx') {
        fileIcon.className = 'fas fa-file-word';
        fileIcon.style.color = '#3498db';
    } else {
        fileIcon.className = 'fas fa-file-alt';
        fileIcon.style.color = 'var(--text-muted)';
    }
}

function clearSelectedFile() {
    selectedFile = null;
    document.getElementById('resumeFile').value = '';
    document.getElementById('dropZone').style.display = 'block';
    document.getElementById('fileDetail').style.display = 'none';
}

function startScanning() {
    const jobDesc = document.getElementById('jobDesc').value.trim();
    const resumeText = document.getElementById('resumeText').value.trim();
    
    if (!selectedFile && !resumeText) {
        alert('Please upload a resume file or paste plain resume text first.');
        return;
    }
    if (!jobDesc) {
        alert('Please paste the job description to run matches.');
        return;
    }
    
    // Transition UI states
    document.getElementById('emptyState').style.display = 'none';
    document.getElementById('resultContent').style.display = 'none';
    document.getElementById('loadingState').style.display = 'flex';
    
    // Disable scan button
    const scanBtn = document.getElementById('scanBtn');
    scanBtn.disabled = true;
    document.getElementById('btnIcon').className = 'fas fa-spinner fa-spin';
    document.getElementById('btnText').innerText = 'Analyzing Content...';
    
    // Form data preparation
    const formData = new FormData();
    formData.append('job_desc', jobDesc);
    formData.append('resume_text', resumeText);
    if (selectedFile) {
        formData.append('resume_file', selectedFile);
    }
    
    // Fetch API
    fetch('<?= url('/api/v1/tools/resume-checker/analyze') ?>', {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': '<?= csrf_token() ?>'
        },
        body: formData
    })
    .then(response => response.json().then(data => ({ status: response.status, data })))
    .then(({ status, data }) => {
        if (status !== 200) {
            throw new Error(data.error || 'Server error occurred during scan.');
        }
        renderReport(data);
    })
    .catch(error => {
        alert(error.message);
        document.getElementById('emptyState').style.display = 'flex';
        document.getElementById('loadingState').style.display = 'none';
    })
    .finally(() => {
        scanBtn.disabled = false;
        document.getElementById('btnIcon').className = 'fas fa-sync';
        document.getElementById('btnText').innerText = 'Scan & Match Resume';
    });
}

function renderReport(report) {
    document.getElementById('loadingState').style.display = 'none';
    document.getElementById('resultContent').style.display = 'block';
    
    // 1. Overall Score Circular Gauge
    const score = report.score || 0;
    document.getElementById('displayScore').innerText = score + '%';
    
    // Color circle based on score
    const color = score >= 80 ? '#00d9a5' : (score >= 50 ? '#f1c40f' : '#e74c3c');
    const badgeBg = score >= 80 ? 'rgba(0,217,165,0.1)' : (score >= 50 ? 'rgba(241,196,15,0.1)' : 'rgba(231,76,60,0.1)');
    
    const progressCircle = document.getElementById('gaugeProgress');
    progressCircle.style.stroke = color;
    // Calculate stroke offset: radius is 62, perimeter is 2 * pi * r = ~390
    const offset = 390 - (390 * score) / 100;
    progressCircle.style.strokeDashoffset = offset;
    
    // Update badge
    const badge = document.getElementById('matchLevelBadge');
    badge.innerText = score >= 80 ? 'Excellent Match' : (score >= 50 ? 'Good Potential' : 'Needs Optimization');
    badge.style.color = color;
    badge.style.background = badgeBg;
    
    // Update summary text and scan method
    document.getElementById('scanMethod').innerText = report.is_ai ? 'AI-Powered Scan' : 'Standard Rules Engine';
    
    let summaryText = '';
    if (score >= 80) {
        summaryText = "Stunning match! Your resume contains all critical hard and soft skills. It's ready to submit to recruiters.";
    } else if (score >= 50) {
        summaryText = "Decent alignment, but could easily be improved. Tailor your professional summary and skills section with missing JD keywords to score > 80%.";
    } else {
        summaryText = "Low matching score. Your resume is missing core structural requirements and target keywords. Optimize using our builder suggestions.";
    }
    document.getElementById('overallSummary').innerText = summaryText;
    
    // 2. Populate 6 assessment sections
    const breakdown = report.breakdown || {};
    const breakdownGrid = document.getElementById('breakdownGrid');
    breakdownGrid.innerHTML = '';
    
    const icons = {
        searchability: 'fas fa-address-card',
        hard_skills: 'fas fa-brain',
        soft_skills: 'fas fa-comments',
        measurable_results: 'fas fa-percentage',
        formatting: 'fas fa-align-justify',
        recruiter_tips: 'fas fa-lightbulb'
    };
    
    const colors = {
        Excellent: '#00d9a5',
        Good: '#f1c40f',
        'Needs Review': '#e74c3c',
        'Pass': '#00d9a5',
        'Needs Improvement': '#f1c40f',
        'Fail': '#e74c3c'
    };

    Object.keys(breakdown).forEach(key => {
        const item = breakdown[key];
        const pct = Math.round((item.score / item.max) * 100);
        const statusColor = colors[item.status] || '#f1c40f';
        const sectionIcon = icons[key] || 'fas fa-chart-bar';
        
function escapeHtml(str) {
    return String(str || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

        const cardHtml = `
            <div style="background:var(--bg-secondary);border:1px solid var(--border-color);border-radius:12px;padding:20px;transition:transform 0.3s ease">
                <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px">
                    <div style="display:flex;align-items:center;gap:10px">
                        <div style="width:36px;height:36px;border-radius:8px;background:var(--bg-card);display:flex;align-items:center;justify-content:center;color:var(--accent)">
                            <i class="${sectionIcon}"></i>
                        </div>
                        <span style="font-weight:700;color:var(--text-primary);font-size:14px">${escapeHtml(item.label || key)}</span>
                    </div>
                    <span style="font-size:12px;font-weight:700;color:${statusColor}">${escapeHtml(item.status)} (${item.score}/${item.max})</span>
                </div>
                <div style="width:100%;height:6px;border-radius:10px;background:var(--bg-input);margin-bottom:10px;overflow:hidden">
                    <div style="height:100%;background:${statusColor};border-radius:10px;width:${pct}%"></div>
                </div>
                <p style="color:var(--text-secondary);font-size:12px;margin:0;line-height:1.4">${escapeHtml(item.details)}</p>
            </div>
        `;
        breakdownGrid.insertAdjacentHTML('beforeend', cardHtml);
    });
    
    // 3. Keyword Density Heatmap
    const keywords = report.keywords || {};
    const matchedTags = document.getElementById('matchedTags');
    const missingTags = document.getElementById('missingTags');
    
    matchedTags.innerHTML = '';
    missingTags.innerHTML = '';
    
    const matched = keywords.matched || [];
    const missing = keywords.missing || [];
    
    document.getElementById('matchedCount').innerText = matched.length;
    document.getElementById('missingCount').innerText = missing.length;
    
    if (matched.length === 0) {
        matchedTags.innerHTML = '<span style="font-size:12px;color:var(--text-muted)">No keywords matched.</span>';
    } else {
        matched.forEach(kw => {
            matchedTags.insertAdjacentHTML('beforeend', `
                <span style="background:rgba(0,217,165,0.08);color:var(--accent);border:1px solid rgba(0,217,165,0.15);padding:6px 12px;border-radius:20px;font-size:11px;font-weight:600;display:flex;align-items:center;gap:6px">
                    ${escapeHtml(kw.word)} <span style="background:rgba(0,217,165,0.2);color:var(--accent);padding:1px 5px;border-radius:50%;font-size:9px;font-weight:700">${parseInt(kw.count)}x</span>
                </span>
            `);
        });
    }
    
    if (missing.length === 0) {
        missingTags.innerHTML = '<span style="font-size:12px;color:var(--text-muted)">All core keywords present!</span>';
    } else {
        missing.forEach(kw => {
            missingTags.insertAdjacentHTML('beforeend', `
                <span style="background:rgba(231,76,60,0.08);color:var(--danger);border:1px solid rgba(231,76,60,0.15);padding:6px 12px;border-radius:20px;font-size:11px;font-weight:600">
                    + ${escapeHtml(kw.word)}
                </span>
            `);
        });
    }
    
    // 4. Populate recommendations checklist
    const recs = report.recommendations || [];
    const recsList = document.getElementById('recommendationsList');
    recsList.innerHTML = '';
    
    if (recs.length === 0) {
        recsList.innerHTML = `
            <div style="background:rgba(0,217,165,0.03);border:1px solid rgba(0,217,165,0.1);border-radius:8px;padding:15px;display:flex;align-items:center;gap:12px">
                <i class="fas fa-check-circle" style="color:var(--accent);font-size:20px"></i>
                <div style="font-size:13px;color:var(--text-primary)">Great job! Your resume is fully search-optimized for this JD. No further recommendations needed.</div>
            </div>
        `;
    } else {
        recs.forEach(rec => {
            const secName = breakdown[rec.section]?.label || rec.section;
            recsList.insertAdjacentHTML('beforeend', `
                <div style="background:var(--bg-secondary);border:1px solid var(--border-color);border-radius:10px;padding:15px;display:flex;align-items:center;justify-content:space-between;gap:20px">
                    <div style="display:flex;align-items:start;gap:12px">
                        <span style="color:var(--warning);margin-top:2px"><i class="fas fa-exclamation-triangle"></i></span>
                        <div>
                            <span style="font-size:11px;font-weight:700;color:var(--accent);text-transform:uppercase;letter-spacing:0.5px">${escapeHtml(secName)}</span>
                            <div style="font-size:13px;color:var(--text-primary);margin-top:2px">${escapeHtml(rec.tip)}</div>
                        </div>
                    </div>
                    <?php if (canViewSeekerCta()): ?>
                    <a href="<?= url('/seeker/resume-builder') ?>" class="btn btn-accent btn-xs" style="padding:4px 10px;font-size:11px;white-space:nowrap"><i class="fas fa-wrench"></i> Fix in Builder</a>
                    <?php endif; ?>
                </div>
            `);
        });
    }
}
(function () {
    const dz = document.getElementById('dropZone');
    if (dz) {
        dz.addEventListener('dragover', handleDragOver);
        dz.addEventListener('dragleave', handleDragLeave);
        dz.addEventListener('drop', handleDrop);
        dz.addEventListener('click', function (e) {
            if (e.target && e.target.id === 'resumeFile') return;
            document.getElementById('resumeFile')?.click();
        });
    }
    if (window.NexHireActions) {
        window.NexHireActions.register({
            startScanning: startScanning,
            handleFileSelect: handleFileSelect,
            clearSelectedFile: clearSelectedFile,
            togglePasteArea: togglePasteArea
        });
    }
})();
</script>
