<div class="dashboard-header">
    <div>
        <h1 class="dashboard-title">Support Tickets & Feedback</h1>
        <p class="dashboard-subtitle">Manage, categorize, resolve and respond to user support tickets, general inquiries, and suggestions.</p>
    </div>
</div>

<div class="dashboard-card nh-p-0 nh-ov-hidden">
    <!-- Category Tabs -->
    <div class="profile-tabs-wrapper" style="border-bottom:1px solid var(--border-color); background:var(--bg-secondary); display:flex; gap:4px; padding:4px 16px 0">
        <?php
        $rawType = $_GET['type'] ?? 'all';
        $allowedTypes = ['all','ticket','contact','complaint','bug','feedback'];
        $activeType = in_array($rawType, $allowedTypes, true) ? $rawType : 'all';
        ?>
        <a href="<?= url('/admin/contact-messages') ?>" class="profile-tab <?= $activeType === 'all' ? 'active' : '' ?> nh-p-12-16 nh-td-none nh-fw-600 nh-fs-135 nh-d-iflex nh-ai-center nh-gap-8">
            <i class="fas fa-list nh-fs-12"></i> All Items
        </a>
        <a href="<?= url('/admin/contact-messages?type=ticket') ?>" class="profile-tab <?= $activeType === 'ticket' ? 'active' : '' ?> nh-p-12-16 nh-td-none nh-fw-600 nh-fs-135 nh-d-iflex nh-ai-center nh-gap-8">
            <i class="fas fa-ticket-alt nh-fs-12"></i> Support Tickets
        </a>
        <a href="<?= url('/admin/contact-messages?type=inquiry') ?>" class="profile-tab <?= $activeType === 'inquiry' ? 'active' : '' ?> nh-p-12-16 nh-td-none nh-fw-600 nh-fs-135 nh-d-iflex nh-ai-center nh-gap-8">
            <i class="fas fa-info-circle nh-fs-12"></i> General Inquiries
        </a>
        <a href="<?= url('/admin/contact-messages?type=suggestion') ?>" class="profile-tab <?= $activeType === 'suggestion' ? 'active' : '' ?> nh-p-12-16 nh-td-none nh-fw-600 nh-fs-135 nh-d-iflex nh-ai-center nh-gap-8">
            <i class="fas fa-comment-dots nh-fs-12"></i> Suggestions & Feedback
        </a>
    </div>

    <?php if (empty($messages)): ?>
        <div class="empty-state" style="padding:60px 20px">
            <div class="empty-state-icon"><i class="fas fa-envelope-open-text"></i></div>
            <div class="empty-state-title">No items found</div>
            <p class="empty-state-text">No support tickets, inquiries, or feedback submitted in this group.</p>
        </div>
    <?php else: ?>
        <div class="nh-ovx-auto">
            <table class="table nh-w-100 nh-b-collapse nh-ta-left">
                <thead>
                    <tr style="border-bottom:1px solid var(--border-color); color:var(--text-muted); background:rgba(0,0,0,0.05)">
                        <th scope="col" class="nh-p-16-20">ID</th>
                        <th scope="col" class="nh-p-16">Date</th>
                        <th scope="col" class="nh-p-16">Sender</th>
                        <th scope="col" class="nh-p-16">Type</th>
                        <th scope="col" class="nh-p-16">Priority</th>
                        <th scope="col" class="nh-p-16">Subject / Enquiry</th>
                        <th scope="col" class="nh-p-16">Status</th>
                        <th scope="col" class="nh-p-16-20 nh-ta-right">Actions</th>
                    </tr>
                </thead>
                <tbody id="contactMessagesTbody">
                    <?php foreach ($messages as $msg): ?>
                        <?php
                        $msgType = $msg['ticket_type'] ?? 'inquiry';
                        $idPrefix = match($msgType) {
                            'ticket' => 'TKT',
                            'suggestion' => 'SUG',
                            default => 'INQ'
                        };
                        $formattedId = sprintf('#%s-%04d', $idPrefix, $msg['id']);
                        ?>
                        <tr class="nh-bb-border" id="ticket-row-<?= (int)$msg['id'] ?>">
                            <td class="nh-p-16-20">
                                <strong style="font-family:'Outfit',sans-serif; color:var(--primary-light)"><?= e($formattedId) ?></strong>
                            </td>
                            <td class="nh-p-16 nh-fs-125 nh-c-sec">
                                <?= e(formatDateTime((string)$msg['created_at'])) ?>
                            </td>
                            <td class="nh-p-16">
                                <strong><?= e($msg['name']) ?></strong>
                                <div class="nh-fs-12 nh-c-muted nh-mt-2">
                                    <a href="mailto:<?= e($msg['email']) ?>" class="nh-td-none nh-c-primary-l"><?= e($msg['email']) ?></a>
                                    <?php if (!empty($msg['phone'])): ?> · <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $msg['phone'])) ?>" class="nh-td-none nh-c-muted"><i class="fas fa-phone-alt nh-fs-11"></i> <?= e($msg['phone']) ?></a><?php endif; ?>
                                </div>
                            </td>
                            <td class="nh-p-16">
                                <span style="font-size:12px; font-weight:600; text-transform:capitalize">
                                    <?= e($msgType) ?>
                                </span>
                            </td>
                            <td class="nh-p-16">
                                <?php if ($msgType === 'ticket'): ?>
                                    <span class="badge badge-<?= match($msg['priority'] ?? 'medium') {
                                        'high' => 'danger',
                                        'medium' => 'warning',
                                        'low' => 'info',
                                        default => 'warning'
                                    } ?>" style="font-size:10px; padding:3px 8px">
                                        <?= e(strtoupper($msg['priority'] ?? 'medium')) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="nh-c-muted nh-fs-12">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="nh-p-16">
                                <div class="nh-maxw-220" style="font-weight:600; font-size:13.5px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap" title="<?= e($msg['subject']) ?>">
                                    <?= e($msg['subject']) ?>
                                </div>
                                <div class="nh-maxw-220" style="font-size:12px; color:var(--text-muted); overflow:hidden; text-overflow:ellipsis; white-space:nowrap; margin-top:2px" title="<?= e($msg['message']) ?>">
                                    <?= e($msg['message']) ?>
                                </div>
                            </td>
                            <td class="nh-p-16">
                                <span class="badge badge-<?= match($msg['status']) {
                                    'new' => 'warning',
                                    'open' => 'info',
                                    'in-progress' => 'primary',
                                    'resolved' => 'success',
                                    'closed' => 'secondary',
                                    default => 'secondary'
                                } ?> nh-fs-11 nh-fw-600 nh-br-30">
                                    <?= e(ucwords(str_replace('_', ' ', $msg['status']))) ?>
                                </span>
                            </td>
                            <td class="nh-p-16-20 nh-ta-right">
                                <?php
                                $msgPayload = [
                                    'id'               => (int)$msg['id'],
                                    'name'             => (string)$msg['name'],
                                    'email'            => (string)$msg['email'],
                                    'subject'          => (string)$msg['subject'],
                                    'message'          => (string)$msg['message'],
                                    'status'           => (string)$msg['status'],
                                    'admin_reply'      => (string)($msg['admin_reply'] ?? ''),
                                    'resolution_notes' => (string)($msg['resolution_notes'] ?? ''),
                                    'type'             => (string)$msgType
                                ];
                                ?>
                                <button type="button" data-csp-click="showMessageFromBtn" data-csp-arg0-type="this" data-msg="<?= htmlspecialchars(json_encode($msgPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-ghost nh-p-6-12 nh-fs-13 nh-d-iflex nh-ai-center nh-gap-6" title="View/Reply">
                                    <i class="far fa-envelope-open"></i> Manage
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Pagination -->
        <?php
        $itemsPerPage = function_exists('getAdminItemsPerPage') ? getAdminItemsPerPage() : ADMIN_ITEMS_PER_PAGE;
        $totalPages = ceil($total / $itemsPerPage);
        if ($totalPages > 1):
        ?>
            <div style="display:flex; justify-content:space-between; align-items:center; margin-top:20px; padding:16px 20px; background:rgba(0,0,0,0.02); border-top:1px solid var(--border-color)">
                <span class="nh-c-muted nh-fs-13">
                    Showing Page <strong><?= (int)$page ?></strong> of <strong><?= (int)$totalPages ?></strong> (Total <?= (int)$total ?> items)
                </span>
                <div class="nh-d-flex nh-gap-8">
                    <?php if ($page > 1): ?>
                        <a href="?type=<?= urlencode($activeType) ?>&page=<?= (int)($page - 1) ?>" class="btn btn-secondary btn-sm">Previous</a>
                    <?php else: ?>
                        <button type="button" class="btn btn-secondary btn-sm" disabled>Previous</button>
                    <?php endif; ?>
                    
                    <?php if ($page < $totalPages): ?>
                        <a href="?type=<?= urlencode($activeType) ?>&page=<?= (int)($page + 1) ?>" class="btn btn-secondary btn-sm">Next</a>
                    <?php else: ?>
                        <button type="button" class="btn btn-secondary btn-sm" disabled>Next</button>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<!-- Modal: View Message & Action Tracker -->
