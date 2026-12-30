<?php
// Normalize template parameter (default is 6 / Modern Tech)
$template = $template ?? '6';
?>

<div class="dashboard-header no-print" style="margin-bottom:20px; display:flex; justify-content:between; align-items:center; flex-wrap:wrap; gap:15px">
    <div>
        <h1 class="nh-ff-heading nh-fs-2r nh-mb-6">Premium ATS Resume Builder</h1>
        <p class="nh-c-sec">Build, tailor, and customize clean ATS-friendly resumes. Pick templates, customize layout settings, and download your PDF.</p>
    </div>
</div>

<!-- AI Tailoring Alert Banner -->
<?php if (!empty($tailoredData)): ?>
<div class="alert alert-success no-print" style="margin-bottom:24px; border: 1px solid rgba(0, 217, 165, 0.3); background: rgba(0, 217, 165, 0.05); padding: 16px; border-radius: 12px; display: flex; align-items: center; gap: 14px;">
    <div class="nh-fs-24 nh-c-accent"><i class="fas fa-magic fa-bounce"></i></div>
    <div>
        <h4 style="margin:0 0 4px 0; font-size:14px; font-weight:700; color:var(--text-primary)">AI Resume Tailoring Activated!</h4>
        <p class="nh-m-0 nh-fs-13 nh-c-sec">
            We've customized your profile summary and matched skills based on the job description for <strong><?= e($tailoredData['job_title']) ?></strong> at <strong><?= e($tailoredData['company_name']) ?></strong> (ATS Match: <strong><?= (int)$tailoredData['original_score'] ?>%</strong>). You can make final edits and download your PDF now.
        </p>
    </div>
</div>
<?php endif; ?>

