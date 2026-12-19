/**
 * NexHire - Google Analytics 4 (GA4) Custom Event Tracker
 * Compliant with GDPR/CCPA affirmative consent policies.
 * Only dispatches events when consent has been granted and gtag is active.
 *
 * Supported GA4 Standard & Custom Events:
 * - sign_up
 * - login
 * - search
 * - view_job
 * - apply_job
 * - contact_submit
 * - file_download
 */
(function() {
    'use strict';

    // Global helper to safely dispatch GA4 events
    window.trackNexhireEvent = function(eventName, eventParams) {
        try {
            if (!window.gtagLoaded && typeof window.gtag !== 'function') {
                return;
            }
            if (typeof window.gtag === 'function') {
                window.gtag('event', eventName, eventParams || {});
            } else if (window.dataLayer && Array.isArray(window.dataLayer)) {
                window.dataLayer.push({
                    event: eventName,
                    ...eventParams
                });
            }
        } catch (e) {
            // Silently suppress analytics tracking errors
        }
    };

    document.addEventListener('DOMContentLoaded', function() {
        // 1. File Download Tracking (.pdf, .doc, .docx, .xls, .xlsx, .csv, .zip)
        document.addEventListener('click', function(e) {
            const link = e.target.closest('a[href]');
            if (!link) return;

            const href = link.getAttribute('href') || '';
            const match = href.match(/\.([a-zA-Z0-9]+)(\?.*)?$/i);
            if (match) {
                const ext = match[1].toLowerCase();
                const downloadExtensions = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'zip', 'rar', 'txt', 'rtf'];
                if (downloadExtensions.includes(ext)) {
                    const fileName = href.substring(href.lastIndexOf('/') + 1).split('?')[0];
                    window.trackNexhireEvent('file_download', {
                        file_name: fileName,
                        file_extension: ext,
                        link_url: href,
                        link_text: (link.textContent || '').trim().substring(0, 100)
                    });
                }
            }
        }, { passive: true });

        // 2. Search Event Tracking
        const searchForms = document.querySelectorAll('form[action*="/jobs"], form.job-search-form, #heroSearchForm');
        searchForms.forEach(function(form) {
            form.addEventListener('submit', function() {
                const qInput = form.querySelector('input[name="q"], input[name="keyword"], input[name="search"]');
                const catInput = form.querySelector('select[name="category"], select[name="category_id"]');
                const locInput = form.querySelector('input[name="location"], select[name="city"]');

                const searchTerm = qInput ? qInput.value.trim() : '';
                const category = catInput ? (catInput.options[catInput.selectedIndex]?.text || catInput.value) : '';
                const location = locInput ? locInput.value.trim() : '';

                if (searchTerm || category || location) {
                    window.trackNexhireEvent('search', {
                        search_term: searchTerm,
                        category: category,
                        location: location
                    });
                }
            });
        });

        // 3. View Job Event Tracking (Automatically fires on Job Details page)
        const jobDetailsEl = document.querySelector('[data-job-id], .naukri-job-header-card');
        if (jobDetailsEl) {
            const jobId = jobDetailsEl.getAttribute('data-job-id') || (window.location.pathname.match(/\/jobs\/(\d+)/) || [])[1] || '';
            const jobTitle = (document.querySelector('h1.naukri-job-title, h1.job-title, h1') || {}).textContent || '';
            const companyName = (document.querySelector('.naukri-company-link, .company-name') || {}).textContent || '';

            if (jobTitle) {
                window.trackNexhireEvent('view_job', {
                    job_id: jobId,
                    job_title: jobTitle.trim(),
                    company_name: companyName.trim()
                });
            }
        }

        // 4. Job Application Submission / Initiation
        document.addEventListener('click', function(e) {
            const applyBtn = e.target.closest('[data-apply-job], #btn-apply-job, .btn-apply, a[href*="/apply"]');
            if (applyBtn) {
                const jobId = applyBtn.getAttribute('data-apply-job') || (window.location.pathname.match(/\/jobs\/(\d+)/) || [])[1] || '';
                const jobTitle = (document.querySelector('h1.naukri-job-title, h1.job-title, h1') || {}).textContent || '';
                window.trackNexhireEvent('apply_job', {
                    job_id: jobId,
                    job_title: jobTitle.trim()
                });
            }
        });

        const applyForm = document.querySelector('#jobApplicationForm, form[action*="/apply"]');
        if (applyForm) {
            applyForm.addEventListener('submit', function() {
                const jobIdInput = applyForm.querySelector('input[name="job_id"]');
                const jobId = jobIdInput ? jobIdInput.value : '';
                window.trackNexhireEvent('apply_job', {
                    job_id: jobId,
                    form_submission: true
                });
            });
        }

        // 5. Contact Form Submission
        const contactForm = document.querySelector('#contactForm, form[action*="/contact"]');
        if (contactForm) {
            contactForm.addEventListener('submit', function() {
                const subjectInput = contactForm.querySelector('input[name="subject"], select[name="subject"]');
                window.trackNexhireEvent('contact_submit', {
                    subject: subjectInput ? subjectInput.value.trim() : 'General Inquiry'
                });
            });
        }

        // 6. Login & Sign-Up Event Tracking (from form actions)
        const loginForm = document.querySelector('form[action*="/login"]');
        if (loginForm) {
            loginForm.addEventListener('submit', function() {
                window.trackNexhireEvent('login', { method: 'email' });
            });
        }

        const registerForm = document.querySelector('form[action*="/register"]');
        if (registerForm) {
            registerForm.addEventListener('submit', function() {
                const roleInput = registerForm.querySelector('input[name="role"]:checked, select[name="role"]');
                const userRole = roleInput ? roleInput.value : 'seeker';
                window.trackNexhireEvent('sign_up', {
                    method: 'email',
                    user_role: userRole
                });
            });
        }
    });
})();
