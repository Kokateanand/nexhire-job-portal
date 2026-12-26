<!-- Stepper Header -->
<div class="dashboard-header no-print" style="margin-bottom:30px">
    <div>
        <h1 class="nh-ff-heading nh-fs-2r nh-mb-6">AI Job-Description Resume Builder</h1>
        <p class="nh-c-sec">Tailor your resume to any job description or posting URL in minutes for maximum ATS compatibility.</p>
    </div>
</div>

<!-- Steps Navigation Progress -->
<div class="glass-card" style="padding:20px; margin-bottom:30px; border:1px solid var(--border-color)">
    <div class="steps-progress-container nh-maxw-600" style="display:flex; justify-content:space-between; align-items:center; position:relative; margin:0 auto">
        <div style="position:absolute; top:20px; left:0; right:0; height:4px; background:var(--border-color); z-index:1; border-radius:4px">
            <div id="wizardProgressBar" style="width:0%; height:100%; background:linear-gradient(90deg, var(--primary), var(--accent)); transition: width 0.3s ease; border-radius:4px"></div>
        </div>
        
        <div class="step-indicator active" id="indicator-1" style="display:flex; flex-direction:column; align-items:center; gap:8px; z-index:2; position:relative">
            <div class="step-num" style="width:40px; height:40px; border-radius:50%; background:var(--primary); color:#fff; display:flex; align-items:center; justify-content:center; font-weight:700; border:4px solid var(--bg-card); box-shadow:0 0 10px rgba(108, 99, 255, 0.4); transition: 0.3s">1</div>
            <span class="step-label nh-fs-12 nh-fw-700 nh-c-text">Job Description</span>
        </div>
        
        <div class="step-indicator" id="indicator-2" style="display:flex; flex-direction:column; align-items:center; gap:8px; z-index:2; position:relative">
            <div class="step-num" style="width:40px; height:40px; border-radius:50%; background:var(--bg-secondary); color:var(--text-muted); display:flex; align-items:center; justify-content:center; font-weight:700; border:2px solid var(--border-color); transition: 0.3s">2</div>
            <span class="step-label nh-fs-12 nh-fw-600 nh-c-muted">Upload / Choose</span>
        </div>
        
        <div class="step-indicator" id="indicator-3" style="display:flex; flex-direction:column; align-items:center; gap:8px; z-index:2; position:relative">
            <div class="step-num" style="width:40px; height:40px; border-radius:50%; background:var(--bg-secondary); color:var(--text-muted); display:flex; align-items:center; justify-content:center; font-weight:700; border:2px solid var(--border-color); transition: 0.3s">3</div>
            <span class="step-label nh-fs-12 nh-fw-600 nh-c-muted">Generate Resume</span>
        </div>
    </div>
</div>

