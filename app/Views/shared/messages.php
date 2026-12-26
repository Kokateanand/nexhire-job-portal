<?php
/**
 * NexHire - Premium In-App Messaging Interface
 * Glassmorphic Design, Live Sidebar Filtering, and Mobile Responsive Toggle
 */
?>

<div class="messages-page-wrapper">
    <!-- Messages Header -->
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-20">
        <h1 style="font-family: var(--font-heading); font-size: 2rem; font-weight: 800; background: linear-gradient(135deg, var(--primary), var(--purple)); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">
            <i class="fas fa-comments" style="font-size: 28px; vertical-align: middle; margin-right: 10px;"></i> Chat Messages
        </h1>
        <?php if (!empty($conversations)): ?>
            <span class="badge-status info" id="activeChatsBadge" style="font-size: 12px; font-weight: 600; border-radius: 20px; padding: 5px 12px; background: rgba(108, 99, 255, 0.08); color: var(--primary); border: 1px solid rgba(108, 99, 255, 0.15)">
                <?= count($conversations) ?> active chats
            </span>
        <?php endif; ?>
    </div>

    <!-- Main Chat Workspace Container -->
    <div class="chat-container-card <?= isset($activeConvId) ? 'chat-active-mobile' : '' ?>">
        
        <!-- A. Conversations Sidebar -->
        <div class="chat-sidebar">
            <!-- Inbox / Archived Filter Tabs -->
            <?php $curMsgFilter = $currentFilter ?? 'inbox'; ?>
            <div class="nh-d-flex nh-gap-6 nh-p-12 nh-pb-4">
                <a href="<?= url('/messages') ?>" class="btn btn-sm nh-flex-1 nh-ta-center <?= $curMsgFilter !== 'archived' ? 'btn-primary' : 'btn-outline' ?>">
                    <i class="fas fa-inbox"></i> Inbox
                </a>
                <a href="<?= url('/messages?filter=archived') ?>" class="btn btn-sm nh-flex-1 nh-ta-center <?= $curMsgFilter === 'archived' ? 'btn-primary' : 'btn-outline' ?>">
                    <i class="fas fa-archive"></i> Archived
                </a>
            </div>
            <!-- Sidebar Search Filter Box -->
            <div class="sidebar-search-box">
                <label for="conversationSearchInput" class="sr-only">Search conversations by name or job</label>
                <i class="fas fa-search search-icon"></i>
                <input type="text" id="conversationSearchInput" placeholder="Search chats by name or job..." data-csp-keyup="filterConversations">
            </div>
            
            <!-- List Scrollable -->
            <div class="conversations-scroll-list" id="conversationsScrollList">
                <?php if (empty($conversations)): ?>
                    <?= component('empty-state', [
                        'icon'    => 'fas fa-comment-slash',
                        'title'   => 'No conversations yet',
                        'message' => 'Apply for jobs or reach out to applicants to start chatting.'
                    ]) ?>
                <?php else: ?>
                    <?php foreach ($conversations as $conv): 
                        $isCurrent = (isset($activeConvId) && $activeConvId === $conv['id']);
                    ?>
                        <a href="<?= e(url('/messages/' . $conv['id'])) ?>" 
                           class="conversation-list-item <?= $isCurrent ? 'active' : '' ?>" 
                           data-name="<?= e(strtolower((string)($conv['other_name'] ?? ''))) ?>" 
                           data-job="<?= e(strtolower((string)($conv['job_title'] ?? ''))) ?>"
                           id="conv-item-<?= (int)$conv['id'] ?>">
                            
                            <!-- Avatar Indicator -->
                            <div class="conv-avatar-wrapper">
                                <div class="conv-avatar-initials">
                                    <?= e(strtoupper(substr($conv['other_name'] ?? '?', 0, 1))) ?>
                                </div>
                                <span class="avatar-status-dot active"></span>
                            </div>
                            
                            <!-- Details -->
                            <div class="conv-details">
                                <div class="nh-d-flex nh-jc-between nh-ai-center nh-w-100">
                                    <span class="conv-user-name"><?= e($conv['other_name']) ?></span>
                                    <?php if ($conv['unread_count'] > 0): ?>
                                        <span class="conv-unread-badge"><?= (int)$conv['unread_count'] ?></span>
                                    <?php endif; ?>
                                </div>
                                <?php if ($conv['job_title']): ?>
                                    <div class="conv-job-title"><i class="fas fa-briefcase"></i> <?= e($conv['job_title']) ?></div>
                                <?php endif; ?>
                                <?php if ($conv['last_message']): ?>
                                    <div class="conv-last-msg-preview"><?= e(truncate($conv['last_message'], 35)) ?></div>
                                <?php endif; ?>
                            </div>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- B. Active Chat Panel -->
        <div class="chat-main-pane">
            <?php if (isset($activeConv) && $activeConv): 
                $otherName = (Session::userId() == $activeConv['seeker_id']) ? $activeConv['recruiter_name'] : $activeConv['seeker_name'];
            ?>
                <!-- Chat Window Header -->
                <div class="chat-pane-header">
                    <!-- Mobile Back Link -->
                    <a href="<?= url('/messages') ?>" class="mobile-back-btn">
                        <i class="fas fa-arrow-left"></i>
                    </a>
                    
                    <!-- User Avatar Details -->
                    <div class="chat-header-avatar">
                        <?= e(strtoupper(substr($otherName ?? '?', 0, 1))) ?>
                    </div>
                    <div>
                        <div class="chat-header-name"><?= e($otherName ?? '') ?></div>
                        <?php if ($activeConv['job_title']): ?>
                            <div class="chat-header-job"><i class="fas fa-briefcase"></i> <?= e($activeConv['job_title']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="nh-ml-auto nh-d-flex nh-ai-center nh-gap-8 nh-flex-wrap">
                        <?php
                        $isSeekerParticipant = ((int)Session::userId() === (int)($activeConv['seeker_id'] ?? 0));
                        $isConvArchived = $isSeekerParticipant ? !empty($activeConv['seeker_archived']) : !empty($activeConv['recruiter_archived']);
                        ?>
                        <form method="POST" action="<?= e(url('/messages/archive/' . (int)$activeConv['id'])) ?>" class="nh-m-0">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-ghost btn-sm nh-c-sec nh-fs-12 nh-br-20 nh-p-5-12 nh-b-border" title="<?= $isConvArchived ? 'Move back to Inbox' : 'Archive conversation' ?>">
                                <i class="fas fa-archive nh-c-primary"></i> <?= $isConvArchived ? 'Unarchive' : 'Archive' ?>
                            </button>
                        </form>
                        <form method="POST" action="<?= e(url('/messages/delete/' . (int)$activeConv['id'])) ?>" data-confirm="Delete this conversation from your inbox?" class="nh-m-0">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-ghost btn-sm nh-c-danger nh-fs-12 nh-br-20 nh-p-5-12 nh-b-border" title="Delete conversation">
                                <i class="fas fa-trash-alt"></i> Delete
                            </button>
                        </form>
                        <button type="button" class="btn btn-ghost btn-sm nh-c-muted nh-fs-12 nh-br-20 nh-p-5-12 nh-b-border" data-csp-click="openChatReportModal" title="Report suspicious messages, payment demands, or harassment">
                            <i class="fas fa-flag nh-c-danger"></i> Report Chat
                        </button>
                    </div>
                </div>

                <!-- Chat Messages Scroll View -->
                <div class="chat-messages-area" id="msgArea" data-conv-id="<?= (int)$activeConv['id'] ?>" data-self-id="<?= (int)Session::userId() ?>">
                    <?php $lastRenderedMsgId = 0; foreach ($messages as $msg): 
                        $isMe = ((int)$msg['sender_id'] === (int)Session::userId());
                        $msgId = (int)$msg['id'];
                        if ($msgId > $lastRenderedMsgId) $lastRenderedMsgId = $msgId;
                    ?>
                        <div class="msg-bubble-row <?= $isMe ? 'msg-sent' : 'msg-received' ?>" data-msg-id="<?= (int)$msgId ?>" id="msg-row-<?= (int)$msgId ?>">
                            <?php if (!$isMe): ?>
                                <div class="msg-bubble-avatar" title="<?= e($msg['full_name']) ?>">
                                    <?= e(strtoupper(substr($msg['full_name'], 0, 1))) ?>
                                </div>
                            <?php endif; ?>
                            <div class="msg-bubble-wrapper">
                                <div class="msg-bubble-content">
                                    <?= nl2br(e($msg['body'])) ?>
                                </div>
                                <div class="msg-bubble-time">
                                    <i class="far fa-clock"></i> <span class="msg-time-label"><?= timeAgo($msg['created_at']) ?></span>
                                    <?php if ($isMe): ?>
                                        <i class="fas <?= !empty($msg['is_read']) ? 'fa-check-double' : 'fa-check' ?> msg-read-tick" style="margin-left:4px; font-size:10px; color:<?= !empty($msg['is_read']) ? '#38bdf8' : 'var(--text-muted)' ?>" title="<?= !empty($msg['is_read']) ? 'Read' : 'Sent' ?>"></i>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Chat Send Message Input Area -->
                <div class="chat-input-bar">
                    <?php if (isset($isRecipientActive) && !$isRecipientActive): ?>
                        <div style="padding: 12px 16px; background: rgba(239, 68, 68, 0.08); border: 1px solid rgba(239, 68, 68, 0.2); border-radius: 8px; color: #dc2626; font-size: 13px; font-weight: 500; display: flex; align-items: center; gap: 8px;">
                            <i class="fas fa-exclamation-circle"></i> This user's account is currently inactive or suspended. New messages cannot be sent.
                        </div>
                    <?php else: ?>
                        <div id="chatLiveError" class="alert alert-error" style="display:none; margin-bottom:10px; padding:8px 12px; font-size:12.5px;"></div>
                        <form method="POST" action="<?= url('/messages/send') ?>" class="chat-input-form" id="chatInputForm">
                            <?= csrf_field() ?>
                            <input type="hidden" name="conversation_id" value="<?= (int)$activeConv['id'] ?>">
                            <textarea name="body" id="chatTextarea" class="form-control chat-textarea" rows="2" placeholder="Type a message..." aria-label="Message content" required data-csp-keydown="handleTextareaKeydown" data-csp-args='["__EVENT__"]'></textarea>
                            <button type="submit" id="chatSendBtn" class="btn btn-primary chat-send-btn" aria-label="Send message">
                                <i class="fas fa-paper-plane" aria-hidden="true"></i>
                            </button>
                        </form>
                        <div class="chat-hint-label">Enter or Ctrl + Enter to send • Real-time synced</div>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <!-- No Selected Conversation Layout -->
                <div class="chat-empty-state">
                    <div class="empty-state-bubble">
                        <i class="fas fa-comments"></i>
                    </div>
                    <h3>Start a Conversation</h3>
                    <p>Select an active contact or job application thread from the left sidebar to begin messaging.</p>
                </div>
            <?php endif; ?>
        </div>

    </div>
</div>

<!-- ============================================
     MESSAGES SPECIFIC STYLE SHEET
     ============================================ -->
<link rel="stylesheet" href="<?= asset('css/messages.css') ?>">

<!-- ============================================
     SIDEBAR CHAT LIVE SEARCH FILTERING & AUTO-SCROLL
     ============================================ -->
<script nonce="<?= cspNonce() ?>">
// Filter chat list items dynamically based on inputs (Debounced & Targeted DOM Updates)
var convFilterTimer = window.__nhMsgFilterTimer || null;
var lastConvFilter = '';
function filterConversations() {
    clearTimeout(convFilterTimer);
    convFilterTimer = window.__nhMsgFilterTimer = setTimeout(() => {
        const input = document.getElementById('conversationSearchInput');
        if (!input) return;
        const filter = input.value.toLowerCase().trim();
        if (filter === lastConvFilter) return;
        lastConvFilter = filter;
        const items = document.querySelectorAll('.conversation-list-item');
        
        items.forEach(item => {
            const name = item.getAttribute('data-name') || '';
            const job = item.getAttribute('data-job') || '';
            const isMatch = !filter || name.includes(filter) || job.includes(filter);
            const targetDisplay = isMatch ? 'flex' : 'none';
            if (item.style.display !== targetDisplay) {
                item.style.display = targetDisplay;
            }
        });
    }, 200);
}

// Check if Enter or Ctrl+Enter was typed to submit messages cleanly via AJAX
function handleTextareaKeydown(event) {
    if (event.key === 'Enter' && (!event.shiftKey || event.ctrlKey || event.metaKey)) {
        event.preventDefault();
        const form = document.getElementById('chatInputForm') || event.currentTarget.form;
        if (form) {
            form.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
        }
    }
}

(function initRealtimeMessaging() {
    const msgArea = document.getElementById('msgArea');
    const chatForm = document.getElementById('chatInputForm');
    const textarea = document.getElementById('chatTextarea');
    const sendBtn = document.getElementById('chatSendBtn');
    const errBox = document.getElementById('chatLiveError');
    const convListEl = document.getElementById('conversationsScrollList');

    const activeConvId = msgArea ? parseInt(msgArea.getAttribute('data-conv-id') || '0', 10) : 0;
    const selfId = msgArea ? parseInt(msgArea.getAttribute('data-self-id') || '0', 10) : <?= (int) Session::userId() ?>;

    let highestMsgId = 0;
    if (msgArea) {
        msgArea.querySelectorAll('.msg-bubble-row[data-msg-id]').forEach(el => {
            const id = parseInt(el.getAttribute('data-msg-id') || '0', 10);
            if (id > highestMsgId) highestMsgId = id;
        });
        msgArea.scrollTop = msgArea.scrollHeight;
    }

    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, m => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;' }[m]));
    const formatMsgBody = (text) => esc(text).replace(/\r\n|\n|\r/g, '<br>');
    const getCsrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || <?= safeJson(csrf_token()) ?>;

    function isNearBottom(el) {
        if (!el) return true;
        return (el.scrollHeight - el.scrollTop - el.clientHeight) < 160;
    }

    function appendMessageBubble(msg) {
        if (!msgArea || !msg) return null;
        const msgId = parseInt(msg.id || msg.message_id || '0', 10);
        if (msgId > 0 && document.getElementById('msg-row-' + msgId)) {
            return document.getElementById('msg-row-' + msgId);
        }
        const emptyPh = msgArea.querySelector('.chat-empty-state');
        if (emptyPh) emptyPh.remove();

        const shouldScroll = isNearBottom(msgArea) || parseInt(msg.sender_id, 10) === selfId;
        const isMe = parseInt(msg.sender_id, 10) === selfId;
        const row = document.createElement('div');
        row.className = 'msg-bubble-row ' + (isMe ? 'msg-sent' : 'msg-received') + ' live-card-highlight';
        if (msgId > 0) {
            row.id = 'msg-row-' + msgId;
            row.setAttribute('data-msg-id', String(msgId));
            if (msgId > highestMsgId) highestMsgId = msgId;
        }

        const senderName = msg.full_name || msg.sender_name || 'User';
        const initial = esc((senderName.charAt(0) || '?').toUpperCase());
        const isRead = Boolean(msg.is_read && parseInt(msg.is_read, 10) === 1);
        const tickHtml = isMe
            ? `<i class="fas ${msg.pending ? 'fa-clock' : (isRead ? 'fa-check-double' : 'fa-check')} msg-read-tick" style="margin-left:4px; font-size:10px; color:${isRead ? '#38bdf8' : 'var(--text-muted)'}" title="${msg.pending ? 'Sending' : (isRead ? 'Read' : 'Sent')}"></i>`
            : '';

        row.innerHTML = `
            ${!isMe ? `<div class="msg-bubble-avatar" title="${esc(senderName)}">${initial}</div>` : ''}
            <div class="msg-bubble-wrapper">
                <div class="msg-bubble-content">${formatMsgBody(msg.body || msg.full_body || '')}</div>
                <div class="msg-bubble-time">
                    <i class="far fa-clock"></i> <span class="msg-time-label">${esc(msg.time_ago || 'just now')}</span>
                    ${tickHtml}
                </div>
            </div>
        `;

        msgArea.appendChild(row);
        if (shouldScroll) {
            msgArea.scrollTop = msgArea.scrollHeight;
        }
        return row;
    }

    function updateReadTicks(readUpToId) {
        if (!msgArea || !readUpToId) return;
        msgArea.querySelectorAll('.msg-sent[data-msg-id]').forEach(row => {
            const id = parseInt(row.getAttribute('data-msg-id') || '0', 10);
            if (id > 0 && id <= readUpToId) {
                const tick = row.querySelector('.msg-read-tick');
                if (tick) {
                    tick.className = 'fas fa-check-double msg-read-tick';
                    tick.style.color = '#38bdf8';
                    tick.title = 'Read';
                }
            }
        });
    }

    function updateSidebarConversation(convId, previewText, incrementUnread) {
        if (!convListEl || !convId) return;
        const item = document.getElementById('conv-item-' + convId);
        if (!item) {
            refreshSidebarList();
            return;
        }

        let preview = item.querySelector('.conv-last-msg-preview');
        if (!preview) {
            preview = document.createElement('div');
            preview.className = 'conv-last-msg-preview';
            item.querySelector('.conv-details')?.appendChild(preview);
        }
        const trimmed = previewText.length > 35 ? previewText.slice(0, 35) + '...' : previewText;
        preview.textContent = trimmed;

        const detailsRow = item.querySelector('.conv-details > div:first-child');
        if (detailsRow) {
            let unreadEl = detailsRow.querySelector('.conv-unread-badge');
            if (incrementUnread && convId !== activeConvId) {
                if (!unreadEl) {
                    unreadEl = document.createElement('span');
                    unreadEl.className = 'conv-unread-badge';
                    unreadEl.textContent = '0';
                    detailsRow.appendChild(unreadEl);
                }
                unreadEl.textContent = String((parseInt(unreadEl.textContent || '0', 10) || 0) + 1);
            } else if (convId === activeConvId && unreadEl) {
                unreadEl.remove();
            }
        }

        if (convListEl.firstChild && convListEl.firstChild !== item) {
            convListEl.insertBefore(item, convListEl.firstChild);
        }
    }

    function refreshSidebarList() {
        if (!convListEl) return;
        fetch('<?= url('/messages') ?>', {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        })
        .then(r => r.json())
        .then(res => {
            if (!res || !res.success || !Array.isArray(res.conversations)) return;
            res.conversations.forEach(c => {
                if (!document.getElementById('conv-item-' + c.id)) {
                    const a = document.createElement('a');
                    a.href = '<?= url('/messages/') ?>' + parseInt(c.id, 10);
                    a.className = 'conversation-list-item' + (activeConvId === parseInt(c.id, 10) ? ' active' : '');
                    a.setAttribute('data-name', (c.other_name || '').toLowerCase());
                    a.setAttribute('data-job', (c.job_title || '').toLowerCase());
                    a.id = 'conv-item-' + parseInt(c.id, 10);
                    a.innerHTML = `
                        <div class="conv-avatar-wrapper">
                            <div class="conv-avatar-initials">${esc((c.other_name || '?').charAt(0).toUpperCase())}</div>
                            <span class="avatar-status-dot active"></span>
                        </div>
                        <div class="conv-details">
                            <div style="display:flex; justify-content:space-between; align-items:center; width:100%;">
                                <span class="conv-user-name">${esc(c.other_name)}</span>
                                ${parseInt(c.unread_count, 10) > 0 && parseInt(c.id, 10) !== activeConvId ? `<span class="conv-unread-badge">${parseInt(c.unread_count, 10)}</span>` : ''}
                            </div>
                            ${c.job_title ? `<div class="conv-job-title"><i class="fas fa-briefcase"></i> ${esc(c.job_title)}</div>` : ''}
                            ${c.last_message ? `<div class="conv-last-msg-preview">${esc(c.last_message.slice(0, 35))}</div>` : ''}
                        </div>
                    `;
                    convListEl.insertBefore(a, convListEl.firstChild);
                }
            });
            const chatsBadge = document.getElementById('activeChatsBadge');
            if (chatsBadge) chatsBadge.textContent = res.conversations.length + ' active chats';
        })
        .catch(() => {});
    }

    let isPollingActiveChat = false;
    let isSendingMessage = false;
    function pollActiveConversation() {
        if (!activeConvId || !msgArea || isPollingActiveChat || isSendingMessage || document.hidden) return;
        isPollingActiveChat = true;
        fetch('<?= url('/api/messages/' . (int)($activeConv['id'] ?? 0)) ?>?after_id=' + highestMsgId + '&mark_read=1', {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        })
        .then(r => r.json())
        .then(res => {
            if (!res || !res.success) return;
            let gotIncoming = false;
            if (Array.isArray(res.messages) && res.messages.length > 0) {
                res.messages.forEach(m => {
                    appendMessageBubble(m);
                    if (parseInt(m.sender_id, 10) !== selfId) {
                        gotIncoming = true;
                        updateSidebarConversation(activeConvId, m.body || '', false);
                    }
                });
            }
            if (res.read_up_to_id) {
                updateReadTicks(parseInt(res.read_up_to_id, 10));
            }
            if (gotIncoming && window.NexHireRealtime) {
                window.NexHireRealtime.notifyTabsSync();
            }
        })
        .catch(() => {})
        .finally(() => { isPollingActiveChat = false; });
    }

    if (chatForm && textarea && sendBtn) {
        chatForm.addEventListener('submit', async function(e) {
            e.preventDefault();
            if (isSendingMessage) return;
            const text = textarea.value.trim();
            if (!text) return;

            isSendingMessage = true;
            if (errBox) errBox.style.display = 'none';
            sendBtn.disabled = true;

            // Optimistic UI render like WhatsApp
            const tempBubble = appendMessageBubble({
                id: 0,
                sender_id: selfId,
                full_name: <?= safeJson(Session::get('user_name', 'Me')) ?>,
                body: text,
                time_ago: 'Sending...',
                pending: true
            });
            textarea.value = '';
            textarea.focus();

            try {
                const body = new URLSearchParams(new FormData(chatForm));
                body.set('body', text);
                const res = await fetch(chatForm.action, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': getCsrf()
                    },
                    body: body.toString(),
                    credentials: 'same-origin'
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    throw new Error(data.error || 'Failed to send message.');
                }

                const realId = parseInt(data.data?.id || '0', 10);
                if (tempBubble) {
                    const alreadyRendered = realId > 0 ? document.getElementById('msg-row-' + realId) : null;
                    if (alreadyRendered && alreadyRendered !== tempBubble) {
                        tempBubble.remove();
                    } else {
                        if (realId > 0) {
                            tempBubble.id = 'msg-row-' + realId;
                            tempBubble.setAttribute('data-msg-id', String(realId));
                            if (realId > highestMsgId) highestMsgId = realId;
                        }
                        const tLbl = tempBubble.querySelector('.msg-time-label');
                        if (tLbl) tLbl.textContent = 'just now';
                        const tick = tempBubble.querySelector('.msg-read-tick');
                        if (tick) {
                            tick.className = 'fas fa-check msg-read-tick';
                            tick.title = 'Sent';
                        }
                    }
                }
                updateSidebarConversation(activeConvId, text, false);
                if (window.NexHireRealtime) {
                    window.NexHireRealtime.notifyTabsSync();
                }
            } catch (err) {
                if (tempBubble) tempBubble.remove();
                textarea.value = text;
                if (errBox) {
                    errBox.textContent = (err && err.message) ? err.message : 'Unable to send message. Please try again.';
                    errBox.style.display = 'block';
                }
            } finally {
                isSendingMessage = false;
                sendBtn.disabled = false;
            }
        });
    }

    function onGlobalNewMessage(e) {
        const nm = e.detail;
        if (!nm) return;
        const msgConvId = parseInt(nm.conversation_id || '0', 10);
        if (activeConvId > 0 && msgConvId === activeConvId) {
            pollActiveConversation();
        } else {
            updateSidebarConversation(msgConvId, nm.full_body || nm.body || '', true);
        }
    }

    if (typeof window.registerTabListener === 'function') {
        window.registerTabListener(window, 'nexhire:new_message', onGlobalNewMessage);
    } else {
        window.addEventListener('nexhire:new_message', onGlobalNewMessage);
    }

    let chatPollTimer = null;
    if (activeConvId > 0) {
        chatPollTimer = setInterval(pollActiveConversation, 2500);
        if (typeof window.registerTabListener === 'function') {
            document.addEventListener('tab:unload', function cleanupChatTimer() {
                if (chatPollTimer) { clearInterval(chatPollTimer); chatPollTimer = null; }
            }, { once: true });
        }
    }
})();

