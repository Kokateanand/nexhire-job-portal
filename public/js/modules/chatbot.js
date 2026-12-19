/* NexHire AI Chatbot Widget (externalized for caching & lean HTML) */
(function () {
    'use strict';
    const CFG = window.__NEXHIRE_CHATBOT_CFG__ || {};
// Role Configuration & Helpers (Defensive JSON encoding against JS string breakout / XSS)
const userRole = String(CFG.userRole || 'guest');
const isUserLoggedIn = Boolean(CFG.isUserLoggedIn);
const userName = String(CFG.userName || 'Guest');
const userEmail = String(CFG.userEmail || '');
const csrfToken = String(CFG.csrfToken || '');

// Initial vertical options per role
const initialMenuOptions = {
    guest: [
        { label: "Browse Jobs", icon: "fa-search" },
        { label: "Govt / Sarkari Jobs", icon: "fa-landmark" },
        { label: "ATS Resume Builder", icon: "fa-file-invoice" },
        { label: "For Employers / Post Job", icon: "fa-building" },
        { label: "Pricing & Plans", icon: "fa-tags" },
        { label: "Raise Support Ticket", icon: "fa-ticket-alt", isTicket: true },
        { label: "Exit Chat", icon: "fa-power-off", isExit: true }
    ],
    seeker: [
        { label: "ATS Resume Builder", icon: "fa-file-invoice" },
        { label: "AI Career Suite", icon: "fa-wand-magic-sparkles" },
        { label: "Browse Jobs", icon: "fa-search" },
        { label: "My Applications", icon: "fa-file-alt" },
        { label: "Manage Job Alerts", icon: "fa-bell" },
        { label: "Raise Support Ticket", icon: "fa-ticket-alt", isTicket: true },
        { label: "Exit Chat", icon: "fa-power-off", isExit: true }
    ],
    recruiter: [
        { label: "Post a Job", icon: "fa-plus-circle" },
        { label: "Talent Search", icon: "fa-users" },
        { label: "Pricing & Plans", icon: "fa-tags" },
        { label: "Hiring Analytics", icon: "fa-chart-line" },
        { label: "Company Profile", icon: "fa-building" },
        { label: "Raise Support Ticket", icon: "fa-ticket-alt", isTicket: true },
        { label: "Exit Chat", icon: "fa-power-off", isExit: true }
    ],
    admin: [
        { label: "Admin Dashboard", icon: "fa-th-large" },
        { label: "User Management", icon: "fa-users" },
        { label: "Job Management", icon: "fa-briefcase" },
        { label: "Raise Support Ticket", icon: "fa-ticket-alt", isTicket: true },
        { label: "Exit Chat", icon: "fa-power-off", isExit: true }
    ]
};

let _chatbotBooted = false;
function ensureChatbotBooted() {
    if (_chatbotBooted) return;
    _chatbotBooted = true;
    initChatbot();
}

(function(fn) { if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', fn); } else { fn(); } })(function() {
    window.addEventListener("load", function() {
        if (typeof requestIdleCallback === 'function') {
            requestIdleCallback(ensureChatbotBooted, { timeout: 6500 });
        } else {
            setTimeout(ensureChatbotBooted, 5000);
        }
    }, { once: true });
    document.addEventListener("keydown", function(e) {
        if (e.key === "Escape") {
            const win = document.getElementById("chatbotWindow");
            if (win && win.classList.contains("active")) {
                toggleChatbot(false);
            }
        }
    });

    // Close emoji picker when clicking outside
    document.addEventListener("click", function(e) {
        const picker = document.getElementById("chatbotEmojiPicker");
        const emojiBtn = document.getElementById("chatbotEmojiBtn");
        if (picker && picker.style.display !== "none" && !picker.contains(e.target) && !emojiBtn.contains(e.target)) {
            closeEmojiPicker();
        }
    });
});

function escapeHtml(text) {
    return String(text || '')
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#039;");
}

function initChatbot() {
    const welcomeText = document.getElementById("welcomeText");
    const botHeaderName = document.getElementById("botHeaderName");
    const botHeaderTag = document.getElementById("botHeaderTag");
    const welcomeTime = document.getElementById("welcomeTime");
    
    const now = new Date();
    welcomeTime.innerText = now.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    const botBrandName = String(CFG.botBrandName || 'Job Portal');

    const safeUserName = escapeHtml(userName);
    if (userRole === 'seeker') {
        botHeaderName.innerText = botBrandName + " Seeker Help";
        botHeaderTag.innerText = "Online • Seeker Assistant";
        welcomeText.innerHTML = `Hi <strong>${safeUserName}</strong>! I am your Job Seeker Assistant. I can help you build ATS-optimized resumes, prepare for interviews, track applications, and raise support tickets.`;
    } else if (userRole === 'recruiter') {
        botHeaderName.innerText = botBrandName + " Recruiter Help";
        botHeaderTag.innerText = "Online • Employer Assistant";
        welcomeText.innerHTML = `Welcome back <strong>${safeUserName}</strong>! I am your Recruitment Assistant. Ask me how to post jobs, search candidate resumes, track metrics, or upgrade subscription plans.`;
    } else if (userRole === 'admin') {
        botHeaderName.innerText = botBrandName + " Admin Assistant";
        botHeaderTag.innerText = "Online • Control Panel Helper";
        welcomeText.innerHTML = `Hello Admin <strong>${safeUserName}</strong>. I can assist you with moderating jobs, managing users, reviewing locations, or system settings.`;
    } else {
        botHeaderName.innerText = botBrandName + " Visitor Assistant";
        botHeaderTag.innerText = "Online • 24/7 Platform Helper";
        welcomeText.innerHTML = `Welcome to <strong>${escapeHtml(botBrandName)}</strong>! I can assist you with searching verified jobs, Govt/Sarkari notifications, ATS resume builder, employer plans, and support.`;
    }

    // Populate Initial Vertical Options
    const initialOpts = initialMenuOptions[userRole] || initialMenuOptions.guest;
    renderVerticalOptions(document.getElementById("welcomeVerticalOptions"), initialOpts);
    loadSavedChatHistory();

    // Announce live support ticket updates inside AI Assistant
    window.addEventListener("nexhire:new_notification", function(e) {
        const n = e.detail;
        if (n && n.type === 'support_reply') {
            addMessageBubble("<strong>Support Team Reply:</strong><br>" + escapeHtml(n.message || ''), 'bot', [{ label: "Main Menu", icon: "fa-bars" }]);
            const badge = document.getElementById('chatbotBadge');
            const win = document.getElementById('chatbotWindow');
            if (badge && win && !win.classList.contains('active')) {
                badge.style.display = 'flex';
            }
        }
    });
    
    // Show badge on first visit
    if (!localStorage.getItem('nexhire_chatbot_seen')) {
        const badge = document.getElementById('chatbotBadge');
        if (badge) badge.style.display = 'flex';
    }
}

// Smooth Open and Close Animation Controller
function toggleChatbot(forceState) {
    ensureChatbotBooted();
    const win = document.getElementById("chatbotWindow");
    const fab = document.getElementById("chatbotFab");
    const fabIcon = fab ? fab.querySelector("i") : null;
    const isCurrentlyActive = win.classList.contains("active");
    const shouldOpen = forceState !== undefined ? forceState : !isCurrentlyActive;

    if (shouldOpen) {
        win.classList.remove("closing");
        win.classList.add("active");
        if (fab) fab.classList.add("is-open");
        if (fabIcon) fabIcon.className = "fas fa-times";
        localStorage.setItem('nexhire_chatbot_seen', 'true');
        const badge = document.getElementById('chatbotBadge');
        if (badge) badge.style.display = 'none';

        setTimeout(() => {
            const inp = document.getElementById("chatbotInput");
            if (inp) inp.focus();
            const pane = document.getElementById("chatbotMsgPane");
            if (pane) pane.scrollTop = pane.scrollHeight;
        }, 150);
    } else {
        if (!isCurrentlyActive) return;
        win.classList.add("closing");
        if (fab) fab.classList.remove("is-open");
        if (fabIcon) fabIcon.className = "fas fa-robot";
        closeEmojiPicker();
        setTimeout(() => {
            win.classList.remove("active");
            win.classList.remove("closing");
        }, 220);
    }
}

// Session history storage key & streaming AI response helper
const CHAT_STORAGE_KEY = 'nexhire_chatbot_hist_v1_' + (userRole || 'guest');
let chatbotHistory = [];

function loadSavedChatHistory() {
    try {
        const raw = sessionStorage.getItem(CHAT_STORAGE_KEY);
        if (!raw) return;
        const items = JSON.parse(raw);
        if (!Array.isArray(items) || items.length === 0) return;
        chatbotHistory = items.slice(-30);
        chatbotHistory.forEach(entry => {
            addMessageBubble(entry.text, entry.side, entry.suggestions || [], true);
        });
    } catch (e) {}
}

function saveChatHistoryEntry(text, side, suggestions = []) {
    try {
        chatbotHistory.push({ text, side, suggestions, ts: Date.now() });
        if (chatbotHistory.length > 30) chatbotHistory = chatbotHistory.slice(-30);
        sessionStorage.setItem(CHAT_STORAGE_KEY, JSON.stringify(chatbotHistory));
    } catch (e) {}
}

// End Chat handler with friendly exit
function handleEndChat() {
    try { sessionStorage.removeItem(CHAT_STORAGE_KEY); } catch (e) {}
    chatbotHistory = [];
    const byeBrand = String(CFG.botBrandName || 'Job Portal');
    addMessageBubble("Thank you for chatting with " + byeBrand + " Assistant! Have a wonderful day ahead! 👋", 'bot', [
        { label: "Close Chat", icon: "fa-power-off", isExit: true },
        { label: "Main Menu", icon: "fa-bars" }
    ], true);
}

// Emoji Picker Controls
function toggleEmojiPicker(e) {
    if (e) e.stopPropagation();
    const picker = document.getElementById("chatbotEmojiPicker");
    if (!picker) return;
    if (picker.style.display === "none" || picker.style.display === "") {
        picker.style.display = "block";
    } else {
        picker.style.display = "none";
    }
}

function closeEmojiPicker() {
    const picker = document.getElementById("chatbotEmojiPicker");
    if (picker) picker.style.display = "none";
}

function insertEmoji(emoji) {
    const input = document.getElementById("chatbotInput");
    if (!input) return;
    const start = input.selectionStart || input.value.length;
    const end = input.selectionEnd || input.value.length;
    const text = input.value;
    input.value = text.substring(0, start) + emoji + text.substring(end);
    input.selectionStart = input.selectionEnd = start + emoji.length;
    input.focus();
    closeEmojiPicker();
}

function sendPredefinedMsg(text) {
    const input = document.getElementById("chatbotInput");
    input.value = text;
    sendChatMsg();
}

// Safe formatting: parses markdown and safe HTML (links, bold, br) without ever showing raw HTML code or CSS
function formatSafeBotResponse(rawText) {
    if (typeof rawText !== 'string') return '';

    // Step 1: Parse string as HTML DOM safely
    const parser = new DOMParser();
    const doc = parser.parseFromString(rawText, 'text/html');

    // Remove any potentially dangerous tags
    const dangerousTags = ['script', 'iframe', 'object', 'embed', 'form', 'input', 'style', 'link', 'meta'];
    dangerousTags.forEach(tag => {
        doc.querySelectorAll(tag).forEach(el => el.remove());
    });

    // Remove dangerous inline attributes and sanitize anchors
    const allEls = doc.querySelectorAll('*');
    allEls.forEach(el => {
        for (let i = el.attributes.length - 1; i >= 0; i--) {
            const attr = el.attributes[i];
            const name = attr.name.toLowerCase();
            const val = attr.value.trim().toLowerCase();
            if (name.startsWith('on') || val.startsWith('javascript:') || val.startsWith('data:') || val.startsWith('vbscript:')) {
                el.removeAttribute(attr.name);
            }
        }
        if (el.tagName.toLowerCase() === 'a') {
            el.setAttribute('target', '_blank');
            el.setAttribute('rel', 'noopener noreferrer');
            el.classList.add('chat-action-link');
            if (!el.querySelector('i')) {
                el.innerHTML += ' <i class="fas fa-arrow-right" style="font-size:10px; margin-left:2px;"></i>';
            }
        }
    });

    let safeHtml = doc.body.innerHTML;

    // Convert standard markdown if any
    safeHtml = safeHtml.replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>');
    safeHtml = safeHtml.replace(/\*(.*?)\*/g, '<em>$1</em>');
    safeHtml = safeHtml.replace(/^[\*\-]\s+(.*)$/gm, '• $1');
    safeHtml = safeHtml.replace(/\[([^\]]+)\]\(((?:https?:\/\/|\/)[^\s\)\"\']+)\)/g, '<a href="$2" target="_blank" rel="noopener noreferrer" class="chat-action-link">$1 <i class="fas fa-arrow-right" style="font-size:10px;"></i></a>');

    // Convert raw newlines to <br> if no break tags exist
    if (!/<br\s*\/?>|<p>/i.test(safeHtml)) {
        safeHtml = safeHtml.replace(/\n/g, '<br>');
    }

    return safeHtml;
}

// Render vertical options list below messages
function renderVerticalOptions(container, optionsList) {
    if (!container || !optionsList || !optionsList.length) return;
    container.innerHTML = "";
    
    optionsList.forEach(opt => {
        const item = typeof opt === 'string' ? { label: opt } : opt;
        const btn = document.createElement("button");
        btn.type = "button";
        
        let iconClass = item.icon || "fa-arrow-right";
        let extraClass = "";
        
        if (item.isExit || item.label.toLowerCase().includes("exit") || item.label.toLowerCase().includes("close chat")) {
            extraClass = " opt-exit";
            iconClass = "fa-power-off";
        } else if (item.isTicket || item.label.toLowerCase().includes("ticket")) {
            extraClass = " opt-ticket";
            iconClass = "fa-ticket-alt";
        } else if (item.label.toLowerCase().includes("menu")) {
            iconClass = "fa-bars";
        } else if (item.label.toLowerCase().includes("job")) {
            iconClass = item.label.toLowerCase().includes("govt") || item.label.toLowerCase().includes("sarkari") ? "fa-landmark" : "fa-briefcase";
        } else if (item.label.toLowerCase().includes("resume")) {
            iconClass = "fa-file-invoice";
        } else if (item.label.toLowerCase().includes("plan") || item.label.toLowerCase().includes("price") || item.label.toLowerCase().includes("pricing")) {
            iconClass = "fa-tags";
        } else if (item.label.toLowerCase().includes("search") || item.label.toLowerCase().includes("find")) {
            iconClass = "fa-search";
        }

        btn.className = "chat-vertical-opt" + extraClass;
        btn.innerHTML = `
            <div class="opt-label">
                <i class="fas ${iconClass} opt-icon"></i>
                <span>${escapeHtml(item.label)}</span>
            </div>
            <i class="fas fa-chevron-right opt-arrow"></i>
        `;

        btn.onclick = function() {
            if (item.isExit || item.label.toLowerCase() === "close chat" || item.label.toLowerCase() === "exit chat") {
                toggleChatbot(false);
            } else if (item.isTicket || item.label.toLowerCase().includes("ticket")) {
                triggerTicketForm();
            } else {
                sendPredefinedMsg(item.label);
            }
        };

        container.appendChild(btn);
    });
}

function addMessageBubble(text, side, suggestions = [], skipPersist = false, streamReveal = false) {
    const pane = document.getElementById("chatbotMsgPane");
    const row = document.createElement("div");
    row.className = `chatbot-msg-row ${side}`;
    
    const avatar = document.createElement("div");
    avatar.className = "chatbot-msg-avatar";
    avatar.innerHTML = side === 'bot' ? '<i class="fas fa-robot"></i>' : '<i class="fas fa-user"></i>';
    
    const content = document.createElement("div");
    content.style.flex = "1";
    content.style.minWidth = "0";
    
    const bubble = document.createElement("div");
    bubble.className = "chatbot-msg-bubble";
    
    if (side === 'user') {
        bubble.textContent = text;
    } else {
        const fullHtml = formatSafeBotResponse(text);
        const bodyEl = document.createElement("div");
        bubble.appendChild(bodyEl);

        const attachExtras = () => {
            if (suggestions && suggestions.length > 0) {
                const optContainer = document.createElement("div");
                optContainer.className = "chatbot-vertical-options";
                renderVerticalOptions(optContainer, suggestions);
                bubble.appendChild(optContainer);
            }
            const feedback = document.createElement("div");
            feedback.className = "chatbot-msg-feedback";
            feedback.innerHTML = `
                <span>Was this helpful?</span>
                <button type="button" class="chatbot-rating-btn" data-csp-click="submitRating" data-csp-args='["__THIS__","like"]' title="Helpful" aria-label="Helpful"><i class="fas fa-thumbs-up"></i></button>
                <button type="button" class="chatbot-rating-btn disliked" data-csp-click="submitRating" data-csp-args='["__THIS__","dislike"]' title="Not helpful" aria-label="Not helpful"><i class="fas fa-thumbs-down"></i></button>
            `;
            bubble.appendChild(feedback);
            pane.scrollTop = pane.scrollHeight;
        };

        if (streamReveal) {
            // Smooth progressive reveal for real-time AI streaming feel while keeping HTML structure intact
            const tmp = document.createElement("div");
            tmp.innerHTML = fullHtml;
            const plainWords = (tmp.textContent || "").split(/(\s+)/);
            let idx = 0;
            bodyEl.textContent = "";
            const step = () => {
                idx = Math.min(plainWords.length, idx + 4);
                bodyEl.textContent = plainWords.slice(0, idx).join("");
                pane.scrollTop = pane.scrollHeight;
                if (idx < plainWords.length) {
                    requestAnimationFrame(step);
                } else {
                    bodyEl.innerHTML = fullHtml;
                    attachExtras();
                }
            };
            requestAnimationFrame(step);
        } else {
            bodyEl.innerHTML = fullHtml;
            attachExtras();
        }
    }
    
    const time = document.createElement("div");
    time.className = "chatbot-msg-time";
    const now = new Date();
    time.innerText = now.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    
    content.appendChild(bubble);
    content.appendChild(time);
    
    row.appendChild(avatar);
    row.appendChild(content);
    
    pane.appendChild(row);
    pane.scrollTop = pane.scrollHeight;

    if (!skipPersist) {
        saveChatHistoryEntry(text, side, suggestions);
    }
    
    return row;
}

function addTypingIndicator() {
    const pane = document.getElementById("chatbotMsgPane");
    const row = document.createElement("div");
    row.className = "chatbot-msg-row bot";
    row.id = "typingIndicatorRow";
    
    const avatar = document.createElement("div");
    avatar.className = "chatbot-msg-avatar";
    avatar.innerHTML = '<i class="fas fa-robot"></i>';
    
    const content = document.createElement("div");
    const bubble = document.createElement("div");
    bubble.className = "chatbot-msg-bubble";
    bubble.innerHTML = `
        <div class="typing-indicator">
            <span></span>
            <span></span>
            <span></span>
        </div>
    `;
    
    content.appendChild(bubble);
    row.appendChild(avatar);
    row.appendChild(content);
    
    pane.appendChild(row);
    pane.scrollTop = pane.scrollHeight;
}

function removeTypingIndicator() {
    const el = document.getElementById("typingIndicatorRow");
    if (el) el.remove();
}

function sendChatMsg() {
    const input = document.getElementById("chatbotInput");
    const text = input.value.trim();
    if (text === "") return;

    closeEmojiPicker();
    addMessageBubble(text, 'user');
    input.value = "";

    addTypingIndicator();

    fetch((CFG.urls && CFG.urls.message) || "/api/chatbot/message", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded",
            "X-CSRF-Token": csrfToken
        },
        body: new URLSearchParams({ message: text })
    })
    .then(res => res.json())
    .then(data => {
        removeTypingIndicator();
        if (data.success) {
            addMessageBubble(data.reply, 'bot', data.suggestions || [], false, true);
        } else {
            addMessageBubble("Sorry, I encountered an issue. Can you please repeat that?", 'bot', [
                { label: "Main Menu", icon: "fa-bars" },
                { label: "Exit Chat", icon: "fa-power-off", isExit: true }
            ]);
        }
    })
    .catch(err => {
        removeTypingIndicator();
        addMessageBubble("Service temporarily unavailable. Please verify your network connection.", 'bot', [
            { label: "Main Menu", icon: "fa-bars" }
        ]);
    });
}

function submitRating(btn, ratingType) {
    const bubble = btn.closest(".chatbot-msg-bubble");
    const botReply = bubble.childNodes[0].nodeValue || bubble.innerHTML.split("<div")[0];
    
    let userMsg = "Greeting / Action";
    const rows = Array.from(document.querySelectorAll(".chatbot-msg-row"));
    const botIdx = rows.findIndex(r => r.contains(bubble));
    for (let i = botIdx - 1; i >= 0; i--) {
        if (rows[i].classList.contains("user")) {
            userMsg = rows[i].querySelector(".chatbot-msg-bubble").innerText;
            break;
        }
    }

    const container = btn.parentElement;
    container.querySelectorAll(".chatbot-rating-btn").forEach(b => b.classList.remove("active"));
    btn.classList.add("active");
    container.querySelectorAll(".chatbot-rating-btn").forEach(b => b.disabled = true);

    fetch((CFG.urls && CFG.urls.feedback) || "/api/chatbot/feedback", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded",
            "X-CSRF-Token": csrfToken
        },
        body: new URLSearchParams({
            user_message: userMsg,
            bot_reply: botReply,
            rating: ratingType
        })
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            const statusMsg = document.createElement("span");
            statusMsg.style.color = "var(--success)";
            statusMsg.style.marginLeft = "8px";
            statusMsg.innerText = "Thank you!";
            container.appendChild(statusMsg);
        }
    })
    .catch(() => {});
}

