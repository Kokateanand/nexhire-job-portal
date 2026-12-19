<?php
// Central PageContext guard: Only allowed on public and job seeker surfaces
if (function_exists('canShowWidget') && !canShowWidget('chatbot')) {
    return;
}
if (function_exists('isModuleEnabled') ? isModuleEnabled('module_chatbot_enabled') : getSetting('chatbot_enabled', '1') == '1'): ?>
<!-- NexHire - AI Chatbot Floating widget -->

<aside aria-label="AI Chat Assistant">
<!-- Widget Floating Action Button -->
<button type="button" class="chatbot-fab" id="chatbotFab" data-csp-click="toggleChatbot" title="Chat Help Assistant" aria-label="Chat Help Assistant 1">
    <i class="fas fa-robot"></i>
    <span class="notif-badge" id="chatbotBadge" aria-hidden="true" style="display:none; background:#b91c1c; color:#ffffff;">1</span>
</button>

<!-- Widget Chat Window -->
<div class="chatbot-window" id="chatbotWindow" role="dialog" aria-modal="false" aria-labelledby="botHeaderName">
    <!-- Header -->
    <div class="chatbot-header">
        <div class="chatbot-avatar">
            <i class="fas fa-robot" aria-hidden="true"></i>
            <span class="chatbot-status-dot"></span>
        </div>
        <?php $botSiteBrand = function_exists('siteBrandName') ? siteBrandName() : 'Job Portal'; ?>
        <div class="chatbot-header-info">
            <div class="chatbot-header-name" id="botHeaderName"><?= e(getSetting('chatbot_name', $botSiteBrand . ' AI Assistant')) ?></div>
            <div class="chatbot-header-tagline" id="botHeaderTag"><?= e(getSetting('chatbot_status', 'Online • Helps instantly')) ?></div>
        </div>
        <div class="chatbot-header-actions">
            <button type="button" class="chatbot-hdr-btn" data-csp-click="sendPredefinedMsg" data-csp-arg0="Main Menu" title="Show Main Menu" aria-label="Main Menu">
                <i class="fas fa-bars"></i> Menu
            </button>
            <button type="button" class="chatbot-hdr-btn" data-csp-click="handleEndChat" title="End Chat" aria-label="End Chat">
                <i class="fas fa-power-off"></i> End
            </button>
            <button type="button" class="chatbot-close-btn" data-csp-click="toggleChatbot" data-csp-arg0="false" data-csp-arg0-type="bool" title="Minimize chat" aria-label="Minimize chat window">
                <i class="fas fa-chevron-down" aria-hidden="true"></i>
            </button>
        </div>
    </div>

    <!-- Message Content Pane -->
    <div class="chatbot-messages" id="chatbotMsgPane" role="log" aria-live="polite" aria-label="Chat messages">
        <!-- Initial Welcome Message with Vertical Options -->
        <div class="chatbot-msg-row bot">
            <div class="chatbot-msg-avatar"><i class="fas fa-robot" aria-hidden="true"></i></div>
            <div class="nh-flex-1">
                <div class="chatbot-msg-bubble">
                    <span id="welcomeText"><?= sanitizeHtml(getSetting('chatbot_welcome_message', 'Welcome! I am your AI Virtual Assistant. How can I help you today? Please choose from the options below or ask any question.')) ?></span>
                    <div class="chatbot-vertical-options" id="welcomeVerticalOptions">
                        <!-- Initial Vertical Options Populated on Init -->
                    </div>
                </div>
                <div class="chatbot-msg-time" id="welcomeTime">12:00 PM</div>
            </div>
        </div>
    </div>

    <!-- Emoji Picker Popover -->
    <div class="chatbot-emoji-picker" id="chatbotEmojiPicker" style="display:none; background:#ffffff !important; background-color:#ffffff !important; opacity:1 !important; backdrop-filter:none !important;" role="dialog" aria-label="Popular Emojis">
        <div class="emoji-picker-header">
            <span><i class="far fa-smile nh-c-primary nh-mr-4"></i> Popular Emojis</span>
            <button type="button" class="emoji-close-btn" data-csp-click="closeEmojiPicker">&times;</button>
        </div>
        <div class="emoji-grid" id="chatbotEmojiGrid">
            <!-- Smileys -->
            <span class="emoji-item" data-emoji="😊">😊</span>
            <span class="emoji-item" data-emoji="😀">😀</span>
            <span class="emoji-item" data-emoji="😃">😃</span>
            <span class="emoji-item" data-emoji="😄">😄</span>
            <span class="emoji-item" data-emoji="😁">😁</span>
            <span class="emoji-item" data-emoji="😆">😆</span>
            <span class="emoji-item" data-emoji="😅">😅</span>
            <span class="emoji-item" data-emoji="😂">😂</span>
            <span class="emoji-item" data-emoji="🤣">🤣</span>
            <span class="emoji-item" data-emoji="😍">😍</span>
            <span class="emoji-item" data-emoji="🥰">🥰</span>
            <span class="emoji-item" data-emoji="😎">😎</span>
            <span class="emoji-item" data-emoji="😇">😇</span>
            <span class="emoji-item" data-emoji="🙂">🙂</span>
            <span class="emoji-item" data-emoji="😉">😉</span>
            <span class="emoji-item" data-emoji="🤔">🤔</span>
            <span class="emoji-item" data-emoji="🤫">🤫</span>
            <!-- Hand Gestures -->
            <span class="emoji-item" data-emoji="👍">👍</span>
            <span class="emoji-item" data-emoji="👎">👎</span>
            <span class="emoji-item" data-emoji="👏">👏</span>
            <span class="emoji-item" data-emoji="🙌">🙌</span>
            <span class="emoji-item" data-emoji="🤝">🤝</span>
            <span class="emoji-item" data-emoji="🙏">🙏</span>
            <span class="emoji-item" data-emoji="👋">👋</span>
            <span class="emoji-item" data-emoji="✌️">✌️</span>
            <!-- Career & Work -->
            <span class="emoji-item" data-emoji="💼">💼</span>
            <span class="emoji-item" data-emoji="🚀">🚀</span>
            <span class="emoji-item" data-emoji="📄">📄</span>
            <span class="emoji-item" data-emoji="🏢">🏢</span>
            <span class="emoji-item" data-emoji="💻">💻</span>
            <span class="emoji-item" data-emoji="🎓">🎓</span>
            <span class="emoji-item" data-emoji="🏛️">🏛️</span>
            <span class="emoji-item" data-emoji="💰">💰</span>
            <span class="emoji-item" data-emoji="📊">📊</span>
            <!-- Symbols & Highlights -->
            <span class="emoji-item" data-emoji="💡">💡</span>
            <span class="emoji-item" data-emoji="⭐">⭐</span>
            <span class="emoji-item" data-emoji="🔥">🔥</span>
            <span class="emoji-item" data-emoji="🎉">🎉</span>
            <span class="emoji-item" data-emoji="💯">💯</span>
            <span class="emoji-item" data-emoji="❤️">❤️</span>
            <span class="emoji-item" data-emoji="✨">✨</span>
            <span class="emoji-item" data-emoji="🎯">🎯</span>
            <span class="emoji-item" data-emoji="❓">❓</span>
            <span class="emoji-item" data-emoji="❗">❗</span>
            <span class="emoji-item" data-emoji="🔔">🔔</span>
            <span class="emoji-item" data-emoji="📞">📞</span>
            <span class="emoji-item" data-emoji="📧">📧</span>
            <span class="emoji-item" data-emoji="⏰">⏰</span>
        </div>
    </div>

    <!-- Input Control Bar -->
    <div class="chatbot-input-bar">
        <button type="button" class="chatbot-tool-btn" data-csp-click="triggerTicketForm" title="Raise Support Ticket" style="color:var(--warning, #f59e0b)" aria-label="Raise Support Ticket">
            <i class="fas fa-ticket-alt" aria-hidden="true"></i>
        </button>
        <input type="text" class="chatbot-input" id="chatbotInput" placeholder="Type a message or question..." aria-label="Chat message input" data-csp-keydown="sendChatMsg" data-csp-enter="1">
        <button type="button" class="chatbot-tool-btn" id="chatbotEmojiBtn" data-csp-click="toggleEmojiPicker" data-csp-args='["__EVENT__"]' title="Add popular emoji" aria-label="Add emoji">
            <span class="nh-fs-18">😊</span>
        </button>
        <button type="button" class="chatbot-send-btn" data-csp-click="sendChatMsg" title="Send message" aria-label="Send message">
            <i class="fas fa-paper-plane" aria-hidden="true"></i>
        </button>
    </div>