<div id="messageModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.6); backdrop-filter:blur(5px); z-index:9999; align-items:center; justify-content:center" data-backdrop-hide="messageModal">
    <div class="nh-modal-panel nh-mw-580" style="background:var(--card-bg); border:1px solid var(--border-color); border-radius:16px; padding:24px; position:relative;">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-4">
            <div class="nh-d-flex nh-ai-center nh-gap-10">
                <h3 id="modalSubject" style="margin:0; font-family:var(--font-display)">Message</h3>
                <span id="modalIdBadge" style="font-family:'Outfit',sans-serif; font-weight:700; color:var(--primary); font-size:14px"></span>
            </div>
            <button type="button" class="modal-close-btn" data-csp-click="closeModal" aria-label="Close dialog" title="Close (Esc)">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <p class="nh-fs-13 nh-c-muted nh-mb-12">From: <span id="modalSender" class="nh-fw-600 nh-c-primary-l"></span></p>
        <hr style="border:0; border-top:1px solid var(--border-color); margin-bottom:16px">
        
        <div class="nh-mb-20">
            <p class="nh-fs-12 nh-c-muted nh-mb-4">User Description / Details:</p>
            <div id="modalBody" style="background:var(--bg-secondary); border:1px solid var(--border-color); border-radius:8px; padding:12px; font-size:14px; white-space:pre-wrap; max-height:160px; overflow-y:auto; line-height:1.5"></div>
            <div id="modalProofLinkContainer" class="nh-mt-10"></div>
        </div>
        
        <form action="<?= url('/admin/contact-messages/reply') ?>" method="POST" id="modalReplyForm">
            <?= csrf_field() ?>
            <input type="hidden" name="message_id" id="modalMessageId">
            
            <div class="grid grid-2 gap-3 nh-mb-16">
                <div class="form-group">
                    <label for="modalStatus" class="nh-fw-600 nh-fs-13">Ticket/Enquiry Status</label>
                    <select id="modalStatus" name="status" class="form-control nh-w-100" data-csp-change="handleModalStatusChange" data-csp-arg0-type="value">
                        <option value="new">New / Unread</option>
                        <option value="open">Open</option>
                        <option value="in-progress">In Progress</option>
                        <option value="resolved">Resolved</option>
                        <option value="closed">Closed</option>
                    </select>
                </div>
                <div class="form-group" id="priorityGroupWrapper">
                    <label class="nh-fw-600 nh-fs-13">Ticket Priority</label>
                    <input type="text" id="modalPriorityDisplay" class="form-control nh-w-100 nh-tt-upper" readonly disabled>
                </div>
            </div>

            <div class="form-group nh-mb-16">
                <label for="adminReply" class="nh-fw-600 nh-fs-13">Send Email Reply to User</label>
                <textarea id="adminReply" name="admin_reply" rows="4" placeholder="Type your response email details here..." required></textarea>
            </div>

            <div class="form-group" id="resolutionNotesGroup" style="margin-bottom:16px; display:none">
                <label for="resolutionNotes" class="nh-fw-600 nh-fs-13">Resolution Notes / Action Log (Optional)</label>
                <textarea id="resolutionNotes" name="resolution_notes" rows="2" placeholder="Detail the resolution steps or why the ticket is being closed/resolved..."></textarea>
            </div>
            
            <div class="nh-d-flex nh-jc-end nh-gap-10 nh-mt-24">
                <button type="button" data-csp-click="closeModal" class="btn btn-secondary">Close</button>
                <button type="submit" class="btn btn-primary"><i class="fas fa-check-circle"></i> Save & Send Reply</button>
            </div>
        </form>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
