/**
 * NexHire - ATS Resume Builder Interactive Editor Engine
 */

function getResumeApiUrl(endpoint) {
    const base = window.resumeBuilderBaseUrl || '';
    return base + (endpoint.startsWith('/') ? endpoint : '/' + endpoint);
}

// State Management
let resumeState = {
    id: 0,
    is_primary: 0,
    title: 'Default Profile (Old Resume)',
    template: '1',
    profile_data: {
        full_name: '',
        profile_headline: '',
        email: '',
        mobile: '',
        city: '',
        state: '',
        profile_summary: '',
        linkedin: '',
        github: '',
        portfolio_url: '',
        languages: '',
        strengths: '',
        passions: '',
        declaration: '',
        projects: [],
        certifications: []
    },
    education_data: [],
    experience_data: [],
    skills_data: [],
    settings_data: {
        pageSize: 'a4',
        orientation: 'portrait',
        margins: 'normal',
        fontFamily: 'inter'
    }
};

const templatesMetadata = [
    { id: '1', title: 'Modern Tech Standard', color: '#4f46e5' },
    { id: '2', title: 'Strict ATS Functional', color: '#111111' },
    { id: '3', title: 'Executive Traditional', color: '#0f2c59' },
    { id: '4', title: 'Slate Minimalist', color: '#475569' },
    { id: '5', title: 'Two-Column Sidebar', color: '#059669' },
    { id: '6', title: 'Indigo Header Block', color: '#4f46e5' },
    { id: '7', title: 'Emerald Manager', color: '#059669' },
    { id: '8', title: 'Teal Analyst Accent', color: '#0d9488' },
    { id: '9', title: 'Left Accent Stripe', color: '#6366f1' },
    { id: '10', title: 'Centered Academic', color: '#000000' },
    { id: '11', title: 'Bold Divider Modern', color: '#111111' },
    { id: '12', title: 'Right Column Sidebar', color: '#0f2c59' },
    { id: '13', title: 'Warm Amber Editorial', color: '#92400e' },
    { id: '14', title: 'Nordic Clean Minimal', color: '#1f2937' },
    { id: '15', title: 'Corporate Executive', color: '#1e3a8a' },
    { id: '16', title: 'Compact High Density', color: '#27272a' },
    { id: '17', title: 'Simple Student Accent', color: '#22c55e' },
    { id: '18', title: 'Chic Modern Slate', color: '#18181b' },
    { id: '19', title: 'Left Heavy Layout', color: '#3b82f6' },
    { id: '20', title: 'Classic Volume ATS', color: '#71717a' }
];

document.addEventListener('DOMContentLoaded', function() {
    renderTemplatesSelector();
    
    // Check if we are pre-populating with tailored data from the controller
    if (window.tailoredResumeData) {
        prepopulateTailoredData(window.tailoredResumeData);
    } else {
        // Otherwise load active profile data initially as old resume defaults
        fetchProfileDefault();
    }

    // Loadsaved resumes list in dropdown
    fetchResumesList();
});

// Build Visual Picker Grid
function renderTemplatesSelector() {
    const container = document.querySelector('.template-grid');
    container.innerHTML = '';
    
    templatesMetadata.forEach(t => {
        const card = document.createElement('div');
        card.className = `template-picker-card ${resumeState.template === t.id ? 'active' : ''}`;
        card.style.borderTopColor = t.color;
        card.innerHTML = `
            <div style="font-weight:700; margin-bottom:4px; font-size:12px; color:var(--text-primary)">T-${t.id}</div>
            <div style="font-size:10px; color:var(--text-secondary)">${t.title}</div>
        `;
        card.onclick = function() {
            document.querySelectorAll('.template-picker-card').forEach(c => c.classList.remove('active'));
            card.classList.add('active');
            resumeState.template = t.id;
            renderPreview();
        };
        container.appendChild(card);
    });
}

function getResumeDraftKey() {
    const sel = document.getElementById('resumeSelector');
    const v = sel ? sel.value : 'profile';
    const keyPart = resumeState.id && resumeState.id > 0 ? String(resumeState.id) : (v || 'profile');
    return 'nexhire_draft_resume_builder_' + keyPart;
}

let nhResumeDraftTimer = null;
function saveResumeDraftNow() {
    if (window.__nhResumeHydrating) return;
    try {
        const titleEl = document.getElementById('resumeTitleInput');
        const titleGroup = document.getElementById('resumeTitleGroup');
        if (titleEl && titleGroup && titleGroup.style.display !== 'none' && titleEl.value.trim()) {
            resumeState.title = titleEl.value.trim();
        }
        localStorage.setItem(getResumeDraftKey(), JSON.stringify({
            updatedAt: Date.now(),
            state: resumeState
        }));
    } catch (e) {}
}

function clearResumeDraftNow() {
    try {
        localStorage.removeItem(getResumeDraftKey());
        localStorage.removeItem('nexhire_draft_resume_builder_profile');
        localStorage.removeItem('nexhire_draft_resume_builder_new');
    } catch (e) {}
    const banner = document.getElementById('nhResumeDraftBanner');
    if (banner) banner.remove();
}

function applySavedResumeDraftIfNewer() {
    try {
        const key = getResumeDraftKey();
        const raw = localStorage.getItem(key);
        if (!raw) return;
        const parsed = JSON.parse(raw);
        if (!parsed || !parsed.state || (Date.now() - (parsed.updatedAt || 0) > 7 * 86400 * 1000)) {
            localStorage.removeItem(key);
            return;
        }
        const serverSnapshot = JSON.stringify(resumeState);
        const draftSnapshot = JSON.stringify(parsed.state);
        if (serverSnapshot === draftSnapshot) return;

        const originalState = JSON.parse(serverSnapshot);
        resumeState = parsed.state;
        window.__nhResumeHydrating = true;
        try {
            const titleEl = document.getElementById('resumeTitleInput');
            if (titleEl && resumeState.title) titleEl.value = resumeState.title;
            populateFormFromState();
            renderPreview();
        } finally {
            window.__nhResumeHydrating = false;
        }

        const host = document.querySelector('.dashboard-header');
        if (host && !document.getElementById('nhResumeDraftBanner')) {
            const banner = document.createElement('div');
            banner.id = 'nhResumeDraftBanner';
            banner.className = 'no-print';
            banner.style.cssText = 'width:100%;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:10px 14px;border-radius:10px;background:rgba(79,70,229,0.08);border:1px solid rgba(79,70,229,0.28);font-size:13px;';
            banner.innerHTML = '<span><i class="fas fa-history nh-mr-6"></i> <strong>Unsaved resume edits restored</strong> from your browser session.</span>';
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn btn-outline btn-xs';
            btn.textContent = 'Discard Unsaved Draft';
            btn.addEventListener('click', function () {
                resumeState = originalState;
                clearResumeDraftNow();
                window.__nhResumeHydrating = true;
                try {
                    populateFormFromState();
                    renderPreview();
                } finally {
                    window.__nhResumeHydrating = false;
                }
            });
            banner.appendChild(btn);
            host.appendChild(banner);
        }
    } catch (e) {}
}

// Fetch default profile data (acting as the old resume)
function fetchProfileDefault() {
    fetch(getResumeApiUrl('/api/v1/seeker/resumes/fetch-profile'))
        .then(r => r.json())
        .then(res => {
            if (res.success) {
                window.__nhResumeHydrating = true;
                try {
                    resumeState.profile_data = res.data.profile_data;
                    resumeState.education_data = res.data.education_data;
                    resumeState.experience_data = res.data.experience_data;
                    resumeState.skills_data = res.data.skills_data;

                    populateFormFromState();
                    renderPreview();
                } finally {
                    window.__nhResumeHydrating = false;
                }
                applySavedResumeDraftIfNewer();
            }
        });
}

// Prepopulate tailored job data directly from controller
function prepopulateTailoredData(data) {
    fetch(getResumeApiUrl('/api/v1/seeker/resumes/fetch-profile'))
        .then(r => r.json())
        .then(res => {
            if (res.success) {
                resumeState.profile_data = res.data.profile_data;
                resumeState.education_data = res.data.education_data;
                resumeState.experience_data = res.data.experience_data;
                resumeState.skills_data = res.data.skills_data;
                
                // Overwrite with tailored information
                resumeState.title = "Tailored for: " + data.job_title;
                resumeState.profile_data.profile_summary = data.tailored_summary;
                resumeState.profile_data.profile_headline = data.job_title;
                
                // Append missing skills to skills array if not already present
                const currentSkillsLower = resumeState.skills_data.map(s => s.skill_name.toLowerCase().trim());
                data.missing_skills.forEach(skill => {
                    if (!currentSkillsLower.includes(skill.toLowerCase().trim())) {
                        resumeState.skills_data.push({ skill_name: skill });
                    }
                });

                // Display version name box immediately
                document.getElementById('resumeSelector').value = 'new';
                document.getElementById('resumeTitleGroup').style.display = 'block';
                window.__nhResumeHydrating = true;
                try {
                    document.getElementById('resumeTitleInput').value = resumeState.title;
                    populateFormFromState();
                    renderPreview();
                } finally {
                    window.__nhResumeHydrating = false;
                }
                applySavedResumeDraftIfNewer();
            }
        });
}

// Populate UI Form inputs from internal state
function populateFormFromState() {
    document.getElementById('infoFullName').value = resumeState.profile_data.full_name || '';
    document.getElementById('infoHeadline').value = resumeState.profile_data.profile_headline || '';
    document.getElementById('infoEmail').value = resumeState.profile_data.email || '';
    document.getElementById('infoMobile').value = resumeState.profile_data.mobile || '';
    document.getElementById('infoCity').value = resumeState.profile_data.city || '';
    document.getElementById('infoState').value = resumeState.profile_data.state || '';
    document.getElementById('infoSummary').value = resumeState.profile_data.profile_summary || '';
    
    // Social & Professional links
    document.getElementById('infoLinkedIn').value = resumeState.profile_data.linkedin || '';
    document.getElementById('infoGitHub').value = resumeState.profile_data.github || '';
    document.getElementById('infoPortfolio').value = resumeState.profile_data.portfolio_url || '';
    
    // Core details & extra lists
    document.getElementById('infoLanguages').value = resumeState.profile_data.languages || '';
    document.getElementById('infoStrengths').value = resumeState.profile_data.strengths || '';
    document.getElementById('infoPassions').value = resumeState.profile_data.passions || '';
    document.getElementById('infoDeclaration').value = resumeState.profile_data.declaration || '';
    
    // Page settings
    document.getElementById('settingPageSize').value = resumeState.settings_data.pageSize || 'a4';
    document.getElementById('settingOrientation').value = resumeState.settings_data.orientation || 'portrait';
    document.getElementById('settingMargins').value = resumeState.settings_data.margins || 'normal';
    document.getElementById('settingFont').value = resumeState.settings_data.fontFamily || 'inter';
    
    // Select visual picker card
    document.querySelectorAll('.template-picker-card').forEach(c => c.classList.remove('active'));
    const activeCard = Array.from(document.querySelectorAll('.template-picker-card')).find(c => {
        return c.innerText.includes(`T-${resumeState.template}`);
    });
    if (activeCard) activeCard.classList.add('active');
 
    renderExperienceList();
    renderEducationList();
    renderSkillsList();
    renderProjectsList();
    renderCertificationsList();
    updateLayoutSettings();
}
 
// Update State from standard form inputs
function updateStateFromForm() {
    resumeState.profile_data.full_name = document.getElementById('infoFullName').value;
    resumeState.profile_data.profile_headline = document.getElementById('infoHeadline').value;
    resumeState.profile_data.email = document.getElementById('infoEmail').value;
    resumeState.profile_data.mobile = document.getElementById('infoMobile').value;
    resumeState.profile_data.city = document.getElementById('infoCity').value;
    resumeState.profile_data.state = document.getElementById('infoState').value;
    resumeState.profile_data.profile_summary = document.getElementById('infoSummary').value;
    
    resumeState.profile_data.linkedin = document.getElementById('infoLinkedIn').value;
    resumeState.profile_data.github = document.getElementById('infoGitHub').value;
    resumeState.profile_data.portfolio_url = document.getElementById('infoPortfolio').value;
    resumeState.profile_data.languages = document.getElementById('infoLanguages').value;
    resumeState.profile_data.strengths = document.getElementById('infoStrengths').value;
    resumeState.profile_data.passions = document.getElementById('infoPassions').value;
    resumeState.profile_data.declaration = document.getElementById('infoDeclaration').value;
    
    renderPreview();
}

// Page settings update
function updateLayoutSettings() {
    resumeState.settings_data.pageSize = document.getElementById('settingPageSize').value;
    resumeState.settings_data.orientation = document.getElementById('settingOrientation').value;
    resumeState.settings_data.margins = document.getElementById('settingMargins').value;
    resumeState.settings_data.fontFamily = document.getElementById('settingFont').value;
    
    // Render dynamic CSS overrides for print media
    const sizeMap = {
        'a4': '210mm 297mm',
        'a3': '297mm 420mm',
        'letter': '8.5in 11in'
    };
    
    const size = sizeMap[resumeState.settings_data.pageSize];
    const orientation = resumeState.settings_data.orientation;
    
    const marginMap = {
        'normal': '20mm',
        'compact': '10mm',
        'wide': '30mm'
    };
    const paddingVal = marginMap[resumeState.settings_data.margins];
    
    const fontMap = {
        'inter': "'Inter', sans-serif",
        'outfit': "'Outfit', sans-serif",
        'georgia': "Georgia, serif",
        'times': "'Times New Roman', Times, serif",
        'calibri': "Calibri, Arial, sans-serif",
        'courier': "'Courier New', monospace"
    };
    const fontVal = fontMap[resumeState.settings_data.fontFamily];
    
    // Inject dynamic CSS rules into document
    const styleEl = document.getElementById('dynamic-layout-styles');
    styleEl.innerHTML = `
        .resume-sheet {
            padding: ${paddingVal} !important;
            font-family: ${fontVal} !important;
        }
        @media print {
            @page {
                size: ${size} ${orientation};
                margin: 0 !important;
            }
            .resume-sheet {
                padding: ${paddingVal} !important;
                font-family: ${fontVal} !important;
            }
        }
    `;
    
    // Adjust preview canvas dimensions on screen
    const sheet = document.getElementById('resume-sheet');
    if (resumeState.settings_data.pageSize === 'a3') {
        sheet.style.width = orientation === 'landscape' ? '420mm' : '297mm';
        sheet.style.minHeight = orientation === 'landscape' ? '297mm' : '420mm';
    } else if (resumeState.settings_data.pageSize === 'letter') {
        sheet.style.width = orientation === 'landscape' ? '11in' : '8.5in';
        sheet.style.minHeight = orientation === 'landscape' ? '8.5in' : '11in';
    } else { // a4
        sheet.style.width = orientation === 'landscape' ? '297mm' : '210mm';
        sheet.style.minHeight = orientation === 'landscape' ? '210mm' : '297mm';
    }
    
    renderPreview();
}

// Work Experience dynamic list
function bindRbCard(card, idx, onRemove, onField, onToggle) {
    const rm = card.querySelector('.repeater-close, .skill-tag-remove');
    if (rm && onRemove) rm.addEventListener('click', () => onRemove(idx));
    card.querySelectorAll('[data-rb-field]').forEach(el => {
        const evt = (el.type === 'checkbox') ? 'change' : 'input';
        el.addEventListener(evt, () => {
            if (el.type === 'checkbox' && onToggle) onToggle(idx, el.checked);
            else if (onField) onField(idx, el.dataset.rbField, el.value);
        });
    });
}

function renderExperienceList() {
    const container = document.getElementById('experienceListContainer');
    container.innerHTML = '';
    
    resumeState.experience_data.forEach((exp, idx) => {
        const card = document.createElement('div');
        card.className = 'repeater-card';
        card.innerHTML = `
            <button type="button" class="repeater-close">&times;</button>
            <div class="grid grid-2 gap-2 mb-2" style="margin-bottom:8px">
                <div>
                    <label style="font-size:11px">Company</label>
                    <input type="text" value="${escapeHTML(exp.company_name || '')}" class="form-control form-control-sm" style="padding:6px 10px; font-size:13px" data-rb-field="company_name">
                </div>
                <div>
                    <label style="font-size:11px">Designation</label>
                    <input type="text" value="${escapeHTML(exp.designation || '')}" class="form-control form-control-sm" style="padding:6px 10px; font-size:13px" data-rb-field="designation">
                </div>
            </div>
            <div class="grid grid-2 gap-2 mb-2" style="margin-bottom:8px">
                <div>
                    <label style="font-size:11px">From Date</label>
                    <input type="date" value="${escapeHTML(exp.from_date || '')}" class="form-control form-control-sm" style="padding:6px 10px; font-size:13px" data-rb-field="from_date">
                </div>
                <div>
                    <label style="font-size:11px">To Date</label>
                    <input type="date" value="${escapeHTML(exp.to_date || '')}" class="form-control form-control-sm" style="padding:6px 10px; font-size:13px" ${exp.is_current ? 'disabled' : ''} data-rb-field="to_date">
                </div>
            </div>
            <div class="form-group" style="margin-bottom:8px">
                <label style="font-size:11px; display:inline-flex; align-items:center; gap:6px; cursor:pointer">
                    <input type="checkbox" ${exp.is_current ? 'checked' : ''} data-rb-field="is_current"> Currently Work Here
                </label>
            </div>
            <div class="form-group" style="margin-bottom:0">
                <label style="font-size:11px">Job Description</label>
                <textarea class="form-control form-control-sm" style="padding:6px 10px; font-size:13px; min-height:60px" data-rb-field="description">${escapeHTML(exp.description || '')}</textarea>
            </div>
        `;
        bindRbCard(card, idx, removeExperienceItem, updateExperienceField, toggleExperienceCurrent);
        container.appendChild(card);
    });
}

function addExperienceItem() {
    resumeState.experience_data.push({
        company_name: '',
        designation: '',
        from_date: '',
        to_date: '',
        is_current: false,
        description: ''
    });
    renderExperienceList();
    renderPreview();
}

function updateExperienceField(idx, field, value) {
    resumeState.experience_data[idx][field] = value;
    renderPreview();
}

function toggleExperienceCurrent(idx, isChecked) {
    resumeState.experience_data[idx].is_current = isChecked ? 1 : 0;
    if (isChecked) {
        resumeState.experience_data[idx].to_date = '';
    }
    renderExperienceList();
    renderPreview();
}

