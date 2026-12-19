<!-- ============================================
     MODALS
     ============================================ -->

<!-- 1. Campaign Modal -->
<div id="campaignModal" class="admin-modal-overlay" aria-hidden="true">
    <div class="admin-modal-box">
        <div class="admin-modal-header">
            <h3><i class="fas fa-paper-plane nh-c-primary"></i> Create New Broadcast Campaign</h3>
            <button type="button" class="modal-close-btn" data-csp-click="closeModal" data-csp-arg0="campaignModal" aria-label="Close">&times;</button>
        </div>
        <form method="POST" action="<?= url('/admin/email-campaigns/add') ?>">
            <?= csrf_field() ?>
            <div class="admin-modal-body">
                <div class="form-group">
                    <label>Campaign Title</label>
                    <input type="text" name="title" class="form-control" placeholder="e.g. July Opportunities Digest" required>
                </div>
                <div class="form-group">
                    <label>Recipient Target Segment</label>
                    <select name="target_role" class="form-control">
                        <option value="all">All Contacts (All active users)</option>
                        <option value="jobseeker">Job Seekers only</option>
                        <option value="recruiter">Recruiters only</option>
                        <option value="admin">System Administrators</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Email Subject Line</label>
                    <input type="text" name="subject" class="form-control" placeholder="e.g. New Job Openings Matching Your Profile!" required>
                </div>
                <div class="form-group">
                    <label>Email HTML Body Content</label>
                    <textarea name="body" class="form-control" style="height: 180px; font-family: monospace; font-size: 13px;" placeholder="HTML Content..." required></textarea>
                </div>
                
                <div class="form-group" style="background: rgba(0,0,0,0.02); padding: 15px; border-radius: 10px; border: 1px solid var(--border-color)">
                    <label class="nh-d-flex nh-jc-between nh-ai-center nh-cur-pointer">
                        <span class="nh-fw-600 nh-fs-13"><i class="fas fa-clock nh-c-primary nh-mr-6"></i> Schedule Campaign for Later</span>
                        <input type="checkbox" name="schedule_type" value="later" data-csp-change="toggleScheduleTimeInput" data-csp-arg0-type="checked" class="nh-w-18 nh-h-18">
                    </label>
                    <div id="scheduleTimeInput" style="display: none; margin-top: 12px;">
                        <label class="nh-fs-11 nh-fw-700 nh-mb-4 nh-d-block">Select Date & Time</label>
                        <input type="datetime-local" name="scheduled_at" class="form-control nh-fs-13">
                    </div>
                </div>
            </div>
            <div class="admin-modal-footer">
                <button type="button" class="btn btn-ghost" data-csp-click="closeModal" data-csp-arg0="campaignModal">Cancel</button>
                <button type="submit" class="btn btn-primary nh-fw-600">Launch Campaign</button>
            </div>
        </form>
    </div>
</div>

<!-- 2. Template Create Modal -->
<div id="templateModal" class="admin-modal-overlay" aria-hidden="true">
    <div class="admin-modal-box">
        <div class="admin-modal-header">
            <h3><i class="fas fa-file-code nh-c-primary"></i> Add New Layout Template</h3>
            <button type="button" class="modal-close-btn" data-csp-click="closeModal" data-csp-arg0="templateModal" aria-label="Close">&times;</button>
        </div>
        <form method="POST" action="<?= url('/admin/email-templates/add') ?>">
            <?= csrf_field() ?>
            <div class="admin-modal-body">
                <div class="form-group">
                    <label>Template Name</label>
                    <input type="text" name="name" class="form-control" placeholder="e.g. Welcome & Verification" required>
                </div>
                <div class="form-group">
                    <label>Email Subject Line</label>
                    <input type="text" name="subject" class="form-control" placeholder="Welcome to {{site_name}}!" required>
                </div>
                <div class="form-group">
                    <label>HTML Code Body</label>
                    <textarea name="body" class="form-control" style="height: 200px; font-family: monospace; font-size: 13px;" placeholder="HTML Layout Code..." required></textarea>
                </div>
                <div class="form-group">
                    <label>Active Status</label>
                    <select name="is_active" class="form-control">
                        <option value="1">Active</option>
                        <option value="0">Inactive</option>
                    </select>
                </div>
            </div>
            <div class="admin-modal-footer">
                <button type="button" class="btn btn-ghost" data-csp-click="closeModal" data-csp-arg0="templateModal">Cancel</button>
                <button type="submit" class="btn btn-primary nh-fw-600">Save Layout Template</button>
            </div>
        </form>
    </div>