// Trigger Support Ticket Form (Strictly requiring login)
function triggerTicketForm() {
    const pane = document.getElementById("chatbotMsgPane");
    const row = document.createElement("div");
    row.className = "chatbot-msg-row bot";
    
    const avatar = document.createElement("div");
    avatar.className = "chatbot-msg-avatar";
    avatar.innerHTML = '<i class="fas fa-robot"></i>';
    
    const content = document.createElement("div");
    content.style.flex = "1";
    content.style.minWidth = "0";

    const bubble = document.createElement("div");
    bubble.className = "chatbot-msg-bubble";
    
    // Check Authentication: Only logged-in users are permitted to raise tickets
    if (!isUserLoggedIn || userRole === 'guest') {
        bubble.innerHTML = `
            <div class="chatbot-ticket-form">
                <div style="display:flex; align-items:center; gap:10px; margin-bottom:8px;">
                    <span style="width:34px; height:34px; border-radius:50%; background:rgba(239,68,68,0.12); color:#ef4444; display:flex; align-items:center; justify-content:center; font-size:15px; flex-shrink:0;">
                        <i class="fas fa-lock"></i>
                    </span>
                    <div>
                        <h4 style="margin:0; font-size:13.5px; font-weight:700; color:var(--text-primary);">Login Required to Raise Ticket</h4>
                        <div style="font-size:11px; color:var(--text-muted);">Verified Support Security</div>
                    </div>
                </div>
                <p style="margin:0 0 12px; font-size:12px; color:var(--text-secondary); line-height:1.5;">
                    To protect our platform and allow administrators to respond directly to your inquiry, <strong>only registered, signed-in users</strong> can submit support tickets.
                </p>
                <div style="display:flex; gap:8px; flex-wrap:wrap;">
                    <a href="${escapeHtml((CFG.urls && CFG.urls.login) || '/login')}" class="btn btn-primary btn-sm" style="border-radius:20px; font-weight:700; font-size:12px; padding:7px 18px; text-decoration:none;">
                        <i class="fas fa-sign-in-alt"></i> Sign In
                    </a>
                    <a href="${escapeHtml((CFG.urls && CFG.urls.register) || '/register')}" class="btn btn-outline btn-sm" style="border-radius:20px; font-weight:700; font-size:12px; padding:7px 18px; text-decoration:none;">
                        <i class="fas fa-user-plus"></i> Register Free
                    </a>
                </div>
            </div>
        `;
    } else {
        // Authenticated user ticket form
        bubble.innerHTML = `
            <div class="chatbot-ticket-form" id="ticketFormContainer">
                <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:4px;">
                    <h4 style="margin:0; color:var(--text-primary); font-size:13.5px; display:flex; align-items:center; gap:7px;">
                        <i class="fas fa-ticket-alt" style="color:var(--warning, #f59e0b);"></i> Raise Support Ticket
                    </h4>
                    <span style="font-size:10px; background:rgba(34,197,94,0.12); color:#16a34a; font-weight:700; padding:2px 8px; border-radius:12px;">Verified Member</span>
                </div>
                <p style="margin:0 0 8px; font-size:11px; color:var(--text-secondary);">Direct submission to ${escapeHtml(CFG.botBrandName || 'Platform')} Administrative Support.</p>
                
                <div style="display:flex; gap:8px;">
                    <div style="flex:1;">
                        <label style="font-size:11px; font-weight:600; color:var(--text-secondary); display:block; margin-bottom:3px;">Category</label>
                        <select id="ticketType" style="width:100%; border:1px solid var(--border-color); border-radius:8px; padding:6px 10px; font-size:12px; background:var(--bg-input); color:var(--text-primary); outline:none;">
                            <option value="ticket">Technical Issue / Bug</option>
                            <option value="inquiry">Account & Profile Inquiry</option>
                            <option value="suggestion">Feature Suggestion</option>
                        </select>
                    </div>
                    <div class="chatbot-date-input">
                        <label style="font-size:11px; font-weight:600; color:var(--text-secondary); display:block; margin-bottom:3px;">Priority</label>
                        <select id="ticketPriority" style="width:100%; border:1px solid var(--border-color); border-radius:8px; padding:6px 10px; font-size:12px; background:var(--bg-input); color:var(--text-primary); outline:none;">
                            <option value="medium">Medium</option>
                            <option value="high">High / Urgent</option>
                            <option value="low">Low</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label style="font-size:11px; font-weight:600; color:var(--text-secondary); display:block; margin-bottom:3px;">Subject</label>
                    <input type="text" id="ticketSubject" placeholder="Brief summary of the issue..." required style="width:100%; border:1px solid var(--border-color); border-radius:8px; padding:7px 11px; font-size:12px; background:var(--bg-input); color:var(--text-primary); outline:none; box-sizing:border-box;">
                </div>

                <div>
                    <label style="font-size:11px; font-weight:600; color:var(--text-secondary); display:block; margin-bottom:3px;">Detailed Message</label>
                    <textarea id="ticketMessage" rows="3" placeholder="Provide full details so we can resolve this promptly..." required style="width:100%; border:1px solid var(--border-color); border-radius:8px; padding:7px 11px; font-size:12px; background:var(--bg-input); color:var(--text-primary); outline:none; resize:none; box-sizing:border-box;"></textarea>
                </div>

                ${String(CFG.botTrapsHtml || '')}

                <button type="button" class="chatbot-ticket-submit" data-csp-click="submitSupportTicket" data-csp-args='["__THIS__"]' style="width:100%; background:linear-gradient(135deg, var(--primary, #6c63ff), #4f46e5); color:#ffffff; border:none; border-radius:8px; padding:9px; font-weight:700; font-size:12.5px; cursor:pointer; transition:opacity 0.2s;">
                    <i class="fas fa-paper-plane"></i> Submit Support Request
                </button>
            </div>
        `;
    }
    
    content.appendChild(bubble);
    row.appendChild(avatar);
    row.appendChild(content);
    pane.appendChild(row);
    pane.scrollTop = pane.scrollHeight;
}

