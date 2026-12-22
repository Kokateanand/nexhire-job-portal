<!-- Auth Prompt Modal -->
<div id="authPromptModal" class="auth-prompt-modal" style="display:none;">
    <div class="auth-prompt-overlay" data-csp-click="closeAuthPromptModal"></div>
    <div class="auth-prompt-container glass-card">
        <div class="auth-prompt-header">
            <h3><i class="fas fa-lock nh-c-primary nh-mr-8"></i> Access Premium Feature</h3>
            <button type="button" class="auth-prompt-close" data-csp-click="closeAuthPromptModal" aria-label="Close">&times;</button>
        </div>
        <div class="auth-prompt-body text-center" style="padding: 10px 0 20px;">
            <!-- Icon with glow -->
            <div class="auth-prompt-glow-icon">
                <i class="fas fa-rocket"></i>
            </div>
            
            <h4 id="authPromptReasonTitle" class="nh-fs-18 nh-mb-8 nh-ff-heading nh-c-text">
                Unlock the Full Power of <?= e(function_exists('siteBrandName') ? siteBrandName() : 'Our Platform') ?>
            </h4>
            <p class="nh-maxw-440" id="authPromptReasonDesc" style="color: var(--text-secondary); font-size: 14px; line-height: 1.6; margin: 0 auto 24px">
                To join communities, participate in discussions, calculate your resume ATS compatibility score, and tailor it with 1-click, please sign in or create a free account.
            </p>

            <div class="nh-maxw-320" style="display: flex; flex-direction: column; gap: 10px; margin: 0 auto">
                <a href="<?= url('/login') ?>" class="btn btn-primary btn-block">
                    <i class="fas fa-sign-in-alt"></i> Sign In to Account
                </a>
                <a href="<?= url('/register') ?>" class="btn btn-outline btn-block" style="border-color: var(--primary); color: var(--primary-light);">
                    <i class="fas fa-user-plus"></i> Create Free Account
                </a>
            </div>
        </div>
    </div>
</div>


<script nonce="<?= cspNonce() ?>">
window.showAuthPromptModal = function(reasonTitle, reasonDesc) {
    const modal = document.getElementById('authPromptModal');
    if (modal) {
        if (reasonTitle) {
            const titleEl = document.getElementById('authPromptReasonTitle');
            if (titleEl) titleEl.textContent = reasonTitle;
        }
        if (reasonDesc) {
            const descEl = document.getElementById('authPromptReasonDesc');
            if (descEl) descEl.textContent = reasonDesc;
        }
        modal.style.display = 'flex';
    }
};

window.closeAuthPromptModal = function() {
    const modal = document.getElementById('authPromptModal');
    if (modal) {
        modal.style.display = 'none';
    }
};

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        const modal = document.getElementById('authPromptModal');
        if (modal && modal.style.display !== 'none') {
            window.closeAuthPromptModal();
        }
    }
});
if (window.NexHireActions) {
    window.NexHireActions.register({
        showAuthPromptModal: window.showAuthPromptModal,
        closeAuthPromptModal: window.closeAuthPromptModal
    });
}
</script>
