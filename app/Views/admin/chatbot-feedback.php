<div class="dashboard-header">
    <div>
        <h1 class="dashboard-title">AI Chatbot Feedback Logs</h1>
        <p class="dashboard-subtitle">Review helpfulness ratings, queries, and conversational logs from the AI Assistant chatbot.</p>
    </div>
</div>

<!-- Stats counters -->
<div class="stats-grid mb-3">
    <div class="stat-card primary">
        <div class="stat-card-icon"><i class="fas fa-comments"></i></div>
        <div class="stat-card-value"><?= (int)$totalFeedback ?></div>
        <div class="stat-card-label">Total Rated Queries</div>
    </div>
    <div class="stat-card success">
        <div class="stat-card-icon"><i class="fas fa-thumbs-up"></i></div>
        <div class="stat-card-value"><?= (int)$totalLikes ?></div>
        <div class="stat-card-label">Helpful Responses</div>
    </div>
    <div class="stat-card error">
        <div class="stat-card-icon"><i class="fas fa-thumbs-down"></i></div>
        <div class="stat-card-value"><?= (int)$totalDislikes ?></div>
        <div class="stat-card-label">Unhelpful Responses</div>
    </div>
</div>

<!-- Filter tabs -->
<div class="dashboard-card mb-3" style="padding: 12px 20px;">
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-12">
        <div class="nh-d-flex nh-gap-10 nh-flex-wrap">
            <a href="?rating=" class="btn <?= empty($ratingFilter) ? 'btn-primary' : 'btn-secondary' ?> btn-sm">
                All Logs
            </a>
            <a href="?rating=like" class="btn <?= $ratingFilter === 'like' ? 'btn-primary' : 'btn-secondary' ?> btn-sm">
                <i class="fas fa-thumbs-up"></i> Helpful Only
            </a>
            <a href="?rating=dislike" class="btn <?= $ratingFilter === 'dislike' ? 'btn-primary' : 'btn-secondary' ?> btn-sm">
                <i class="fas fa-thumbs-down"></i> Unhelpful Only
            </a>
        </div>
        <span class="nh-fs-13 nh-c-muted">
            Showing <?= count($feedback) ?> of <?= (int)$total ?> records
        </span>
    </div>
</div>

<!-- Logs list -->
<div class="dashboard-card">
    <?php if (empty($feedback)): ?>
        <div class="empty-state" style="padding:60px 20px">
            <div class="empty-state-icon"><i class="fas fa-comment-slash"></i></div>
            <div class="empty-state-title">No feedback logged</div>
            <p class="empty-state-text">User feedback and ratings for the AI Assistant will appear here.</p>
        </div>
    <?php else: ?>
        <div class="nh-ovx-auto">
            <table class="table nh-w-100 nh-b-collapse nh-ta-left">
                <thead>
                    <tr class="nh-bb-border nh-c-muted">
                        <th scope="col" class="nh-p-16 nh-col-140">Date</th>
                        <th scope="col" class="nh-p-16 nh-col-200">User Info</th>
                        <th scope="col" class="nh-p-16">User Query</th>
                        <th scope="col" class="nh-p-16 nh-col-120">Helpfulness</th>
                        <th scope="col" class="nh-p-16 nh-ta-right nh-col-120">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($feedback as $f): ?>
                        <tr class="nh-bb-border">
                            <td class="nh-p-16 nh-fs-13 nh-c-muted">
                                <?= e(formatDateTime((string)$f['created_at'])) ?>
                            </td>
                            <td class="nh-p-16">
                                <?php if (!empty($f['user_id'])): ?>
                                    <strong><?= e($f['full_name']) ?></strong>
                                    <div class="nh-fs-11 nh-c-muted nh-mt-2">
                                        <a href="mailto:<?= e($f['email']) ?>" class="nh-c-primary-l nh-td-none"><?= e($f['email']) ?></a> · <span style="text-transform:capitalize"><?= e($f['role']) ?></span>
                                    </div>
                                <?php else: ?>
                                    <strong class="nh-c-muted">Guest User</strong>
                                    <div class="nh-fs-11 nh-c-muted nh-mt-2">
                                        IP: <?= e($f['ip_address'] ?? 'Unknown') ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="nh-p-16 nh-fs-13">
                                <div class="nh-maxw-350" style="overflow:hidden; text-overflow:ellipsis; white-space:nowrap; font-weight:600">
                                    <?= e($f['user_message']) ?>
                                </div>
                                <div class="nh-maxw-350" style="overflow:hidden; text-overflow:ellipsis; white-space:nowrap; color:var(--text-muted); margin-top:4px; font-size:12px">
                                    <?= e(cleanSnippet($f['bot_reply'], 100)) ?>
                                </div>
                            </td>
                            <td class="nh-p-16">
                                <?php if ($f['rating'] === 'like'): ?>
                                    <span class="badge success nh-fs-11"><i class="fas fa-thumbs-up"></i> Helpful</span>
                                <?php else: ?>
                                    <span class="badge error nh-fs-11"><i class="fas fa-thumbs-down"></i> Unhelpful</span>
                                <?php endif; ?>
                            </td>
                            <td class="nh-p-16 nh-ta-right">
                                <div class="nh-d-iflex nh-gap-8">
                                    <button type="button" 
                                            class="btn btn-ghost btn-sm js-view-chat-btn" 
                                            data-id="<?= (int)$f['id'] ?>"
                                            data-rating="<?= e($f['rating']) ?>"
                                            data-user="<?= e($f['user_message']) ?>"
                                            data-reply="<?= e($f['bot_reply']) ?>"
                                            title="View Conversation" 
                                            style="padding:6px 10px">
                                        <i class="fas fa-eye"></i> View
                                    </button>
                                    <form action="<?= e(url('/admin/chatbot-feedback/delete/' . $f['id'])) ?>" method="POST" data-confirm="Are you sure you want to delete this log?" class="nh-m-0">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-ghost btn-sm" title="Delete Log" style="padding:6px 10px; color:var(--danger)" aria-label="Delete Log">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-mt-20 nh-p-16">
                <span class="nh-c-muted nh-fs-14">
                    Page <?= (int)$page ?> of <?= (int)$totalPages ?>
                </span>
                <div class="nh-d-flex nh-gap-8">
                    <?php if ($page > 1): ?>
                        <a href="?rating=<?= e($ratingFilter) ?>&page=<?= (int)($page - 1) ?>" class="btn btn-secondary btn-sm">Previous</a>
                    <?php else: ?>
                        <button type="button" class="btn btn-secondary btn-sm" disabled>Previous</button>
                    <?php endif; ?>
                    
                    <?php if ($page < $totalPages): ?>
                        <a href="?rating=<?= e($ratingFilter) ?>&page=<?= (int)($page + 1) ?>" class="btn btn-secondary btn-sm">Next</a>
                    <?php else: ?>
                        <button type="button" class="btn btn-secondary btn-sm" disabled>Next</button>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<!-- Modal: View Transcript Details -->