function openChatReportModal() {
    const modal = document.getElementById('chatReportModal');
    if (modal) {
        modal.style.display = 'flex';
        modal.classList.add('active');
    }
}
function closeChatReportModal() {
    const modal = document.getElementById('chatReportModal');
    if (modal) {
        modal.classList.remove('active');
        modal.style.display = 'none';
    }
}
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeChatReportModal();
    }
});
function submitChatReport(e) {
    e.preventDefault();
    const btn = document.getElementById('btnSubmitChatReport');
    const err = document.getElementById('chatReportError');
    const succ = document.getElementById('chatReportSuccess');
    const form = document.getElementById('chatReportForm');

    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Submitting...';
    err.style.display = 'none';
    succ.style.display = 'none';

    const formData = new FormData(form);

    fetch('<?= url('/messages/report/' . (int)($activeConv['id'] ?? 0)) ?>', {
        method: 'POST',
        body: formData,
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(r => r.json())
    .then(data => {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-flag"></i> Submit Report';
        if (data.success) {
            succ.innerText = data.message || 'Report submitted successfully. Our trust & safety team will review this chat.';
            succ.style.display = 'block';
            setTimeout(closeChatReportModal, 2000);
        } else {
            err.innerText = data.error || 'Failed to submit report.';
            err.style.display = 'block';
        }
    })
    .catch(() => {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-flag"></i> Submit Report';
        err.innerText = 'Network error. Please try again.';
        err.style.display = 'block';
    });
}
if (window.NexHireActions) {
    window.NexHireActions.register({
        filterConversations: filterConversations,
        handleTextareaKeydown: handleTextareaKeydown,
        openChatReportModal: openChatReportModal,
        closeChatReportModal: closeChatReportModal,
        submitChatReport: submitChatReport
    });
}
</script>

<?php if (isset($activeConv) && $activeConv): ?>
<!-- Chat Report Modal -->
<div id="chatReportModal" class="modal-overlay" role="dialog" aria-modal="true" aria-label="Report Chat Conversation" style="display:none; position:fixed; z-index:var(--z-modal, 100000); left:0; top:0; width:100%; height:100%; background:rgba(0,0,0,0.6); backdrop-filter:blur(5px); align-items:center; justify-content:center" data-backdrop-hide="chatReportModal">
    <div class="nh-modal-panel nh-mw-480" style="background:var(--bg-card); border:1px solid var(--border-color); border-radius:16px; padding:28px; position:relative; box-shadow:0 20px 40px rgba(0,0,0,0.2);">
        <button type="button" data-csp-click="closeChatReportModal" style="position:absolute; top:16px; right:16px; background:none; border:none; color:var(--text-muted); font-size:20px; cursor:pointer" aria-label="Close">&times;</button>
        <h3 style="font-family:var(--font-heading); font-size:1.3rem; margin-bottom:8px; font-weight:800; color:var(--text-primary)"><i class="fas fa-flag nh-c-danger"></i> Report Chat Conversation</h3>
        <p class="nh-fs-13 nh-c-sec nh-mb-18">Please specify why you are reporting your conversation with <strong><?= e($otherName ?? 'this user') ?></strong>.</p>

        <div id="chatReportError" class="alert alert-error" style="display:none; margin-bottom:14px; padding:10px; font-size:13px;"></div>
        <div id="chatReportSuccess" class="alert alert-success" style="display:none; margin-bottom:14px; padding:10px; font-size:13px;"></div>

        <form id="chatReportForm" data-csp-submit="submitChatReport" data-csp-args='["__EVENT__"]'>
            <?= csrf_field() ?>
            <div class="form-group nh-mb-14">
                <label class="nh-fw-600 nh-fs-13 nh-mb-6 nh-d-block">Reason <span class="nh-c-danger">*</span></label>
                <select name="reason" id="chatReportReason" required class="form-control nh-w-100">
                    <option value="">Select a reason...</option>
                    <option value="money_demand">Demanding Upfront Payment, Training, or Laptop Fees</option>
                    <option value="harassment">Abusive, Inappropriate, or Harassing Messages</option>
                    <option value="spam">Spam / Advertising Unrelated Offers</option>
                    <option value="impersonation">Impersonation / Fake Recruiter</option>
                    <option value="other">Other Suspicious Request</option>
                </select>
            </div>
            <div class="form-group nh-mb-18">
                <label class="nh-fw-600 nh-fs-13 nh-mb-6 nh-d-block">Details</label>
                <textarea name="details" id="chatReportDetails" rows="3" class="form-control nh-w-100" placeholder="Describe the violation or message content..."></textarea>
            </div>
            <div class="nh-d-flex nh-jc-end nh-gap-10">
                <button type="button" class="btn btn-secondary" data-csp-click="closeChatReportModal">Cancel</button>
                <button type="submit" id="btnSubmitChatReport" class="btn btn-danger"><i class="fas fa-flag"></i> Submit Report</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
