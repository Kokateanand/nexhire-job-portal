<style nonce="<?= cspNonce() ?>">
.nh-support-card {
    background: var(--glass-bg, var(--bg-card));
    border: var(--glass-border, 1px solid var(--border-color));
    border-radius: var(--radius-xl, 16px);
    overflow: hidden;
    box-shadow: var(--shadow-sm, 0 2px 10px rgba(15, 23, 42, 0.04));
}
.nh-support-tabs {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 12px 16px;
    border-bottom: 1px solid var(--border-color);
    background: var(--bg-secondary);
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: none;
}
.nh-support-tabs::-webkit-scrollbar { display: none; }
.nh-support-tab {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 9px 14px;
    border-radius: 10px;
    font-size: 13.5px;
    font-weight: 600;
    color: var(--text-secondary);
    text-decoration: none;
    white-space: nowrap;
    flex-shrink: 0;
    border: 1px solid transparent;
    transition: background-color 0.18s ease, color 0.18s ease, border-color 0.18s ease;
}
.nh-support-tab:hover {
    background: rgba(108, 99, 255, 0.08);
    color: var(--primary);
}
.nh-support-tab.active {
    background: var(--bg-card, #ffffff);
    color: var(--primary);
    border-color: rgba(108, 99, 255, 0.25);
    box-shadow: 0 2px 6px rgba(15, 23, 42, 0.05);
}
.nh-support-table {
    width: 100%;
    table-layout: fixed;
    border-collapse: collapse;
    text-align: left;
}
@media (min-width: 769px) and (max-width: 960px) {
    .nh-support-table {
        min-width: 860px;
    }
}
.nh-support-table thead th {
    padding: 13px 10px;
    font-size: 11.5px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.45px;
    color: var(--text-muted);
    background: rgba(15, 23, 42, 0.025);
    border-bottom: 1px solid var(--border-color);
    white-space: nowrap;
}
.nh-support-table thead th:first-child,
.nh-support-table tbody td:first-child {
    padding-left: 18px;
}
.nh-support-table thead th:last-child,
.nh-support-table tbody td:last-child {
    padding-right: 18px;
}
.nh-support-table tbody td {
    padding: 14px 10px;
    vertical-align: middle;
    border-bottom: 1px solid var(--border-color);
}
.nh-support-table tbody tr:last-child td {
    border-bottom: none;
}
.nh-support-id {
    font-family: var(--font-heading);
    font-weight: 700;
    font-size: 13.5px;
    color: var(--primary);
    white-space: nowrap;
}
.nh-support-date-main {
    font-size: 12.5px;
    font-weight: 600;
    color: var(--text-secondary);
    white-space: nowrap;
}
.nh-support-date-time {
    font-size: 11.5px;
    color: var(--text-muted);
    margin-top: 2px;
    white-space: nowrap;
}
.nh-support-sender-name {
    font-weight: 600;
    font-size: 13.5px;
    color: var(--text-primary);
    overflow-wrap: anywhere;
}
.nh-support-sender-meta {
    font-size: 12px;
    color: var(--text-muted);
    margin-top: 2px;
    line-height: 1.4;
    min-width: 0;
}
.nh-support-sender-email {
    display: block;
    max-width: 100%;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.nh-support-subj-title {
    font-weight: 600;
    font-size: 13.5px;
    color: var(--text-primary);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.nh-support-subj-preview {
    font-size: 12px;
    color: var(--text-muted);
    margin-top: 2px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.nh-support-type-pill {
    display: inline-block;
    padding: 3px 9px;
    border-radius: 999px;
    font-size: 11.5px;
    font-weight: 600;
    text-transform: capitalize;
    background: rgba(100, 116, 139, 0.1);
    color: var(--text-secondary);
    white-space: nowrap;
}
.nh-support-table .nh-support-manage-btn {
    padding: 6px 11px;
    font-size: 12.5px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    flex-wrap: nowrap;
    white-space: nowrap;
    border: 1px solid var(--border-color);
    border-radius: 8px;
}
.nh-support-pagination {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    padding: 16px 18px;
    background: rgba(0, 0, 0, 0.02);
    border-top: 1px solid var(--border-color);
}
@media (max-width: 768px) {
    .dashboard-card.nh-support-card {
        padding: 0 !important;
    }
    .nh-support-tab {
        min-height: 44px;
    }
    .nh-support-table,
    .nh-support-table colgroup {
        display: block;
        min-width: 0 !important;
        width: 100% !important;
        table-layout: auto;
    }
    .nh-support-table colgroup {
        display: none;
    }
    .nh-support-table thead th:first-child,
    .nh-support-table tbody td:first-child,
    .nh-support-table thead th:last-child,
    .nh-support-table tbody td:last-child {
        padding-left: 0;
        padding-right: 0;
    }
    .nh-support-table tbody {
        padding: 12px;
        display: block;
    }
    .nh-support-table.table-stacked td {
        gap: 12px;
    }
    .nh-support-val {
        text-align: right;
        min-width: 0;
        max-width: 64%;
    }
    .nh-support-sender-email,
    .nh-support-subj-title,
    .nh-support-subj-preview {
        white-space: normal;
        overflow: visible;
        text-overflow: clip;
        overflow-wrap: anywhere;
    }
    .nh-support-manage-btn {
        min-height: 44px;
        padding: 8px 14px;
    }
}
</style>

<div class="dashboard-header">
    <div>
        <h1 class="dashboard-title">Support Tickets &amp; Feedback</h1>
        <p class="dashboard-subtitle">Manage, categorize, resolve and respond to user support tickets, general inquiries, and suggestions.</p>
    </div>
</div>

<div class="dashboard-card nh-p-0 nh-support-card">
    <!-- Category Tabs -->
    <nav class="nh-support-tabs" aria-label="Support message categories">
        <?php
        $rawType = (string)($_GET['type'] ?? 'all');
        $allowedTypes = ['all', 'ticket', 'inquiry', 'suggestion'];
        $activeType = in_array($rawType, $allowedTypes, true) ? $rawType : 'all';
        ?>
        <a href="<?= url('/admin/contact-messages') ?>" class="nh-support-tab <?= $activeType === 'all' ? 'active' : '' ?>" <?= $activeType === 'all' ? 'aria-current="page"' : '' ?>>
            <i class="fas fa-list nh-fs-12" aria-hidden="true"></i> All Items
        </a>
        <a href="<?= url('/admin/contact-messages?type=ticket') ?>" class="nh-support-tab <?= $activeType === 'ticket' ? 'active' : '' ?>" <?= $activeType === 'ticket' ? 'aria-current="page"' : '' ?>>
            <i class="fas fa-ticket-alt nh-fs-12" aria-hidden="true"></i> Support Tickets
        </a>
        <a href="<?= url('/admin/contact-messages?type=inquiry') ?>" class="nh-support-tab <?= $activeType === 'inquiry' ? 'active' : '' ?>" <?= $activeType === 'inquiry' ? 'aria-current="page"' : '' ?>>
            <i class="fas fa-info-circle nh-fs-12" aria-hidden="true"></i> General Inquiries
        </a>
        <a href="<?= url('/admin/contact-messages?type=suggestion') ?>" class="nh-support-tab <?= $activeType === 'suggestion' ? 'active' : '' ?>" <?= $activeType === 'suggestion' ? 'aria-current="page"' : '' ?>>
            <i class="fas fa-comment-dots nh-fs-12" aria-hidden="true"></i> Suggestions &amp; Feedback
        </a>
    </nav>

    <?php if (empty($messages)): ?>
        <div class="empty-state" style="padding:60px 20px">
            <div class="empty-state-icon"><i class="fas fa-envelope-open-text"></i></div>
            <div class="empty-state-title">No items found</div>
            <p class="empty-state-text">No support tickets, inquiries, or feedback submitted in this group.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive" style="margin-bottom:0">
            <table class="table table-stacked nh-support-table">
                <colgroup>
                    <col style="width:10%">
                    <col style="width:12%">
                    <col style="width:20%">
                    <col style="width:9%">
                    <col style="width:8%">
                    <col style="width:20%">
                    <col style="width:10%">
                    <col style="width:11%">
                </colgroup>
                <thead>
                    <tr>
                        <th scope="col">ID</th>
                        <th scope="col">Date</th>
                        <th scope="col">Sender</th>
                        <th scope="col">Type</th>
                        <th scope="col">Priority</th>
                        <th scope="col">Subject / Enquiry</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="nh-ta-right">Actions</th>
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
                        $ts = strtotime((string)$msg['created_at']);
                        $datePart = $ts ? date('d M Y', $ts) : formatDateTime((string)$msg['created_at']);
                        $timePart = $ts ? date('h:i A', $ts) : '';
                        ?>
                        <tr id="ticket-row-<?= (int)$msg['id'] ?>">
                            <td data-label="ID">
                                <span class="nh-support-id"><?= e($formattedId) ?></span>
                            </td>
                            <td data-label="Date">
                                <div class="nh-support-val">
                                    <div class="nh-support-date-main"><?= e($datePart) ?></div>
                                    <?php if ($timePart !== ''): ?>
                                    <div class="nh-support-date-time"><?= e($timePart) ?></div>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td data-label="Sender">
                                <div class="nh-support-val">
                                    <div class="nh-support-sender-name"><?= e($msg['name']) ?></div>
                                    <div class="nh-support-sender-meta">
                                        <a href="mailto:<?= e($msg['email']) ?>" class="nh-td-none nh-c-primary-l nh-support-sender-email" title="<?= e($msg['email']) ?>"><?= e($msg['email']) ?></a>
                                        <?php if (!empty($msg['phone'])): ?>
                                            <div><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $msg['phone'])) ?>" class="nh-td-none nh-c-muted"><i class="fas fa-phone-alt nh-fs-11" aria-hidden="true"></i> <?= e($msg['phone']) ?></a></div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td data-label="Type">
                                <span class="nh-support-type-pill"><?= e($msgType) ?></span>
                            </td>
                            <td data-label="Priority">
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
                                    <span class="nh-c-muted nh-fs-12">&mdash;</span>
                                <?php endif; ?>
                            </td>
                            <td data-label="Subject / Enquiry">
                                <div class="nh-support-val">
                                    <div class="nh-support-subj-title" title="<?= e($msg['subject']) ?>">
                                        <?= e($msg['subject']) ?>
                                    </div>
                                    <div class="nh-support-subj-preview" title="<?= e($msg['message']) ?>">
                                        <?= e($msg['message']) ?>
                                    </div>
                                </div>
                            </td>
                            <td data-label="Status">
                                <span class="badge badge-<?= match($msg['status']) {
                                    'new' => 'warning',
                                    'open' => 'info',
                                    'in-progress' => 'primary',
                                    'resolved' => 'success',
                                    'closed' => 'secondary',
                                    default => 'secondary'
                                } ?> nh-fs-11 nh-fw-600 nh-br-30 nh-ws-nowrap">
                                    <?= e(ucwords(str_replace('_', ' ', $msg['status']))) ?>
                                </span>
                            </td>
                            <td data-label="Actions" class="nh-ta-right">
                                <?php
                                $msgPayload = [
                                    'id'               => (int)$msg['id'],
                                    'name'             => (string)$msg['name'],
                                    'email'            => (string)$msg['email'],
                                    'subject'          => (string)$msg['subject'],
                                    'message'          => (string)$msg['message'],
                                    'status'           => (string)$msg['status'],
                                    'priority'         => (string)($msg['priority'] ?? 'medium'),
                                    'admin_reply'      => (string)($msg['admin_reply'] ?? ''),
                                    'resolution_notes' => (string)($msg['resolution_notes'] ?? ''),
                                    'type'             => (string)$msgType
                                ];
                                ?>
                                <button type="button" data-csp-click="showMessageFromBtn" data-csp-arg0-type="this" data-msg="<?= htmlspecialchars(json_encode($msgPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-ghost nh-support-manage-btn" title="View/Reply">
                                    <i class="far fa-envelope-open" aria-hidden="true"></i> Manage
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
            <div class="nh-support-pagination">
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
<div id="messageModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.6); backdrop-filter:blur(5px); z-index:9999; align-items:center; justify-content:center; padding:16px; overflow-y:auto" role="dialog" aria-modal="true" aria-labelledby="modalSubject" data-backdrop-hide="messageModal">
    <div class="nh-modal-panel nh-mw-580" style="background:var(--card-bg); border:1px solid var(--border-color); border-radius:16px; padding:24px; position:relative;">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-4">
            <div class="nh-d-flex nh-ai-center nh-gap-10">
                <h3 id="modalSubject" style="margin:0; font-family:var(--font-display)">Message</h3>
                <span id="modalIdBadge" style="font-family:var(--font-heading); font-weight:700; color:var(--primary); font-size:14px"></span>
            </div>
            <button type="button" class="modal-close-btn nh-modal-close-44" data-csp-click="closeModal" aria-label="Close dialog" title="Close (Esc)">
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
                    <label for="modalPriorityDisplay" class="nh-fw-600 nh-fs-13">Ticket Priority</label>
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
(function() {
var bindTab = typeof window.registerTabListener === 'function'
    ? window.registerTabListener
    : function(target, evt, fn, opts) { target.addEventListener(evt, fn, opts); };

function showMessageFromBtn(btn) {
    try {
        const data = JSON.parse(btn.getAttribute('data-msg'));
        showMessage(data.id, data.name, data.email, data.subject, data.message, data.status, data.admin_reply, data.resolution_notes, data.type, data.priority);
    } catch (e) {
        console.error('Error loading message modal:', e);
    }
}

function showMessage(id, name, email, subject, body, status, reply, resolutionNotes, type, priority) {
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
        document.getElementById('modalPriorityDisplay').value = String(priority || 'medium').toUpperCase();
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
            const metaCsrf = document.querySelector('meta[name="csrf-token"]');
            const csrfInp = replyForm.querySelector('input[name="_csrf_token"]');
            if (metaCsrf && metaCsrf.getAttribute('content') && csrfInp) {
                csrfInp.value = metaCsrf.getAttribute('content');
            }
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
                            badgeCell.className = 'badge badge-' + (badgeMap[res.status] || 'secondary') + ' nh-fs-11 nh-fw-600 nh-br-30 nh-ws-nowrap';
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
                    if (typeof showToast === 'function') showToast((res && res.error) || 'Failed to save reply.', 'error');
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
            priority: String(t.priority || 'medium'),
            admin_reply: '',
            resolution_notes: '',
            type: msgType
        });

        const tr = document.createElement('tr');
        tr.id = 'ticket-row-' + parseInt(t.id, 10);
        tr.className = 'live-card-highlight';
        const prioBadge = msgType === 'ticket'
            ? `<span class="badge badge-${t.priority === 'high' ? 'danger' : (t.priority === 'low' ? 'info' : 'warning')}" style="font-size:10px; padding:3px 8px">${esc(String(t.priority || 'medium').toUpperCase())}</span>`
            : `<span class="nh-c-muted nh-fs-12">&mdash;</span>`;
        tr.innerHTML = `
            <td data-label="ID"><span class="nh-support-id">${esc(fmtId)}</span></td>
            <td data-label="Date"><div class="nh-support-val"><div class="nh-support-date-main">${esc(t.created_at || 'Just now')}</div></div></td>
            <td data-label="Sender"><div class="nh-support-val"><div class="nh-support-sender-name">${esc(t.name)}</div><div class="nh-support-sender-meta"><span class="nh-support-sender-email" title="${esc(t.email)}">${esc(t.email)}</span></div></div></td>
            <td data-label="Type"><span class="nh-support-type-pill">${esc(msgType)}</span></td>
            <td data-label="Priority">${prioBadge}</td>
            <td data-label="Subject / Enquiry"><div class="nh-support-val"><div class="nh-support-subj-title">${esc(t.subject)}</div><div class="nh-support-subj-preview">${esc(t.message)}</div></div></td>
            <td data-label="Status"><span class="badge badge-warning nh-fs-11 nh-fw-600 nh-br-30 nh-ws-nowrap">New</span></td>
            <td data-label="Actions" class="nh-ta-right">
                <button type="button" data-csp-click="showMessageFromBtn" data-csp-arg0-type="this" data-msg="${esc(payload)}" class="btn btn-ghost nh-support-manage-btn" title="View/Reply"><i class="far fa-envelope-open" aria-hidden="true"></i> Manage</button>
            </td>
        `;
        tbody.insertBefore(tr, tbody.firstChild);
    }

    bindTab(window, 'nexhire:new_contact_message', onNewTicket);
})();

bindTab(document, 'keydown', function(ev) {
    if (ev.key === 'Escape') {
        closeModal();
    }
});

if (window.NexHireActions && typeof window.NexHireActions.register === 'function') {
    window.NexHireActions.register({
        showMessageFromBtn: showMessageFromBtn,
        closeModal: closeModal,
        handleModalStatusChange: handleModalStatusChange
    });
}
})();
</script>
