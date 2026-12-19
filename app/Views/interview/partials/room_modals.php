<!-- Google Meet Style Pre-Join Green Room / Camera Check Modal -->
<div id="preJoinModal" class="meet-modal-backdrop nh-d-flex">
    <div class="meet-modal-card prejoin-card">
        <div class="prejoin-header">
            <div class="prejoin-badge"><i class="fas fa-shield-alt"></i> Secure Interview Room</div>
            <h2 class="prejoin-title">Ready to join?</h2>
            <p class="prejoin-subtitle">
                <?= e($interview['job_title']) ?> &bull; <?= e($interview['company_name'] ?? (function_exists('siteBrandName') ? siteBrandName() : 'Interview Room')) ?>
            </p>
        </div>

        <div class="prejoin-participant-tag">
            <div class="prejoin-avatar-mini"><?= e(getInitials($currentUserName)) ?></div>
            <div>
                <div class="nh-fw-700 nh-fs-13 nh-c-white"><?= e($currentUserName) ?></div>
                <div style="font-size:11px; color:rgba(255,255,255,0.6);"><?= e($currentUserRole) ?> &bull; <?= $isRecruiter ? 'Host' : 'Candidate' ?></div>
            </div>
        </div>

        <!-- Video / Avatar Preview Box -->
        <div class="prejoin-preview-box">
            <video id="prejoinVideo" class="prejoin-video mirrored" autoplay playsinline muted style="display:none;"></video>
            <div id="prejoinAvatar" class="prejoin-avatar-preview">
                <div class="avatar-circle prejoin-avatar-circle"><?= e(getInitials($currentUserName)) ?></div>
                <div class="prejoin-cam-status" id="prejoinCamStatusText"><i class="fas fa-video-slash"></i> Camera is OFF</div>
            </div>

            <!-- Quick media toggle buttons inside preview overlay -->
            <div class="prejoin-preview-controls">
                <button type="button" id="prejoinToggleCam" class="prejoin-ctrl-btn is-off" title="Test Camera On / Off" aria-label="Test Camera On / Off">
                    <i class="fas fa-video-slash"></i>
                </button>
                <button type="button" id="prejoinToggleMic" class="prejoin-ctrl-btn" title="Toggle Mic On / Off" aria-label="Toggle Mic On / Off">
                    <i class="fas fa-microphone"></i>
                </button>
            </div>
        </div>

        <div class="prejoin-prompt-box">
            <div class="prejoin-prompt-label">
                <i class="fas fa-video-slash nh-c-red"></i>
                <span>Camera is OFF by default. Choose how you want to join:</span>
            </div>
        </div>

        <!-- Action Buttons -->
        <div class="prejoin-actions">
            <button type="button" id="btnJoinCamOff" class="btn-prejoin btn-prejoin-camoff" data-csp-click="enterRoom" data-csp-arg0="false" data-csp-arg0-type="bool">
                <i class="fas fa-video-slash"></i> Join with Camera OFF
            </button>
            <button type="button" id="btnJoinCamOn" class="btn-prejoin btn-prejoin-camon" data-csp-click="enterRoom" data-csp-arg0="true" data-csp-arg0-type="bool">
                <i class="fas fa-video"></i> Join with Camera ON
            </button>
        </div>

        <div class="prejoin-footer-note">
            <i class="fas fa-info-circle" style="color:#00d9a5;"></i> You can turn your camera or mic on/off anytime inside the meeting.
        </div>
    </div>
</div>