<!-- Wizard Steps Contents -->
<div class="glass-card" style="padding:30px; min-height:400px; border:1px solid var(--border-color); position:relative">
    
    <!-- STEP 1: Paste Job Description or URL -->
    <div id="step-content-1" class="wizard-step-content active">
        <h3 class="nh-mb-10 nh-ff-heading"><i class="fas fa-paste nh-c-primary"></i> Step 1: Paste Job Description</h3>
        <p class="nh-c-muted nh-fs-14 nh-mb-24">Copy and paste the job details or import directly from any public listing URL. Our AI will analyze requirements and skills.</p>
        
        <div class="nh-mb-20">
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-8">
                <label class="nh-fs-13 nh-fw-600 nh-c-sec">Job URL (Optional)</label>
                <button type="button" class="btn btn-link btn-xs nh-p-0 nh-fs-12 nh-td-none" data-csp-click="toggleUrlImport"><i class="fas fa-link"></i> Or import from URL</button>
            </div>
            
            <div id="urlImportContainer" style="display:none; margin-bottom:15px; padding:15px; border-radius:12px; background:var(--bg-secondary); border:1px solid var(--border-color)">
                <div class="nh-d-flex nh-gap-10">
                    <label for="importJobUrl" class="sr-only">Job posting URL</label>
                    <input type="url" id="importJobUrl" class="form-control nh-flex-1" placeholder="e.g. https://www.linkedin.com/jobs/view/...">
                    <button type="button" class="btn btn-primary" data-csp-click="fetchJobFromUrl"><i class="fas fa-cloud-download-alt"></i> Import URL</button>
                </div>
                <small class="nh-d-block nh-mt-6 nh-c-muted">Fetches job title, description, and required skills from job boards.</small>
            </div>
        </div>

        <div class="form-group">
            <label for="wizardJobTitle" class="nh-fs-13 nh-fw-600 nh-c-sec">Job Title <span class="nh-c-danger">*</span></label>
            <input type="text" id="wizardJobTitle" class="form-control" placeholder="e.g. Lead PHP Developer" required>
        </div>

        <div class="form-group">
            <label for="wizardJobDesc" class="nh-fs-13 nh-fw-600 nh-c-sec">Job Description <span class="nh-c-danger">*</span></label>
            <textarea id="wizardJobDesc" class="form-control" style="height:180px" placeholder="Paste the complete job description, requirements, or qualifications here..." required></textarea>
        </div>
        
        <div class="form-group">
            <label for="wizardJobSkills" class="nh-fs-13 nh-fw-600 nh-c-sec">Required Skills (Comma separated or Auto-detected)</label>
            <input type="text" id="wizardJobSkills" class="form-control" placeholder="e.g. PHP, JavaScript, SQL, Git">
        </div>
        
        <div class="flex justify-end style-actions" style="margin-top:30px">
            <button type="button" class="btn btn-primary" data-csp-click="goToStep" data-csp-arg0="2" data-csp-arg0-type="number">Next: Upload Resume <i class="fas fa-chevron-right"></i></button>
        </div>
    </div>

    <!-- STEP 2: Choose Resume / Profile -->
    <div id="step-content-2" class="wizard-step-content" style="display:none">
        <h3 class="nh-mb-10 nh-ff-heading"><i class="fas fa-file-invoice nh-c-accent"></i> Step 2: Choose Active Profile / Resume</h3>
        <p class="nh-c-muted nh-fs-14 nh-mb-24">Confirm the active profile details that will be optimized based on the target job requirements.</p>
        
        <div class="glass-card nh-p-20 nh-bg-sec nh-b-border nh-br-12 nh-mb-24">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:15px">
                <h4 class="nh-m-0 nh-fs-15 nh-c-text"><i class="fas fa-user-circle"></i> Active Seeker Profile</h4>
                <a href="<?= url('/seeker/profile') ?>" target="_blank" class="btn btn-ghost btn-xs nh-c-primary"><i class="fas fa-edit"></i> Edit Profile</a>
            </div>
            
            <div style="margin-bottom:15px">
                <span class="nh-fs-11 nh-tt-upper nh-c-muted">Current Headline</span>
                <p style="font-size:14px; font-weight:600; margin:4px 0 0 0; color:var(--text-primary)"><?= e($profile['profile_headline'] ?: 'Not set') ?></p>
            </div>
            
            <div style="margin-bottom:15px">
                <span class="nh-fs-11 nh-tt-upper nh-c-muted">Current Profile Summary</span>
                <p style="font-size:13px; line-height:1.5; margin:4px 0 0 0; color:var(--text-secondary)"><?= e($profile['profile_summary'] ?: 'No summary added yet.') ?></p>
            </div>
            
            <div>
                <span class="nh-fs-11 nh-tt-upper nh-c-muted">Current Key Skills</span>
                <div class="flex flex-wrap gap-1 nh-mt-6">
                    <?php foreach ($skills as $s): ?>
                    <span class="premium-pill nh-fs-10 nh-p-2-8 nh-bg-card nh-b-border nh-c-sec"><?= e($s['skill_name']) ?></span>
                    <?php endforeach; ?>
                    <?php if (empty($skills)): ?>
                    <span style="font-size:12px; color:var(--text-muted); font-style:italic">No skills added.</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="flex justify-between" style="margin-top:30px">
            <button type="button" class="btn btn-outline" data-csp-click="goToStep" data-csp-arg0="1" data-csp-arg0-type="number"><i class="fas fa-chevron-left"></i> Back</button>
            <button type="button" class="btn btn-primary" data-csp-click="goToStep" data-csp-arg0="3" data-csp-arg0-type="number">Next: Generate Tailored Resume <i class="fas fa-magic"></i></button>
        </div>
    </div>

    <!-- STEP 3: Preview Tailored Resume & Generate -->
    <div id="step-content-3" class="wizard-step-content" style="display:none">
        <h3 class="nh-mb-10 nh-ff-heading"><i class="fas fa-wand-magic-sparkles nh-c-warning"></i> Step 3: Enhance & Preview Tailored Resume</h3>
        <p class="nh-c-muted nh-fs-14 nh-mb-24">Review the ATS match compatibility updates. Apply updates directly to your active CV to instantly optimize your applications.</p>
        
        <div id="wizardEnhanceLoading" class="text-center" style="padding:40px 0;">
            <i class="fas fa-spinner fa-spin" style="font-size:2.5rem; color:var(--primary); margin-bottom:15px"></i>
            <p class="nh-c-sec">Generating tailored resume profiles and matching keywords...</p>
        </div>
        
        <div id="wizardEnhanceContent" style="display:none">
            <!-- Score Meter -->
            <div class="glass-card nh-p-20 nh-bg-sec nh-b-border nh-br-12 nh-mb-24">
                <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-8">
                    <span class="nh-fs-14 nh-fw-600 nh-c-sec">ATS Keyword Compatibility Match</span>
                    <div class="nh-d-flex nh-ai-center nh-gap-8">
                        <span id="wizardOriginalScore" style="text-decoration:line-through; font-size:13px; color:var(--text-muted)"></span>
                        <i class="fas fa-arrow-right nh-fs-11 nh-c-muted"></i>
                        <span id="wizardTailoredScore" class="nh-fs-18 nh-fw-800 nh-c-accent">100% Match</span>
                    </div>
                </div>
                <div class="progress-bar" style="background:var(--bg-input); border:1px solid var(--border-color); height:12px; border-radius:10px; overflow:hidden">
                    <div id="wizardProgressBarFill" style="width:100%; height:100%; background:linear-gradient(90deg, var(--primary), var(--accent))"></div>
                </div>
            </div>

            <!-- Side-by-Side Summary Comparison -->
            <div class="grid grid-2 gap-3 nh-mb-24">
                <div>
                    <h5 class="nh-fs-12 nh-tt-upper nh-c-muted nh-mb-10">Original Profile Summary</h5>
                    <div style="padding:15px; border-radius:12px; background:rgba(0,0,0,0.1); border:1px solid var(--border-color); font-size:12px; line-height:1.6; color:var(--text-muted); min-height:150px">
                        <?= e($profile['profile_summary'] ?: 'No summary added yet.') ?>
                    </div>
                </div>
                <div>
                    <h5 class="nh-fs-12 nh-tt-upper nh-c-accent nh-mb-10">Tailored AI Profile Summary</h5>
                    <div id="wizardTailoredSummary" style="padding:15px; border-radius:12px; background:rgba(0, 217, 165, 0.03); border:1px solid rgba(0, 217, 165, 0.15); font-size:12px; line-height:1.6; color:var(--text-primary); min-height:150px">
                        <!-- Injected -->
                    </div>
                </div>
            </div>

            <!-- Keyword List -->
            <div class="grid grid-2 gap-3 nh-mb-24">
                <div class="glass-card" style="padding:15px; border-radius:12px; border:1px solid var(--border-color)">
                    <h5 class="nh-fs-12 nh-tt-upper nh-c-accent nh-mb-10"><i class="fas fa-check-circle"></i> Matched Keywords</h5>
                    <div id="wizardMatchedSkills" class="flex flex-wrap gap-1">
                        <!-- Injected -->
                    </div>
                </div>
                <div class="glass-card" style="padding:15px; border-radius:12px; border:1px solid var(--border-color)">
                    <h5 class="nh-fs-12 nh-tt-upper nh-c-danger nh-mb-10"><i class="fas fa-plus-circle"></i> Missing Keywords Added</h5>
                    <div id="wizardMissingSkills" class="flex flex-wrap gap-1">
                        <!-- Injected -->
                    </div>
                </div>
            </div>

            <div class="flex justify-between" style="margin-top:30px; border-top:1px solid var(--border-color); padding-top:20px">
                <button type="button" class="btn btn-outline" data-csp-click="goToStep" data-csp-arg0="2" data-csp-arg0-type="number"><i class="fas fa-chevron-left"></i> Back</button>
                <div class="nh-d-flex nh-gap-10">
                    <a href="<?= url('/seeker/resume-builder') ?>" class="btn btn-secondary"><i class="fas fa-file-invoice"></i> Open Resume Builder</a>
                    <button type="button" id="wizardApplyBtn" class="btn btn-primary" data-csp-click="wizardApplyUpdates"><i class="fas fa-save"></i> Save and Apply to Profile</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
