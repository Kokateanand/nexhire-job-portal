<!-- Mobile Sticky Bottom Bar -->
<div class="mobile-sticky-bottom-bar">
    <a href="#similar-jobs" class="similar-jobs-btn">
        <i class="far fa-copy"></i>
        <span>Similar jobs</span>
    </a>
    <div class="apply-btn-wrapper">
        <?php if (!empty($isPaused)): ?>
            <button type="button" class="apply-pill-btn apply-pill-btn--closed" disabled>Paused</button>
        <?php elseif (!empty($isExpired)): ?>
            <button type="button" class="apply-pill-btn apply-pill-btn--closed" disabled>Expired</button>
        <?php elseif (!empty($isClosed)): ?>
            <button type="button" class="apply-pill-btn apply-pill-btn--closed" disabled>Closed</button>
        <?php elseif (Session::isLoggedIn() && Session::isRole(ROLE_JOBSEEKER)): ?>
            <?php if ($hasApplied): ?>
                <button type="button" class="apply-pill-btn apply-pill-btn--muted" disabled>Already Applied</button>
            <?php else: ?>
                <button type="button" class="apply-pill-btn" data-csp-click="openOneClickApplyModal">Apply</button>
            <?php endif; ?>
        <?php elseif (!Session::isLoggedIn()): ?>
            <a href="<?= e(url('/login?intended=' . urlencode('/jobs/' . (!empty($job['slug']) ? $job['slug'] : $job['id'])))) ?>" class="apply-pill-btn">Sign in to Apply</a>
        <?php else: ?>
            <button type="button" class="apply-pill-btn apply-pill-btn--muted" disabled>Apply (Job Seeker Only)</button>
        <?php endif; ?>
    </div>
</div>

<!-- Job details bar & scroll navigation handled by modules/job-details.js -->

<!-- Form Helper Drawer Markup -->
<div id="formHelperDrawer" class="form-helper-drawer">
    <div class="form-helper-backdrop" data-csp-click="closeFormHelper"></div>
    <div class="form-helper-content">
        <div class="form-helper-header">
            <h3><i class="fas fa-magic"></i> Application Helper</h3>
            <button type="button" class="close-drawer-btn" data-csp-click="closeFormHelper" aria-label="Close">&times;</button>
        </div>
        <div class="form-helper-body">
            <div class="form-helper-alert">
                <i class="fas fa-info-circle"></i> We opened the company site in a new tab. Copy-paste your tailored details below into their application form!
            </div>
            
            <?php
            $helperFields = [
                ['id' => 'helper-name', 'label' => 'Full Name', 'type' => 'input', 'wrapper' => 'helper-input-wrapper', 'rows' => 0],
                ['id' => 'helper-email', 'label' => 'Email Address', 'type' => 'input', 'wrapper' => 'helper-input-wrapper', 'rows' => 0],
                ['id' => 'helper-phone', 'label' => 'Phone Number', 'type' => 'input', 'wrapper' => 'helper-input-wrapper', 'rows' => 0],
                ['id' => 'helper-summary', 'label' => 'Tailored Profile Summary', 'type' => 'textarea', 'wrapper' => 'helper-textarea-wrapper', 'rows' => 4],
                ['id' => 'helper-cover-letter', 'label' => 'Custom Cover Letter', 'type' => 'textarea', 'wrapper' => 'helper-textarea-wrapper', 'rows' => 8],
            ];
            foreach ($helperFields as $hf):
            ?>
            <div class="helper-field-group">
                <label for="<?= e($hf['id']) ?>"><?= e($hf['label']) ?></label>
                <div class="<?= e($hf['wrapper']) ?>">
                    <?php if ($hf['type'] === 'textarea'): ?>
                        <textarea id="<?= e($hf['id']) ?>" readonly rows="<?= (int)$hf['rows'] ?>"></textarea>
                    <?php else: ?>
                        <input type="text" id="<?= e($hf['id']) ?>" readonly value="">
                    <?php endif; ?>
                    <button type="button" class="btn-copy" data-csp-click="copyHelperText" data-csp-arg0="<?= e($hf['id']) ?>" data-csp-arg1-type="this" aria-label="Copy <?= e($hf['label']) ?>"><i class="far fa-copy"></i> Copy</button>
                </div>
                <?php if ($hf['id'] === 'helper-cover-letter'): ?>
                <div class="nh-d-flex nh-jc-between nh-mt-8">
                    <button type="button" class="btn btn-xs btn-outline" id="btn-regen-cl" data-csp-click="generateHelperCoverLetter"><i class="fas fa-sync"></i> Regenerate Letter</button>
                    <span id="cl-status" class="nh-fs-11 nh-c-muted"></span>
                </div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<?php
$jobHelperJsCfg = [
    'helperJobTitle' => (string)($job['title'] ?? ''),
    'helperCompanyName' => (string)($job['company_name'] ?? ''),
    'helperJobDesc' => cleanSnippet($job['description'] ?? '', 800),
    'csrfToken' => csrf_token(),
    'urls' => [
        'applyExternal' => url('/seeker/apply-external/'),
        'fetchProfile' => url('/api/v1/seeker/resumes/fetch-profile'),
        'coverLetter' => url('/api/v1/seeker/ai-tools/generate-cover-letter'),
    ],
];
?>
<script nonce="<?= cspNonce() ?>">
window.__NEXHIRE_JOB_DETAILS_CFG__ = window.__NEXHIRE_JOB_DETAILS_CFG__ || {};
Object.assign(window.__NEXHIRE_JOB_DETAILS_CFG__, <?= safeJson($jobHelperJsCfg) ?>);
window.__NEXHIRE_JOB_DETAILS_CFG__.urls = Object.assign(window.__NEXHIRE_JOB_DETAILS_CFG__.urls || {}, <?= safeJson($jobHelperJsCfg['urls']) ?>);
</script>