<!-- Google Meet Style Invite Panelist Modal -->
<div id="invitePanelistModal" class="meet-modal-backdrop">
    <div class="meet-modal-card invite-modal-card">
        <div class="modal-header-flex">
            <div>
                <div class="prejoin-badge nh-mb-6"><i class="fas fa-user-shield"></i> Interview Panel</div>
                <h3 class="nh-fs-18 nh-fw-700 nh-mb-4 nh-c-white">Invite Co-Interviewers</h3>
                <p style="font-size:12px; color:rgba(255,255,255,0.6); margin:0;">
                    Add HR managers, technical leads, or team members to evaluate <?= e($interview['seeker_name']) ?>
                </p>
            </div>
            <button type="button" class="modal-close-btn" data-csp-click="closeInviteModal" title="Close" aria-label="Close">&times;</button>
        </div>

        <!-- Quick Copy Link Box -->
        <div class="invite-section-box">
            <label class="invite-label"><i class="fas fa-link"></i> Share Room Join Link</label>
            <div class="invite-copy-group">
                <input type="text" id="inviteRoomLinkInput" class="invite-input invite-copy-input" readonly value="<?= e(url('/interview/room/' . $interview['room_token'])) ?>">
                <button type="button" class="btn-invite-copy" data-csp-click="copyInviteLinkFromModal">
                    <i class="fas fa-copy"></i> <span id="copyLinkBtnText">Copy Link</span>
                </button>
            </div>
            <span class="invite-hint">Anyone with this link can enter the green room and join the session.</span>
        </div>

        <div class="invite-divider">
            <span>OR SEND DIRECT EMAIL INVITATION</span>
        </div>

        <!-- Direct Email Invitation Form -->
        <form id="panelistInviteForm" data-csp-submit="submitPanelistInvite" data-csp-args='["__EVENT__"]'>
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <div class="nh-d-flex nh-flex-col nh-gap-12">
                <div class="nh-d-flex nh-gap-10">
                    <div class="nh-flex-1">
                        <label class="invite-label" for="panelistEmail">Panelist Work Email *</label>
                        <input type="email" id="panelistEmail" name="email" class="invite-input" placeholder="e.g. hr.lead@company.com" required>
                    </div>
                    <div class="nh-flex-1">
                        <label class="invite-label" for="panelistName">Full Name</label>
                        <input type="text" id="panelistName" name="name" class="invite-input" placeholder="e.g. Priya Sharma">
                    </div>
                </div>

                <div>
                    <label class="invite-label" for="panelistRole">Role in Interview *</label>
                    <select id="panelistRole" name="role" class="invite-select" required>
                        <option value="HR Manager">HR Manager</option>
                        <option value="Technical Lead" selected>Technical Lead</option>
                        <option value="Technical Interviewer">Technical Interviewer</option>
                        <option value="Senior Software Engineer">Senior Software Engineer</option>
                        <option value="Hiring Manager">Hiring Manager</option>
                        <option value="Co-Interviewer">Co-Interviewer</option>
                    </select>
                </div>

                <div id="panelistInviteAlert" class="panelist-alert" style="display:none;"></div>

                <div class="nh-d-flex nh-jc-end nh-gap-10 nh-mt-4">
                    <button type="button" class="btn-cancel-invite" data-csp-click="closeInviteModal">Cancel</button>
                    <button type="submit" id="btnSendPanelistInvite" class="btn-submit-invite">
                        <i class="fas fa-paper-plane"></i> <span>Send Invitation Email</span>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Google Meet Style Host Leave Modal -->