let wizardStep = 1;
let jobSkillsCache = [];

function escapeWizardHtml(text) {
    return String(text || '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function toggleUrlImport() {
    const container = document.getElementById('urlImportContainer');
    container.style.display = container.style.display === 'none' ? 'block' : 'none';
}

function fetchJobFromUrl() {
    const urlInput = document.getElementById('importJobUrl').value.trim();
    if (!urlInput) {
        if (typeof window.showToast === 'function') {
            window.showToast('Please enter a valid URL.', 'warning');
        } else {
            alert('Please enter a valid URL.');
        }
        return;
    }
    
    const btn = event.currentTarget;
    const origText = btn.innerHTML;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Loading...';
    btn.disabled = true;
    
    const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const fd = new FormData();
    fd.append('url', urlInput);
    
    fetch('<?= url('/api/v1/seeker/ai-tools/import-url') ?>', {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': token,
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: fd
    })
    .then(r => r.json())
    .then(res => {
        btn.innerHTML = origText;
        btn.disabled = false;
        if (res.success) {
            document.getElementById('wizardJobTitle').value = res.title;
            document.getElementById('wizardJobDesc').value = res.description;
            document.getElementById('wizardJobSkills').value = res.skills.join(', ');
            jobSkillsCache = res.skills;
            if (typeof window.showToast === 'function') {
                window.showToast('Job Details Imported Successfully!', 'success');
            }
            // Close import section
            document.getElementById('urlImportContainer').style.display = 'none';
        } else {
            const errMsg = res.error || 'Failed to import job details. Please copy & paste details manually.';
            if (typeof window.showToast === 'function') {
                window.showToast(errMsg, 'error');
            } else {
                alert(errMsg);
            }
        }
    })
    .catch(err => {
        console.error(err);
        btn.innerHTML = origText;
        btn.disabled = false;
        const errMsg = 'Failed to connect to importer service. Please copy & paste details manually.';
        if (typeof window.showToast === 'function') {
            window.showToast(errMsg, 'error');
        } else {
            alert(errMsg);
        }
    });
}

function goToStep(step) {
    if (step === 2) {
        const title = document.getElementById('wizardJobTitle').value.trim();
        const desc = document.getElementById('wizardJobDesc').value.trim();
        if (!title || !desc) {
            const errMsg = 'Please input the Job Title and Job Description to proceed.';
            if (typeof window.showToast === 'function') {
                window.showToast(errMsg, 'warning');
            } else {
                alert(errMsg);
            }
            return;
        }
    }
    
    if (step === 3) {
        // Trigger tailoring request preview
        wizardGeneratePreview();
    }
    
    // Hide active step content
    document.querySelectorAll('.wizard-step-content').forEach(el => el.style.display = 'none');
    document.getElementById('step-content-' + step).style.display = 'block';
    
    // Update Indicators
    document.querySelectorAll('.step-indicator').forEach((indicator, index) => {
        const num = indicator.querySelector('.step-num');
        const label = indicator.querySelector('.step-label');
        
        if (index + 1 < step) {
            num.style.background = 'var(--accent)';
            num.innerHTML = '<i class="fas fa-check"></i>';
            num.style.color = '#000';
            num.style.boxShadow = 'none';
            label.style.color = 'var(--text-secondary)';
        } else if (index + 1 === step) {
            num.style.background = 'var(--primary)';
            num.innerHTML = step;
            num.style.color = '#fff';
            num.style.boxShadow = '0 0 10px rgba(108, 99, 255, 0.4)';
            label.style.color = 'var(--text-primary)';
        } else {
            num.style.background = 'rgba(255,255,255,0.05)';
            num.innerHTML = index + 1;
            num.style.color = 'var(--text-muted)';
            num.style.boxShadow = 'none';
            label.style.color = 'var(--text-muted)';
        }
    });
    
    // Progress Bar percentage width
    const pct = ((step - 1) / 2) * 100;
    document.getElementById('wizardProgressBar').style.width = pct + '%';
    
    wizardStep = step;
}

function wizardGeneratePreview() {
    const loading = document.getElementById('wizardEnhanceLoading');
    const content = document.getElementById('wizardEnhanceContent');
    
    loading.style.display = 'block';
    content.style.display = 'none';
    
    const title = document.getElementById('wizardJobTitle').value.trim();
    const desc = document.getElementById('wizardJobDesc').value.trim();
    let skillsInput = document.getElementById('wizardJobSkills').value.trim();
    
    let parsedSkills = [];
    if (skillsInput) {
        parsedSkills = skillsInput.split(',').map(s => s.trim()).filter(Boolean);
    } else {
        parsedSkills = jobSkillsCache;
    }
    
    const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const fd = new FormData();
    fd.append('job_id', 0);
    fd.append('job_title', title);
    fd.append('job_desc', desc);
    fd.append('job_skills', JSON.stringify(parsedSkills));
    
    fetch('<?= url('/api/v1/seeker/ai-tools/tailor-for-job') ?>', {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': token,
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: fd
    })
    .then(r => r.json())
    .then(res => {
        loading.style.display = 'none';
        if (res.success) {
            content.style.display = 'block';
            document.getElementById('wizardOriginalScore').textContent = res.original_score + '% Match';
            document.getElementById('wizardTailoredSummary').textContent = res.tailored_summary;
            
            // Render matched
            const matchedContainer = document.getElementById('wizardMatchedSkills');
            matchedContainer.innerHTML = '';
            res.matched.forEach(skill => {
                matchedContainer.innerHTML += `<span class="premium-pill" style="font-size:10px; padding:2px 8px; background:rgba(4, 120, 87, 0.08); border:1px solid rgba(4, 120, 87, 0.25); color:#047857">${escapeWizardHtml(skill)}</span>`;
            });
            if(res.matched.length === 0) {
                matchedContainer.innerHTML = '<span style="font-size:12px; color:var(--text-muted)">None matched yet</span>';
            }
            
            // Render missing
            const missingContainer = document.getElementById('wizardMissingSkills');
            missingContainer.innerHTML = '';
            res.missing.forEach(skill => {
                missingContainer.innerHTML += `<span class="premium-pill" style="font-size:10px; padding:2px 8px; background:rgba(108, 99, 255, 0.08); border:1px solid rgba(108, 99, 255, 0.25); color:var(--primary)">${escapeWizardHtml(skill)}</span>`;
            });
            if(res.missing.length === 0) {
                missingContainer.innerHTML = '<span class="premium-pill" style="font-size:10px; padding:2px 8px; background:rgba(4, 120, 87, 0.08); border:1px solid rgba(4, 120, 87, 0.25); color:#047857">Perfect Match!</span>';
            }
        } else {
            const errMsg = res.error || 'Failed to analyze requirements.';
            if (typeof window.showToast === 'function') {
                window.showToast(errMsg, 'error');
            } else {
                alert(errMsg);
            }
            goToStep(2);
        }
    })
    .catch(err => {
        console.error(err);
        const errMsg = 'An error occurred during keywords parsing.';
        if (typeof window.showToast === 'function') {
            window.showToast(errMsg, 'error');
        } else {
            alert(errMsg);
        }
        goToStep(2);
    });
}

function wizardApplyUpdates() {
    const btn = document.getElementById('wizardApplyBtn');
    const origText = btn.innerHTML;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
    btn.disabled = true;
    
    const title = document.getElementById('wizardJobTitle').value.trim();
    const desc = document.getElementById('wizardJobDesc').value.trim();
    let skillsInput = document.getElementById('wizardJobSkills').value.trim();
    let parsedSkills = [];
    if (skillsInput) {
        parsedSkills = skillsInput.split(',').map(s => s.trim()).filter(Boolean);
    } else {
        parsedSkills = jobSkillsCache;
    }
    
    const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const fd = new FormData();
    fd.append('job_id', 0);
    fd.append('job_title', title);
    fd.append('job_desc', desc);
    fd.append('job_skills', JSON.stringify(parsedSkills));
    fd.append('apply', 1);
    
    fetch('<?= url('/api/v1/seeker/ai-tools/tailor-for-job') ?>', {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': token,
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: fd
    })
    .then(r => r.json())
    .then(res => {
        btn.innerHTML = origText;
        btn.disabled = false;
        if (res.success) {
            if (typeof window.showToast === 'function') {
                window.showToast('Tailored changes saved to active profile!', 'success');
            }
            setTimeout(() => {
                window.location.href = '<?= url('/seeker/resume-builder') ?>';
            }, 1500);
        } else {
            const errMsg = res.error || 'Failed to save changes.';
            if (typeof window.showToast === 'function') {
                window.showToast(errMsg, 'error');
            } else {
                alert(errMsg);
            }
        }
    })
    .catch(err => {
        console.error(err);
        btn.innerHTML = origText;
        btn.disabled = false;
        const errMsg = 'An error occurred while saving profile changes.';
        if (typeof window.showToast === 'function') {
            window.showToast(errMsg, 'error');
        } else {
            alert(errMsg);
        }
    });
}
if (window.NexHireActions) {
    window.NexHireActions.register({
        toggleUrlImport: toggleUrlImport,
        fetchJobFromUrl: fetchJobFromUrl,
        goToStep: goToStep,
        wizardApplyUpdates: wizardApplyUpdates
    });
}
</script>