function removeExperienceItem(idx) {
    resumeState.experience_data.splice(idx, 1);
    renderExperienceList();
    renderPreview();
}

// Education dynamic list
function renderEducationList() {
    const container = document.getElementById('educationListContainer');
    container.innerHTML = '';
    
    resumeState.education_data.forEach((edu, idx) => {
        const card = document.createElement('div');
        card.className = 'repeater-card';
        card.innerHTML = `
            <button type="button" class="repeater-close">&times;</button>
            <div class="grid grid-2 gap-2 mb-2" style="margin-bottom:8px">
                <div>
                    <label style="font-size:11px">Degree</label>
                    <input type="text" value="${escapeHTML(edu.degree || '')}" class="form-control form-control-sm" style="padding:6px 10px; font-size:13px" data-rb-field="degree">
                </div>
                <div>
                    <label style="font-size:11px">Field of Study</label>
                    <input type="text" value="${escapeHTML(edu.field_of_study || '')}" class="form-control form-control-sm" style="padding:6px 10px; font-size:13px" data-rb-field="field_of_study">
                </div>
            </div>
            <div class="grid grid-2 gap-2" style="margin-bottom:0">
                <div>
                    <label style="font-size:11px">Institution</label>
                    <input type="text" value="${escapeHTML(edu.institution || '')}" class="form-control form-control-sm" style="padding:6px 10px; font-size:13px" data-rb-field="institution">
                </div>
                <div>
                    <label style="font-size:11px">Passing Year / Percentage</label>
                    <div style="display:flex; gap:6px">
                        <input type="number" placeholder="Year" value="${escapeHTML(edu.year_of_passing || '')}" class="form-control form-control-sm" style="padding:6px 10px; font-size:13px; width:65%" data-rb-field="year_of_passing">
                        <input type="text" placeholder="%" value="${escapeHTML(edu.percentage || '')}" class="form-control form-control-sm" style="padding:6px 10px; font-size:13px; width:35%" data-rb-field="percentage">
                    </div>
                </div>
            </div>
        `;
        bindRbCard(card, idx, removeEducationItem, updateEducationField);
        container.appendChild(card);
    });
}

function addEducationItem() {
    resumeState.education_data.push({
        degree: '',
        field_of_study: '',
        institution: '',
        year_of_passing: '',
        percentage: ''
    });
    renderEducationList();
    renderPreview();
}

function updateEducationField(idx, field, value) {
    resumeState.education_data[idx][field] = value;
    renderPreview();
}

function removeEducationItem(idx) {
    resumeState.education_data.splice(idx, 1);
    renderEducationList();
    renderPreview();
}

// Skills tags manager
function renderSkillsList() {
    const container = document.getElementById('skillsContainer');
    container.innerHTML = '';
    
    resumeState.skills_data.forEach((s, idx) => {
        const pill = document.createElement('span');
        pill.className = 'skill-tag-pill';
        pill.innerHTML = `
            <span>${escapeHTML(s.skill_name || '')}</span>
            <button type="button" class="skill-tag-remove">&times;</button>
        `;
        bindRbCard(pill, idx, removeSkillTag);
        container.appendChild(pill);
    });
    
    if (resumeState.skills_data.length === 0) {
        container.innerHTML = '<span style="font-style:italic; color:var(--text-muted); font-size:12px">No skills added yet.</span>';
    }
}

function addSkillTag() {
    const input = document.getElementById('skillInput');
    const val = input.value.trim();
    if (val) {
        // Prevent duplicate
        const exists = resumeState.skills_data.some(s => s.skill_name.toLowerCase() === val.toLowerCase());
        if (!exists) {
            resumeState.skills_data.push({ skill_name: val });
            renderSkillsList();
            renderPreview();
        }
        input.value = '';
    }
}

function removeSkillTag(idx) {
    resumeState.skills_data.splice(idx, 1);
    renderSkillsList();
    renderPreview();
}

// Projects dynamic list
function renderProjectsList() {
    const container = document.getElementById('projectsListContainer');
    container.innerHTML = '';
    
    if (!resumeState.profile_data.projects) {
        resumeState.profile_data.projects = [];
    }
    
    resumeState.profile_data.projects.forEach((proj, idx) => {
        const card = document.createElement('div');
        card.className = 'repeater-card';
        card.innerHTML = `
            <button type="button" class="repeater-close">&times;</button>
            <div class="grid grid-2 gap-2 mb-2" style="margin-bottom:8px">
                <div>
                    <label style="font-size:11px">Project Title</label>
                    <input type="text" value="${escapeHTML(proj.project_name || '')}" class="form-control form-control-sm" style="padding:6px 10px; font-size:13px" data-rb-field="project_name">
                </div>
                <div>
                    <label style="font-size:11px">Technologies Used</label>
                    <input type="text" value="${escapeHTML(proj.technologies || '')}" class="form-control form-control-sm" style="padding:6px 10px; font-size:13px" placeholder="e.g. PHP, React" data-rb-field="technologies">
                </div>
            </div>
            <div class="form-group" style="margin-bottom:8px">
                <label style="font-size:11px">Project Link / URL</label>
                <input type="text" value="${escapeHTML(proj.project_link || '')}" class="form-control form-control-sm" style="padding:6px 10px; font-size:13px" placeholder="e.g. https://github.com/..." data-rb-field="project_link">
            </div>
            <div class="form-group" style="margin-bottom:0">
                <label style="font-size:11px">Project Description</label>
                <textarea class="form-control form-control-sm" style="padding:6px 10px; font-size:13px; min-height:60px" data-rb-field="description">${escapeHTML(proj.description || '')}</textarea>
            </div>
        `;
        bindRbCard(card, idx, removeProjectItem, updateProjectField);
        container.appendChild(card);
    });
}

function addProjectItem() {
    if (!resumeState.profile_data.projects) {
        resumeState.profile_data.projects = [];
    }
    resumeState.profile_data.projects.push({
        project_name: '',
        technologies: '',
        project_link: '',
        description: ''
    });
    renderProjectsList();
    renderPreview();
}

function updateProjectField(idx, field, value) {
    resumeState.profile_data.projects[idx][field] = value;
    renderPreview();
}

function removeProjectItem(idx) {
    resumeState.profile_data.projects.splice(idx, 1);
    renderProjectsList();
    renderPreview();
}

// Certifications dynamic list
function renderCertificationsList() {
    const container = document.getElementById('certificationsListContainer');
    container.innerHTML = '';
    
    if (!resumeState.profile_data.certifications) {
        resumeState.profile_data.certifications = [];
    }
    
    resumeState.profile_data.certifications.forEach((cert, idx) => {
        const card = document.createElement('div');
        card.className = 'repeater-card';
        card.innerHTML = `
            <button type="button" class="repeater-close">&times;</button>
            <div class="grid grid-3 gap-2" style="margin-bottom:0">
                <div style="grid-column: span 2">
                    <label style="font-size:11px">Certification Name</label>
                    <input type="text" value="${escapeHTML(cert.title || '')}" class="form-control form-control-sm" style="padding:6px 10px; font-size:13px" data-rb-field="title">
                </div>
                <div>
                    <label style="font-size:11px">Institution / Year</label>
                    <div style="display:flex; gap:6px">
                        <input type="text" placeholder="Org" value="${escapeHTML(cert.institution || '')}" class="form-control form-control-sm" style="padding:6px 10px; font-size:13px; width:60%" data-rb-field="institution">
                        <input type="text" placeholder="Year" value="${escapeHTML(cert.year || '')}" class="form-control form-control-sm" style="padding:6px 10px; font-size:13px; width:40%" data-rb-field="year">
                    </div>
                </div>
            </div>
        `;
        bindRbCard(card, idx, removeCertificationItem, updateCertificationField);
        container.appendChild(card);
    });
}

function addCertificationItem() {
    if (!resumeState.profile_data.certifications) {
        resumeState.profile_data.certifications = [];
    }
    resumeState.profile_data.certifications.push({
        title: '',
        institution: '',
        year: ''
    });
    renderCertificationsList();
    renderPreview();
}

function updateCertificationField(idx, field, value) {
    resumeState.profile_data.certifications[idx][field] = value;
    renderPreview();
}

function removeCertificationItem(idx) {
    resumeState.profile_data.certifications.splice(idx, 1);
    renderCertificationsList();
    renderPreview();
}

let savedResumesList = [];

function updatePrimaryResumeUi() {
    const primaryBadge = document.getElementById('primaryResumeBadge');
    const setPrimaryBtn = document.getElementById('setPrimaryResumeBtn');
    const isSaved = Number(resumeState.id) > 0;
    const isPrimary = isSaved && Number(resumeState.is_primary) === 1;

    if (primaryBadge) {
        primaryBadge.style.display = isPrimary ? 'inline-flex' : 'none';
    }
    if (setPrimaryBtn) {
        setPrimaryBtn.style.display = (isSaved && !isPrimary) ? 'inline-flex' : 'none';
    }
}

function renderSavedResumesList() {
    const listEl = document.getElementById('savedResumesList');
    if (!listEl) return;

    listEl.innerHTML = '';
    if (!Array.isArray(savedResumesList) || savedResumesList.length === 0) {
        listEl.style.display = 'none';
        return;
    }

    listEl.style.display = 'flex';
    savedResumesList.forEach(r => {
        const rid = Number(r.id);
        const isPrimary = Number(r.is_primary) === 1;
        const isActive = Number(resumeState.id) === rid;

        const row = document.createElement('div');
        row.className = 'saved-resume-row';
        row.dataset.resumeId = String(rid);
        row.style.cssText = 'display:flex; align-items:center; justify-content:space-between; gap:8px; padding:8px 10px; border-radius:8px; border:1px solid ' + (isActive ? 'var(--primary)' : 'var(--border-color)') + '; background:var(--bg-secondary); font-size:12.5px;';

        const titleBtn = document.createElement('button');
        titleBtn.type = 'button';
        titleBtn.className = 'btn-link';
        titleBtn.style.cssText = 'background:none; border:none; padding:0; text-align:left; cursor:pointer; color:var(--text-primary); font-weight:' + (isActive ? '700' : '500') + '; flex:1; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;';
        titleBtn.textContent = r.title || ('Resume #' + rid);
        titleBtn.addEventListener('click', function () {
            const sel = document.getElementById('resumeSelector');
            if (sel) {
                sel.value = String(rid);
                loadSelectedResume();
            }
        });
        row.appendChild(titleBtn);

        if (isPrimary) {
            const badge = document.createElement('span');
            badge.className = 'badge badge-success primary-resume-badge';
            badge.style.cssText = 'font-size:11px; padding:2px 8px; flex-shrink:0;';
            badge.innerHTML = '<i class="fas fa-star"></i> Primary';
            row.appendChild(badge);
        } else {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn btn-outline btn-xs set-primary-resume-btn';
            btn.dataset.resumeId = String(rid);
            btn.style.cssText = 'flex-shrink:0;';
            btn.innerHTML = '<i class="far fa-star"></i> Set as Primary';
            btn.addEventListener('click', function () {
                setPrimaryResume(rid);
            });
            row.appendChild(btn);
        }

        listEl.appendChild(row);
    });
}

// Fetch saved resumes for version dropdown
function fetchResumesList() {
    fetch(getResumeApiUrl('/api/v1/seeker/resumes/list'))
        .then(r => r.json())
        .then(res => {
            if (res.success) {
                savedResumesList = Array.isArray(res.resumes) ? res.resumes : [];
                const selector = document.getElementById('resumeSelector');
                const prevVal = selector ? selector.value : 'profile';
                // Keep the first two default options
                selector.innerHTML = `
                    <option value="profile">Default Profile (Old Resume)</option>
                    <option value="new">+ Create New Resume</option>
                `;
                savedResumesList.forEach(r => {
                    const opt = document.createElement('option');
                    opt.value = String(r.id);
                    const isPrimary = Number(r.is_primary) === 1;
                    opt.dataset.isPrimary = isPrimary ? '1' : '0';
                    opt.textContent = isPrimary ? `${r.title} (Primary)` : (r.title || `Resume #${r.id}`);
                    selector.appendChild(opt);
                });
                
                // Select active one if it was just saved, or preserve user's 'new' choice
                if (resumeState.id > 0) {
                    selector.value = String(resumeState.id);
                    const matched = savedResumesList.find(r => Number(r.id) === Number(resumeState.id));
                    if (matched) {
                        resumeState.is_primary = Number(matched.is_primary) === 1 ? 1 : 0;
                    }
                } else if (prevVal === 'new') {
                    selector.value = 'new';
                }

                renderSavedResumesList();
                updatePrimaryResumeUi();
            }
        });
}

function setPrimaryResume(resumeId) {
    const id = parseInt(resumeId, 10);
    if (!id || id <= 0) return;

    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const token = csrfMeta ? csrfMeta.getAttribute('content') : '';
    const fd = new FormData();
    fd.append('_csrf_token', token);

    fetch(getResumeApiUrl('/api/v1/seeker/resumes/set-primary/' + id), {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json'
        },
        body: fd
    })
    .then(async r => {
        const res = await r.json().catch(() => null);
        if (r.ok && res && res.success) {
            savedResumesList = savedResumesList.map(item => Object.assign({}, item, {
                is_primary: Number(item.id) === id ? 1 : 0
            }));
            if (Number(resumeState.id) === id) {
                resumeState.is_primary = 1;
            } else if (Number(resumeState.id) > 0) {
                resumeState.is_primary = 0;
            }
            const selector = document.getElementById('resumeSelector');
            if (selector) {
                Array.from(selector.options).forEach(opt => {
                    const optId = parseInt(opt.value, 10);
                    if (optId > 0) {
                        const baseTitle = opt.textContent.replace(/\s+\(Primary\)$/, '');
                        const isPrimary = optId === id;
                        opt.dataset.isPrimary = isPrimary ? '1' : '0';
                        opt.textContent = isPrimary ? `${baseTitle} (Primary)` : baseTitle;
                    }
                });
            }
            renderSavedResumesList();
            updatePrimaryResumeUi();
            if (typeof showToast === 'function') {
                showToast(res.message || 'Primary resume updated.', 'success');
            }
        } else {
            alert((res && res.error) ? res.error : 'Failed to set primary resume.');
        }
    })
    .catch(() => {
        alert('Error updating primary resume.');
    });
}

function setPrimaryCurrentResume() {
    if (Number(resumeState.id) > 0) {
        setPrimaryResume(resumeState.id);
    }
}

function handleResumeFileSelected() {
    const fileInput = document.getElementById('resumeUploadInput');
    const parseBtn = document.getElementById('uploadParseBtn');
    const fileNameDiv = document.getElementById('uploadFileName');
    
    if (fileInput.files.length > 0) {
        const file = fileInput.files[0];
        fileNameDiv.innerText = `Selected: ${file.name} (${(file.size / 1024).toFixed(1)} KB)`;
        parseBtn.removeAttribute('disabled');
    } else {
        fileNameDiv.innerText = '';
        parseBtn.setAttribute('disabled', 'true');
    }
}

function applyParsedResumeData(res, file, fileInput, parseBtn, spinner) {
    if (spinner) spinner.style.display = 'none';
    if (parseBtn) parseBtn.removeAttribute('disabled');
    
    if (res.success) {
        // Completely reset all fields in the state first to ensure no old data remains
        resumeState.profile_data = {
            full_name: '',
            profile_headline: '',
            email: '',
            mobile: '',
            city: '',
            state: '',
            profile_summary: '',
            linkedin: '',
            github: '',
            portfolio_url: '',
            languages: '',
            strengths: '',
            passions: '',
            declaration: '',
            projects: [],
            certifications: []
        };
        resumeState.education_data = [];
        resumeState.experience_data = [];
        resumeState.skills_data = [];

        // Update resumeState with parsed data
        resumeState.profile_data = Object.assign({}, resumeState.profile_data, res.data.profile_data);
        resumeState.education_data = res.data.education_data || [];
        resumeState.experience_data = res.data.experience_data || [];
        resumeState.skills_data = res.data.skills_data || [];
            
        // Change dropdown selection to "new" to allow saving
        resumeState.id = 0;
        resumeState.is_primary = 0;
        const selector = document.getElementById('resumeSelector');
        if (selector) selector.value = 'new';
        const titleGroup = document.getElementById('resumeTitleGroup');
        if (titleGroup) titleGroup.style.display = 'block';
        const titleInput = document.getElementById('resumeTitleInput');
        if (titleInput) {
            titleInput.value = 'Parsed - ' + (file.name.substring(0, file.name.lastIndexOf('.')) || 'Imported Resume');
            resumeState.title = titleInput.value;
        }
            
        populateFormFromState();
        renderPreview();
        updatePrimaryResumeUi();
        renderSavedResumesList();
            
        // Render Parse Integrity Report Banner
        const banner = document.getElementById('parseReviewBanner');
        const badge = document.getElementById('parseConfidenceScore');
        const reportText = document.getElementById('parseIntegrityReportText');
            
        if (banner && badge && reportText) {
            banner.style.display = 'block';
            badge.innerText = `Score: ${res.confidence}%`;
                
            // Clear previous classes and apply correct badge style
            badge.className = 'badge';
            if (res.confidence >= 80) {
                badge.classList.add('badge-success');
                badge.style.color = '#fff';
            } else if (res.confidence >= 50) {
                badge.classList.add('badge-warning');
                badge.style.color = '#000';
            } else {
                badge.classList.add('badge-danger');
                badge.style.color = '#fff';
            }
                
            let reportHtml = '<ul style="margin:4px 0 8px 0; padding-left:15px; font-size:12px; display:flex; flex-direction:column; gap:2px">';
            (res.details || []).forEach(item => {
                reportHtml += `<li style="color:#a5b4fc">${item}</li>`;
            });
            reportHtml += '</ul>';
                
            if (res.missing && res.missing.length > 0) {
                reportHtml += `<div style="font-weight:700; margin-top:8px; color:#f87171"><i class="fas fa-exclamation-triangle"></i> Incomplete fields detected:</div>`;
                reportHtml += '<ul style="margin:4px 0 0 0; padding-left:15px; font-size:12px; display:flex; flex-direction:column; gap:2px">';
                res.missing.forEach(item => {
                    reportHtml += `<li style="color:#fca5a5">${escapeHTML(item)} (Please verify/edit manually below)</li>`;
                });
                reportHtml += '</ul>';
            } else {
                reportHtml += `<div style="font-weight:700; margin-top:8px; color:var(--accent)"><i class="fas fa-check-circle"></i> Clean extract! All critical fields mapped successfully.</div>`;
            }
                
            reportText.innerHTML = reportHtml;
        }
        
        // Reset file input
        if (fileInput) fileInput.value = '';
        const nameDiv = document.getElementById('uploadFileName');
        if (nameDiv) nameDiv.innerText = '';
        if (parseBtn) parseBtn.setAttribute('disabled', 'true');
    } else {
        alert(res.error || 'Failed to parse resume file.');
    }
}