<div id="hostLeaveModal" class="meet-modal-backdrop" data-backdrop-hide="hostLeaveModal">
    <div class="meet-modal-card nh-pos-rel">
        <button type="button" class="modal-close-btn" data-hide-target="hostLeaveModal" aria-label="Close dialog" title="Close (Esc)" style="position:absolute; top:18px; right:18px; background:rgba(255,255,255,0.1); border:none; color:#fff;">
            <i class="fas fa-times"></i>
        </button>
        <h3 style="font-size:19px; font-weight:700; margin:0 0 6px; padding-right:36px;">Leave Interview Meeting?</h3>
        <p style="font-size:13px; color:rgba(255,255,255,0.6); margin:0 0 20px;">
            Choose whether to temporarily leave or permanently conclude this meeting for all attendees.
        </p>

        <!-- Option 1: Just Leave -->
        <div class="leave-option-card opt-leave" data-csp-click="hostJustLeave">
            <div class="leave-option-icon">
                <i class="fas fa-sign-out-alt"></i>
            </div>
            <div>
                <div class="nh-fw-700 nh-fs-14 nh-c-white">Just Leave the Call</div>
                <div style="font-size:12px; color:rgba(255,255,255,0.55); margin-top:2px;">
                    Meeting stays open. Attendees can remain, and you can re-join anytime.
                </div>
            </div>
        </div>

        <!-- Option 2: End Meeting for Everyone -->
        <div class="leave-option-card opt-end" data-csp-click="openEndMeetingFeedback">
            <div class="leave-option-icon">
                <i class="fas fa-phone-slash"></i>
            </div>
            <div>
                <div class="nh-fw-700 nh-fs-14 nh-c-red">End Meeting for Everyone</div>
                <div style="font-size:12px; color:rgba(255,255,255,0.55); margin-top:2px;">
                    Permanently concludes the interview. Disconnects all participants and records final status.
                </div>
            </div>
        </div>

        <div class="nh-d-flex nh-jc-end nh-mt-16">
            <button type="button" class="btn btn-secondary btn-sm" data-hide-target="hostLeaveModal">
                Cancel
            </button>
        </div>
    </div>
</div>

<!-- Recruiter End Meeting & Feedback Modal -->
<div id="feedbackModal" class="meet-modal-backdrop" data-backdrop-hide="feedbackModal">
    <div class="meet-modal-card nh-modal-panel nh-mw-540 nh-pos-rel">
        <button type="button" class="modal-close-btn" data-hide-target="feedbackModal" aria-label="Close dialog" title="Close (Esc)" style="position:absolute; top:18px; right:18px; background:rgba(255,255,255,0.1); border:none; color:#fff;">
            <i class="fas fa-times"></i>
        </button>
        <h3 style="font-size:18px; margin:0 0 6px; padding-right:36px;"><i class="fas fa-flag-checkered" style="color:#00d9a5;"></i> End Interview for Everyone</h3>
        <p style="font-size:13px; color:rgba(255,255,255,0.6); margin-bottom:18px;">
            Record your evaluation and update the candidate's application status.
        </p>

        <form id="endMeetingForm" data-csp-submit="submitEndMeeting" data-csp-args='["__EVENT__"]'>
            <input type="hidden" name="<?= CSRF_TOKEN_NAME ?>" value="<?= Session::generateCsrfToken() ?>">
            
            <div class="nh-mb-14">
                <label class="nh-d-block nh-fs-12 nh-mb-6 nh-fw-600">Candidate Pipeline Outcome</label>
                <select id="modalAppStatus" name="app_status_update" class="form-control" style="background:#0e0d1f; border-color:rgba(255,255,255,0.15); color:#fff;">
                    <option value="under_review">Keep Under Review / Discussion</option>
                    <option value="selected">Advance Candidate (Select / Hire)</option>
                    <option value="rejected">Reject Candidate</option>
                </select>
            </div>

            <div class="nh-mb-16">
                <label class="nh-d-block nh-fs-12 nh-mb-6 nh-fw-600">Overall Evaluation / Feedback</label>
                <textarea name="feedback" id="modalFeedbackText" class="form-control" rows="4" style="background:#0e0d1f; border-color:rgba(255,255,255,0.15); color:#fff;" placeholder="Overall interview assessment, strengths, recommendations..."></textarea>
            </div>

            <div class="nh-d-flex nh-jc-end nh-gap-10">
                <button type="button" data-hide-target="feedbackModal" class="btn btn-secondary">Cancel</button>
                <button type="submit" id="btnConfirmEndMeeting" class="btn btn-danger" style="background:#ef4444; border-color:#ef4444; font-weight:700;">
                    <i class="fas fa-check"></i> Conclude &amp; End for All
                </button>
            </div>
        </form>
    </div>
</div>
