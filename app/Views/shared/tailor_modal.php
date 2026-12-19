<!-- Shared AI Resume Tailoring Modal -->
<div id="aiTailorModal" class="tailor-modal" style="display:none;">
    <div class="tailor-modal-overlay" data-csp-click="closeTailorModal"></div>
    <div class="tailor-modal-container glass-card">
        <div class="tailor-modal-header">
            <h3><i class="fas fa-magic nh-c-warning"></i> AI Resume Tailoring</h3>
            <button type="button" class="tailor-modal-close" data-csp-click="closeTailorModal" aria-label="Close">&times;</button>
        </div>
        <div class="tailor-modal-body">
            <div id="tailorLoading" class="text-center" style="padding:40px 0;">
                <i class="fas fa-spinner fa-spin" style="font-size:2.5rem; color:var(--primary); margin-bottom:15px"></i>
                <p class="nh-c-sec">Analyzing job description & matching skills...</p>
            </div>
            
            <div id="tailorContent" style="display:none;">
                <div class="job-meta-box" style="margin-bottom:20px; padding:15px; border-radius:12px; background:var(--bg-secondary); border:1px solid var(--border-color)">
                    <span class="nh-fs-12 nh-c-muted nh-tt-upper nh-ls-05">Target Job Role</span>
                    <h4 id="tailorModalJobTitle" style="font-size:18px; margin:4px 0 0 0; color:var(--text-primary)"></h4>
                </div>

                <!-- Match Score Meter -->
                <div class="nh-mb-24">
                    <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-8">
                        <span class="nh-fs-13 nh-fw-600 nh-c-sec">ATS Compatibility Match</span>
                        <span id="tailorScorePercent" class="nh-fs-18 nh-fw-800 nh-c-accent">65%</span>
                    </div>
                    <div class="progress-bar" style="background:var(--bg-input); border:1px solid var(--border-color); height:12px; border-radius:10px; overflow:hidden">
                        <div id="tailorProgressBar" style="width:65%; height:100%; background:linear-gradient(90deg, var(--warning), var(--accent)); transition: width 0.6s ease;"></div>
                    </div>
                </div>

                <!-- Keyword Comparison -->
                <div class="grid grid-2 gap-3 nh-mb-24">
                    <div class="skill-box">
                        <h5 class="nh-fs-12 nh-tt-upper nh-c-accent nh-mb-10"><i class="fas fa-check-circle"></i> Matched Keywords</h5>
                        <div id="tailorMatchedSkills" class="flex flex-wrap gap-1">
                            <!-- Injected -->
                        </div>
                    </div>
                    <div class="skill-box">
                        <h5 class="nh-fs-12 nh-tt-upper nh-c-danger nh-mb-10"><i class="fas fa-exclamation-triangle"></i> Missing (To Be Added)</h5>
                        <div id="tailorMissingSkills" class="flex flex-wrap gap-1">
                            <!-- Injected -->
                        </div>
                    </div>
                </div>

                <!-- Summary Preview -->
                <div class="summary-box nh-mb-24">
                    <h5 class="nh-fs-13 nh-fw-600 nh-c-sec nh-mb-10"><i class="fas fa-file-alt"></i> Tailored Profile Summary (Preview)</h5>
                    <div id="tailorProposedSummary" style="padding:15px; border-radius:12px; background:var(--bg-secondary); border:1px solid var(--border-color); font-size:13px; line-height:1.6; color:var(--text-secondary)">
                        <!-- Injected -->
                    </div>
                    <p style="font-size:11px; color:var(--text-muted); margin-top:6px; font-style:italic"><i class="fas fa-info-circle"></i> Applying updates will rewrite your profile summary and sync missing skills to your profile.</p>
                </div>

                <!-- Actions -->
                <div class="flex justify-between gap-2" style="border-top:1px solid var(--border-color); padding-top:15px; flex-wrap:wrap; align-items:center">
                    <button type="button" class="btn btn-outline btn-sm" data-csp-click="closeTailorModal">Cancel</button>
                    <div class="flex gap-2">
                        <button type="button" id="goToBuilderBtn" class="btn btn-warning btn-sm" style="color:#000; font-weight:600" data-csp-click="goToResumeBuilder"><i class="fas fa-file-invoice"></i> Customize in Resume Builder</button>
                        <button type="button" id="applyTailorBtn" class="btn btn-primary btn-sm" data-csp-click="applyTailor"><i class="fas fa-magic"></i> Apply updates</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>


<script nonce="<?= cspNonce() ?>">
let currentActiveJobId = null;