function uploadAndParseResumeFile() {
    const fileInput = document.getElementById('resumeUploadInput');
    if (fileInput.files.length === 0) return;
    
    const file = fileInput.files[0];
    const parseBtn = document.getElementById('uploadParseBtn');
    const spinner = document.getElementById('parseSpinner');
    
    const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    
    const fd = new FormData();
    fd.append('resume', file);
    fd.append('_csrf_token', token);
    fd.append('async', '1');
    
    parseBtn.setAttribute('disabled', 'true');
    spinner.style.display = 'block';
    
    fetch(getResumeApiUrl('/api/v1/seeker/resumes/upload-parse'), {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'X-Async-Parse': '1'
        },
        body: fd
    })
    .then(r => r.json())
    .then(res => {
        if (res.async && res.poll_url) {
            let pollAttempts = 0;
            const maxAttempts = 60;
            const pollInterval = setInterval(() => {
                pollAttempts++;
                fetch(res.poll_url, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                })
                .then(pr => pr.json())
                .then(pdata => {
                    if (pdata.status === 'completed') {
                        clearInterval(pollInterval);
                        applyParsedResumeData(pdata, file, fileInput, parseBtn, spinner);
                    } else if (pdata.status === 'failed' || pollAttempts >= maxAttempts) {
                        clearInterval(pollInterval);
                        spinner.style.display = 'none';
                        parseBtn.removeAttribute('disabled');
                        alert(pdata.error || 'Resume parsing timed out or failed. Please try again.');
                    }
                })
                .catch(perr => {
                    clearInterval(pollInterval);
                    spinner.style.display = 'none';
                    parseBtn.removeAttribute('disabled');
                    console.error(perr);
                    alert('Error checking resume parse status.');
                });
            }, 1000);
        } else {
            applyParsedResumeData(res, file, fileInput, parseBtn, spinner);
        }
    })
    .catch(err => {
        spinner.style.display = 'none';
        parseBtn.removeAttribute('disabled');
        console.error(err);
        alert('An error occurred while uploading and parsing the resume.');
    });
}

// Handle version selector dropdown changes
function loadSelectedResume() {
    const selector = document.getElementById('resumeSelector');
    const val = selector.value;
    const titleGroup = document.getElementById('resumeTitleGroup');
    const deleteBtn = document.getElementById('deleteResumeBtn');
    
    if (val === 'profile') {
        titleGroup.style.display = 'none';
        deleteBtn.style.display = 'none';
        resumeState.id = 0;
        resumeState.is_primary = 0;
        resumeState.title = 'Default Profile (Old Resume)';
        updatePrimaryResumeUi();
        renderSavedResumesList();
        fetchProfileDefault();
    } else if (val === 'new') {
        titleGroup.style.display = 'block';
        deleteBtn.style.display = 'none';
        document.getElementById('resumeTitleInput').value = 'My Custom Resume';
        resumeState.id = 0;
        resumeState.is_primary = 0;
        resumeState.title = 'My Custom Resume';
        updatePrimaryResumeUi();
        renderSavedResumesList();
        
        // Populate standard defaults
        fetchProfileDefault();
    } else {
        titleGroup.style.display = 'block';
        deleteBtn.style.display = 'block';
        
        const resumeId = parseInt(val);
        
        fetch(getResumeApiUrl('/api/v1/seeker/resumes/get/' + resumeId))
            .then(r => r.json())
            .then(res => {
                if (res.success) {
                    resumeState.id = res.resume.id;
                    resumeState.is_primary = Number(res.resume.is_primary || 0);
                    resumeState.title = res.resume.title;
                    resumeState.template = res.resume.template;
                    resumeState.profile_data = res.resume.profile_data;
                    resumeState.education_data = res.resume.education_data;
                    resumeState.experience_data = res.resume.experience_data;
                    resumeState.skills_data = res.resume.skills_data;
                    resumeState.settings_data = res.resume.settings_data || {
                        pageSize: 'a4',
                        orientation: 'portrait',
                        margins: 'normal',
                        fontFamily: 'inter'
                    };
                    
                    window.__nhResumeHydrating = true;
                    try {
                        document.getElementById('resumeTitleInput').value = resumeState.title;
                        populateFormFromState();
                        renderPreview();
                    } finally {
                        window.__nhResumeHydrating = false;
                    }
                    updatePrimaryResumeUi();
                    renderSavedResumesList();
                    applySavedResumeDraftIfNewer();
                }
            });
    }
}

// Save Resume via AJAX
function saveCurrentResume() {
    const selector = document.getElementById('resumeSelector');
    const val = selector.value;
    
    if (val === 'profile') {
        // Force them to save as a custom version
        alert('To edit and save customize versions, select "+ Create New Resume" or a custom version from the dropdown list.');
        selector.value = 'new';
        loadSelectedResume();
        return;
    }
    
    const title = document.getElementById('resumeTitleInput').value.trim();
    if (!title) {
        alert('Please enter a Title / Version Name for this resume.');
        return;
    }
    resumeState.title = title;
    
    const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    
    const fd = new FormData();
    fd.append('id', resumeState.id);
    fd.append('title', resumeState.title);
    fd.append('template', resumeState.template);
    fd.append('profile_data', JSON.stringify(resumeState.profile_data));
    fd.append('education_data', JSON.stringify(resumeState.education_data));
    fd.append('experience_data', JSON.stringify(resumeState.experience_data));
    fd.append('skills_data', JSON.stringify(resumeState.skills_data));
    fd.append('settings_data', JSON.stringify(resumeState.settings_data));
    fd.append('_csrf_token', token);
    
    saveResumeDraftNow();
    fetch(getResumeApiUrl('/api/v1/seeker/resumes/save'), {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json'
        },
        body: fd
    })
    .then(async r => {
        const res = await r.json().catch(() => null);
        if (r.ok && res && res.success) {
            resumeState.id = res.id;
            clearResumeDraftNow();
            alert(res.message);
            fetchResumesList();

            // Show delete button
            document.getElementById('deleteResumeBtn').style.display = 'block';
        } else if (r.status === 419 || r.status === 401 || r.status === 403) {
            saveResumeDraftNow();
            alert('Your session or security token expired (HTTP ' + r.status + '). Your resume edits are preserved locally — please log in or refresh the page and click Save again.');
        } else {
            alert((res && res.error) ? res.error : 'Failed to save resume. Your local draft has been kept.');
        }
    })
    .catch(err => {
        saveResumeDraftNow();
        alert('Error saving resume. Your resume edits have been preserved locally.');
    });
}

// Delete Custom Resume Version
function deleteCurrentResume() {
    if (resumeState.id === 0) return;
    if (!confirm('Are you sure you want to delete this custom resume version? This action cannot be undone.')) return;
    
    const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const fd = new FormData();
    fd.append('_csrf_token', token);
    
    fetch(getResumeApiUrl('/api/v1/seeker/resumes/delete/' + resumeState.id), {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: fd
    })
    .then(r => r.json())
    .then(res => {
        if (res.success) {
            alert(res.message);
            resumeState.id = 0;
            resumeState.is_primary = 0;
            document.getElementById('resumeSelector').value = 'profile';
            loadSelectedResume();
            fetchResumesList();
        } else {
            alert(res.error || 'Failed to delete resume.');
        }
    });
}