<div id="transcriptModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.6); backdrop-filter:blur(5px); z-index:9999; align-items:center; justify-content:center" role="dialog" aria-modal="true" aria-labelledby="transcriptModalTitle" data-backdrop-hide="transcriptModal">
    <div class="nh-modal-panel nh-mw-600" style="background:var(--card-bg); border:1px solid var(--border-color); border-radius:16px; padding:24px; position:relative;">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-4">
            <h3 id="transcriptModalTitle" style="margin:0; font-family:var(--font-display)">AI Chat Log Details</h3>
            <button type="button" class="modal-close-btn nh-modal-close-44" data-csp-click="closeTranscriptModal" aria-label="Close dialog" title="Close (Esc)">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <p class="nh-fs-13 nh-c-muted nh-mb-12">Full transcript and chatbot helpfulness rating.</p>
        <hr style="border:0; border-top:1px solid var(--border-color); margin-bottom:16px">
        
        <div class="nh-mb-16">
            <label class="nh-fs-11 nh-c-muted nh-tt-upper nh-fw-700 nh-d-block nh-mb-6">User Query:</label>
            <div id="modalUserMsg" style="background:var(--bg-secondary); border:1px solid var(--border-color); border-radius:8px; padding:12px; font-size:14px; font-weight:600; white-space:pre-wrap; max-height:100px; overflow-y:auto"></div>
        </div>
        
        <div class="nh-mb-16">
            <label class="nh-fs-11 nh-c-muted nh-tt-upper nh-fw-700 nh-d-block nh-mb-6">AI Assistant Reply:</label>
            <div id="modalBotReply" style="background:var(--bg-secondary); border:1px solid var(--border-color); border-radius:8px; padding:14px; font-size:14px; line-height:1.5; max-height:220px; overflow-y:auto"></div>
        </div>
        
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mt-24">
            <div>
                <span id="modalRatingBadge"></span>
            </div>
            <button type="button" data-csp-click="closeTranscriptModal" class="btn btn-secondary">Close Details</button>
        </div>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
(function() {
    var bindTab = typeof window.registerTabListener === 'function'
        ? window.registerTabListener
        : function(target, evt, fn, opts) { target.addEventListener(evt, fn, opts); };

    function viewChatLog(id, userMsg, botReply, rating) {
        document.getElementById('modalUserMsg').innerText = userMsg || '';
        document.getElementById('modalBotReply').innerText = (typeof botReply === 'string') ? botReply : '';

        var badge = document.getElementById('modalRatingBadge');
        if (rating === 'like') {
            badge.className = 'badge success';
            badge.innerHTML = '<i class="fas fa-thumbs-up"></i> Helpful Response';
        } else {
            badge.className = 'badge error';
            badge.innerHTML = '<i class="fas fa-thumbs-down"></i> Unhelpful Response';
        }

        document.getElementById('transcriptModal').style.display = 'flex';
    }

    function closeTranscriptModal() {
        var modal = document.getElementById('transcriptModal');
        if (modal) modal.style.display = 'none';
    }

    bindTab(document, 'click', function(e) {
        var btn = e.target.closest('.js-view-chat-btn');
        if (!btn) return;
        viewChatLog(btn.dataset.id || '', btn.dataset.user || '', btn.dataset.reply || '', btn.dataset.rating || '');
    });

    bindTab(document, 'keydown', function(ev) {
        if (ev.key === 'Escape') {
            closeTranscriptModal();
        }
    });

    if (window.NexHireActions && typeof window.NexHireActions.register === 'function') {
        window.NexHireActions.register({
            viewChatLog: viewChatLog,
            closeTranscriptModal: closeTranscriptModal
        });
    }
})();
</script>