<div class="grid grid-12 gap-3">
    <!-- LEFT PANEL: Editor & Configuration (5 cols) -->
    <div class="grid-col-5 no-print nh-d-flex nh-flex-col nh-gap-20">
        
        <!-- Live ATS Score Card -->
        <div class="dashboard-card" style="padding:20px; background: linear-gradient(135deg, rgba(79, 70, 229, 0.08) 0%, rgba(13, 148, 136, 0.08) 100%); border: 1px solid var(--primary-glow)">
            <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:15px">
                <h3 class="nh-fs-15 nh-ff-heading nh-m-0 nh-d-flex nh-ai-center nh-gap-8">
                    <i class="fas fa-chart-line nh-c-primary"></i> Live ATS Score Analyzer
                </h3>
                <span class="badge" id="liveAtsLevelBadge" style="font-size:11px; padding:3px 8px; font-weight:700">Fair</span>
            </div>
            
            <div class="nh-d-flex nh-ai-center nh-gap-20">
                <!-- SVG Gauge -->
                <div style="position:relative; width:80px; height:80px; flex-shrink:0">
                    <svg width="80" height="80" viewBox="0 0 36 36" style="transform: rotate(-90deg)">
                        <path d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" fill="none" stroke="rgba(255,255,255,0.15)" stroke-width="3" />
                        <path id="liveAtsGaugeCircle" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" fill="none" stroke="url(#atsGrad)" stroke-width="3" stroke-dasharray="0, 100" stroke-linecap="round" />
                        <defs>
                            <linearGradient id="atsGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                                <stop offset="0%" stop-color="#4f46e5" />
                                <stop offset="100%" stop-color="#0d9488" />
                            </linearGradient>
                        </defs>
                    </svg>
                    <div id="liveAtsScoreVal" style="position:absolute; top:50%; left:50%; transform:translate(-50%, -50%); font-size:18px; font-weight:800; color:var(--text-primary)">0%</div>
                </div>
                
                <div class="nh-flex-1">
                    <p style="margin:0 0 6px 0; font-size:12px; color:var(--text-secondary); line-height:1.4">
                        Your resume is evaluated in real-time. Follow the custom optimization checklist below to achieve a 100/100 ATS score.
                    </p>
                    <div class="nh-fs-11 nh-fw-600 nh-c-accent" id="liveAtsStatusText">Score needs improvement</div>
                </div>
            </div>
            
            <div style="margin-top:15px; border-top:1px dashed var(--border-color); padding-top:12px">
                <div class="nh-fs-12 nh-fw-700 nh-c-text nh-mb-8 nh-d-flex nh-jc-between nh-ai-center nh-cur-pointer" data-csp-click="toggleAtsChecklist">
                    <span>Optimization Checklist</span>
                    <i class="fas fa-chevron-down" id="atsChecklistArrow" style="transition: transform 0.2s"></i>
                </div>
                <ul id="liveAtsChecklist" tabindex="0" style="margin:0; padding:0 0 0 5px; list-style:none; display:flex; flex-direction:column; gap:6px; max-height:220px; overflow-y:auto; transition: max-height 0.3s ease">
                    <!-- Injected via JS -->
                </ul>
            </div>
        </div>
        
        <!-- Accordion Section 1: Resume Version Manager -->
        <div class="dashboard-card nh-p-20">
            <h3 style="font-size:15px; font-family:var(--font-heading); margin-bottom:15px; display:flex; align-items:center; gap:8px">
                <i class="fas fa-folder-open nh-c-primary"></i> Resume Version Manager
            </h3>
            
            <div class="form-group">
                <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; margin-bottom:6px">
                    <label for="resumeSelector" style="margin-bottom:0">Select Saved Resume Version</label>
                    <span id="primaryResumeBadge" class="badge badge-success" style="display:none; font-size:11px; padding:2px 8px"><i class="fas fa-star"></i> Primary</span>
                </div>
                <select id="resumeSelector" class="form-control" data-csp-change="loadSelectedResume">
                    <option value="profile">Default Profile (Old Resume)</option>
                    <option value="new">+ Create New Resume</option>
                </select>
            </div>
            
            <div class="form-group" id="resumeTitleGroup" style="display:none">
                <label for="resumeTitleInput">Resume Title / Version Name</label>
                <input type="text" id="resumeTitleInput" class="form-control" placeholder="e.g. Senior PHP Developer - Tailored">
            </div>

            <div style="display:flex; gap:10px; margin-top:15px; flex-wrap:wrap">
                <button type="button" data-csp-click="saveCurrentResume" class="btn btn-primary btn-sm nh-flex-1"><i class="fas fa-save"></i> Save Resume</button>
                <button type="button" id="setPrimaryResumeBtn" data-csp-click="setPrimaryCurrentResume" class="btn btn-outline btn-sm" style="display:none"><i class="far fa-star"></i> Set as Primary</button>
                <button type="button" id="deleteResumeBtn" data-csp-click="deleteCurrentResume" class="btn btn-outline btn-sm" style="display:none; color:var(--danger); border-color:var(--danger)"><i class="fas fa-trash-alt"></i> Delete</button>
            </div>

            <div id="savedResumesList" style="margin-top:14px; display:none; flex-direction:column; gap:8px"></div>

            <!-- Upload & Parse Old Resume Option -->
            <div style="margin-top: 15px; border-top: 1px dashed var(--border-color); padding-top: 15px;">
                <label class="nh-d-block nh-mb-8 nh-fw-600 nh-fs-13 nh-c-text"><i class="fas fa-file-upload"></i> Import & Parse Old Resume</label>
                <div class="nh-d-flex nh-gap-8 nh-ai-center nh-flex-wrap">
                    <input type="file" id="resumeUploadInput" accept=".pdf,.docx,.txt" style="display:none" data-csp-change="handleResumeFileSelected">
                    <button type="button" data-csp-click="chooseResumeUploadFile" class="btn btn-outline btn-sm nh-flex-1 nh-d-flex nh-ai-center nh-jc-center nh-gap-6"><i class="fas fa-file-import"></i> Choose File</button>
                    <button type="button" id="uploadParseBtn" data-csp-click="uploadAndParseResumeFile" class="btn btn-secondary btn-sm nh-d-flex nh-ai-center nh-jc-center nh-gap-6" disabled><i class="fas fa-magic"></i> Parse AI</button>
                </div>
                <div id="uploadFileName" style="font-size:11px; margin-top:5px; color:var(--text-secondary); text-align:center"></div>
                <div id="parseSpinner" style="display:none; margin-top:8px; text-align:center; font-size:12px; color:var(--primary-light)">
                    <i class="fas fa-spinner fa-spin"></i> Parsing resume with AI, please wait...
                </div>
                
                <!-- Parse Review Banner -->
                <div id="parseReviewBanner" style="display:none; margin-top:15px; border-radius:8px; padding:12px; font-size:12.5px; border:1px solid rgba(79, 70, 229, 0.2); background:rgba(79, 70, 229, 0.04)">
                    <div class="nh-d-flex nh-ai-center nh-jc-between nh-mb-8">
                        <strong class="nh-c-text nh-d-flex nh-ai-center nh-gap-6"><i class="fas fa-clipboard-check nh-c-primary"></i> Parse Integrity Report</strong>
                        <span id="parseConfidenceScore" class="badge nh-fs-11 nh-p-2-8 nh-fw-700">Score: 0%</span>
                    </div>
                    <div id="parseIntegrityReportText" class="nh-c-sec nh-lh-14">
                        <!-- Injected via JS -->
                    </div>
                </div>
            </div>
        </div>

        <!-- Accordion Section 2: Visual Template Picker -->
        <div class="dashboard-card nh-p-20">
            <h3 style="font-size:15px; font-family:var(--font-heading); margin-bottom:15px; display:flex; align-items:center; gap:8px">
                <i class="fas fa-palette nh-c-primary"></i> Visual Template Selector
            </h3>
            
            <div tabindex="0" style="max-height:220px; overflow-y:auto; border:1px solid var(--border-color); border-radius:8px; padding:10px; background:var(--bg-secondary)">
                <div class="template-grid" style="display:grid; grid-template-columns: repeat(2, 1fr); gap:10px">
                    <!-- Dynamic rendering via JS -->
                </div>
            </div>
        </div>

        <!-- Accordion Section 3: Page Settings -->
        <div class="dashboard-card nh-p-20">
            <h3 style="font-size:15px; font-family:var(--font-heading); margin-bottom:15px; display:flex; align-items:center; gap:8px">
                <i class="fas fa-sliders-h nh-c-primary"></i> Page & Layout Customization
            </h3>
            
            <div class="grid grid-2 gap-2">
                <div class="form-group">
                    <label>Page Size</label>
                    <select id="settingPageSize" aria-label="Resume page size" class="form-control" data-csp-change="updateLayoutSettings">
                        <option value="a4">A4 (Standard)</option>
                        <option value="a3">A3 (High Density)</option>
                        <option value="letter">Letter</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Orientation</label>
                    <select id="settingOrientation" aria-label="Resume page orientation" class="form-control" data-csp-change="updateLayoutSettings">
                        <option value="portrait">Vertical (Portrait)</option>
                        <option value="landscape">Horizontal (Landscape)</option>
                    </select>
                </div>
            </div>
            
            <div class="grid grid-2 gap-2 nh-mt-10">
                <div class="form-group">
                    <label>Margins</label>
                    <select id="settingMargins" class="form-control" aria-label="Resume page margins" data-csp-change="updateLayoutSettings">
                        <option value="normal">Normal (24px)</option>
                        <option value="compact">Compact (12px)</option>
                        <option value="wide">Wide (36px)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Font Family</label>
                    <select id="settingFont" class="form-control" aria-label="Resume font family" data-csp-change="updateLayoutSettings">
                        <option value="inter">Sans Serif - Inter</option>
                        <option value="outfit">Sans Serif - Outfit</option>
                        <option value="georgia">Serif - Georgia</option>
                        <option value="times">Serif - Times New Roman</option>
                        <option value="calibri">Sans - Calibri</option>
                        <option value="courier">Monospace - Courier</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- Accordion Section 4: Personal Info -->
        <div class="dashboard-card nh-p-20">
            <h3 style="font-size:15px; font-family:var(--font-heading); margin-bottom:15px; display:flex; align-items:center; gap:8px">
                <i class="fas fa-user nh-c-primary"></i> Personal Details
            </h3>
            
            <div class="form-group">
                <label for="infoFullName">Full Name</label>
                <input type="text" id="infoFullName" class="form-control" data-csp-input="updateStateFromForm">
            </div>
            <div class="form-group">
                <label for="infoHeadline">Job Title / Headline</label>
                <input type="text" id="infoHeadline" class="form-control" data-csp-input="updateStateFromForm">
            </div>
            <div class="grid grid-2 gap-2">
                <div class="form-group">
                    <label for="infoEmail">Email Address</label>
                    <input type="email" id="infoEmail" class="form-control" data-csp-input="updateStateFromForm">
                </div>
                <div class="form-group">
                    <label for="infoMobile">Phone Number</label>
                    <input type="text" id="infoMobile" class="form-control" data-csp-input="updateStateFromForm">
                </div>
            </div>
            <div class="grid grid-2 gap-2">
                <div class="form-group">
                    <label for="infoCity">City</label>
                    <input type="text" id="infoCity" class="form-control" data-csp-input="updateStateFromForm">
                </div>
                <div class="form-group">
                    <label for="infoState">State</label>
                    <input type="text" id="infoState" class="form-control" data-csp-input="updateStateFromForm">
                </div>
            </div>
            <div class="nh-d-flex nh-flex-col nh-gap-8">
                <div class="form-group">
                    <label for="infoLinkedIn"><i class="fab fa-linkedin" style="color:#0077b5"></i> LinkedIn URL</label>
                    <input type="text" id="infoLinkedIn" class="form-control" placeholder="linkedin.com/in/..." data-csp-input="updateStateFromForm">
                </div>
                <div class="form-group">
                    <label for="infoGitHub"><i class="fab fa-github" style="color:#333"></i> GitHub URL</label>
                    <input type="text" id="infoGitHub" class="form-control" placeholder="github.com/..." data-csp-input="updateStateFromForm">
                </div>
                <div class="form-group">
                    <label for="infoPortfolio"><i class="fas fa-globe nh-c-primary"></i> Portfolio / Link</label>
                    <input type="text" id="infoPortfolio" class="form-control" placeholder="portfolio.com" data-csp-input="updateStateFromForm">
                </div>
            </div>

            <div class="form-group">
                <label for="infoSummary">Professional Summary</label>
                <textarea id="infoSummary" class="form-control nh-h-100px" data-csp-input="updateStateFromForm"></textarea>
            </div>
        </div>

        <!-- Accordion Section 5: Work Experience -->
        <div class="dashboard-card nh-p-20">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:15px">
                <h3 class="nh-fs-15 nh-ff-heading nh-m-0 nh-d-flex nh-ai-center nh-gap-8">
                    <i class="fas fa-briefcase nh-c-primary"></i> Work Experience
                </h3>
                <button type="button" class="btn btn-outline btn-xs" data-csp-click="addExperienceItem"><i class="fas fa-plus"></i> Add</button>
            </div>
            
            <div id="experienceListContainer" style="display:flex; flex-direction:column; gap:15px">
                <!-- Injected via JS -->
            </div>
        </div>

        <!-- Accordion Section 6: Education -->
        <div class="dashboard-card nh-p-20">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:15px">
                <h3 class="nh-fs-15 nh-ff-heading nh-m-0 nh-d-flex nh-ai-center nh-gap-8">
                    <i class="fas fa-graduation-cap nh-c-primary"></i> Education History
                </h3>
                <button type="button" class="btn btn-outline btn-xs" data-csp-click="addEducationItem"><i class="fas fa-plus"></i> Add</button>
            </div>
            
            <div id="educationListContainer" style="display:flex; flex-direction:column; gap:15px">
                <!-- Injected via JS -->
            </div>
        </div>

        <!-- Accordion Section 7: Skills -->
        <div class="dashboard-card nh-p-20">
            <h3 style="font-size:15px; font-family:var(--font-heading); margin-bottom:15px; display:flex; align-items:center; gap:8px">
                <i class="fas fa-star nh-c-primary"></i> Core Technical Skills
            </h3>
            
            <div class="nh-d-flex nh-gap-10 nh-mb-12 nh-flex-wrap">
                <label for="skillInput" class="sr-only">Add core technical skill</label>
                <input type="text" id="skillInput" class="form-control nh-flex-min-160" placeholder="Add skill (e.g. React)" data-csp-keydown="addSkillTag" data-csp-enter="1">
                <button type="button" data-csp-click="addSkillTag" class="btn btn-secondary btn-sm"><i class="fas fa-plus"></i> Add</button>
            </div>
            
            <div id="skillsContainer" class="nh-d-flex nh-flex-wrap nh-gap-6">
                <!-- Injected via JS -->
            </div>
        </div>

        <!-- Accordion Section 8: Projects -->
        <div class="dashboard-card nh-p-20">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:15px">
                <h3 class="nh-fs-15 nh-ff-heading nh-m-0 nh-d-flex nh-ai-center nh-gap-8">
                    <i class="fas fa-tasks nh-c-primary"></i> Key Projects
                </h3>
                <button type="button" class="btn btn-outline btn-xs" data-csp-click="addProjectItem"><i class="fas fa-plus"></i> Add</button>
            </div>
            
            <div id="projectsListContainer" style="display:flex; flex-direction:column; gap:15px">
                <!-- Injected via JS -->
            </div>
        </div>

        <!-- Accordion Section 9: Certifications -->
        <div class="dashboard-card nh-p-20">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:15px">
                <h3 class="nh-fs-15 nh-ff-heading nh-m-0 nh-d-flex nh-ai-center nh-gap-8">
                    <i class="fas fa-certificate nh-c-primary"></i> Certifications
                </h3>
                <button type="button" class="btn btn-outline btn-xs" data-csp-click="addCertificationItem"><i class="fas fa-plus"></i> Add</button>
            </div>
            
            <div id="certificationsListContainer" style="display:flex; flex-direction:column; gap:15px">
                <!-- Injected via JS -->
            </div>
        </div>

        <!-- Accordion Section 10: Languages -->
        <div class="dashboard-card nh-p-20">
            <h3 style="font-size:15px; font-family:var(--font-heading); margin-bottom:15px; display:flex; align-items:center; gap:8px">
                <i class="fas fa-language nh-c-primary"></i> Languages Known
            </h3>
            <div class="form-group nh-mb-0">
                <label for="infoLanguages" class="sr-only">Languages known</label>
                <input type="text" id="infoLanguages" class="form-control" placeholder="e.g. English, Spanish, German" data-csp-input="updateStateFromForm">
            </div>
        </div>

        <!-- Accordion Section 11: Strengths -->
        <div class="dashboard-card nh-p-20">
            <h3 style="font-size:15px; font-family:var(--font-heading); margin-bottom:15px; display:flex; align-items:center; gap:8px">
                <i class="fas fa-medal nh-c-primary"></i> Strengths & Competencies
            </h3>
            <div class="form-group nh-mb-0">
                <label for="infoStrengths" class="sr-only">Strengths and competencies</label>
                <input type="text" id="infoStrengths" class="form-control" placeholder="e.g. Leadership, Problem Solving, Quick Learner" data-csp-input="updateStateFromForm">
            </div>
        </div>

        <!-- Accordion Section 12: Passions -->
        <div class="dashboard-card nh-p-20">
            <h3 style="font-size:15px; font-family:var(--font-heading); margin-bottom:15px; display:flex; align-items:center; gap:8px">
                <i class="fas fa-heart nh-c-primary"></i> Passions & Hobbies
            </h3>
            <div class="form-group nh-mb-0">
                <label for="infoPassions" class="sr-only">Passions and hobbies</label>
                <input type="text" id="infoPassions" class="form-control" placeholder="e.g. Blogging, Gaming, Reading" data-csp-input="updateStateFromForm">
            </div>
        </div>

        <!-- Accordion Section 13: Declaration -->
        <div class="dashboard-card nh-p-20">
            <h3 style="font-size:15px; font-family:var(--font-heading); margin-bottom:15px; display:flex; align-items:center; gap:8px">
                <i class="fas fa-scroll nh-c-primary"></i> Declaration
            </h3>
            <div class="form-group nh-mb-0">
                <label for="infoDeclaration" class="sr-only">Declaration text</label>
                <textarea id="infoDeclaration" class="form-control" style="height:80px" placeholder="I hereby declare that the details provided are true and correct..." data-csp-input="updateStateFromForm"></textarea>
            </div>
        </div>

    </div>

    <!-- RIGHT PANEL: Live Preview Sheet (7 cols) -->
    <div class="grid-col-7" style="display:flex; flex-direction:column; gap:20px; position:sticky; top:calc(var(--header-height) + 20px); height: calc(100vh - var(--header-height) - 40px); overflow-y:auto; padding-right:5px">
        
        <div class="dashboard-card no-print nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-10" style="padding:15px; background:var(--bg-glass)">
            <div class="nh-fs-14 nh-fw-600 nh-c-text"><i class="far fa-eye nh-mr-6"></i> Live Print Preview</div>
            <button type="button" data-csp-click="triggerPrintPDF" class="btn btn-primary btn-sm"><i class="fas fa-download"></i> Print / Download PDF</button>
        </div>

        <!-- Sheet Canvas wrapper (keeps proper layout aspect ratios) -->
        <div class="resume-preview-workspace" tabindex="0" aria-label="Resume print preview canvas" style="background:#e2e8f0; display:flex; justify-content:flex-start; align-items:flex-start; padding:24px 16px; border-radius:12px; border:1px solid var(--border-color); flex:1; overflow:auto">
            <div id="resume-sheet" class="resume-sheet" style="background:white; color:#333; box-shadow:0 10px 25px rgba(0,0,0,0.1); border-radius:2px; transition: all 0.3s ease; margin:0 auto; flex-shrink:0;">
                <!-- Content injected dynamically via renderPreview() -->
            </div>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- STYLING RULES & MEDIA PRINT OVERRIDES         -->
<!-- ============================================ -->
<link rel="stylesheet" href="<?= asset('css/resume-builder.css') ?>">
<style id="dynamic-layout-styles" nonce="<?= cspNonce() ?>"></style>



<!-- ============================================ -->
<!-- INTERACTIVE EDITOR JAVASCRIPT BUILDER ENGINE -->
<!-- ============================================ -->
<script nonce="<?= cspNonce() ?>">
    window.tailoredResumeData = <?= !empty($tailoredData) ? json_encode($tailoredData) : 'null' ?>;
    window.resumeBuilderBaseUrl = '<?= rtrim(url('/'), '/') ?>';
</script>
<script nonce="<?= cspNonce() ?>" src="<?= asset('js/resume-builder.js') ?>" defer></script>