// Render dynamic resume template into preview sheet
function renderPreview() {
    if (!window.__nhResumeHydrating) {
        clearTimeout(nhResumeDraftTimer);
        nhResumeDraftTimer = setTimeout(saveResumeDraftNow, 350);
    }
    const sheet = document.getElementById('resume-sheet');
    
    // Clear class template names
    sheet.className = 'resume-sheet';
    sheet.classList.add(`template-${resumeState.template}`);
    
    const prof = resumeState.profile_data;
    const name = prof.full_name || 'Your Full Name';
    const headline = prof.profile_headline || 'Target Profession / Job Title';
    const email = (prof.email || '').trim();
    const mobile = prof.mobile || '+91 99999 99999';
    const city = prof.city || '';
    const state = prof.state || '';
    const locationStr = (city && state) ? `${city}, ${state}` : (city || state || 'City, State');
    const summary = prof.profile_summary || 'Provide a brief summary of your core strengths, highlights, and qualifications matching the target description.';
    
    // Contact string compilation
    const emailContact = email ? `<div style="overflow-wrap:anywhere; word-break:break-word; max-width:100%"><i class="fas fa-envelope" style="width:14px; margin-right:4px"></i> ${escapeHTML(email)}</div>` : '';
    const mobileContact = `<div style="overflow-wrap:anywhere; word-break:break-word; max-width:100%"><i class="fas fa-phone" style="width:14px; margin-right:4px"></i> ${escapeHTML(mobile)}</div>`;
    const locationContact = `<div style="overflow-wrap:anywhere; word-break:break-word; max-width:100%"><i class="fas fa-map-marker-alt" style="width:14px; margin-right:4px"></i> ${escapeHTML(locationStr)}</div>`;
    const linkedinContact = prof.linkedin ? `<div style="overflow-wrap:anywhere; word-break:break-word; max-width:100%"><i class="fab fa-linkedin" style="width:14px; margin-right:4px"></i> ${escapeHTML(prof.linkedin)}</div>` : '';
    const githubContact = prof.github ? `<div style="overflow-wrap:anywhere; word-break:break-word; max-width:100%"><i class="fab fa-github" style="width:14px; margin-right:4px"></i> ${escapeHTML(prof.github)}</div>` : '';
    const portfolioContact = prof.portfolio_url ? `<div style="overflow-wrap:anywhere; word-break:break-word; max-width:100%"><i class="fas fa-globe" style="width:14px; margin-right:4px"></i> ${escapeHTML(prof.portfolio_url)}</div>` : '';

    // Inline social string (horizontal layout)
    const inlineContactsList = [];
    if (email) inlineContactsList.push(`<span style="overflow-wrap:anywhere; word-break:break-word; max-width:100%"><i class="fas fa-envelope"></i> ${escapeHTML(email)}</span>`);
    inlineContactsList.push(
        `<span style="overflow-wrap:anywhere; word-break:break-word; max-width:100%"><i class="fas fa-phone"></i> ${escapeHTML(mobile)}</span>`,
        `<span style="overflow-wrap:anywhere; word-break:break-word; max-width:100%"><i class="fas fa-map-marker-alt"></i> ${escapeHTML(locationStr)}</span>`
    );
    if (prof.linkedin) inlineContactsList.push(`<span style="overflow-wrap:anywhere; word-break:break-word; max-width:100%"><i class="fab fa-linkedin"></i> ${escapeHTML(prof.linkedin)}</span>`);
    if (prof.github) inlineContactsList.push(`<span style="overflow-wrap:anywhere; word-break:break-word; max-width:100%"><i class="fab fa-github"></i> ${escapeHTML(prof.github)}</span>`);
    if (prof.portfolio_url) inlineContactsList.push(`<span style="overflow-wrap:anywhere; word-break:break-word; max-width:100%"><i class="fas fa-globe"></i> ${escapeHTML(prof.portfolio_url)}</span>`);
    
    const inlineContactsHTML = `<div style="display:flex; flex-wrap:wrap; justify-content:center; gap:6px 12px; font-size:12px; color:#555; overflow-wrap:anywhere; word-break:break-word; max-width:100%">${inlineContactsList.join(' | ')}</div>`;

    // Format Education HTML
    let eduHTML = '';
    resumeState.education_data.forEach(edu => {
        eduHTML += `
            <div style="margin-bottom:12px; display:flex; justify-content:space-between; align-items:flex-start">
                <div>
                    <div style="font-weight:700; font-size:13px; color:#111">${escapeHTML(edu.degree || 'Degree')}${edu.field_of_study ? ' in ' + escapeHTML(edu.field_of_study) : ''}</div>
                    <div style="font-size:12px; color:#555">${escapeHTML(edu.institution || 'School / University')}</div>
                </div>
                <div style="text-align:right">
                    <div style="font-size:12px; font-weight:600; color:#111">${edu.year_of_passing || 'Passing Year'}</div>
                    ${edu.percentage ? `<div style="font-size:11px; color:#666">Percentage: ${escapeHTML(edu.percentage)}%</div>` : ''}
                </div>
            </div>
        `;
    });
    if (resumeState.education_data.length === 0) {
        eduHTML = '<p style="font-size:12.5px; color:#52525b; font-style:italic; margin:0">Click Add to input your education history.</p>';
    }
    
    // Format Experience HTML
    let expHTML = '';
    resumeState.experience_data.forEach(exp => {
        const fromDateStr = exp.from_date ? formatDate(exp.from_date) : 'Start Date';
        const toDateStr = exp.is_current ? 'Present' : (exp.to_date ? formatDate(exp.to_date) : 'End Date');
        
        expHTML += `
            <div style="margin-bottom:15px">
                <div style="display:flex; justify-content:space-between; font-weight:700; font-size:13px; color:#111">
                    <span>${escapeHTML(exp.designation || 'Designation / Role')}</span>
                    <span style="font-weight:500; font-size:12px; color:#666">${fromDateStr} – ${toDateStr}</span>
                </div>
                <div style="font-size:12px; font-weight:600; color:#555; margin-bottom:5px">${escapeHTML(exp.company_name || 'Company Name')}</div>
                <p style="font-size:12px; color:#444; line-height:1.5; margin:0">${escapeHTML(exp.description || '').replace(/\n/g, '<br>')}</p>
            </div>
        `;
    });
    if (resumeState.experience_data.length === 0) {
        expHTML = '<p style="font-size:12.5px; color:#52525b; font-style:italic; margin:0">Click Add to input your work experience details.</p>';
    }

    // Format Projects HTML (New)
    let projHTML = '';
    if (prof.projects && prof.projects.length > 0) {
        prof.projects.forEach(proj => {
            projHTML += `
                <div style="margin-bottom:15px">
                    <div style="display:flex; justify-content:space-between; font-weight:700; font-size:13px; color:#111">
                        <span>${escapeHTML(proj.project_name || 'Project Name')}</span>
                        ${proj.project_link ? `<span style="font-weight:500; font-size:12px"><a href="${escapeHTML(proj.project_link)}" target="_blank" style="color:#4f46e5; text-decoration:none">${escapeHTML(proj.project_link)}</a></span>` : ''}
                    </div>
                    ${proj.technologies ? `<div style="font-size:11px; font-weight:600; color:#555; margin-bottom:4px">Technologies: ${escapeHTML(proj.technologies)}</div>` : ''}
                    <p style="font-size:12px; color:#444; line-height:1.5; margin:0">${escapeHTML(proj.description || '').replace(/\n/g, '<br>')}</p>
                </div>
            `;
        });
    }

    // Format Certifications HTML (New)
    let certsHTML = '';
    if (prof.certifications && prof.certifications.length > 0) {
        prof.certifications.forEach(cert => {
            certsHTML += `
                <div style="margin-bottom:10px; display:flex; justify-content:space-between; align-items:flex-start">
                    <div>
                        <div style="font-weight:700; font-size:13px; color:#111">${escapeHTML(cert.title || 'Certification Title')}</div>
                        <div style="font-size:12px; color:#555">${escapeHTML(cert.institution || 'Issuing Institution')}</div>
                    </div>
                    <div style="text-align:right">
                        <div style="font-size:12px; font-weight:600; color:#111">${escapeHTML(cert.year || '')}</div>
                    </div>
                </div>
            `;
        });
    }
    
    // Format Skills HTML
    let skillsHTML = '';
    if (resumeState.skills_data.length > 0) {
        const skillsArray = resumeState.skills_data.map(s => escapeHTML(s.skill_name));
        skillsHTML = `<div style="font-size:12.5px; color:#333; line-height:1.6">${skillsArray.join(' &bull; ')}</div>`;
    } else {
        skillsHTML = '<span style="font-style:italic; color:#52525b; font-size:12.5px">Add technical skills tags on the left.</span>';
    }

    // Declaration HTML
    let declHTML = '';
    if (prof.declaration) {
        declHTML = `
            <div style="margin-top:20px; font-size:11.5px; color:#444; line-height:1.6; text-align:justify; border-top:1px dashed #ddd; padding-top:15px">
                <p style="margin:0 0 15px 0; font-style:italic">${escapeHTML(prof.declaration)}</p>
                <div style="display:flex; justify-content:space-between; margin-top:20px; font-weight:600">
                    <div>Date: __________________</div>
                    <div style="text-align:right">Signature: __________________</div>
                </div>
            </div>
        `;
    }

    // Languages, Strengths, Passions
    const langSectionHTML = prof.languages ? `<div style="margin-bottom:15px"><h4 class="resume-section-head" style="font-size:13px">Languages</h4><div style="font-size:12px; color:#333">${escapeHTML(prof.languages)}</div></div>` : '';
    const strengthsSectionHTML = prof.strengths ? `<div style="margin-bottom:15px"><h4 class="resume-section-head" style="font-size:13px">Strengths</h4><div style="font-size:12px; color:#333">${escapeHTML(prof.strengths)}</div></div>` : '';
    const passionsSectionHTML = prof.passions ? `<div style="margin-bottom:15px"><h4 class="resume-section-head" style="font-size:13px">Passions & Interests</h4><div style="font-size:12px; color:#333">${escapeHTML(prof.passions)}</div></div>` : '';

    // ============================================
    // RENDER THE SELECTED PREMIUM LAYOUT
    // ============================================
    if (resumeState.template === '1') {
        // MODERN TECH STANDARD LAYOUT
        sheet.innerHTML = `
            <div style="border-top: 6px solid #4f46e5; padding-top:15px; margin-bottom:20px; display:flex; justify-content:space-between; align-items:flex-start">
                <div>
                    <h2 style="font-size:28px; font-weight:800; color:#4f46e5; margin:0; text-transform:uppercase; letter-spacing:0.5px">${escapeHTML(name)}</h2>
                    <div style="font-size:16px; color:#555; font-weight:600; margin-top:3px">${escapeHTML(headline)}</div>
                </div>
                <div style="text-align:right; font-size:12px; color:#444; line-height:1.6">
                    ${emailContact}
                    ${mobileContact}
                    ${locationContact}
                    ${linkedinContact}
                    ${githubContact}
                    ${portfolioContact}
                </div>
            </div>
            
            <div class="resume-section" style="margin-bottom:20px">
                <h4 class="resume-section-head" style="color:#4f46e5; border-bottom:1px solid #4f46e5; font-size:13px">Professional Summary</h4>
                <p style="font-size:12.5px; color:#333; line-height:1.6; margin:0">${escapeHTML(summary).replace(/\n/g, '<br>')}</p>
            </div>
            
            <div class="resume-section" style="margin-bottom:20px">
                <h4 class="resume-section-head" style="color:#4f46e5; border-bottom:1px solid #4f46e5; font-size:13px">Work Experience</h4>
                ${expHTML}
            </div>
            
            ${projHTML ? `
            <div class="resume-section" style="margin-bottom:20px">
                <h4 class="resume-section-head" style="color:#4f46e5; border-bottom:1px solid #4f46e5; font-size:13px">Projects</h4>
                ${projHTML}
            </div>` : ''}
            
            <div class="resume-section" style="margin-bottom:20px">
                <h4 class="resume-section-head" style="color:#4f46e5; border-bottom:1px solid #4f46e5; font-size:13px">Education</h4>
                ${eduHTML}
            </div>
            
            <div class="resume-section" style="margin-bottom:20px">
                <h4 class="resume-section-head" style="color:#4f46e5; border-bottom:1px solid #4f46e5; font-size:13px">Technical Skills</h4>
                ${skillsHTML}
            </div>
            
            ${certsHTML ? `
            <div class="resume-section" style="margin-bottom:20px">
                <h4 class="resume-section-head" style="color:#4f46e5; border-bottom:1px solid #4f46e5; font-size:13px">Certifications</h4>
                ${certsHTML}
            </div>` : ''}

            <div style="display:flex; justify-content:space-between; gap:20px; margin-bottom:20px">
                ${prof.languages ? `<div style="flex:1"><h4 class="resume-section-head" style="color:#4f46e5; border-bottom:1px solid #4f46e5; font-size:13px">Languages</h4><div style="font-size:12px; color:#333">${escapeHTML(prof.languages)}</div></div>` : ''}
                ${prof.strengths ? `<div style="flex:1"><h4 class="resume-section-head" style="color:#4f46e5; border-bottom:1px solid #4f46e5; font-size:13px">Strengths</h4><div style="font-size:12px; color:#333">${escapeHTML(prof.strengths)}</div></div>` : ''}
                ${prof.passions ? `<div style="flex:1"><h4 class="resume-section-head" style="color:#4f46e5; border-bottom:1px solid #4f46e5; font-size:13px">Passions</h4><div style="font-size:12px; color:#333">${escapeHTML(prof.passions)}</div></div>` : ''}
            </div>

            ${declHTML}
        `;
    } else if (resumeState.template === '2') {
        // STRICT ATS FUNCTIONAL (Single Column, Ultra Compatible, Black & White)
        sheet.innerHTML = `
            <div style="text-align:center; margin-bottom:20px">
                <h1 style="font-size:24px; font-weight:700; color:#000; margin:0 0 5px 0; text-transform:uppercase">${escapeHTML(name)}</h1>
                <div style="font-size:14px; font-weight:600; color:#333; margin-bottom:8px">${escapeHTML(headline)}</div>
                ${inlineContactsHTML}
            </div>
            
            <div style="margin-bottom:18px">
                <h3 style="font-size:13px; font-weight:700; text-transform:uppercase; color:#000; border-bottom:1px solid #000; margin-bottom:6px; padding-bottom:2px">Professional Summary</h3>
                <p style="font-size:12px; color:#000; line-height:1.5; margin:0">${escapeHTML(summary).replace(/\n/g, '<br>')}</p>
            </div>
            
            <div style="margin-bottom:18px">
                <h3 style="font-size:13px; font-weight:700; text-transform:uppercase; color:#000; border-bottom:1px solid #000; margin-bottom:8px; padding-bottom:2px">Work Experience</h3>
                ${expHTML}
            </div>
            
            ${projHTML ? `
            <div style="margin-bottom:18px">
                <h3 style="font-size:13px; font-weight:700; text-transform:uppercase; color:#000; border-bottom:1px solid #000; margin-bottom:8px; padding-bottom:2px">Projects</h3>
                ${projHTML}
            </div>` : ''}
            
            <div style="margin-bottom:18px">
                <h3 style="font-size:13px; font-weight:700; text-transform:uppercase; color:#000; border-bottom:1px solid #000; margin-bottom:8px; padding-bottom:2px">Education</h3>
                ${eduHTML}
            </div>
            
            <div style="margin-bottom:18px">
                <h3 style="font-size:13px; font-weight:700; text-transform:uppercase; color:#000; border-bottom:1px solid #000; margin-bottom:8px; padding-bottom:2px">Technical Skills</h3>
                <div style="font-size:12px; color:#000; line-height:1.5">${skillsHTML}</div>
            </div>
            
            ${certsHTML ? `
            <div style="margin-bottom:18px">
                <h3 style="font-size:13px; font-weight:700; text-transform:uppercase; color:#000; border-bottom:1px solid #000; margin-bottom:8px; padding-bottom:2px">Certifications</h3>
                ${certsHTML}
            </div>` : ''}

            <div style="display:flex; justify-content:space-between; gap:20px; margin-bottom:15px">
                ${prof.languages ? `<div style="flex:1"><h3 style="font-size:13px; font-weight:700; text-transform:uppercase; color:#000; border-bottom:1px solid #000; margin-bottom:4px">Languages</h3><div style="font-size:12px; color:#000">${escapeHTML(prof.languages)}</div></div>` : ''}
                ${prof.strengths ? `<div style="flex:1"><h3 style="font-size:13px; font-weight:700; text-transform:uppercase; color:#000; border-bottom:1px solid #000; margin-bottom:4px">Strengths</h3><div style="font-size:12px; color:#000">${escapeHTML(prof.strengths)}</div></div>` : ''}
                ${prof.passions ? `<div style="flex:1"><h3 style="font-size:13px; font-weight:700; text-transform:uppercase; color:#000; border-bottom:1px solid #000; margin-bottom:4px">Passions</h3><div style="font-size:12px; color:#000">${escapeHTML(prof.passions)}</div></div>` : ''}
            </div>

            ${declHTML}
        `;
    } else if (resumeState.template === '3') {
        // EXECUTIVE TRADITIONAL LAYOUT (Centered headers, serif font styling, double lines)
        sheet.innerHTML = `
            <div style="text-align:center; margin-bottom:25px; border-bottom: 2px double #333; padding-bottom:15px">
                <h1 style="font-size:26px; font-weight:800; color:#1a202c; font-family:Georgia, serif; margin:0 0 4px 0">${escapeHTML(name)}</h1>
                <div style="font-size:15px; color:#4a5568; font-weight:600; font-family:Georgia, serif; margin-bottom:8px">${escapeHTML(headline)}</div>
                ${inlineContactsHTML}
            </div>
            
            <div class="resume-section" style="margin-bottom:20px; font-family:Georgia, serif">
                <h4 class="resume-section-head" style="font-size:13px; border-bottom:1px solid #718096; color:#1a202c">Professional Summary</h4>
                <p style="font-size:12px; color:#2d3748; line-height:1.6; margin:0; text-align:justify">${escapeHTML(summary).replace(/\n/g, '<br>')}</p>
            </div>
            
            <div class="resume-section" style="margin-bottom:20px; font-family:Georgia, serif">
                <h4 class="resume-section-head" style="font-size:13px; border-bottom:1px solid #718096; color:#1a202c">Work History</h4>
                ${expHTML}
            </div>
            
            ${projHTML ? `
            <div class="resume-section" style="margin-bottom:20px; font-family:Georgia, serif">
                <h4 class="resume-section-head" style="font-size:13px; border-bottom:1px solid #718096; color:#1a202c">Key Projects</h4>
                ${projHTML}
            </div>` : ''}
            
            <div class="resume-section" style="margin-bottom:20px; font-family:Georgia, serif">
                <h4 class="resume-section-head" style="font-size:13px; border-bottom:1px solid #718096; color:#1a202c">Education Background</h4>
                ${eduHTML}
            </div>
            
            <div class="resume-section" style="margin-bottom:20px; font-family:Georgia, serif">
                <h4 class="resume-section-head" style="font-size:13px; border-bottom:1px solid #718096; color:#1a202c">Skills & Competencies</h4>
                ${skillsHTML}
            </div>
            
            ${certsHTML ? `
            <div class="resume-section" style="margin-bottom:20px; font-family:Georgia, serif">
                <h4 class="resume-section-head" style="font-size:13px; border-bottom:1px solid #718096; color:#1a202c">Certifications</h4>
                ${certsHTML}
            </div>` : ''}

            <div style="display:flex; justify-content:space-between; gap:20px; margin-bottom:20px; font-family:Georgia, serif">
                ${prof.languages ? `<div style="flex:1"><h4 class="resume-section-head" style="font-size:13px; border-bottom:1px solid #718096; color:#1a202c">Languages</h4><div style="font-size:12px; color:#333">${escapeHTML(prof.languages)}</div></div>` : ''}
                ${prof.strengths ? `<div style="flex:1"><h4 class="resume-section-head" style="font-size:13px; border-bottom:1px solid #718096; color:#1a202c">Strengths</h4><div style="font-size:12px; color:#333">${escapeHTML(prof.strengths)}</div></div>` : ''}
                ${prof.passions ? `<div style="flex:1"><h4 class="resume-section-head" style="font-size:13px; border-bottom:1px solid #718096; color:#1a202c">Passions</h4><div style="font-size:12px; color:#333">${escapeHTML(prof.passions)}</div></div>` : ''}
            </div>

            ${declHTML}
        `;
    } else if (resumeState.template === '4') {
        // SLATE MINIMALIST (Clean spacing, slate category colors, compact headers)
        sheet.innerHTML = `
            <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:20px; border-bottom: 2px solid #475569; padding-bottom:12px">
                <div>
                    <h2 style="font-size:24px; font-weight:800; color:#475569; margin:0">${escapeHTML(name)}</h2>
                    <div style="font-size:14px; color:#64748b; font-weight:600; margin-top:2px">${escapeHTML(headline)}</div>
                </div>
                <div style="text-align:right; font-size:11.5px; color:#475569; line-height:1.5">
                    ${emailContact}
                    ${mobileContact}
                    ${locationContact}
                    ${linkedinContact}
                    ${githubContact}
                    ${portfolioContact}
                </div>
            </div>
            
            <div style="margin-bottom:15px">
                <h4 style="font-size:12px; font-weight:700; color:#475569; text-transform:uppercase; margin-bottom:4px">Summary</h4>
                <p style="font-size:12px; color:#334155; line-height:1.5; margin:0">${escapeHTML(summary).replace(/\n/g, '<br>')}</p>
            </div>
            
            <div style="margin-bottom:15px">
                <h4 style="font-size:12px; font-weight:700; color:#475569; text-transform:uppercase; margin-bottom:6px">Experience</h4>
                ${expHTML}
            </div>
            
            ${projHTML ? `
            <div style="margin-bottom:15px">
                <h4 style="font-size:12px; font-weight:700; color:#475569; text-transform:uppercase; margin-bottom:6px">Projects</h4>
                ${projHTML}
            </div>` : ''}
            
            <div style="margin-bottom:15px">
                <h4 style="font-size:12px; font-weight:700; color:#475569; text-transform:uppercase; margin-bottom:6px">Education</h4>
                ${eduHTML}
            </div>
            
            <div style="margin-bottom:15px">
                <h4 style="font-size:12px; font-weight:700; color:#475569; text-transform:uppercase; margin-bottom:4px">Skills</h4>
                ${skillsHTML}
            </div>
            
            ${certsHTML ? `
            <div style="margin-bottom:15px">
                <h4 style="font-size:12px; font-weight:700; color:#475569; text-transform:uppercase; margin-bottom:6px">Certifications</h4>
                ${certsHTML}
            </div>` : ''}

            <div style="display:flex; justify-content:space-between; gap:20px; margin-bottom:15px">
                ${prof.languages ? `<div style="flex:1"><h4 style="font-size:12px; font-weight:700; color:#475569; text-transform:uppercase; margin-bottom:2px">Languages</h4><div style="font-size:11.5px; color:#334155">${escapeHTML(prof.languages)}</div></div>` : ''}
                ${prof.strengths ? `<div style="flex:1"><h4 style="font-size:12px; font-weight:700; color:#475569; text-transform:uppercase; margin-bottom:2px">Strengths</h4><div style="font-size:11.5px; color:#334155">${escapeHTML(prof.strengths)}</div></div>` : ''}
                ${prof.passions ? `<div style="flex:1"><h4 style="font-size:12px; font-weight:700; color:#475569; text-transform:uppercase; margin-bottom:2px">Passions</h4><div style="font-size:11.5px; color:#334155">${escapeHTML(prof.passions)}</div></div>` : ''}
            </div>

            ${declHTML}
        `;
    } else if (resumeState.template === '5') {
        // TWO-COLUMN PREMIUM SIDEBAR LAYOUT (T5)
        sheet.innerHTML = `
            <div style="border-bottom: 2px solid #059669; padding-bottom:15px; margin-bottom:20px; display:flex; justify-content:space-between; align-items:flex-start">
                <div>
                    <h2 style="font-size:26px; font-weight:800; color:#111; margin:0; text-transform:uppercase">${escapeHTML(name)}</h2>
                    <div style="font-size:15px; color:#059669; font-weight:600; margin-top:3px">${escapeHTML(headline)}</div>
                </div>
            </div>

            <div class="t5-container" style="display:flex; gap:24px; min-height: 240mm;">
                <!-- Sidebar Column (32% width) with light bg shaded styling -->
                <div class="t5-sidebar" style="width:32%; background:#f8fafc; border-right:1px solid #e2e8f0; padding:15px; display:flex; flex-direction:column; gap:20px; border-radius:4px">
                    <!-- CONTACT INFO -->
                    <div>
                        <h4 class="resume-section-head" style="font-size:12px; color:#059669; border-bottom: 1px solid #059669; padding-bottom:2px">Contact</h4>
                        <div style="font-size:11px; color:#334155; line-height:1.6; word-break:break-all">
                            <div style="margin-bottom:5px"><i class="fas fa-envelope" style="width:14px; color:#059669"></i> ${escapeHTML(email)}</div>
                            <div style="margin-bottom:5px"><i class="fas fa-phone" style="width:14px; color:#059669"></i> ${escapeHTML(mobile)}</div>
                            <div style="margin-bottom:5px"><i class="fas fa-map-marker-alt" style="width:14px; color:#059669"></i> ${escapeHTML(locationStr)}</div>
                            ${prof.linkedin ? `<div style="margin-bottom:5px"><i class="fab fa-linkedin" style="width:14px; color:#059669"></i> ${escapeHTML(prof.linkedin)}</div>` : ''}
                            ${prof.github ? `<div style="margin-bottom:5px"><i class="fab fa-github" style="width:14px; color:#059669"></i> ${escapeHTML(prof.github)}</div>` : ''}
                            ${prof.portfolio_url ? `<div><i class="fas fa-globe" style="width:14px; color:#059669"></i> ${escapeHTML(prof.portfolio_url)}</div>` : ''}
                        </div>
                    </div>

                    <!-- SKILLS -->
                    <div>
                        <h4 class="resume-section-head" style="font-size:12px; color:#059669; border-bottom: 1px solid #059669; padding-bottom:2px">Skills</h4>
                        <div style="display:flex; flex-wrap:wrap; gap:5px; margin-top:5px">
                            ${resumeState.skills_data.map(s => '<span style="background:#e0f2fe; color:#0369a1; padding:3px 6px; border-radius:4px; font-size:10px; font-weight:600">' + escapeHTML(s.skill_name) + '</span>').join('') || '<span style="font-style:italic; color:#777; font-size:11px">None</span>'}
                        </div>
                    </div>

                    <!-- LANGUAGES -->
                    ${prof.languages ? `
                    <div>
                        <h4 class="resume-section-head" style="font-size:12px; color:#059669; border-bottom: 1px solid #059669; padding-bottom:2px">Languages</h4>
                        <div style="font-size:11px; color:#334155">${escapeHTML(prof.languages)}</div>
                    </div>` : ''}

                    <!-- STRENGTHS -->
                    ${prof.strengths ? `
                    <div>
                        <h4 class="resume-section-head" style="font-size:12px; color:#059669; border-bottom: 1px solid #059669; padding-bottom:2px">Strengths</h4>
                        <div style="font-size:11px; color:#334155">${escapeHTML(prof.strengths)}</div>
                    </div>` : ''}

                    <!-- PASSIONS -->
                    ${prof.passions ? `
                    <div>
                        <h4 class="resume-section-head" style="font-size:12px; color:#059669; border-bottom: 1px solid #059669; padding-bottom:2px">Passions</h4>
                        <div style="font-size:11px; color:#334155">${escapeHTML(prof.passions)}</div>
                    </div>` : ''}
                </div>

                <!-- Main Column (68% width) -->
                <div class="t5-main" style="width:68%; display:flex; flex-direction:column; gap:20px">
                    <!-- SUMMARY -->
                    <div>
                        <h4 class="resume-section-head" style="font-size:13px; color:#059669; border-bottom: 1px solid #059669; padding-bottom:2px">Professional Summary</h4>
                        <p style="font-size:12px; color:#334155; line-height:1.6; margin:0">${escapeHTML(summary).replace(/\n/g, '<br>')}</p>
                    </div>

                    <!-- EXPERIENCE -->
                    <div>
                        <h4 class="resume-section-head" style="font-size:13px; color:#059669; border-bottom: 1px solid #059669; padding-bottom:2px">Work Experience</h4>
                        ${expHTML}
                    </div>

                    <!-- PROJECTS -->
                    ${projHTML ? `
                    <div>
                        <h4 class="resume-section-head" style="font-size:13px; color:#059669; border-bottom: 1px solid #059669; padding-bottom:2px">Projects</h4>
                        ${projHTML}
                    </div>` : ''}

                    <!-- EDUCATION -->
                    <div>
                        <h4 class="resume-section-head" style="font-size:13px; color:#059669; border-bottom: 1px solid #059669; padding-bottom:2px">Education</h4>
                        ${eduHTML}
                    </div>

                    <!-- CERTIFICATIONS -->
                    ${certsHTML ? `
                    <div>
                        <h4 class="resume-section-head" style="font-size:13px; color:#059669; border-bottom: 1px solid #059669; padding-bottom:2px">Certifications</h4>
                        ${certsHTML}
                    </div>` : ''}

                    ${declHTML}
                </div>
            </div>
        `;
    } else if (resumeState.template === '6') {
        // INDIGO HEADER BLOCK LAYOUT (T6)
        sheet.innerHTML = `
            <div style="background:#4f46e5; color:#ffffff; padding:24px; border-radius:6px; margin-bottom:20px">
                <h2 style="font-size:26px; font-weight:800; margin:0; text-transform:uppercase; letter-spacing:0.5px; color:#ffffff">${escapeHTML(name)}</h2>
                <div style="font-size:15px; font-weight:600; opacity:0.9; margin-top:4px">${escapeHTML(headline)}</div>
                <div style="display:flex; flex-wrap:wrap; gap:12px; font-size:11.5px; margin-top:12px; border-top:1px solid rgba(255,255,255,0.2); padding-top:12px">
                    <div><i class="fas fa-envelope"></i> ${escapeHTML(email)}</div>
                    <div><i class="fas fa-phone"></i> ${escapeHTML(mobile)}</div>
                    <div><i class="fas fa-map-marker-alt"></i> ${escapeHTML(locationStr)}</div>
                    ${prof.linkedin ? `<div><i class="fab fa-linkedin"></i> ${escapeHTML(prof.linkedin)}</div>` : ''}
                    ${prof.github ? `<div><i class="fab fa-github"></i> ${escapeHTML(prof.github)}</div>` : ''}
                    ${prof.portfolio_url ? `<div><i class="fas fa-globe"></i> ${escapeHTML(prof.portfolio_url)}</div>` : ''}
                </div>
            </div>
            <div class="resume-section" style="margin-bottom:20px">
                <h4 class="resume-section-head" style="color:#4f46e5; border-bottom:1px solid #4f46e5; font-size:13px">Professional Summary</h4>
                <p style="font-size:12px; color:#333; line-height:1.6; margin:0">${escapeHTML(summary).replace(/\n/g, '<br>')}</p>
            </div>
            <div class="resume-section" style="margin-bottom:20px">
                <h4 class="resume-section-head" style="color:#4f46e5; border-bottom:1px solid #4f46e5; font-size:13px">Work Experience</h4>
                ${expHTML}
            </div>
            ${projHTML ? `
            <div class="resume-section" style="margin-bottom:20px">
                <h4 class="resume-section-head" style="color:#4f46e5; border-bottom:1px solid #4f46e5; font-size:13px">Key Projects</h4>
                ${projHTML}
            </div>` : ''}
            <div class="resume-section" style="margin-bottom:20px">
                <h4 class="resume-section-head" style="color:#4f46e5; border-bottom:1px solid #4f46e5; font-size:13px">Education</h4>
                ${eduHTML}
            </div>
            <div class="resume-section" style="margin-bottom:20px">
                <h4 class="resume-section-head" style="color:#4f46e5; border-bottom:1px solid #4f46e5; font-size:13px">Technical Skills</h4>
                ${skillsHTML}
            </div>
            ${certsHTML ? `
            <div class="resume-section" style="margin-bottom:20px">
                <h4 class="resume-section-head" style="color:#4f46e5; border-bottom:1px solid #4f46e5; font-size:13px">Certifications</h4>
                ${certsHTML}
            </div>` : ''}
            <div style="display:flex; justify-content:space-between; gap:20px; margin-bottom:20px">
                ${prof.languages ? `<div style="flex:1"><h4 class="resume-section-head" style="color:#4f46e5; border-bottom:1px solid #4f46e5; font-size:13px">Languages</h4><div style="font-size:12px; color:#333">${escapeHTML(prof.languages)}</div></div>` : ''}
                ${prof.strengths ? `<div style="flex:1"><h4 class="resume-section-head" style="color:#4f46e5; border-bottom:1px solid #4f46e5; font-size:13px">Strengths</h4><div style="font-size:12px; color:#333">${escapeHTML(prof.strengths)}</div></div>` : ''}
                ${prof.passions ? `<div style="flex:1"><h4 class="resume-section-head" style="color:#4f46e5; border-bottom:1px solid #4f46e5; font-size:13px">Passions</h4><div style="font-size:12px; color:#333">${escapeHTML(prof.passions)}</div></div>` : ''}
            </div>
            ${declHTML}
        `;
    } else if (resumeState.template === '7') {
        // EMERALD MANAGER LAYOUT (T7)
        sheet.innerHTML = `
            <div style="border-bottom: 2px solid #059669; padding-bottom:12px; margin-bottom:20px; display:flex; justify-content:space-between; align-items:flex-end">
                <div>
                    <h2 style="font-size:26px; font-weight:800; color:#111; margin:0">${escapeHTML(name)}</h2>
                    <div style="font-size:15px; color:#059669; font-weight:600; margin-top:2px">${escapeHTML(headline)}</div>
                </div>
                <div style="text-align:right; font-size:11.5px; color:#555; line-height:1.5">
                    ${emailContact}
                    ${mobileContact}
                    ${locationContact}
                    ${linkedinContact ? linkedinContact : ''}
                    ${githubContact ? githubContact : ''}
                    ${portfolioContact ? portfolioContact : ''}
                </div>
            </div>
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:13px; font-weight:700; color:#059669; text-transform:uppercase; margin-bottom:8px; border-left:3px solid #059669; padding-left:8px">Summary</h4>
                <p style="font-size:12px; color:#333; line-height:1.6; margin:0">${escapeHTML(summary).replace(/\n/g, '<br>')}</p>
            </div>
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:13px; font-weight:700; color:#059669; text-transform:uppercase; margin-bottom:8px; border-left:3px solid #059669; padding-left:8px">Experience</h4>
                ${expHTML}
            </div>
            ${projHTML ? `
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:13px; font-weight:700; color:#059669; text-transform:uppercase; margin-bottom:8px; border-left:3px solid #059669; padding-left:8px">Projects</h4>
                ${projHTML}
            </div>` : ''}
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:13px; font-weight:700; color:#059669; text-transform:uppercase; margin-bottom:8px; border-left:3px solid #059669; padding-left:8px">Education</h4>
                ${eduHTML}
            </div>
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:13px; font-weight:700; color:#059669; text-transform:uppercase; margin-bottom:8px; border-left:3px solid #059669; padding-left:8px">Skills</h4>
                ${skillsHTML}
            </div>
            ${certsHTML ? `
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:13px; font-weight:700; color:#059669; text-transform:uppercase; margin-bottom:8px; border-left:3px solid #059669; padding-left:8px">Certifications</h4>
                ${certsHTML}
            </div>` : ''}
            <div style="display:flex; justify-content:space-between; gap:20px; margin-bottom:15px">
                ${prof.languages ? `<div style="flex:1"><h4 style="font-size:12px; font-weight:700; color:#059669; text-transform:uppercase; border-left:3px solid #059669; padding-left:8px">Languages</h4><div style="font-size:12px; color:#333">${escapeHTML(prof.languages)}</div></div>` : ''}
                ${prof.strengths ? `<div style="flex:1"><h4 style="font-size:12px; font-weight:700; color:#059669; text-transform:uppercase; border-left:3px solid #059669; padding-left:8px">Strengths</h4><div style="font-size:12px; color:#333">${escapeHTML(prof.strengths)}</div></div>` : ''}
                ${prof.passions ? `<div style="flex:1"><h4 style="font-size:12px; font-weight:700; color:#059669; text-transform:uppercase; border-left:3px solid #059669; padding-left:8px">Passions</h4><div style="font-size:12px; color:#333">${escapeHTML(prof.passions)}</div></div>` : ''}
            </div>
            ${declHTML}
        `;
    } else if (resumeState.template === '8') {
        // TEAL ANALYST ACCENT (T8)
        sheet.innerHTML = `
            <div style="border-left: 5px solid #0d9488; padding-left:15px; margin-bottom:20px">
                <h2 style="font-size:26px; font-weight:800; color:#0d9488; margin:0">${escapeHTML(name)}</h2>
                <div style="font-size:15px; color:#555; font-weight:600; margin-top:3px">${escapeHTML(headline)}</div>
                <div style="display:flex; flex-wrap:wrap; gap:12px; font-size:11px; color:#666; margin-top:8px">
                    <span><i class="fas fa-envelope"></i> ${escapeHTML(email)}</span>
                    <span><i class="fas fa-phone"></i> ${escapeHTML(mobile)}</span>
                    <span><i class="fas fa-map-marker-alt"></i> ${escapeHTML(locationStr)}</span>
                    ${prof.linkedin ? `<span><i class="fab fa-linkedin"></i> ${escapeHTML(prof.linkedin)}</span>` : ''}
                    ${prof.github ? `<span><i class="fab fa-github"></i> ${escapeHTML(prof.github)}</span>` : ''}
                    ${prof.portfolio_url ? `<span><i class="fas fa-globe"></i> ${escapeHTML(prof.portfolio_url)}</span>` : ''}
                </div>
            </div>
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:13px; font-weight:700; color:#0d9488; text-transform:uppercase; border-bottom: 1.5px solid #0d9488; padding-bottom:3px; margin-bottom:8px">Summary</h4>
                <p style="font-size:12px; color:#333; line-height:1.6; margin:0">${escapeHTML(summary).replace(/\n/g, '<br>')}</p>
            </div>
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:13px; font-weight:700; color:#0d9488; text-transform:uppercase; border-bottom: 1.5px solid #0d9488; padding-bottom:3px; margin-bottom:8px">Experience</h4>
                ${expHTML}
            </div>
            ${projHTML ? `
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:13px; font-weight:700; color:#0d9488; text-transform:uppercase; border-bottom: 1.5px solid #0d9488; padding-bottom:3px; margin-bottom:8px">Projects</h4>
                ${projHTML}
            </div>` : ''}
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:13px; font-weight:700; color:#0d9488; text-transform:uppercase; border-bottom: 1.5px solid #0d9488; padding-bottom:3px; margin-bottom:8px">Education</h4>
                ${eduHTML}
            </div>
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:13px; font-weight:700; color:#0d9488; text-transform:uppercase; border-bottom: 1.5px solid #0d9488; padding-bottom:3px; margin-bottom:8px">Technical Skills</h4>
                ${skillsHTML}
            </div>
            ${certsHTML ? `
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:13px; font-weight:700; color:#0d9488; text-transform:uppercase; border-bottom: 1.5px solid #0d9488; padding-bottom:3px; margin-bottom:8px">Certifications</h4>
                ${certsHTML}
            </div>` : ''}
            <div style="display:flex; justify-content:space-between; gap:20px; margin-bottom:15px">
                ${prof.languages ? `<div style="flex:1"><h4 style="font-size:12px; font-weight:700; color:#0d9488; text-transform:uppercase; border-bottom:1px solid #0d9488; padding-bottom:2px">Languages</h4><div style="font-size:12px; color:#333">${escapeHTML(prof.languages)}</div></div>` : ''}
                ${prof.strengths ? `<div style="flex:1"><h4 style="font-size:12px; font-weight:700; color:#0d9488; text-transform:uppercase; border-bottom:1px solid #0d9488; padding-bottom:2px">Strengths</h4><div style="font-size:12px; color:#333">${escapeHTML(prof.strengths)}</div></div>` : ''}
                ${prof.passions ? `<div style="flex:1"><h4 style="font-size:12px; font-weight:700; color:#0d9488; text-transform:uppercase; border-bottom:1px solid #0d9488; padding-bottom:2px">Passions</h4><div style="font-size:12px; color:#333">${escapeHTML(prof.passions)}</div></div>` : ''}
            </div>
            ${declHTML}
        `;
    } else if (resumeState.template === '9') {
        // LEFT ACCENT STRIPE (T9)
        sheet.innerHTML = `
            <div style="padding-left:15px; border-left: 6px solid #6366f1; margin-bottom:20px">
                <h2 style="font-size:26px; font-weight:800; color:#111; margin:0">${escapeHTML(name)}</h2>
                <div style="font-size:15px; color:#6366f1; font-weight:600; margin-top:2px">${escapeHTML(headline)}</div>
                <div style="display:flex; flex-wrap:wrap; gap:12px; font-size:11.5px; color:#555; margin-top:6px">
                    <span><i class="fas fa-envelope"></i> ${escapeHTML(email)}</span>
                    <span><i class="fas fa-phone"></i> ${escapeHTML(mobile)}</span>
                    <span><i class="fas fa-map-marker-alt"></i> ${escapeHTML(locationStr)}</span>
                    ${prof.linkedin ? `<span><i class="fab fa-linkedin"></i> ${escapeHTML(prof.linkedin)}</span>` : ''}
                    ${prof.github ? `<span><i class="fab fa-github"></i> ${escapeHTML(prof.github)}</span>` : ''}
                    ${prof.portfolio_url ? `<span><i class="fas fa-globe"></i> ${escapeHTML(prof.portfolio_url)}</span>` : ''}
                </div>
            </div>
            <div class="resume-section" style="margin-bottom:18px; padding-left:15px; border-left:1px solid #e5e7eb">
                <h4 style="font-size:12.5px; font-weight:700; color:#6366f1; text-transform:uppercase; margin-bottom:6px">Summary</h4>
                <p style="font-size:12px; color:#333; line-height:1.6; margin:0">${escapeHTML(summary).replace(/\n/g, '<br>')}</p>
            </div>
            <div class="resume-section" style="margin-bottom:18px; padding-left:15px; border-left:1px solid #e5e7eb">
                <h4 style="font-size:12.5px; font-weight:700; color:#6366f1; text-transform:uppercase; margin-bottom:6px">Experience</h4>
                ${expHTML}
            </div>
            ${projHTML ? `
            <div class="resume-section" style="margin-bottom:18px; padding-left:15px; border-left:1px solid #e5e7eb">
                <h4 style="font-size:12.5px; font-weight:700; color:#6366f1; text-transform:uppercase; margin-bottom:6px">Projects</h4>
                ${projHTML}
            </div>` : ''}
            <div class="resume-section" style="margin-bottom:18px; padding-left:15px; border-left:1px solid #e5e7eb">
                <h4 style="font-size:12.5px; font-weight:700; color:#6366f1; text-transform:uppercase; margin-bottom:6px">Education</h4>
                ${eduHTML}
            </div>
            <div class="resume-section" style="margin-bottom:18px; padding-left:15px; border-left:1px solid #e5e7eb">
                <h4 style="font-size:12.5px; font-weight:700; color:#6366f1; text-transform:uppercase; margin-bottom:6px">Skills</h4>
                ${skillsHTML}
            </div>
            ${certsHTML ? `
            <div class="resume-section" style="margin-bottom:18px; padding-left:15px; border-left:1px solid #e5e7eb">
                <h4 style="font-size:12.5px; font-weight:700; color:#6366f1; text-transform:uppercase; margin-bottom:6px">Certifications</h4>
                ${certsHTML}
            </div>` : ''}
            <div style="display:flex; justify-content:space-between; gap:20px; margin-bottom:15px; padding-left:15px; border-left:1px solid #e5e7eb">
                ${prof.languages ? `<div style="flex:1"><h4 style="font-size:12px; font-weight:700; color:#6366f1; text-transform:uppercase">Languages</h4><div style="font-size:11.5px; color:#333">${escapeHTML(prof.languages)}</div></div>` : ''}
                ${prof.strengths ? `<div style="flex:1"><h4 style="font-size:12px; font-weight:700; color:#6366f1; text-transform:uppercase">Strengths</h4><div style="font-size:11.5px; color:#333">${escapeHTML(prof.strengths)}</div></div>` : ''}
                ${prof.passions ? `<div style="flex:1"><h4 style="font-size:12px; font-weight:700; color:#6366f1; text-transform:uppercase">Passions</h4><div style="font-size:11.5px; color:#333">${escapeHTML(prof.passions)}</div></div>` : ''}
            </div>
            ${declHTML ? `<div style="padding-left:15px; border-left:1px solid #e5e7eb">${declHTML}</div>` : ''}
        `;
    } else if (resumeState.template === '10') {
        // CENTERED ACADEMIC LAYOUT (T10)
        sheet.innerHTML = `
            <div style="text-align:center; margin-bottom:22px; font-family:Georgia, serif">
                <h2 style="font-size:26px; font-weight:700; color:#000; margin:0 0 4px 0">${escapeHTML(name)}</h2>
                <div style="font-size:14px; color:#444; font-weight:600; font-style:italic; margin-bottom:10px">${escapeHTML(headline)}</div>
                <div style="display:flex; justify-content:center; flex-wrap:wrap; gap:12px; font-size:11.5px; color:#333">
                    <span><i class="fas fa-envelope"></i> ${escapeHTML(email)}</span>
                    <span><i class="fas fa-phone"></i> ${escapeHTML(mobile)}</span>
                    <span><i class="fas fa-map-marker-alt"></i> ${escapeHTML(locationStr)}</span>
                </div>
                ${(prof.linkedin || prof.github || prof.portfolio_url) ? `
                <div style="display:flex; justify-content:center; flex-wrap:wrap; gap:12px; font-size:11.5px; color:#333; margin-top:4px">
                    ${prof.linkedin ? `<span><i class="fab fa-linkedin"></i> ${escapeHTML(prof.linkedin)}</span>` : ''}
                    ${prof.github ? `<span><i class="fab fa-github"></i> ${escapeHTML(prof.github)}</span>` : ''}
                    ${prof.portfolio_url ? `<span><i class="fas fa-globe"></i> ${escapeHTML(prof.portfolio_url)}</span>` : ''}
                </div>` : ''}
                <div style="border-bottom:1px solid #000; margin-top:12px"></div>
            </div>
            <div class="resume-section" style="margin-bottom:18px; font-family:Georgia, serif">
                <h4 style="font-size:13px; font-weight:700; color:#000; text-transform:uppercase; text-align:center; border-bottom:1px dashed #777; padding-bottom:3px; margin-bottom:8px">Summary of Qualifications</h4>
                <p style="font-size:12px; color:#000; line-height:1.6; margin:0; text-align:justify">${escapeHTML(summary).replace(/\n/g, '<br>')}</p>
            </div>
            <div class="resume-section" style="margin-bottom:18px; font-family:Georgia, serif">
                <h4 style="font-size:13px; font-weight:700; color:#000; text-transform:uppercase; text-align:center; border-bottom:1px dashed #777; padding-bottom:3px; margin-bottom:8px">Research & Professional Experience</h4>
                ${expHTML}
            </div>
            ${projHTML ? `
            <div class="resume-section" style="margin-bottom:18px; font-family:Georgia, serif">
                <h4 style="font-size:13px; font-weight:700; color:#000; text-transform:uppercase; text-align:center; border-bottom:1px dashed #777; padding-bottom:3px; margin-bottom:8px">Academic Projects</h4>
                ${projHTML}
            </div>` : ''}
            <div class="resume-section" style="margin-bottom:18px; font-family:Georgia, serif">
                <h4 style="font-size:13px; font-weight:700; color:#000; text-transform:uppercase; text-align:center; border-bottom:1px dashed #777; padding-bottom:3px; margin-bottom:8px">Education Background</h4>
                ${eduHTML}
            </div>
            <div class="resume-section" style="margin-bottom:18px; font-family:Georgia, serif">
                <h4 style="font-size:13px; font-weight:700; color:#000; text-transform:uppercase; text-align:center; border-bottom:1px dashed #777; padding-bottom:3px; margin-bottom:8px">Key Competencies & Publications</h4>
                ${skillsHTML}
            </div>
            ${certsHTML ? `
            <div class="resume-section" style="margin-bottom:18px; font-family:Georgia, serif">
                <h4 style="font-size:13px; font-weight:700; color:#000; text-transform:uppercase; text-align:center; border-bottom:1px dashed #777; padding-bottom:3px; margin-bottom:8px">Certifications</h4>
                ${certsHTML}
            </div>` : ''}
            <div style="display:flex; justify-content:space-between; gap:20px; margin-bottom:15px; font-family:Georgia, serif">
                ${prof.languages ? `<div style="flex:1"><h4 style="font-size:12px; font-weight:700; color:#000; text-transform:uppercase; text-align:center; border-bottom:1px dashed #777; padding-bottom:2px">Languages</h4><div style="font-size:11.5px; color:#333; text-align:center">${escapeHTML(prof.languages)}</div></div>` : ''}
                ${prof.strengths ? `<div style="flex:1"><h4 style="font-size:12px; font-weight:700; color:#000; text-transform:uppercase; text-align:center; border-bottom:1px dashed #777; padding-bottom:2px">Strengths</h4><div style="font-size:11.5px; color:#333; text-align:center">${escapeHTML(prof.strengths)}</div></div>` : ''}
                ${prof.passions ? `<div style="flex:1"><h4 style="font-size:12px; font-weight:700; color:#000; text-transform:uppercase; text-align:center; border-bottom:1px dashed #777; padding-bottom:2px">Interests</h4><div style="font-size:11.5px; color:#333; text-align:center">${escapeHTML(prof.passions)}</div></div>` : ''}
            </div>
            ${declHTML}
        `;
    } else if (resumeState.template === '11') {
        // BOLD DIVIDER MODERN LAYOUT (T11)
        sheet.innerHTML = `
            <div style="display:flex; justify-content:space-between; align-items:flex-end; margin-bottom:20px; padding-bottom:12px; border-bottom:3px solid #111">
                <div>
                    <h2 style="font-size:26px; font-weight:800; color:#111; margin:0">${escapeHTML(name)}</h2>
                    <div style="font-size:15px; color:#555; font-weight:600; margin-top:2px">${escapeHTML(headline)}</div>
                </div>
                <div style="text-align:right; font-size:11.5px; color:#333; line-height:1.4">
                    ${emailContact}
                    ${mobileContact}
                    ${locationContact}
                    ${linkedinContact ? linkedinContact : ''}
                    ${githubContact ? githubContact : ''}
                    ${portfolioContact ? portfolioContact : ''}
                </div>
            </div>
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:13px; font-weight:800; color:#111; text-transform:uppercase; margin-bottom:6px">Summary</h4>
                <div style="border-bottom:2px solid #111; margin-bottom:8px"></div>
                <p style="font-size:12px; color:#333; line-height:1.6; margin:0">${escapeHTML(summary).replace(/\n/g, '<br>')}</p>
            </div>
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:13px; font-weight:800; color:#111; text-transform:uppercase; margin-bottom:6px">Experience</h4>
                <div style="border-bottom:2px solid #111; margin-bottom:8px"></div>
                ${expHTML}
            </div>
            ${projHTML ? `
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:13px; font-weight:800; color:#111; text-transform:uppercase; margin-bottom:6px">Projects</h4>
                <div style="border-bottom:2px solid #111; margin-bottom:8px"></div>
                ${projHTML}
            </div>` : ''}
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:13px; font-weight:800; color:#111; text-transform:uppercase; margin-bottom:6px">Education</h4>
                <div style="border-bottom:2px solid #111; margin-bottom:8px"></div>
                ${eduHTML}
            </div>
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:13px; font-weight:800; color:#111; text-transform:uppercase; margin-bottom:6px">Skills</h4>
                <div style="border-bottom:2px solid #111; margin-bottom:8px"></div>
                ${skillsHTML}
            </div>
            ${certsHTML ? `
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:13px; font-weight:800; color:#111; text-transform:uppercase; margin-bottom:6px">Certifications</h4>
                <div style="border-bottom:2px solid #111; margin-bottom:8px"></div>
                ${certsHTML}
            </div>` : ''}
            <div style="display:flex; justify-content:space-between; gap:20px; margin-bottom:15px">
                ${prof.languages ? `<div style="flex:1"><h4 style="font-size:12px; font-weight:800; color:#111; text-transform:uppercase; margin-bottom:4px">Languages</h4><div style="border-bottom:2px solid #111; margin-bottom:8px"></div><div style="font-size:11.5px; color:#333">${escapeHTML(prof.languages)}</div></div>` : ''}
                ${prof.strengths ? `<div style="flex:1"><h4 style="font-size:12px; font-weight:800; color:#111; text-transform:uppercase; margin-bottom:4px">Strengths</h4><div style="border-bottom:2px solid #111; margin-bottom:8px"></div><div style="font-size:11.5px; color:#333">${escapeHTML(prof.strengths)}</div></div>` : ''}
                ${prof.passions ? `<div style="flex:1"><h4 style="font-size:12px; font-weight:800; color:#111; text-transform:uppercase; margin-bottom:4px">Passions</h4><div style="border-bottom:2px solid #111; margin-bottom:8px"></div><div style="font-size:11.5px; color:#333">${escapeHTML(prof.passions)}</div></div>` : ''}
            </div>
            ${declHTML}
        `;
    } else if (resumeState.template === '12') {
        // RIGHT COLUMN SIDEBAR LAYOUT (T12)
        sheet.innerHTML = `
            <div style="border-bottom: 2px solid #0f2c59; padding-bottom:15px; margin-bottom:20px; display:flex; justify-content:space-between; align-items:flex-start">
                <div>
                    <h2 style="font-size:26px; font-weight:800; color:#111; margin:0; text-transform:uppercase">${escapeHTML(name)}</h2>
                    <div style="font-size:15px; color:#0f2c59; font-weight:600; margin-top:3px">${escapeHTML(headline)}</div>
                </div>
            </div>
            <div class="t12-container" style="display:flex; gap:24px; min-height: 240mm;">
                <!-- Main Column (68% width) -->
                <div class="t12-main" style="width:68%; display:flex; flex-direction:column; gap:20px">
                    <div>
                        <h4 class="resume-section-head" style="font-size:13px; color:#0f2c59; border-bottom: 1px solid #0f2c59; padding-bottom:2px">Professional Summary</h4>
                        <p style="font-size:12px; color:#334155; line-height:1.6; margin:0">${escapeHTML(summary).replace(/\n/g, '<br>')}</p>
                    </div>
                    <div>
                        <h4 class="resume-section-head" style="font-size:13px; color:#0f2c59; border-bottom: 1px solid #0f2c59; padding-bottom:2px">Work Experience</h4>
                        ${expHTML}
                    </div>
                    ${projHTML ? `
                    <div>
                        <h4 class="resume-section-head" style="font-size:13px; color:#0f2c59; border-bottom: 1px solid #0f2c59; padding-bottom:2px">Projects</h4>
                        ${projHTML}
                    </div>` : ''}
                    <div>
                        <h4 class="resume-section-head" style="font-size:13px; color:#0f2c59; border-bottom: 1px solid #0f2c59; padding-bottom:2px">Education</h4>
                        ${eduHTML}
                    </div>
                    ${certsHTML ? `
                    <div>
                        <h4 class="resume-section-head" style="font-size:13px; color:#0f2c59; border-bottom: 1px solid #0f2c59; padding-bottom:2px">Certifications</h4>
                        ${certsHTML}
                    </div>` : ''}
                    ${declHTML}
                </div>
                
                <!-- Sidebar Column (32% width) with light bg shaded styling on right -->
                <div class="t12-sidebar" style="width:32%; background:#f8fafc; border-left:1px solid #e2e8f0; padding:15px; display:flex; flex-direction:column; gap:20px; border-radius:4px">
                    <div>
                        <h4 class="resume-section-head" style="font-size:12px; color:#0f2c59; border-bottom: 1px solid #0f2c59; padding-bottom:2px">Contact</h4>
                        <div style="font-size:11px; color:#334155; line-height:1.6; word-break:break-all">
                            <div style="margin-bottom:5px"><i class="fas fa-envelope" style="width:14px; color:#0f2c59"></i> ${escapeHTML(email)}</div>
                            <div style="margin-bottom:5px"><i class="fas fa-phone" style="width:14px; color:#0f2c59"></i> ${escapeHTML(mobile)}</div>
                            <div style="margin-bottom:5px"><i class="fas fa-map-marker-alt" style="width:14px; color:#0f2c59"></i> ${escapeHTML(locationStr)}</div>
                            ${prof.linkedin ? `<div style="margin-bottom:5px"><i class="fab fa-linkedin" style="width:14px; color:#0f2c59"></i> ${escapeHTML(prof.linkedin)}</div>` : ''}
                            ${prof.github ? `<div style="margin-bottom:5px"><i class="fab fa-github" style="width:14px; color:#0f2c59"></i> ${escapeHTML(prof.github)}</div>` : ''}
                            ${prof.portfolio_url ? `<div><i class="fas fa-globe" style="width:14px; color:#0f2c59"></i> ${escapeHTML(prof.portfolio_url)}</div>` : ''}
                        </div>
                    </div>
                    <div>
                        <h4 class="resume-section-head" style="font-size:12px; color:#0f2c59; border-bottom: 1px solid #0f2c59; padding-bottom:2px">Skills</h4>
                        <div style="display:flex; flex-wrap:wrap; gap:5px; margin-top:5px">
                            ${resumeState.skills_data.map(s => '<span style="background:#e0f2fe; color:#0369a1; padding:3px 6px; border-radius:4px; font-size:10px; font-weight:600">' + escapeHTML(s.skill_name) + '</span>').join('') || '<span style="font-style:italic; color:#777; font-size:11px">None</span>'}
                        </div>
                    </div>
                    ${prof.languages ? `
                    <div>
                        <h4 class="resume-section-head" style="font-size:12px; color:#0f2c59; border-bottom: 1px solid #0f2c59; padding-bottom:2px">Languages</h4>
                        <div style="font-size:11px; color:#334155">${escapeHTML(prof.languages)}</div>
                    </div>` : ''}
                    ${prof.strengths ? `
                    <div>
                        <h4 class="resume-section-head" style="font-size:12px; color:#0f2c59; border-bottom: 1px solid #0f2c59; padding-bottom:2px">Strengths</h4>
                        <div style="font-size:11px; color:#334155">${escapeHTML(prof.strengths)}</div>
                    </div>` : ''}
                    ${prof.passions ? `
                    <div>
                        <h4 class="resume-section-head" style="font-size:12px; color:#0f2c59; border-bottom: 1px solid #0f2c59; padding-bottom:2px">Passions</h4>
                        <div style="font-size:11px; color:#334155">${escapeHTML(prof.passions)}</div>
                    </div>` : ''}
                </div>
            </div>
        `;
    } else if (resumeState.template === '13') {
        // WARM AMBER EDITORIAL LAYOUT (T13)
        sheet.innerHTML = `
            <div style="border-bottom: 3px double #92400e; padding-bottom:12px; margin-bottom:20px; font-family:Georgia, serif">
                <div style="display:flex; justify-content:space-between; align-items:flex-start">
                    <div>
                        <h2 style="font-size:28px; font-weight:700; color:#92400e; margin:0">${escapeHTML(name)}</h2>
                        <div style="font-size:15px; color:#555; font-weight:600; margin-top:2px; font-style:italic">${escapeHTML(headline)}</div>
                    </div>
                    <div style="text-align:right; font-size:11.5px; color:#555; line-height:1.5">
                        ${emailContact}
                        ${mobileContact}
                        ${locationContact}
                        ${linkedinContact ? linkedinContact : ''}
                        ${githubContact ? githubContact : ''}
                        ${portfolioContact ? portfolioContact : ''}
                    </div>
                </div>
            </div>
            <div class="resume-section" style="margin-bottom:18px; font-family:Georgia, serif">
                <h4 style="font-size:13.5px; font-weight:700; color:#92400e; text-transform:capitalize; border-bottom:1px solid #92400e; padding-bottom:2px; margin-bottom:8px">Summary</h4>
                <p style="font-size:12px; color:#333; line-height:1.6; margin:0; text-align:justify">${escapeHTML(summary).replace(/\n/g, '<br>')}</p>
            </div>
            <div class="resume-section" style="margin-bottom:18px; font-family:Georgia, serif">
                <h4 style="font-size:13.5px; font-weight:700; color:#92400e; text-transform:capitalize; border-bottom:1px solid #92400e; padding-bottom:2px; margin-bottom:8px">Professional Experience</h4>
                ${expHTML}
            </div>
            ${projHTML ? `
            <div class="resume-section" style="margin-bottom:18px; font-family:Georgia, serif">
                <h4 style="font-size:13.5px; font-weight:700; color:#92400e; text-transform:capitalize; border-bottom:1px solid #92400e; padding-bottom:2px; margin-bottom:8px">Projects</h4>
                ${projHTML}
            </div>` : ''}
            <div class="resume-section" style="margin-bottom:18px; font-family:Georgia, serif">
                <h4 style="font-size:13.5px; font-weight:700; color:#92400e; text-transform:capitalize; border-bottom:1px solid #92400e; padding-bottom:2px; margin-bottom:8px">Education Background</h4>
                ${eduHTML}
            </div>
            <div class="resume-section" style="margin-bottom:18px; font-family:Georgia, serif">
                <h4 style="font-size:13.5px; font-weight:700; color:#92400e; text-transform:capitalize; border-bottom:1px solid #92400e; padding-bottom:2px; margin-bottom:8px">Skills & Competencies</h4>
                ${skillsHTML}
            </div>
            ${certsHTML ? `
            <div class="resume-section" style="margin-bottom:18px; font-family:Georgia, serif">
                <h4 style="font-size:13.5px; font-weight:700; color:#92400e; text-transform:capitalize; border-bottom:1px solid #92400e; padding-bottom:2px; margin-bottom:8px">Certifications</h4>
                ${certsHTML}
            </div>` : ''}
            <div style="display:flex; justify-content:space-between; gap:20px; margin-bottom:15px; font-family:Georgia, serif">
                ${prof.languages ? `<div style="flex:1"><h4 style="font-size:12px; font-weight:700; color:#92400e; border-bottom:1px solid #92400e; padding-bottom:2px">Languages</h4><div style="font-size:11.5px; color:#333">${escapeHTML(prof.languages)}</div></div>` : ''}
                ${prof.strengths ? `<div style="flex:1"><h4 style="font-size:12px; font-weight:700; color:#92400e; border-bottom:1px solid #92400e; padding-bottom:2px">Strengths</h4><div style="font-size:11.5px; color:#333">${escapeHTML(prof.strengths)}</div></div>` : ''}
                ${prof.passions ? `<div style="flex:1"><h4 style="font-size:12px; font-weight:700; color:#92400e; border-bottom:1px solid #92400e; padding-bottom:2px">Passions</h4><div style="font-size:11.5px; color:#333">${escapeHTML(prof.passions)}</div></div>` : ''}
            </div>
            ${declHTML}
        `;
    } else if (resumeState.template === '14') {
        // NORDIC CLEAN MINIMAL LAYOUT (T14)
        sheet.innerHTML = `
            <div style="margin-bottom:25px">
                <h2 style="font-size:24px; font-weight:700; color:#1f2937; margin:0; letter-spacing:-0.5px">${escapeHTML(name)}</h2>
                <div style="font-size:14px; color:#6b7280; font-weight:500; margin-top:2px">${escapeHTML(headline)}</div>
                <div style="display:flex; flex-wrap:wrap; gap:16px; font-size:11px; color:#6b7280; margin-top:8px; border-bottom:1px solid #e5e7eb; padding-bottom:10px">
                    <span><i class="fas fa-envelope"></i> ${escapeHTML(email)}</span>
                    <span><i class="fas fa-phone"></i> ${escapeHTML(mobile)}</span>
                    <span><i class="fas fa-map-marker-alt"></i> ${escapeHTML(locationStr)}</span>
                    ${prof.linkedin ? `<span><i class="fab fa-linkedin"></i> ${escapeHTML(prof.linkedin)}</span>` : ''}
                    ${prof.github ? `<span><i class="fab fa-github"></i> ${escapeHTML(prof.github)}</span>` : ''}
                    ${prof.portfolio_url ? `<span><i class="fas fa-globe"></i> ${escapeHTML(prof.portfolio_url)}</span>` : ''}
                </div>
            </div>
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:11.5px; font-weight:700; color:#1f2937; text-transform:uppercase; letter-spacing:1px; margin-bottom:6px">Summary</h4>
                <p style="font-size:12px; color:#4b5563; line-height:1.6; margin:0">${escapeHTML(summary).replace(/\n/g, '<br>')}</p>
            </div>
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:11.5px; font-weight:700; color:#1f2937; text-transform:uppercase; letter-spacing:1px; margin-bottom:8px">Experience</h4>
                ${expHTML}
            </div>
            ${projHTML ? `
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:11.5px; font-weight:700; color:#1f2937; text-transform:uppercase; letter-spacing:1px; margin-bottom:8px">Projects</h4>
                ${projHTML}
            </div>` : ''}
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:11.5px; font-weight:700; color:#1f2937; text-transform:uppercase; letter-spacing:1px; margin-bottom:8px">Education</h4>
                ${eduHTML}
            </div>
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:11.5px; font-weight:700; color:#1f2937; text-transform:uppercase; letter-spacing:1px; margin-bottom:6px">Skills</h4>
                ${skillsHTML}
            </div>
            ${certsHTML ? `
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:11.5px; font-weight:700; color:#1f2937; text-transform:uppercase; letter-spacing:1px; margin-bottom:8px">Certifications</h4>
                ${certsHTML}
            </div>` : ''}
            <div style="display:flex; justify-content:space-between; gap:20px; margin-bottom:15px">
                ${prof.languages ? `<div style="flex:1"><h4 style="font-size:11px; font-weight:700; color:#1f2937; text-transform:uppercase">Languages</h4><div style="font-size:11.5px; color:#4b5563">${escapeHTML(prof.languages)}</div></div>` : ''}
                ${prof.strengths ? `<div style="flex:1"><h4 style="font-size:11px; font-weight:700; color:#1f2937; text-transform:uppercase">Strengths</h4><div style="font-size:11.5px; color:#4b5563">${escapeHTML(prof.strengths)}</div></div>` : ''}
                ${prof.passions ? `<div style="flex:1"><h4 style="font-size:11px; font-weight:700; color:#1f2937; text-transform:uppercase">Passions</h4><div style="font-size:11.5px; color:#4b5563">${escapeHTML(prof.passions)}</div></div>` : ''}
            </div>
            ${declHTML}
        `;
    } else if (resumeState.template === '15') {
        // CORPORATE EXECUTIVE LAYOUT (T15)
        sheet.innerHTML = `
            <div style="text-align:center; margin-bottom:20px; border-bottom: 3px solid #1e3a8a; padding-bottom:10px">
                <h2 style="font-size:26px; font-weight:800; color:#1e3a8a; margin:0">${escapeHTML(name)}</h2>
                <div style="font-size:15px; color:#333; font-weight:600; margin-top:2px; text-transform:uppercase; letter-spacing:1px">${escapeHTML(headline)}</div>
                <div style="display:flex; justify-content:center; flex-wrap:wrap; gap:12px; font-size:12px; color:#555; margin-top:6px">
                    <span>Email: ${escapeHTML(email)}</span> | <span>Phone: ${escapeHTML(mobile)}</span> | <span>${escapeHTML(locationStr)}</span>
                </div>
                ${(prof.linkedin || prof.github || prof.portfolio_url) ? `
                <div style="display:flex; justify-content:center; flex-wrap:wrap; gap:12px; font-size:11.5px; color:#555; margin-top:4px">
                    ${prof.linkedin ? `<span>LinkedIn: ${escapeHTML(prof.linkedin)}</span>` : ''}
                    ${prof.github ? `<span>GitHub: ${escapeHTML(prof.github)}</span>` : ''}
                    ${prof.portfolio_url ? `<span>Portfolio: ${escapeHTML(prof.portfolio_url)}</span>` : ''}
                </div>` : ''}
            </div>
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:13px; font-weight:700; color:#1e3a8a; text-transform:uppercase; border-bottom:1px solid #1e3a8a; margin-bottom:6px">Executive Summary</h4>
                <p style="font-size:12.5px; color:#333; line-height:1.6; margin:0">${escapeHTML(summary).replace(/\n/g, '<br>')}</p>
            </div>
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:13px; font-weight:700; color:#1e3a8a; text-transform:uppercase; border-bottom:1px solid #1e3a8a; margin-bottom:8px">Employment History</h4>
                ${expHTML}
            </div>
            ${projHTML ? `
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:13px; font-weight:700; color:#1e3a8a; text-transform:uppercase; border-bottom:1px solid #1e3a8a; margin-bottom:8px">Key Projects</h4>
                ${projHTML}
            </div>` : ''}
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:13px; font-weight:700; color:#1e3a8a; text-transform:uppercase; border-bottom:1px solid #1e3a8a; margin-bottom:8px">Academic Background</h4>
                ${eduHTML}
            </div>
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:13px; font-weight:700; color:#1e3a8a; text-transform:uppercase; border-bottom:1px solid #1e3a8a; margin-bottom:6px">Skills Profile</h4>
                ${skillsHTML}
            </div>
            ${certsHTML ? `
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:13px; font-weight:700; color:#1e3a8a; text-transform:uppercase; border-bottom:1px solid #1e3a8a; margin-bottom:8px">Certifications</h4>
                ${certsHTML}
            </div>` : ''}
            <div style="display:flex; justify-content:space-between; gap:20px; margin-bottom:15px">
                ${prof.languages ? `<div style="flex:1"><h4 style="font-size:12px; font-weight:700; color:#1e3a8a; border-bottom:1px solid #1e3a8a; padding-bottom:2px">Languages</h4><div style="font-size:12px; color:#333">${escapeHTML(prof.languages)}</div></div>` : ''}
                ${prof.strengths ? `<div style="flex:1"><h4 style="font-size:12px; font-weight:700; color:#1e3a8a; border-bottom:1px solid #1e3a8a; padding-bottom:2px">Strengths</h4><div style="font-size:12px; color:#333">${escapeHTML(prof.strengths)}</div></div>` : ''}
                ${prof.passions ? `<div style="flex:1"><h4 style="font-size:12px; font-weight:700; color:#1e3a8a; border-bottom:1px solid #1e3a8a; padding-bottom:2px">Interests</h4><div style="font-size:12px; color:#333">${escapeHTML(prof.passions)}</div></div>` : ''}
            </div>
            ${declHTML}
        `;
    } else if (resumeState.template === '16') {
        // COMPACT HIGH DENSITY LAYOUT (T16)
        sheet.innerHTML = `
            <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:10px; border-bottom:1px solid #ccc; padding-bottom:6px">
                <div>
                    <h2 style="font-size:20px; font-weight:800; color:#111; margin:0; letter-spacing:-0.5px">${escapeHTML(name)}</h2>
                    <div style="font-size:12px; color:#555; font-weight:600">${escapeHTML(headline)}</div>
                </div>
                <div style="text-align:right; font-size:10.5px; color:#444; line-height:1.3">
                    <div>Email: ${escapeHTML(email)} | Phone: ${escapeHTML(mobile)}</div>
                    <div>${escapeHTML(locationStr)} ${prof.linkedin ? ' | LinkedIn: ' + escapeHTML(prof.linkedin) : ''}</div>
                    <div>${prof.github ? 'GitHub: ' + escapeHTML(prof.github) : ''} ${prof.portfolio_url ? ' | Link: ' + escapeHTML(prof.portfolio_url) : ''}</div>
                </div>
            </div>
            <div class="resume-section" style="margin-bottom:10px">
                <h4 style="font-size:11px; font-weight:700; color:#111; text-transform:uppercase; margin-bottom:2px; border-bottom:1px solid #eee">Summary</h4>
                <p style="font-size:11px; color:#333; line-height:1.4; margin:0">${escapeHTML(summary).replace(/\n/g, '<br>')}</p>
            </div>
            <div class="resume-section" style="margin-bottom:10px">
                <h4 style="font-size:11px; font-weight:700; color:#111; text-transform:uppercase; margin-bottom:4px; border-bottom:1px solid #eee">Experience</h4>
                ${expHTML}
            </div>
            ${projHTML ? `
            <div class="resume-section" style="margin-bottom:10px">
                <h4 style="font-size:11px; font-weight:700; color:#111; text-transform:uppercase; margin-bottom:4px; border-bottom:1px solid #eee">Projects</h4>
                ${projHTML}
            </div>` : ''}
            <div class="resume-section" style="margin-bottom:10px">
                <h4 style="font-size:11px; font-weight:700; color:#111; text-transform:uppercase; margin-bottom:4px; border-bottom:1px solid #eee">Education</h4>
                ${eduHTML}
            </div>
            <div class="resume-section" style="margin-bottom:10px">
                <h4 style="font-size:11px; font-weight:700; color:#111; text-transform:uppercase; margin-bottom:2px; border-bottom:1px solid #eee">Skills</h4>
                <div style="font-size:11px; color:#333; line-height:1.4">${skillsHTML}</div>
            </div>
            ${certsHTML ? `
            <div class="resume-section" style="margin-bottom:10px">
                <h4 style="font-size:11px; font-weight:700; color:#111; text-transform:uppercase; margin-bottom:4px; border-bottom:1px solid #eee">Certifications</h4>
                ${certsHTML}
            </div>` : ''}
            <div style="display:flex; justify-content:space-between; gap:20px; margin-bottom:10px">
                ${prof.languages ? `<div style="flex:1"><h4 style="font-size:10.5px; font-weight:700; color:#111; border-bottom:1px solid #eee">Languages</h4><div style="font-size:10.5px; color:#333">${escapeHTML(prof.languages)}</div></div>` : ''}
                ${prof.strengths ? `<div style="flex:1"><h4 style="font-size:10.5px; font-weight:700; color:#111; border-bottom:1px solid #eee">Strengths</h4><div style="font-size:10.5px; color:#333">${escapeHTML(prof.strengths)}</div></div>` : ''}
                ${prof.passions ? `<div style="flex:1"><h4 style="font-size:10.5px; font-weight:700; color:#111; border-bottom:1px solid #eee">Passions</h4><div style="font-size:10.5px; color:#333">${escapeHTML(prof.passions)}</div></div>` : ''}
            </div>
            ${declHTML}
        `;
    } else if (resumeState.template === '17') {
        // SIMPLE STUDENT ACCENT LAYOUT (T17)
        sheet.innerHTML = `
            <div style="border-top: 5px solid #22c55e; padding-top:15px; margin-bottom:20px; display:flex; justify-content:space-between; align-items:flex-start">
                <div>
                    <h2 style="font-size:26px; font-weight:700; color:#111; margin:0">${escapeHTML(name)}</h2>
                    <div style="font-size:14px; color:#22c55e; font-weight:600; margin-top:2px">${escapeHTML(headline)}</div>
                </div>
                <div style="text-align:right; font-size:11.5px; color:#555; line-height:1.5">
                    ${emailContact}
                    ${mobileContact}
                    ${locationContact}
                    ${linkedinContact ? linkedinContact : ''}
                    ${githubContact ? githubContact : ''}
                    ${portfolioContact ? portfolioContact : ''}
                </div>
            </div>
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:12.5px; font-weight:700; color:#22c55e; text-transform:uppercase; border-bottom:1px solid #e5e7eb; padding-bottom:3px; margin-bottom:6px">Profile Summary</h4>
                <p style="font-size:12px; color:#333; line-height:1.6; margin:0">${escapeHTML(summary).replace(/\n/g, '<br>')}</p>
            </div>
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:12.5px; font-weight:700; color:#22c55e; text-transform:uppercase; border-bottom:1px solid #e5e7eb; padding-bottom:3px; margin-bottom:8px">Work Experience</h4>
                ${expHTML}
            </div>
            ${projHTML ? `
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:12.5px; font-weight:700; color:#22c55e; text-transform:uppercase; border-bottom:1px solid #e5e7eb; padding-bottom:3px; margin-bottom:8px">Projects</h4>
                ${projHTML}
            </div>` : ''}
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:12.5px; font-weight:700; color:#22c55e; text-transform:uppercase; border-bottom:1px solid #e5e7eb; padding-bottom:3px; margin-bottom:8px">Education Background</h4>
                ${eduHTML}
            </div>
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:12.5px; font-weight:700; color:#22c55e; text-transform:uppercase; border-bottom:1px solid #e5e7eb; padding-bottom:3px; margin-bottom:6px">Technical Skills</h4>
                ${skillsHTML}
            </div>
            ${certsHTML ? `
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:12.5px; font-weight:700; color:#22c55e; text-transform:uppercase; border-bottom:1px solid #e5e7eb; padding-bottom:3px; margin-bottom:8px">Certifications</h4>
                ${certsHTML}
            </div>` : ''}
            <div style="display:flex; justify-content:space-between; gap:20px; margin-bottom:15px">
                ${prof.languages ? `<div style="flex:1"><h4 style="font-size:12px; font-weight:700; color:#22c55e; border-bottom:1px solid #e5e7eb; padding-bottom:2px">Languages</h4><div style="font-size:12px; color:#333">${escapeHTML(prof.languages)}</div></div>` : ''}
                ${prof.strengths ? `<div style="flex:1"><h4 style="font-size:12px; font-weight:700; color:#22c55e; border-bottom:1px solid #e5e7eb; padding-bottom:2px">Strengths</h4><div style="font-size:12px; color:#333">${escapeHTML(prof.strengths)}</div></div>` : ''}
                ${prof.passions ? `<div style="flex:1"><h4 style="font-size:12px; font-weight:700; color:#22c55e; border-bottom:1px solid #e5e7eb; padding-bottom:2px">Hobbies</h4><div style="font-size:12px; color:#333">${escapeHTML(prof.passions)}</div></div>` : ''}
            </div>
            ${declHTML}
        `;
    } else if (resumeState.template === '18') {
        // CHIC MODERN SLATE LAYOUT (T18)
        sheet.innerHTML = `
            <div style="background:#18181b; color:#ffffff; padding:22px; border-radius:4px; margin-bottom:20px">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:15px">
                    <div>
                        <h2 style="font-size:24px; font-weight:700; margin:0; color:#ffffff; letter-spacing:0.5px">${escapeHTML(name)}</h2>
                        <div style="font-size:14px; opacity:0.9; font-weight:500; margin-top:2px">${escapeHTML(headline)}</div>
                    </div>
                    <div style="font-size:11px; line-height:1.4">
                        <div><i class="fas fa-envelope" style="width:14px"></i> ${escapeHTML(email)}</div>
                        <div><i class="fas fa-phone" style="width:14px"></i> ${escapeHTML(mobile)}</div>
                        <div><i class="fas fa-map-marker-alt" style="width:14px"></i> ${escapeHTML(locationStr)}</div>
                        ${prof.linkedin ? `<div><i class="fab fa-linkedin" style="width:14px"></i> ${escapeHTML(prof.linkedin)}</div>` : ''}
                        ${prof.github ? `<div><i class="fab fa-github" style="width:14px"></i> ${escapeHTML(prof.github)}</div>` : ''}
                        ${prof.portfolio_url ? `<div><i class="fas fa-globe" style="width:14px"></i> ${escapeHTML(prof.portfolio_url)}</div>` : ''}
                    </div>
                </div>
            </div>
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:12.5px; font-weight:700; color:#18181b; text-transform:uppercase; border-bottom:1.5px solid #18181b; padding-bottom:3px; margin-bottom:6px">Summary</h4>
                <p style="font-size:12px; color:#333; line-height:1.6; margin:0">${escapeHTML(summary).replace(/\n/g, '<br>')}</p>
            </div>
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:12.5px; font-weight:700; color:#18181b; text-transform:uppercase; border-bottom:1.5px solid #18181b; padding-bottom:3px; margin-bottom:8px">Work History</h4>
                ${expHTML}
            </div>
            ${projHTML ? `
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:12.5px; font-weight:700; color:#18181b; text-transform:uppercase; border-bottom:1.5px solid #18181b; padding-bottom:3px; margin-bottom:8px">Key Projects</h4>
                ${projHTML}
            </div>` : ''}
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:12.5px; font-weight:700; color:#18181b; text-transform:uppercase; border-bottom:1.5px solid #18181b; padding-bottom:3px; margin-bottom:8px">Education</h4>
                ${eduHTML}
            </div>
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:12.5px; font-weight:700; color:#18181b; text-transform:uppercase; border-bottom:1.5px solid #18181b; padding-bottom:3px; margin-bottom:6px">Core Skills</h4>
                ${skillsHTML}
            </div>
            ${certsHTML ? `
            <div class="resume-section" style="margin-bottom:18px">
                <h4 style="font-size:12.5px; font-weight:700; color:#18181b; text-transform:uppercase; border-bottom:1.5px solid #18181b; padding-bottom:3px; margin-bottom:8px">Certifications</h4>
                ${certsHTML}
            </div>` : ''}
            <div style="display:flex; justify-content:space-between; gap:20px; margin-bottom:15px">
                ${prof.languages ? `<div style="flex:1"><h4 style="font-size:12px; font-weight:700; color:#18181b; border-bottom:1.5px solid #18181b; padding-bottom:2px">Languages</h4><div style="font-size:11.5px; color:#333">${escapeHTML(prof.languages)}</div></div>` : ''}
                ${prof.strengths ? `<div style="flex:1"><h4 style="font-size:12px; font-weight:700; color:#18181b; border-bottom:1.5px solid #18181b; padding-bottom:2px">Strengths</h4><div style="font-size:11.5px; color:#333">${escapeHTML(prof.strengths)}</div></div>` : ''}
                ${prof.passions ? `<div style="flex:1"><h4 style="font-size:12px; font-weight:700; color:#18181b; border-bottom:1.5px solid #18181b; padding-bottom:2px">Hobbies</h4><div style="font-size:11.5px; color:#333">${escapeHTML(prof.passions)}</div></div>` : ''}
            </div>
            ${declHTML}
        `;
    } else if (resumeState.template === '19') {
        // LEFT HEAVY LAYOUT (T19)
        sheet.innerHTML = `
            <div style="border-bottom: 2px solid #3b82f6; padding-bottom:15px; margin-bottom:20px; display:flex; justify-content:space-between; align-items:flex-start">
                <div>
                    <h2 style="font-size:26px; font-weight:800; color:#111; margin:0">${escapeHTML(name)}</h2>
                    <div style="font-size:15px; color:#3b82f6; font-weight:600; margin-top:2px">${escapeHTML(headline)}</div>
                </div>
                <div style="text-align:right; font-size:11.5px; color:#555; line-height:1.5">
                    ${emailContact}
                    ${mobileContact}
                    ${locationContact}
                    ${linkedinContact ? linkedinContact : ''}
                    ${githubContact ? githubContact : ''}
                    ${portfolioContact ? portfolioContact : ''}
                </div>
            </div>
            <div class="t19-row" style="display:flex; margin-bottom:15px; border-bottom:1px solid #f3f4f6; padding-bottom:10px">
                <div class="t19-col-left" style="width:25%; font-size:12px; font-weight:700; color:#3b82f6; text-transform:uppercase">Summary</div>
                <div class="t19-col-right" style="width:75%; font-size:12.5px; color:#333; line-height:1.5; margin:0">${escapeHTML(summary).replace(/\n/g, '<br>')}</div>
            </div>
            <div class="t19-row" style="display:flex; margin-bottom:15px; border-bottom:1px solid #f3f4f6; padding-bottom:10px">
                <div class="t19-col-left" style="width:25%; font-size:12px; font-weight:700; color:#3b82f6; text-transform:uppercase">Experience</div>
                <div class="t19-col-right" style="width:75%">${expHTML}</div>
            </div>
            ${projHTML ? `
            <div class="t19-row" style="display:flex; margin-bottom:15px; border-bottom:1px solid #f3f4f6; padding-bottom:10px">
                <div class="t19-col-left" style="width:25%; font-size:12px; font-weight:700; color:#3b82f6; text-transform:uppercase">Projects</div>
                <div class="t19-col-right" style="width:75%">${projHTML}</div>
            </div>` : ''}
            <div class="t19-row" style="display:flex; margin-bottom:15px; border-bottom:1px solid #f3f4f6; padding-bottom:10px">
                <div class="t19-col-left" style="width:25%; font-size:12px; font-weight:700; color:#3b82f6; text-transform:uppercase">Education</div>
                <div class="t19-col-right" style="width:75%">${eduHTML}</div>
            </div>
            <div class="t19-row" style="display:flex; margin-bottom:15px; border-bottom:1px solid #f3f4f6; padding-bottom:10px">
                <div class="t19-col-left" style="width:25%; font-size:12px; font-weight:700; color:#3b82f6; text-transform:uppercase">Skills</div>
                <div class="t19-col-right" style="width:75%">${skillsHTML}</div>
            </div>
            ${certsHTML ? `
            <div class="t19-row" style="display:flex; margin-bottom:15px; border-bottom:1px solid #f3f4f6; padding-bottom:10px">
                <div class="t19-col-left" style="width:25%; font-size:12px; font-weight:700; color:#3b82f6; text-transform:uppercase">Certifications</div>
                <div class="t19-col-right" style="width:75%">${certsHTML}</div>
            </div>` : ''}
            <div class="t19-row" style="display:flex; margin-bottom:15px; border-bottom:1px solid #f3f4f6; padding-bottom:10px">
                <div class="t19-col-left" style="width:25%; font-size:12px; font-weight:700; color:#3b82f6; text-transform:uppercase">Info</div>
                <div class="t19-col-right" style="width:75%; display:flex; justify-content:space-between; gap:15px">
                    ${prof.languages ? `<div><h5 style="font-weight:700; margin:0 0 4px 0; font-size:11px">Languages</h5><div style="font-size:11.5px">${escapeHTML(prof.languages)}</div></div>` : ''}
                    ${prof.strengths ? `<div><h5 style="font-weight:700; margin:0 0 4px 0; font-size:11px">Strengths</h5><div style="font-size:11.5px">${escapeHTML(prof.strengths)}</div></div>` : ''}
                    ${prof.passions ? `<div><h5 style="font-weight:700; margin:0 0 4px 0; font-size:11px">Hobbies</h5><div style="font-size:11.5px">${escapeHTML(prof.passions)}</div></div>` : ''}
                </div>
            </div>
            ${declHTML ? `
            <div class="t19-row" style="display:flex; margin-bottom:15px">
                <div class="t19-col-left" style="width:25%; font-size:12px; font-weight:700; color:#3b82f6; text-transform:uppercase">Declaration</div>
                <div class="t19-col-right" style="width:75%">${declHTML}</div>
            </div>` : ''}
        `;
    } else {
        // CLASSIC VOLUME ATS LAYOUT (T20 / Default Fallback)
        sheet.innerHTML = `
            <div style="margin-bottom:20px; border-bottom:1px solid #71717a; padding-bottom:10px">
                <h2 style="font-size:24px; font-weight:700; color:#111; margin:0; text-transform:uppercase">${escapeHTML(name)}</h2>
                <div style="font-size:14px; color:#555; font-weight:600; margin-top:2px">${escapeHTML(headline)}</div>
                <div style="display:flex; flex-wrap:wrap; gap:10px; font-size:11px; color:#555; margin-top:8px">
                    <span>Email: ${escapeHTML(email)}</span> | 
                    <span>Phone: ${escapeHTML(mobile)}</span> | 
                    <span>Location: ${escapeHTML(locationStr)}</span>
                    ${prof.linkedin ? ' | <span>LinkedIn: ' + escapeHTML(prof.linkedin) + '</span>' : ''}
                    ${prof.github ? ' | <span>GitHub: ' + escapeHTML(prof.github) + '</span>' : ''}
                    ${prof.portfolio_url ? ' | <span>Portfolio: ' + escapeHTML(prof.portfolio_url) + '</span>' : ''}
                </div>
            </div>
            <div class="resume-section" style="margin-bottom:15px">
                <h4 style="font-size:12px; font-weight:700; color:#111; text-transform:uppercase; background:#f4f4f5; padding:4px 8px; border-radius:2px; margin-bottom:6px">Professional Summary</h4>
                <p style="font-size:12.5px; color:#333; line-height:1.5; margin:0">${escapeHTML(summary).replace(/\n/g, '<br>')}</p>
            </div>
            <div class="resume-section" style="margin-bottom:15px">
                <h4 style="font-size:12px; font-weight:700; color:#111; text-transform:uppercase; background:#f4f4f5; padding:4px 8px; border-radius:2px; margin-bottom:6px">Work History</h4>
                ${expHTML}
            </div>
            ${projHTML ? `
            <div class="resume-section" style="margin-bottom:15px">
                <h4 style="font-size:12px; font-weight:700; color:#111; text-transform:uppercase; background:#f4f4f5; padding:4px 8px; border-radius:2px; margin-bottom:6px">Key Projects</h4>
                ${projHTML}
            </div>` : ''}
            <div class="resume-section" style="margin-bottom:15px">
                <h4 style="font-size:12px; font-weight:700; color:#111; text-transform:uppercase; background:#f4f4f5; padding:4px 8px; border-radius:2px; margin-bottom:6px">Education</h4>
                ${eduHTML}
            </div>
            <div class="resume-section" style="margin-bottom:15px">
                <h4 style="font-size:12px; font-weight:700; color:#111; text-transform:uppercase; background:#f4f4f5; padding:4px 8px; border-radius:2px; margin-bottom:6px">Technical Skills</h4>
                ${skillsHTML}
            </div>
            ${certsHTML ? `
            <div class="resume-section" style="margin-bottom:15px">
                <h4 style="font-size:12px; font-weight:700; color:#111; text-transform:uppercase; background:#f4f4f5; padding:4px 8px; border-radius:2px; margin-bottom:6px">Certifications</h4>
                ${certsHTML}
            </div>` : ''}
            <div style="display:flex; justify-content:space-between; gap:20px; margin-bottom:15px">
                ${prof.languages ? `<div style="flex:1"><h4 style="font-size:11.5px; font-weight:700; color:#111; text-transform:uppercase; background:#f4f4f5; padding:2px 8px; border-radius:2px">Languages</h4><div style="font-size:12px; color:#333; padding-left:8px">${escapeHTML(prof.languages)}</div></div>` : ''}
                ${prof.strengths ? `<div style="flex:1"><h4 style="font-size:11.5px; font-weight:700; color:#111; text-transform:uppercase; background:#f4f4f5; padding:2px 8px; border-radius:2px">Strengths</h4><div style="font-size:12px; color:#333; padding-left:8px">${escapeHTML(prof.strengths)}</div></div>` : ''}
                ${prof.passions ? `<div style="flex:1"><h4 style="font-size:11.5px; font-weight:700; color:#111; text-transform:uppercase; background:#f4f4f5; padding:2px 8px; border-radius:2px">Passions</h4><div style="font-size:12px; color:#333; padding-left:8px">${escapeHTML(prof.passions)}</div></div>` : ''}
            </div>
            ${declHTML}
        `;
    }
    
    // Recalculate Live ATS score in real-time
    updateLiveAtsScore();
}