function openTailorModal(event, jobId) {
    if (event) {
        event.preventDefault();
        event.stopPropagation();
    }
    
    currentActiveJobId = jobId;
    const modal = document.getElementById('aiTailorModal');
    const loading = document.getElementById('tailorLoading');
    const content = document.getElementById('tailorContent');
    
    modal.style.display = 'flex';
    loading.style.display = 'block';
    content.style.display = 'none';
    
    const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    
    const fd = new FormData();
    fd.append('job_id', jobId);
    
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
            document.getElementById('tailorModalJobTitle').textContent = res.job_title;
            document.getElementById('tailorScorePercent').textContent = res.original_score + '%';
            document.getElementById('tailorProgressBar').style.width = res.original_score + '%';
            document.getElementById('tailorProposedSummary').textContent = res.tailored_summary;
            
            // Skill lists
            const matchedContainer = document.getElementById('tailorMatchedSkills');
            matchedContainer.innerHTML = '';
            res.matched.forEach(skill => {
                matchedContainer.innerHTML += `<span class="premium-pill" style="font-size:10px; padding:2px 8px; background:rgba(0, 217, 165, 0.08); border:1px solid rgba(0, 217, 165, 0.2); color:var(--accent)">${skill}</span>`;
            });
            if(res.matched.length === 0) {
                matchedContainer.innerHTML = '<span style="font-size:12px; color:var(--text-muted)">None matched yet</span>';
            }
            
            const missingContainer = document.getElementById('tailorMissingSkills');
            missingContainer.innerHTML = '';
            res.missing.forEach(skill => {
                missingContainer.innerHTML += `<span class="premium-pill" style="font-size:10px; padding:2px 8px; background:rgba(239, 68, 68, 0.08); border:1px solid rgba(239, 68, 68, 0.2); color:var(--danger)">${skill}</span>`;
            });
            if(res.missing.length === 0) {
                missingContainer.innerHTML = '<span class="premium-pill" style="font-size:10px; padding:2px 8px; background:rgba(0, 217, 165, 0.08); border:1px solid rgba(0, 217, 165, 0.2); color:var(--accent)">Perfect Match!</span>';
            }
        } else {
            alert(res.error || 'Failed to load tailoring recommendations.');
            closeTailorModal();
        }
    })
    .catch(err => {
        console.error(err);
        alert('An error occurred. Please try again.');
        closeTailorModal();
    });
}

function closeTailorModal() {
    document.getElementById('aiTailorModal').style.display = 'none';
}

function applyTailor() {
    if (!currentActiveJobId) return;
    
    const btn = document.getElementById('applyTailorBtn');
    const origText = btn.innerHTML;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Applying...';
    btn.disabled = true;
    
    const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const fd = new FormData();
    fd.append('job_id', currentActiveJobId);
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
            // Update modal score UI
            document.getElementById('tailorScorePercent').textContent = '100% Match';
            document.getElementById('tailorProgressBar').style.width = '100%';
            document.getElementById('tailorProgressBar').style.background = 'var(--success)';
            
            // Show Success toast and update matching score badges live without forced page reload
            showGlobalToast('Resume Tailored & Profile Updated Successfully!');
            window.dispatchEvent(new CustomEvent('nexhire:profile_tailored', {
                detail: { job_id: currentActiveJobId, new_score: res.new_score || 100 }
            }));
            setTimeout(() => {
                closeTailorModal();
            }, 900);
        } else {
            alert(res.error || 'Failed to apply tailoring updates.');
        }
    })
    .catch(err => {
        console.error(err);
        btn.innerHTML = origText;
        btn.disabled = false;
        alert('An error occurred. Please try again.');
    });
}

function showGlobalToast(msg) {
    const t = document.createElement('div');
    t.textContent = msg;
    t.style.cssText = 'position:fixed;bottom:24px;right:24px;background:var(--accent);color:#000;padding:12px 20px;border-radius:12px;font-weight:600;z-index:19999;animation:fadeIn 0.3s;border:1px solid #000;box-shadow:0 10px 30px rgba(0,0,0,0.3)';
    document.body.appendChild(t);
    setTimeout(()=> {
        t.style.opacity = '0';
        t.style.transition = 'opacity 0.3s';
        setTimeout(()=>t.remove(), 300);
    }, 2500);
}
function goToResumeBuilder() {
    if (!currentActiveJobId) return;
    window.location.href = `<?= url('/seeker/resume-builder?job_id=') ?>${currentActiveJobId}`;
}
window.addEventListener('DOMContentLoaded', function() {
    if (window.NexHireActions) {
        window.NexHireActions.register({
            openTailorModal: openTailorModal,
            closeTailorModal: closeTailorModal,
            goToResumeBuilder: goToResumeBuilder,
            applyTailor: applyTailor
        });
    }
});
</script>
