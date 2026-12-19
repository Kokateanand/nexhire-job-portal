/* NexHire Job Details Interactions & Modals (externalized for caching & lean HTML) */
(function () {
    'use strict';
    const CFG = window.__NEXHIRE_JOB_DETAILS_CFG__ || {};
    (function () {
// Scroll Spy tabs highlight and smooth scroll offsets (High Performance RAF Engine)
document.addEventListener('DOMContentLoaded', function() {
    const tabLinks = document.querySelectorAll('.details-tab-item');
    const sections = document.querySelectorAll('.tab-section-target-marker');
    const stickyTabsNav = document.getElementById('detailsTabsNav');
    const mobileTopBar = document.querySelector('.mobile-details-top-bar');
    const mobileBottomBar = document.querySelector('.mobile-sticky-bottom-bar');
    const jobDetails = document.getElementById('job-details');
    
    // Smooth scroll jump with offset for header and tabs heights via delegation
    if (stickyTabsNav) {
        stickyTabsNav.addEventListener('click', function(e) {
            const link = e.target.closest('.details-tab-item');
            if (!link) return;
            e.preventDefault();
            const targetId = link.getAttribute('href');
            const targetSection = document.querySelector(targetId);
            if (targetSection) {
                const isMobile = window.innerWidth <= 768;
                const headerOffset = isMobile ? 120 : 140; 
                const elementPosition = targetSection.getBoundingClientRect().top;
                const offsetPosition = elementPosition + (window.pageYOffset || document.documentElement.scrollTop) - headerOffset;
                window.scrollTo({
                    top: offsetPosition,
                    behavior: 'smooth'
                });
            }
        });
    }

    // Consolidated RAF Scroll Spy and Sticky Bottom Bar Controller
    let scrollTicking = false;
    let currentActiveSectionId = '';

    function onScrollUpdate() {
        const pageY = window.pageYOffset || document.documentElement.scrollTop;
        const isMobile = window.innerWidth <= 768;
        const headerOffset = isMobile ? 130 : 150; 
        
        let newSectionId = '';
        sections.forEach(section => {
            if (pageY >= (section.offsetTop - headerOffset)) {
                newSectionId = section.getAttribute('id');
            }
        });

        // Targeted update: Only modify DOM classList when the active section actually changes!
        if (newSectionId !== currentActiveSectionId) {
            currentActiveSectionId = newSectionId;
            tabLinks.forEach(link => {
                const isMatch = link.getAttribute('href') === '#' + newSectionId;
                link.classList.toggle('active', isMatch);
            });
        }

        // Mobile sticky bottom bar visibility toggle
        if (mobileBottomBar && isMobile && jobDetails) {
            const rect = jobDetails.getBoundingClientRect();
            mobileBottomBar.classList.toggle('visible', rect.bottom > window.innerHeight);
        }

        scrollTicking = false;
    }

    window.addEventListener('scroll', function() {
        if (!scrollTicking) {
            window.requestAnimationFrame(onScrollUpdate);
            scrollTicking = true;
        }
    }, { passive: true });

    window.addEventListener('resize', function() {
        if (!scrollTicking) {
            window.requestAnimationFrame(onScrollUpdate);
            scrollTicking = true;
        }
    }, { passive: true });

    // Initial positioning
    onScrollUpdate();

    // Mobile similar jobs button smooth scroll
    const similarJobsLink = document.querySelector('.similar-jobs-btn');
    if (similarJobsLink) {
        similarJobsLink.addEventListener('click', function(e) {
            e.preventDefault();
            const target = document.querySelector('#similar-jobs');
            if (target) {
                const elementPosition = target.getBoundingClientRect().top;
                const offsetPosition = elementPosition + (window.pageYOffset || document.documentElement.scrollTop) - 80;
                window.scrollTo({
                    top: offsetPosition,
                    behavior: 'smooth'
                });
            }
        });
    }
});

function copyJobLink(url) {
    const btn = document.getElementById('copyLinkBtn');
    const enrichedUrl = (typeof window.buildUtmUrl === 'function') 
        ? window.buildUtmUrl(url, { utm_source: 'direct_share', utm_medium: 'social_share', utm_campaign: 'job_share' }) 
        : url;
    window.copyToClipboard(enrichedUrl, btn, { successMessage: 'Job link copied to clipboard!' });
}

function toggleSaveJobDetails(btn, jobId) {
    const isSaved = btn.classList.contains('saved');
    const url = isSaved ? `/seeker/unsave-job/${jobId}` : `/seeker/save-job/${jobId}`;
    
    fetch(url, {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'Content-Type': 'application/x-www-form-urlencoded'
        },
        body: 'csrf_token=' + encodeURIComponent(document.querySelector('input[name="csrf_token"]')?.value || '')
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            // Support both bookmark classes in mobile top bar & details body (targeted data attribute query)
            const allBtnInstances = document.querySelectorAll(`[data-save-job-id="${jobId}"]`);
            allBtnInstances.forEach(instance => {
                const heartIcon = instance.querySelector('.icon-heart');
                const bookmarkIcon = instance.querySelector('.fa-bookmark');
                const labelSpan = instance.querySelector('span');
                
                if (isSaved) {
                    instance.classList.remove('saved');
                    if (heartIcon) heartIcon.className = 'far fa-heart icon-heart';
                    if (bookmarkIcon) bookmarkIcon.className = 'far fa-bookmark';
                    if (labelSpan) labelSpan.textContent = 'Save';
                } else {
                    instance.classList.add('saved');
                    if (heartIcon) heartIcon.className = 'fas fa-heart icon-heart text-danger';
                    if (bookmarkIcon) bookmarkIcon.className = 'fas text-danger fa-bookmark';
                    if (labelSpan) labelSpan.textContent = 'Saved';
                }
            });
            showToast(isSaved ? 'Job unsaved successfully!' : 'Job saved successfully!', isSaved ? 'info' : 'success');
        } else {
            showToast(data.error || 'Failed to update job status.', 'error');
        }
    })
    .catch(err => {
        console.error(err);
        showToast('Network error, please try again.', 'error');
    });
}
function promptInstallApp(e) {
    if (window.deferredPrompt) {
        if (e) e.preventDefault();
        window.deferredPrompt.prompt();
        return false;
    }
}
if (window.NexHireActions) {
    window.NexHireActions.register({
        toggleSaveJobDetails: toggleSaveJobDetails,
        promptInstallApp: promptInstallApp
    });
}
    })();
    (function () {
        if (!CFG.helperJobTitle && !CFG.urls) return;
let currentJobIdForHelper = null;
const helperJobTitle = String(CFG.helperJobTitle || "");
const helperCompanyName = String(CFG.helperCompanyName || "");
const helperJobDesc = String(CFG.helperJobDesc || "");

function openFormHelper(jobId, applyUrl, jobTitle, companyName) {
    currentJobIdForHelper = jobId;
    window.open(applyUrl, '_blank');
    const drawer = document.getElementById('formHelperDrawer');
    drawer.classList.add('active');
    fetchProfileData();
    fetch(((CFG.urls && CFG.urls.applyExternal) || '/seeker/apply-external/') + jobId, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    });
}

function closeFormHelper() {
    document.getElementById('formHelperDrawer').classList.remove('active');
}

function fetchProfileData() {
    fetch((CFG.urls && CFG.urls.fetchProfile) || '/api/v1/seeker/resumes/fetch-profile')
        .then(res => res.json())
        .then(res => {
            if (res.success && res.data) {
                const profile = res.data.profile_data;
                document.getElementById('helper-name').value = profile.full_name || '';
                document.getElementById('helper-email').value = profile.email || '';
                document.getElementById('helper-phone').value = profile.mobile || '';
                document.getElementById('helper-summary').value = profile.profile_summary || '';
                document.getElementById('helper-cover-letter').value = 'Generating cover letter tailored for this job...';
                generateHelperCoverLetter();
            } else {
                console.error("Failed to load profile details.");
            }
        })
        .catch(err => console.error(err));
}

function generateHelperCoverLetter() {
    const statusText = document.getElementById('cl-status');
    const regenBtn = document.getElementById('btn-regen-cl');
    statusText.innerText = 'Analyzing requirements...';
    regenBtn.disabled = true;
    
    const formData = new FormData();
    formData.append('job_title', helperJobTitle);
    formData.append('company_name', helperCompanyName);
    formData.append('job_description', helperJobDesc);
    
    fetch((CFG.urls && CFG.urls.coverLetter) || '/api/v1/seeker/ai-tools/generate-cover-letter', {
        method: 'POST',
        body: formData,
        headers: { 'X-CSRF-TOKEN': String(CFG.csrfToken || '') }
    })
    .then(res => res.json())
    .then(res => {
        regenBtn.disabled = false;
        if (res.success && res.cover_letter) {
            document.getElementById('helper-cover-letter').value = res.cover_letter;
            statusText.innerText = res.is_ai ? '🤖 Cover letter generated by AI' : '✓ Letter generated (Template Fallback)';
        } else {
            document.getElementById('helper-cover-letter').value = 'Failed to generate tailored cover letter. Please edit manually.';
            statusText.innerText = 'Error generating letter';
        }
    })
    .catch(err => {
        regenBtn.disabled = false;
        document.getElementById('helper-cover-letter').value = 'Error generating cover letter. Please write manually.';
        statusText.innerText = 'Network error';
        console.error(err);
    });
}

function copyHelperText(elementId, btnElement) {
    const element = document.getElementById(elementId);
    if (!element) return;
    let textToCopy = element.tagName === 'INPUT' || element.tagName === 'TEXTAREA' ? element.value : element.innerText;
    window.copyToClipboard(textToCopy, btnElement, { successMessage: 'Copied to clipboard!' });
}
if (window.NexHireActions) {
    window.NexHireActions.register({
        closeFormHelper: closeFormHelper,
        copyHelperText: copyHelperText,
        generateHelperCoverLetter: generateHelperCoverLetter
    });
}
    })();
    (function () {
window.openReportJobModal = function(e) {
    if (e) e.preventDefault();
    const isLoggedIn = Boolean(CFG.isLoggedIn);
    if (!isLoggedIn) {
        if (typeof showAuthPromptModal === 'function') {
            showAuthPromptModal('Report Job Listing', 'Please log in to report suspicious jobs or recruiters demanding payments.');
        } else {
            window.location.href = (CFG.urls && CFG.urls.login) || '/login';
        }
        return;
    }
    const modal = document.getElementById('reportJobModal');
    if (modal) {
        modal.style.display = 'flex';
        document.getElementById('reportError').style.display = 'none';
        document.getElementById('reportSuccess').style.display = 'none';
        document.getElementById('reportForm').reset();
    }
};

window.closeReportJobModal = function() {
    const modal = document.getElementById('reportJobModal');
    if (modal) modal.style.display = 'none';
};

function submitJobReport(e) {
    e.preventDefault();
    const form = document.getElementById('reportForm');
    const submitBtn = document.getElementById('btnSubmitReport');
    const errorDiv = document.getElementById('reportError');
    const successDiv = document.getElementById('reportSuccess');
    
    errorDiv.style.display = 'none';
    successDiv.style.display = 'none';
    
    const originalText = submitBtn.innerHTML;
    submitBtn.disabled = true;
    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Submitting...';
    
    const formData = new FormData(form);
    
    fetch((CFG.urls && CFG.urls.report) || '/jobs/report', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    })
    .then(response => response.json().then(data => {
        if (!response.ok) {
            throw new Error(data.error || 'Server error.');
        }
        return data;
    }))
    .then(data => {
        if (data.success) {
            if (typeof window.showFormSuccess === 'function') {
                window.showFormSuccess(form, {
                    title: 'Report Submitted Successfully',
                    message: data.message || 'Thank you for reporting this listing. Our Trust & Safety team will investigate promptly.',
                    resetBtnText: 'Close',
                    autoResetMs: 3000,
                    onReset: () => closeReportJobModal()
                });
            } else {
                successDiv.innerText = data.message;
                successDiv.style.display = 'block';
                form.style.display = 'none';
            }
            setTimeout(() => {
                closeReportJobModal();
                form.style.display = 'block';
                form.reset();
            }, 3000);
        } else {
            throw new Error(data.error || 'Failed to submit report.');
        }
    })
    .catch(err => {
        console.error(err);
        if (typeof window.nexhireResetCaptchas === 'function') window.nexhireResetCaptchas();
        errorDiv.innerText = err.message;
        errorDiv.style.display = 'block';
    })
    .finally(() => {
        submitBtn.disabled = false;
        submitBtn.innerHTML = originalText;
    });
}
if (window.NexHireActions) {
    window.NexHireActions.register({
        openReportJobModal: window.openReportJobModal,
        closeReportJobModal: window.closeReportJobModal,
        submitJobReport: submitJobReport
    });
}
    })();
    (function () {
function openOneClickApplyModal() {
    document.getElementById('oneClickApplyModal').style.display = 'block';
    document.body.style.overflow = 'hidden';
}

function closeOneClickApplyModal() {
    document.getElementById('oneClickApplyModal').style.display = 'none';
    document.body.style.overflow = '';
}

function toggleCoverLetterTextArea() {
    const toggle = document.getElementById('aiCoverLetterToggle');
    const wrapper = document.getElementById('customCoverLetterWrapper');
    const note = document.getElementById('aiCoverLetterNote');
    
    if (toggle.checked) {
        wrapper.style.display = 'none';
        note.style.display = 'block';
    } else {
        wrapper.style.display = 'block';
        note.style.display = 'none';
    }
}

function submitOneClickApply(e) {
    e.preventDefault();
    const form = document.getElementById('oneClickApplyForm');
    const errorDiv = document.getElementById('oneClickApplyError');
    const submitBtn = document.getElementById('submitOneClickBtn');
    
    errorDiv.style.display = 'none';
    errorDiv.innerText = '';
    
    const originalBtnText = submitBtn.innerHTML;
    submitBtn.disabled = true;
    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Submitting...';
    
    const formData = new FormData(form);
    const aiToggle = document.getElementById('aiCoverLetterToggle');
    if (aiToggle && aiToggle.checked) {
        formData.set('quick_apply', '1');
    } else {
        formData.set('quick_apply', '0');
    }
    
    fetch((CFG.urls && CFG.urls.apply) || '', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    })
    .then(response => {
        return response.json().then(data => {
            if (!response.ok) {
                throw new Error(data.error || 'Server error. Please try again.');
            }
            return data;
        });
    })
    .then(data => {
        if (data.success) {
            document.getElementById('oneClickApplyModal').style.display = 'none';
            document.getElementById('applySuccessSplash').style.display = 'block';
        } else {
            throw new Error(data.error || 'Failed to submit application.');
        }
    })
    .catch(err => {
        console.error(err);
        if (typeof window.nexhireResetCaptchas === 'function') window.nexhireResetCaptchas();
        errorDiv.innerText = err.message;
        errorDiv.style.display = 'block';
        submitBtn.disabled = false;
        submitBtn.innerHTML = originalBtnText;
    });
}
function closeApplySuccessSplash() {
    const el = document.getElementById('applySuccessSplash');
    if (el) el.style.display = 'none';
    document.body.style.overflow = '';
}
function closeApplySuccessSplashBackdrop(e) {
    const el = document.getElementById('applySuccessSplash');
    if (e && el && e.target === el) closeApplySuccessSplash();
}
if (window.NexHireActions) {
    window.NexHireActions.register({
        openOneClickApplyModal: openOneClickApplyModal,
        closeOneClickApplyModal: closeOneClickApplyModal,
        toggleCoverLetterTextArea: toggleCoverLetterTextArea,
        submitOneClickApply: submitOneClickApply,
        closeApplySuccessSplash: closeApplySuccessSplash,
        closeApplySuccessSplashBackdrop: closeApplySuccessSplashBackdrop
    });
}
    })();
})();