function updateLiveAtsScore() {
    let score = 0;
    const checklist = [];
    const prof = resumeState.profile_data;
    const edu = resumeState.education_data;
    const exp = resumeState.experience_data;
    const skills = resumeState.skills_data;
    const projects = prof.projects || [];
    const certs = prof.certifications || [];
    
    // 1. Searchability / Contact Info (20 points max)
    if (prof.full_name && prof.full_name.trim().length > 2) {
        score += 4;
    } else {
        checklist.push({ text: "Add your full name", points: 4, field: "infoFullName" });
    }
    
    if (prof.email && prof.email.includes('@')) {
        score += 4;
    } else {
        checklist.push({ text: "Add your email address", points: 4, field: "infoEmail" });
    }
    
    if (prof.mobile && prof.mobile.trim().length >= 7) {
        score += 4;
    } else {
        checklist.push({ text: "Add your mobile number", points: 4, field: "infoMobile" });
    }
    
    if (prof.city || prof.state) {
        score += 4;
    } else {
        checklist.push({ text: "Add your city or state location", points: 4, field: "infoCity" });
    }
    
    if (prof.linkedin && prof.linkedin.trim().length > 5) {
        score += 4;
    } else {
        checklist.push({ text: "Add your LinkedIn URL", points: 4, field: "infoLinkedIn" });
    }
    
    // 2. Professional Summary (15 points max)
    if (prof.profile_summary && prof.profile_summary.trim().length > 10) {
        score += 5;
        const words = prof.profile_summary.trim().split(/\s+/).length;
        if (words >= 40) {
            score += 5;
        } else {
            checklist.push({ text: "Make professional summary longer (40+ words)", points: 5, field: "infoSummary" });
        }
        
        // Match summary against skills
        let skillMatches = 0;
        skills.forEach(s => {
            if (s.skill_name && prof.profile_summary.toLowerCase().includes(s.skill_name.toLowerCase())) {
                skillMatches++;
            }
        });
        if (skillMatches >= 2) {
            score += 5;
        } else {
            checklist.push({ text: "Mention core skills in summary section", points: 5, field: "infoSummary" });
        }
    } else {
        checklist.push({ text: "Write a professional summary", points: 15, field: "infoSummary" });
    }
    
    // 3. Work Experience (20 points max)
    if (exp && exp.length > 0) {
        score += 5;
        if (exp.length >= 2) {
            score += 5;
        } else {
            checklist.push({ text: "Add at least 2 work experience entries", points: 5, field: "experienceListContainer" });
        }
        
        // Action verbs and metrics checks
        let hasVerbs = false;
        let hasMetrics = false;
        const actionVerbs = ['developed','built','designed','led','managed','optimized','implemented','created','delivered','architected','automated','reduced','increased','improved','deployed','integrated','streamlined','coordinated'];
        
        exp.forEach(e => {
            const desc = (e.description || '').toLowerCase();
            actionVerbs.forEach(v => {
                if (desc.includes(v)) hasVerbs = true;
            });
            if (/\d+%|\$\d+|\d+\s*users|\d+\s*clients|\d+\s*projects|\d+\s*team/i.test(desc)) {
                hasMetrics = true;
            }
        });
        
        if (hasVerbs) {
            score += 5;
        } else {
            checklist.push({ text: "Use strong action verbs in work descriptions", points: 5, field: "experienceListContainer" });
        }
        
        if (hasMetrics) {
            score += 5;
        } else {
            checklist.push({ text: "Include numbers or metrics in descriptions", points: 5, field: "experienceListContainer" });
        }
    } else {
        checklist.push({ text: "Add your work experience details", points: 20, field: "experienceListContainer" });
    }
    
    // 4. Education History (10 points max)
    if (edu && edu.length > 0) {
        score += 5;
        if (edu.length >= 2 || edu.some(e => ['bachelor','master','btech','mca','mba','bsc','be','mtech','degree','phd'].some(d => (e.degree || '').toLowerCase().includes(d)))) {
            score += 5;
        } else {
            checklist.push({ text: "Add higher education degree details", points: 5, field: "educationListContainer" });
        }
    } else {
        checklist.push({ text: "Add your education history", points: 10, field: "educationListContainer" });
    }
    
    // 5. Technical Skills (20 points max)
    if (skills && skills.length > 0) {
        if (skills.length >= 10) {
            score += 20;
        } else if (skills.length >= 5) {
            score += 12;
            checklist.push({ text: "Add 10 or more technical skills (currently " + skills.length + ")", points: 8, field: "skillInput" });
        } else {
            score += 6;
            checklist.push({ text: "Add 5 or more technical skills", points: 14, field: "skillInput" });
        }
    } else {
        checklist.push({ text: "Add technical skills tags", points: 20, field: "skillInput" });
    }
    
    // 6. Projects & Certifications & Profile completeness (15 points max)
    if (projects && projects.length > 0) {
        score += 5;
    } else {
        checklist.push({ text: "Add key projects list", points: 5, field: "projectsListContainer" });
    }
    
    if (certs && certs.length > 0) {
        score += 5;
    } else {
        checklist.push({ text: "Add certifications (e.g. AWS, Git)", points: 5, field: "certificationsListContainer" });
    }
    
    if (prof.languages || prof.strengths || prof.passions) {
        score += 5;
    } else {
        checklist.push({ text: "Add languages or strengths", points: 5, field: "infoLanguages" });
    }
    
    // Cap score at 100
    score = Math.max(5, Math.min(100, score));
    
    // Update Gauge
    const scoreValEl = document.getElementById('liveAtsScoreVal');
    if (scoreValEl) {
        scoreValEl.innerText = score + '%';
    }
    const circle = document.getElementById('liveAtsGaugeCircle');
    if (circle) {
        circle.setAttribute('stroke-dasharray', `${score}, 100`);
    }
    
    // Update Badge
    const badge = document.getElementById('liveAtsLevelBadge');
    const statusText = document.getElementById('liveAtsStatusText');
    if (badge && statusText) {
        if (score >= 85) {
            badge.innerText = 'Excellent';
            badge.style.background = 'rgba(0, 217, 165, 0.15)';
            badge.style.color = '#00d9a5';
            statusText.innerText = 'ATS Friendly & Optimized!';
            statusText.style.color = '#00d9a5';
        } else if (score >= 60) {
            badge.innerText = 'Good';
            badge.style.background = 'rgba(251, 191, 36, 0.15)';
            badge.style.color = '#fbbf24';
            statusText.innerText = 'Good chance of selection';
            statusText.style.color = '#fbbf24';
        } else {
            badge.innerText = 'Low';
            badge.style.background = 'rgba(239, 68, 68, 0.15)';
            badge.style.color = '#ef4444';
            statusText.innerText = 'Score needs improvement';
            statusText.style.color = '#ef4444';
        }
    }
    
    // Update Checklist list
    const checklistUl = document.getElementById('liveAtsChecklist');
    if (checklistUl) {
        checklistUl.innerHTML = '';
        if (checklist.length === 0) {
            checklistUl.innerHTML = '<li style="font-size:11.5px; color:#00d9a5; font-style:italic"><i class="fas fa-check-circle"></i> Outstanding! Your resume is fully ATS optimized.</li>';
        } else {
            checklist.forEach(item => {
                const li = document.createElement('li');
                li.style.fontSize = '11.5px';
                li.style.color = 'var(--text-secondary)';
                li.style.display = 'flex';
                li.style.alignItems = 'center';
                li.style.justifyContent = 'space-between';
                li.style.padding = '4px 6px';
                li.style.borderRadius = '4px';
                li.style.transition = 'background 0.2s';
                li.style.cursor = 'pointer';
                li.className = 'ats-checklist-item';
                
                li.innerHTML = `
                    <span style="display:flex; align-items:center; gap:6px">
                        <i class="far fa-circle" style="color:var(--text-muted)"></i>
                        <span>${item.text}</span>
                    </span>
                    <span style="font-weight:700; color:var(--primary-light); font-size:10px">+${item.points}%</span>
                `;
                
                // Add click handler to scroll to input field
                li.onclick = () => {
                    const el = document.getElementById(item.field);
                    if (el) {
                        el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        el.focus();
                        el.style.boxShadow = '0 0 0 3px var(--primary-glow)';
                        setTimeout(() => {
                            el.style.boxShadow = '';
                        }, 2000);
                    }
                };
                
                checklistUl.appendChild(li);
            });
        }
    }
}