</div>

</aside>
<?php
$chatbotJsCfg = [
    'userRole' => Session::get('user_role') ?: 'guest',
    'isUserLoggedIn' => Session::isLoggedIn(),
    'userName' => Session::get('user_name', 'Guest'),
    'userEmail' => Session::get('user_email', ''),
    'csrfToken' => csrf_token(),
    'botBrandName' => $botSiteBrand ?? (function_exists('siteBrandName') ? siteBrandName() : 'Job Portal'),
    'botTrapsHtml' => CaptchaService::renderBotTraps('support_modal'),
    'urls' => [
        'login' => url('/login'),
        'register' => url('/register'),
        'message' => url('/api/chatbot/message'),
        'feedback' => url('/api/chatbot/feedback'),
        'ticket' => url('/api/chatbot/ticket'),
    ],
];
?>
<script nonce="<?= cspNonce() ?>">
window.__NEXHIRE_CHATBOT_CFG__ = <?= safeJson($chatbotJsCfg) ?>;
(function () {
    var src = <?= safeJson(asset('js/modules/chatbot.js')) ?>;
    var nonce = <?= safeJson(cspNonce()) ?>;
    var loading = null;
    function loadChatbot(openAfter) {
        if (window.__nexhireChatbotLoaded && typeof window.__nexhireChatbotToggle === 'function') {
            if (openAfter) window.__nexhireChatbotToggle(true);
            return;
        }
        if (!loading) {
            loading = new Promise(function (resolve) {
                var s = document.createElement('script');
                s.src = src;
                if (nonce) s.nonce = nonce;
                s.onload = resolve;
                s.onerror = resolve;
                document.head.appendChild(s);
            });
        }
        if (openAfter) {
            loading.then(function () {
                if (typeof window.__nexhireChatbotToggle === 'function') window.__nexhireChatbotToggle(true);
            });
        }
    }
    var fab = document.getElementById('chatbotFab');
    if (fab) {
        fab.addEventListener('pointerenter', function () { loadChatbot(false); }, { once: true, passive: true });
        fab.addEventListener('focus', function () { loadChatbot(false); }, { once: true });
    }
    function regStub() {
        if (window.__nexhireChatbotLoaded) return;
        if (window.NexHireActions && typeof window.NexHireActions.register === 'function') {
            window.NexHireActions.register({ toggleChatbot: function () { loadChatbot(true); } });
        }
    }
    regStub();
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', regStub);
    try {
        if (!localStorage.getItem('nexhire_chatbot_seen')) {
            var badge = document.getElementById('chatbotBadge');
            if (badge) badge.style.display = 'flex';
        }
    } catch (e) {}
})();
</script>
<?php endif; ?>