</div>

<!-- 3. Test Email Dispatch Modal -->
<div id="testEmailModal" class="admin-modal-overlay" aria-hidden="true">
    <div class="admin-modal-box nh-modal-panel nh-mw-500">
        <div class="admin-modal-header">
            <h3><i class="fas fa-paper-plane nh-c-primary"></i> Dispatch Test Preview Email</h3>
            <button type="button" class="modal-close-btn" data-csp-click="closeModal" data-csp-arg0="testEmailModal" aria-label="Close">&times;</button>
        </div>
        <form method="POST" action="<?= url('/admin/email-templates/test-send') ?>" data-csp-submit="syncTestBody">
            <?= csrf_field() ?>
            <input type="hidden" name="subject" id="testEmailSubject">
            <input type="hidden" name="body" id="testEmailBody">
            <div class="admin-modal-body">
                <p class="nh-fs-13 nh-c-sec nh-mb-16 nh-lh-15">
                    Send a test dispatch of the active template with sample candidate & job data to your inbox to inspect visual rendering in Gmail, Apple Mail, or Outlook.
                </p>
                <div class="form-group">
                    <label class="nh-fs-12 nh-fw-700 nh-c-text nh-mb-6 nh-d-block">Recipient Email Address</label>
                    <?php $defaultTestEmail = $_SESSION['user']['email'] ?? getSetting('contact_email', getSetting('mail_from_address', 'admin@example.com')); ?>
                    <input type="email" name="test_email" class="form-control nh-br-8 nh-fs-13" placeholder="<?= e($defaultTestEmail) ?>" required value="<?= e($defaultTestEmail) ?>">
                </div>
            </div>
            <div class="admin-modal-footer">
                <button type="button" class="btn btn-ghost" data-csp-click="closeModal" data-csp-arg0="testEmailModal">Cancel</button>
                <button type="submit" class="btn btn-primary nh-fw-700"><i class="fas fa-paper-plane"></i> Send Test Now</button>
            </div>
        </form>
    </div>
</div>

<!-- 4. Automation Funnel Modal -->
<div id="automationModal" class="admin-modal-overlay" aria-hidden="true">
    <div class="admin-modal-box">
        <div class="admin-modal-header">
            <h3><i class="fas fa-project-diagram nh-c-primary"></i> Create New Automation Funnel</h3>
            <button type="button" class="modal-close-btn" data-csp-click="closeModal" data-csp-arg0="automationModal" aria-label="Close">&times;</button>
        </div>
        <form method="POST" action="<?= url('/admin/email-automations/add') ?>">
            <?= csrf_field() ?>
            <div class="admin-modal-body">
                <div class="form-group">
                    <label>Automation Funnel Title</label>
                    <input type="text" name="title" class="form-control" placeholder="e.g. Internship Applicant Follow-up" required>
                </div>
                <div class="form-group">
                    <label>Trigger Event</label>
                    <select name="trigger_event" class="form-control">
                        <option value="List Applied">List Applied (When applicant applies for a job/internship)</option>
                        <option value="Contact Created">Contact Created (When seeker signs up)</option>
                        <option value="Interview Scheduled">Interview Scheduled (When interview status updates)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Initial Status</label>
                    <select name="status" class="form-control">
                        <option value="draft">Draft (Do not run yet)</option>
                        <option value="published">Published (Active immediately)</option>
                    </select>
                </div>
            </div>
            <div class="admin-modal-footer">
                <button type="button" class="btn btn-ghost" data-csp-click="closeModal" data-csp-arg0="automationModal">Cancel</button>
                <button type="submit" class="btn btn-primary nh-fw-600">Create Funnel</button>
            </div>
        </form>
    </div>
</div>