function toggleAtsChecklist() {
    const list = document.getElementById('liveAtsChecklist');
    const arrow = document.getElementById('atsChecklistArrow');
    if (!list || !arrow) return;
    if (list.style.display === 'none') {
        list.style.display = 'flex';
        arrow.style.transform = 'rotate(0deg)';
    } else {
        list.style.display = 'none';
        arrow.style.transform = 'rotate(-90deg)';
    }
}

// Helpers
function escapeHTML(str) {
    if (!str) return '';
    return str.replace(/[&<>'"]/g, 
        tag => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;' }[tag] || tag)
    );
}

function formatDate(dateStr) {
    if (!dateStr) return '';
    const date = new Date(dateStr);
    return date.toLocaleDateString('en-US', { month: 'short', year: 'numeric' });
}

function triggerPrintPDF() {
    window.print();
}
if (window.NexHireActions) {
    window.NexHireActions.register({
        toggleAtsChecklist: toggleAtsChecklist,
        loadSelectedResume: loadSelectedResume,
        saveCurrentResume: saveCurrentResume,
        setPrimaryCurrentResume: setPrimaryCurrentResume,
        deleteCurrentResume: deleteCurrentResume,
        handleResumeFileSelected: handleResumeFileSelected,
        uploadAndParseResumeFile: uploadAndParseResumeFile,
        updateLayoutSettings: updateLayoutSettings,
        updateStateFromForm: updateStateFromForm,
        addExperienceItem: addExperienceItem,
        addEducationItem: addEducationItem,
        addSkillTag: addSkillTag,
        addProjectItem: addProjectItem,
        addCertificationItem: addCertificationItem,
        triggerPrintPDF: triggerPrintPDF,
        chooseResumeUploadFile: function () {
            document.getElementById('resumeUploadInput')?.click();
        }
    });
}
