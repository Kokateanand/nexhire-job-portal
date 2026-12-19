<!-- Job Report Modal & Scripts -->
<div id="reportJobModal" class="report-job-modal">
    <div class="modal-content nh-maxw-480 report-job-modal-card">
        <button type="button" data-csp-click="closeReportJobModal" class="report-job-close-btn" aria-label="Close">&times;</button>
        <h3 class="report-job-title"><i class="fas fa-flag nh-c-danger"></i> Report this Job</h3>
        <p class="nh-fs-135 nh-c-sec nh-mb-20">Help us keep <?= e($detSiteName ?? getSetting('site_name', APP_NAME)) ?> secure and trustworthy. Please specify why you are reporting this job listing.</p>
        
        <div id="reportError" class="alert alert-error report-job-alert"></div>
        <div id="reportSuccess" class="alert alert-success report-job-alert"></div>

        <form id="reportForm" data-csp-submit="submitJobReport" data-csp-args='["__EVENT__"]'>
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="job_id" value="<?= (int)$job['id'] ?>">
            <div class="form-group mb-3">
                <label for="reportReason" class="form-label nh-fw-600 nh-fs-13">Select Reason <span class="nh-c-danger">*</span></label>
                <select name="reason" id="reportReason" required class="nh-w-100 nh-p-10 nh-br-8 nh-b-border nh-bg-input nh-c-text">
                    <option value="">Choose a reason...</option>
                    <option value="Asking for money">Recruiter is asking for money/fees</option>
                    <option value="Fake Job">Fake or suspicious job posting</option>
                    <option value="Spam / Advertisement">Spam or advertisement</option>
                    <option value="Inaccurate Details">Inaccurate description or salary</option>
                    <option value="Other">Other reason</option>
                </select>
            </div>
            <div class="form-group mb-3">
                <label for="reportProofFile" class="form-label nh-fw-600 nh-fs-13">Upload Proof (Screenshot / PDF / Receipt - Max <?= function_exists('getMaxDocMb') ? getMaxDocMb() : 5 ?>MB)</label>
                <input type="file" name="proof_file" id="reportProofFile" accept="image/*,application/pdf" class="nh-w-100 nh-p-8 nh-br-8 nh-b-border nh-bg-input nh-c-text">
                <div class="nh-fs-11 nh-c-muted nh-mt-4">Upload chat history screenshots or document files showing the request for money.</div>
            </div>
            <div class="form-group mb-3">
                <label for="reportDetails" class="form-label nh-fw-600 nh-fs-13">Additional Details (Optional)</label>
                <textarea name="details" id="reportDetails" rows="3" placeholder="Provide extra details to help us investigate..." class="nh-w-100 nh-p-10 nh-br-8 nh-b-border nh-bg-input nh-c-text"></textarea>
            </div>
            
            <?= CaptchaService::renderWidget('job_report') ?>

            <div class="nh-d-flex nh-jc-end nh-gap-12">
                <button type="button" class="btn btn-secondary nh-p-8-16 nh-fs-135 nh-br-8" data-csp-click="closeReportJobModal">Cancel</button>
                <button type="submit" id="btnSubmitReport" class="btn btn-primary report-job-submit-btn">Submit Report</button>
            </div>
        </form>
    </div>
</div>

<?php
$reportUrls = [
    'login' => url('/login'),
    'report' => url('/jobs/report'),
];
?>
<script nonce="<?= cspNonce() ?>">
window.__NEXHIRE_JOB_DETAILS_CFG__ = window.__NEXHIRE_JOB_DETAILS_CFG__ || {};
window.__NEXHIRE_JOB_DETAILS_CFG__.isLoggedIn = <?= Session::isLoggedIn() ? 'true' : 'false' ?>;
window.__NEXHIRE_JOB_DETAILS_CFG__.urls = Object.assign(window.__NEXHIRE_JOB_DETAILS_CFG__.urls || {}, <?= safeJson($reportUrls) ?>);
</script>
