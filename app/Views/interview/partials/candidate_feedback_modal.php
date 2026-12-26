<?php
/**
 * Candidate Interview Feedback Modal (Shared across My Interviews & Ended Room views)
 * Connects UI to:
 *   GET  /interview/feedback/{interviewId}/data
 *   POST /interview/feedback/{interviewId}/submit
 *   POST /interview/feedback/{feedbackId}/delete
 */
?>
<div id="candidateFeedbackModal" class="modal-overlay" role="dialog" aria-modal="true" aria-labelledby="candFeedbackTitle" style="display:none; position:fixed; z-index:var(--z-modal, 100000); inset:0; width:100%; height:100%; background:rgba(15,23,42,0.62); backdrop-filter:blur(4px); align-items:center; justify-content:center; padding:16px;" data-backdrop-hide="candidateFeedbackModal">
    <div class="nh-modal-panel nh-mw-540" style="width:100%; max-width:540px; background:var(--bg-card); border:1px solid var(--border-color); border-radius:18px; padding:24px; position:relative; box-shadow:0 24px 48px rgba(0,0,0,0.22); max-height:92vh; overflow-y:auto;">
        <button type="button" data-csp-click="closeCandidateFeedbackModal" aria-label="Close feedback modal" style="position:absolute; top:12px; right:12px; width:44px; height:44px; display:inline-flex; align-items:center; justify-content:center; background:transparent; border:none; color:var(--text-muted); font-size:22px; cursor:pointer; border-radius:10px;">&times;</button>

        <h3 id="candFeedbackTitle" class="nh-fs-18 nh-fw-800 nh-c-text" style="margin:0 44px 4px 0;">
            <i class="fas fa-comment-dots nh-c-primary nh-mr-6"></i> Interview Experience Feedback
        </h3>
        <p id="candFeedbackSubtitle" class="nh-fs-13 nh-c-sec nh-mb-18"></p>

        <div id="candFeedbackAlert" class="alert" style="display:none; margin-bottom:14px; padding:10px 12px; font-size:13px;"></div>

        <form id="candidateFeedbackForm" data-csp-submit="submitCandidateFeedback" data-csp-args='["__EVENT__"]'>
            <?= csrf_field() ?>
            <input type="hidden" id="candFeedbackIvId" value="">
            <input type="hidden" id="candFeedbackRecordId" value="">

            <div class="form-group nh-mb-14">
                <label for="candFeedbackOverall" class="form-label nh-fw-700 nh-fs-13">Overall Experience Rating (1–5) <span class="nh-c-danger">*</span></label>
                <select id="candFeedbackOverall" name="overall_score" data-native-select="true" required class="form-control nh-w-100">
                    <option value="5">5 — Excellent Interview Experience</option>
                    <option value="4">4 — Good / Well Structured</option>
                    <option value="3" selected>3 — Average / Neutral</option>
                    <option value="2">2 — Below Expectations</option>
                    <option value="1">1 — Poor Experience</option>
                </select>
            </div>

            <div class="form-group nh-mb-14">
                <label for="candFeedbackRec" class="form-label nh-fw-700 nh-fs-13">Impression of Role &amp; Team</label>
                <select id="candFeedbackRec" name="overall_recommendation" data-native-select="true" class="form-control nh-w-100">
                    <option value="strong_hire">Very Interested / Strong Fit</option>
                    <option value="hire">Interested / Good Fit</option>
                    <option value="neutral" selected>Neutral / Undecided</option>
                    <option value="no_hire">Not a Fit</option>
                </select>
            </div>

            <div class="form-group nh-mb-18">
                <label for="candFeedbackNotes" class="form-label nh-fw-700 nh-fs-13">Comments &amp; Observations</label>
                <textarea id="candFeedbackNotes" name="notes" rows="4" class="form-control nh-w-100" placeholder="Share feedback on interview clarity, pacing, or communication..." required></textarea>
            </div>

            <div class="nh-d-flex nh-jc-between nh-ai-center nh-gap-10 nh-flex-wrap">
                <button type="button" id="btnDeleteCandFeedback" class="btn btn-outline btn-sm nh-c-danger" data-csp-click="deleteCandidateFeedback" style="display:none; min-height:44px;">
                    <i class="fas fa-trash-alt"></i> Delete Feedback
                </button>
                <div class="nh-d-flex nh-gap-10 nh-ml-auto">
                    <button type="button" class="btn btn-secondary" data-csp-click="closeCandidateFeedbackModal" style="min-height:44px;">Cancel</button>
                    <button type="submit" id="btnSaveCandFeedback" class="btn btn-primary" style="min-height:44px;">
                        <i class="fas fa-paper-plane"></i> Save Feedback
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
(function() {
    const FEEDBACK_BASE = <?= json_encode(url('/interview/feedback')) ?>;

    function getFeedbackCsrf() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        if (meta && meta.getAttribute('content')) return meta.getAttribute('content');
        const inp = document.querySelector('#candidateFeedbackForm input[name="<?= CSRF_TOKEN_NAME ?>"]');
        return inp ? inp.value : '';
    }

    function showFeedbackAlert(type, text) {
        const box = document.getElementById('candFeedbackAlert');
        if (!box) return;
        box.className = 'alert ' + (type === 'success' ? 'alert-success' : 'alert-error');
        box.textContent = text;
        box.style.display = 'block';
    }

    async function openCandidateFeedbackModal(el) {
        const modal = document.getElementById('candidateFeedbackModal');
        if (!modal || !el) return;
        const ivId = el.getAttribute('data-iv-id') || '';
        const ivTitle = el.getAttribute('data-iv-title') || 'Interview';
        const ivCompany = el.getAttribute('data-iv-company') || '';

        const idInput = document.getElementById('candFeedbackIvId');
        const recInput = document.getElementById('candFeedbackRecordId');
        const subEl = document.getElementById('candFeedbackSubtitle');
        const scoreEl = document.getElementById('candFeedbackOverall');
        const recSel = document.getElementById('candFeedbackRec');
        const notesEl = document.getElementById('candFeedbackNotes');
        const delBtn = document.getElementById('btnDeleteCandFeedback');
        const alertBox = document.getElementById('candFeedbackAlert');

        if (idInput) idInput.value = ivId;
        if (recInput) recInput.value = '';
        if (subEl) subEl.textContent = ivCompany ? (ivTitle + ' · ' + ivCompany) : ivTitle;
        if (scoreEl) scoreEl.value = '3';
        if (recSel) recSel.value = 'neutral';
        if (notesEl) notesEl.value = '';
        if (delBtn) delBtn.style.display = 'none';
        if (alertBox) alertBox.style.display = 'none';

        modal.style.display = 'flex';
        modal.classList.add('active');

        try {
            const res = await fetch(FEEDBACK_BASE + '/' + encodeURIComponent(ivId) + '/data', {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                credentials: 'same-origin'
            });
            const data = await res.json();
            if (res.ok && data && data.success && Array.isArray(data.feedback)) {
                const mine = data.feedback.find(function(item) { return item.author_role === 'candidate'; });
                if (mine) {
                    if (recInput) recInput.value = String(mine.id || '');
                    if (scoreEl && mine.overall_score) scoreEl.value = String(mine.overall_score);
                    if (recSel && mine.overall_recommendation) recSel.value = String(mine.overall_recommendation);
                    if (notesEl) notesEl.value = String(mine.notes || '');
                    if (delBtn && mine.id) delBtn.style.display = 'inline-flex';
                }
            }
        } catch (err) {
            if (window.NEXHIRE_DEBUG || window.debugMode) console.warn('Feedback load error:', err);
        }
    }

    function closeCandidateFeedbackModal() {
        const modal = document.getElementById('candidateFeedbackModal');
        if (modal) {
            modal.classList.remove('active');
            modal.style.display = 'none';
        }
    }

    async function submitCandidateFeedback(e) {
        if (e && typeof e.preventDefault === 'function') e.preventDefault();
        const ivId = (document.getElementById('candFeedbackIvId') || {}).value || '';
        const btn = document.getElementById('btnSaveCandFeedback');
        const form = document.getElementById('candidateFeedbackForm');
        if (!ivId || !form) return;

        if (btn) btn.disabled = true;
        try {
            const body = new URLSearchParams();
            body.set('<?= CSRF_TOKEN_NAME ?>', getFeedbackCsrf());
            body.set('author_role', 'candidate');
            body.set('overall_score', (document.getElementById('candFeedbackOverall') || {}).value || '3');
            body.set('overall_recommendation', (document.getElementById('candFeedbackRec') || {}).value || 'neutral');
            body.set('notes', ((document.getElementById('candFeedbackNotes') || {}).value || '').trim());

            const res = await fetch(FEEDBACK_BASE + '/' + encodeURIComponent(ivId) + '/submit', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': getFeedbackCsrf()
                },
                body: body.toString(),
                credentials: 'same-origin'
            });
            const data = await res.json();
            if (res.ok && data && data.success) {
                if (typeof showToast === 'function') {
                    showToast(data.message || 'Interview feedback saved successfully.', 'success');
                }
                closeCandidateFeedbackModal();
            } else {
                showFeedbackAlert('error', (data && (data.message || data.error)) || 'Failed to save feedback.');
            }
        } catch (err) {
            showFeedbackAlert('error', 'Network error while saving feedback.');
        } finally {
            if (btn) btn.disabled = false;
        }
    }

    async function deleteCandidateFeedback() {
        const fbId = (document.getElementById('candFeedbackRecordId') || {}).value || '';
        if (!fbId) return;

        let confirmed = true;
        if (typeof window.confirmModal !== 'function' && window.NexHire && typeof window.NexHire.loadChunk === 'function') {
            await window.NexHire.loadChunk('modals');
        }
        if (typeof window.confirmModal === 'function') {
            confirmed = await window.confirmModal({
                title: 'Delete Interview Feedback',
                message: 'Are you sure you want to delete your submitted interview feedback?',
                type: 'danger',
                confirmText: 'Delete'
            });
        }
        if (!confirmed) return;

        const delBtn = document.getElementById('btnDeleteCandFeedback');
        if (delBtn) delBtn.disabled = true;
        try {
            const body = new URLSearchParams();
            body.set('<?= CSRF_TOKEN_NAME ?>', getFeedbackCsrf());

            const res = await fetch(FEEDBACK_BASE + '/' + encodeURIComponent(fbId) + '/delete', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': getFeedbackCsrf()
                },
                body: body.toString(),
                credentials: 'same-origin'
            });
            const data = await res.json();
            if (res.ok && data && data.success) {
                if (typeof showToast === 'function') {
                    showToast(data.message || 'Feedback deleted.', 'success');
                }
                closeCandidateFeedbackModal();
            } else {
                showFeedbackAlert('error', (data && (data.message || data.error)) || 'Unable to delete feedback.');
            }
        } catch (err) {
            showFeedbackAlert('error', 'Network error while deleting feedback.');
        } finally {
            if (delBtn) delBtn.disabled = false;
        }
    }

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeCandidateFeedbackModal();
        }
    });

    if (window.NexHireActions) {
        window.NexHireActions.register({
            openCandidateFeedbackModal: openCandidateFeedbackModal,
            closeCandidateFeedbackModal: closeCandidateFeedbackModal,
            submitCandidateFeedback: submitCandidateFeedback,
            deleteCandidateFeedback: deleteCandidateFeedback
        });
    }
})();
</script>