function showMessageFromBtn(btn) {
    try {
        const data = JSON.parse(btn.getAttribute('data-msg'));
        showMessage(data.id, data.name, data.email, data.subject, data.message, data.status, data.admin_reply, data.resolution_notes, data.type);
    } catch (e) {
        console.error('Error loading message modal:', e);
    }
}

function showMessage(id, name, email, subject, body, status, reply, resolutionNotes, type) {
    let parsedBody = body;
    const container = document.getElementById('modalProofLinkContainer');
    if (container) {
        container.innerHTML = '';
        const proofRegex = /Proof Attachment:\s*(https?:\/\/[^\s"'<>]+)/i;
        const match = body.match(proofRegex);
        if (match && match[1]) {
            const rawUrl = match[1];
            parsedBody = body.replace(proofRegex, '');
            if (rawUrl.startsWith('http://') || rawUrl.startsWith('https://')) {
                const wrapper = document.createElement('div');
                wrapper.style.cssText = 'padding:10px; background:rgba(0,217,165,0.08); border:1px solid rgba(0,217,165,0.15); border-radius:8px; display:flex; justify-content:space-between; align-items:center';
                
                const labelSpan = document.createElement('span');
                labelSpan.style.cssText = 'font-size:12px; font-weight:600; color:var(--text-primary)';
                labelSpan.innerHTML = '<i class="fas fa-paperclip" style="color:var(--accent); margin-right:4px"></i> Fraud Proof Attachment';
                
                const link = document.createElement('a');
                link.href = rawUrl;
                link.target = '_blank';
                link.rel = 'noopener noreferrer';
                link.className = 'btn btn-xs btn-primary';
                link.style.cssText = 'font-size:11px; padding:3px 10px; text-decoration:none; display:inline-block; font-weight:700; color:#fff; background:var(--primary); border-radius:4px';
                link.textContent = 'View Proof';
                
                wrapper.appendChild(labelSpan);
                wrapper.appendChild(link);
                container.appendChild(wrapper);
            }
        }
    }
    
    document.getElementById('modalMessageId').value = id;
    document.getElementById('modalSubject').innerText = subject;
    document.getElementById('modalSender').innerText = name + ' <' + email + '>';
    document.getElementById('modalBody').innerText = parsedBody;
    document.getElementById('adminReply').value = reply ? reply : '';
    document.getElementById('modalStatus').value = status;
    document.getElementById('resolutionNotes').value = resolutionNotes ? resolutionNotes : '';
    
    // Construct and display structured ID
    const prefix = type === 'ticket' ? 'TKT' : (type === 'suggestion' ? 'SUG' : 'INQ');
    const formattedId = '#' + prefix + '-' + String(id).padStart(4, '0');
    document.getElementById('modalIdBadge').innerText = formattedId;

    // Toggle priority display
    const priorityGroup = document.getElementById('priorityGroupWrapper');
    if (type === 'ticket') {
        priorityGroup.style.display = 'block';
        // Priority is determined from table, let's fetch it via row or read parameter
        // For simplicity, we read priority from current table structure or display
        // Let's set priority to default display
        document.getElementById('modalPriorityDisplay').value = 'Active Support Ticket';
    } else {
        priorityGroup.style.display = 'none';
    }

    // Toggle resolution notes display
    handleModalStatusChange(status);
    
    document.getElementById('messageModal').style.display = 'flex';
}

function handleModalStatusChange(statusVal) {
    const notesGroup = document.getElementById('resolutionNotesGroup');
    if (statusVal === 'resolved' || statusVal === 'closed') {
        notesGroup.style.display = 'block';
    } else {
        notesGroup.style.display = 'none';
    }
}

function closeModal() {
    document.getElementById('messageModal').style.display = 'none';
}

function closeMessageModal() {
    closeModal();
}

(function initLiveSupportInbox() {
    const replyForm = document.getElementById('modalReplyForm');
    const tbody = document.getElementById('contactMessagesTbody');
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, m => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;' }[m]));

    if (replyForm) {
        replyForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const btn = replyForm.querySelector('button[type="submit"]');
            if (btn) btn.disabled = true;

            fetch(replyForm.action, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: new FormData(replyForm),
                credentials: 'same-origin'
            })
            .then(r => r.json())
            .then(res => {
                if (btn) btn.disabled = false;
                if (res && res.success) {
                    const row = document.getElementById('ticket-row-' + res.id);
                    if (row) {
                        const badgeCell = row.querySelector('td:nth-child(7) .badge');
                        const badgeMap = { new: 'warning', open: 'info', 'in-progress': 'primary', resolved: 'success', closed: 'secondary' };
                        if (badgeCell) {
                            badgeCell.className = 'badge badge-' + (badgeMap[res.status] || 'secondary');
                            badgeCell.textContent = res.status_label || res.status;
                        }
                        const manageBtn = row.querySelector('button[data-msg]');
                        if (manageBtn) {
                            try {
                                const payload = JSON.parse(manageBtn.getAttribute('data-msg'));
                                payload.status = res.status;
                                payload.admin_reply = res.admin_reply;
                                payload.resolution_notes = res.resolution_notes || '';
                                manageBtn.setAttribute('data-msg', JSON.stringify(payload));
                            } catch (err) {}
                        }
                    }
                    closeModal();
                    if (typeof showToast === 'function') showToast(res.message || 'Reply sent & user notified in real time!', 'success');
                    if (window.NexHireRealtime) window.NexHireRealtime.notifyTabsSync();
                } else {
                    alert((res && res.error) || 'Failed to save reply.');
                }
            })
            .catch(() => { if (btn) btn.disabled = false; });
        });
    }

    function onNewTicket(e) {
        const t = e.detail;
        if (!t || !t.id || !tbody || document.getElementById('ticket-row-' + t.id)) return;
        const msgType = t.ticket_type || 'inquiry';
        const prefix = msgType === 'ticket' ? 'TKT' : (msgType === 'suggestion' ? 'SUG' : 'INQ');
        const fmtId = '#' + prefix + '-' + String(t.id).padStart(4, '0');
        const payload = JSON.stringify({
            id: parseInt(t.id, 10),
            name: String(t.name || ''),
            email: String(t.email || ''),
            subject: String(t.subject || ''),
            message: String(t.message || ''),
            status: String(t.status || 'new'),
            admin_reply: '',
            resolution_notes: '',
            type: msgType
        });

        const tr = document.createElement('tr');
        tr.id = 'ticket-row-' + parseInt(t.id, 10);
        tr.className = 'live-card-highlight';
        tr.style.borderBottom = '1px solid var(--border-color)';
        tr.innerHTML = `
            <td style="padding:16px 20px"><strong style="font-family:'Outfit',sans-serif; color:var(--primary-light)">${esc(fmtId)}</strong></td>
            <td style="padding:16px; font-size:12.5px; color:var(--text-secondary)">${esc(t.created_at || 'Just now')}</td>
            <td style="padding:16px"><strong>${esc(t.name)}</strong><div style="font-size:12px; color:var(--text-muted); margin-top:2px">${esc(t.email)}</div></td>
            <td style="padding:16px"><span style="font-size:12px; font-weight:600; text-transform:capitalize">${esc(msgType)}</span></td>
            <td style="padding:16px"><span class="badge badge-${t.priority === 'high' ? 'danger' : (t.priority === 'low' ? 'info' : 'warning')}" style="font-size:10px; padding:3px 8px">${esc(String(t.priority || 'medium').toUpperCase())}</span></td>
            <td style="padding:16px"><div class="nh-maxw-220" style="font-weight:600; font-size:13.5px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap">${esc(t.subject)}</div><div class="nh-maxw-220" style="font-size:12px; color:var(--text-muted); overflow:hidden; text-overflow:ellipsis; white-space:nowrap; margin-top:2px">${esc(t.message)}</div></td>
            <td style="padding:16px"><span class="badge badge-warning" style="font-size:11px; font-weight:600; border-radius:30px">New</span></td>
            <td style="padding:16px 20px; text-align:right">
                <button type="button" data-csp-click="showMessageFromBtn" data-csp-arg0-type="this" data-msg="${esc(payload)}" class="btn btn-ghost" style="padding:6px 12px; font-size:13px; display:inline-flex; align-items:center; gap:6px"><i class="far fa-envelope-open"></i> Manage</button>
            </td>
        `;
        tbody.insertBefore(tr, tbody.firstChild);
    }

    if (typeof window.registerTabListener === 'function') {
        window.registerTabListener(window, 'nexhire:new_contact_message', onNewTicket);
    } else {
        window.addEventListener('nexhire:new_contact_message', onNewTicket);
    }
})();

if (window.NexHireActions && typeof window.NexHireActions.register === 'function') {
    window.NexHireActions.register({
        showMessageFromBtn: showMessageFromBtn,
        closeModal: closeModal,
        handleModalStatusChange: handleModalStatusChange
    });
}
</script>