function submitSupportTicket(submitBtn) {
    if (!isUserLoggedIn) {
        alert("Please sign in before raising a support ticket.");
        return;
    }

    const container = document.getElementById("ticketFormContainer");
    const subject = document.getElementById("ticketSubject").value.trim();
    const msg = document.getElementById("ticketMessage").value.trim();
    const type = document.getElementById("ticketType").value;
    const priority = document.getElementById("ticketPriority").value;

    if (subject === "" || msg === "") {
        alert("Please fill in both Subject and Message fields.");
        return;
    }

    submitBtn.disabled = true;
    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Submitting...';

    const postData = new URLSearchParams({
        subject: subject,
        message: msg,
        type: type,
        priority: priority
    });
    const hpEl = container.querySelector('input[name="website_hp"]');
    const tsEl = container.querySelector('input[name="_form_ts"]');
    const sigEl = container.querySelector('input[name="_form_sig"]');
    const keyEl = container.querySelector('input[name="_form_key"]');
    if (hpEl) postData.append("website_hp", hpEl.value);
    if (tsEl) postData.append("_form_ts", tsEl.value);
    if (sigEl) postData.append("_form_sig", sigEl.value);
    if (keyEl) postData.append("_form_key", keyEl.value);

    fetch((CFG.urls && CFG.urls.ticket) || "/api/chatbot/ticket", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded",
            "X-CSRF-Token": csrfToken
        },
        body: postData
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            container.innerHTML = `
                <div style="text-align:center; padding:16px; color:var(--success, #16a34a)">
                    <i class="fas fa-check-circle" style="font-size:34px; margin-bottom:8px"></i>
                    <h4 style="margin:0 0 6px; font-size:14px; font-weight:700;">Support Ticket Submitted!</h4>
                    <p style="margin:0; font-size:11.5px; color:var(--text-secondary); line-height:1.4;">
                        Your ticket has been recorded. Our administrative team will review your request and reply to <strong>${escapeHtml(userEmail || userName)}</strong>.
                    </p>
                </div>
            `;
        } else {
            submitBtn.disabled = false;
            submitBtn.innerHTML = '<i class="fas fa-paper-plane"></i> Submit Support Request';
            alert("Error submitting ticket: " + (data.error || "Please try again later."));
        }
    })
    .catch(() => {
        submitBtn.disabled = false;
        submitBtn.innerHTML = '<i class="fas fa-paper-plane"></i> Submit Support Request';
        alert("Network error. Please try again.");
    });
}
document.getElementById('chatbotEmojiGrid')?.addEventListener('click', function (e) {
    const item = e.target.closest('.emoji-item[data-emoji]');
    if (item) {
        insertEmoji(item.dataset.emoji);
    }
});
window.__nexhireChatbotLoaded = true;
window.__nexhireChatbotToggle = toggleChatbot;
function _registerChatbotNow() {
    if (window.NexHireActions && typeof window.NexHireActions.register === 'function') {
        window.NexHireActions.register({
            toggleChatbot: toggleChatbot,
            sendPredefinedMsg: sendPredefinedMsg,
            handleEndChat: handleEndChat,
            closeEmojiPicker: closeEmojiPicker,
            insertEmoji: insertEmoji,
            triggerTicketForm: triggerTicketForm,
            sendChatMsg: sendChatMsg,
            toggleEmojiPicker: toggleEmojiPicker,
            submitRating: submitRating,
            submitSupportTicket: submitSupportTicket
        });
    }
}
_registerChatbotNow();
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', _registerChatbotNow);
}
})();
