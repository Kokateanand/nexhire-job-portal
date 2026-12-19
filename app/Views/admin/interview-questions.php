<div class="dashboard-header" style="margin-bottom:30px">
    <div>
        <h1 class="nh-ff-heading nh-fs-2r nh-mb-6">📝 Interview Questions</h1>
        <p class="nh-c-sec">Moderate and edit user-submitted interview questions database.</p>
    </div>
</div>

<!-- Status Tabs -->
<div class="nh-d-flex nh-gap-10 nh-mb-24 nh-flex-wrap">
    <?php foreach (['pending','approved','rejected'] as $s): ?>
    <a href="<?= e(url('/admin/interview-questions?status=' . $s)) ?>" class="btn <?= $status === $s ? 'btn-primary' : 'btn-ghost' ?> nh-ff-heading nh-fw-700"><?= e(ucfirst($s)) ?> (<?= (int)($counts[$s] ?? 0) ?>)</a>
    <?php endforeach; ?>
</div>

<div class="glass-card nh-p-24 nh-b-border">
    <?php foreach ($questions as $q): ?>
    <div class="nh-b-border nh-br-12 nh-p-18 nh-mb-14">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-gap-16 nh-flex-wrap">
            <div class="nh-flex-1 nh-min-w-0">
                <div class="nh-d-flex nh-gap-8 nh-mb-8 nh-flex-wrap">
                    <span class="badge-status info nh-fs-11"><?= e(ucfirst($q['question_type'])) ?></span>
                    <span class="badge-status <?= $q['difficulty']==='easy'?'success':($q['difficulty']==='hard'?'danger':'warning') ?> nh-fs-11"><?= e(ucfirst($q['difficulty'])) ?></span>
                </div>
                <p class="nh-fw-700 nh-fs-15 nh-c-text nh-mb-6"><?= e($q['question']) ?></p>
                <div class="nh-fs-12 nh-c-muted nh-d-flex nh-gap-16 nh-flex-wrap">
                    <span><i class="fas fa-building"></i> <?= e($q['company_name'] ?? $q['company_name_text'] ?? 'Unknown') ?></span>
                    <span><i class="fas fa-briefcase"></i> <?= e($q['role_title']) ?></span>
                    <span><i class="fas fa-user"></i> <?= e($q['submitter_name'] ?? 'Anonymous') ?></span>
                    <span><i class="fas fa-clock"></i> <?= timeAgo($q['created_at']) ?></span>
                </div>
                <?php if ($q['answer_hint']): ?>
                <div class="nh-mt-8 nh-p-10 nh-bg-sec nh-br-8 nh-fs-13 nh-c-sec">
                    <strong>Hint:</strong> <?= e($q['answer_hint']) ?>
                </div>
                <?php endif; ?>
            </div>
            
            <div class="nh-d-flex nh-gap-6 nh-ai-center nh-flex-wrap nh-mw-full">
                <?php if ($status === 'pending'): ?>
                    <form method="POST" action="<?= e(url('/admin/interview-questions/approve/' . $q['id'])) ?>" class="nh-m-0">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-primary btn-sm nh-fs-12 nh-fw-700 nh-p-6-12"><i class="fas fa-check"></i> Approve</button>
                    </form>
                    <form method="POST" action="<?= e(url('/admin/interview-questions/reject/' . $q['id'])) ?>" class="nh-m-0">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-ghost btn-sm nh-c-danger nh-fs-12 nh-fw-700 nh-p-6-12"><i class="fas fa-times"></i> Reject</button>
                    </form>
                <?php endif; ?>
                
                <button type="button" class="btn btn-ghost btn-sm" title="Edit Question" data-csp-click="openEditQuestionModal" data-csp-arg0="<?= e(json_encode([
                    'id' => $q['id'],
                    'question' => $q['question'],
                    'question_type' => $q['question_type'],
                    'difficulty' => $q['difficulty'],
                    'role_title' => $q['role_title'],
                    'company_name_text' => $q['company_name'] ?? $q['company_name_text'] ?? '',
                    'answer_hint' => $q['answer_hint'] ?? ''
                ])) ?>" data-csp-arg0-type="json" style="padding:6px 10px"><i class="fas fa-edit"></i> Edit</button>
                
                <form method="POST" action="<?= e(url('/admin/interview-questions/delete/' . $q['id'])) ?>" data-confirm="Delete this interview question? This action is irreversible." class="nh-m-0">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-ghost btn-sm" style="color:var(--danger); padding:6px 10px" title="Delete" aria-label="Delete"><i class="fas fa-trash-alt"></i></button>
                </form>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
    <?php if (empty($questions)): ?>
    <div style="text-align:center;padding:50px;color:var(--text-muted)">
        <i class="fas fa-inbox" style="font-size:40px;margin-bottom:12px;display:block;opacity:0.3"></i>
        No <?= e($status) ?> questions.
    </div>
    <?php endif; ?>
</div>

<!-- EDIT QUESTION MODAL -->
<div id="editQuestionModal" class="admin-modal" style="display:none">
    <div class="admin-modal-overlay" data-csp-click="closeEditQuestionModal" aria-hidden="true"></div>
    <div class="admin-modal-container glass-card nh-maxw-540" >
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-bb-border nh-pb-12 nh-mb-20">
            <h3 class="nh-m-0 nh-ff-heading nh-c-text"><i class="fas fa-edit"></i> Edit Interview Question</h3>
            <button type="button" data-csp-click="closeEditQuestionModal" class="admin-modal-close" aria-label="Close">&times;</button>
        </div>
        
        <form id="editQuestionForm" method="POST">
            <?= csrf_field() ?>
            
            <div class="form-group nh-mb-16">
                <label class="nh-fw-600 nh-d-block nh-mb-6">Question Text</label>
                <textarea name="question" id="edit_question" class="form-control nh-fs-13" rows="3" required placeholder="Enter the exact interview question..."></textarea>
            </div>

            <div class="grid grid-2 gap-2 nh-mb-16">
                <div class="form-group">
                    <label class="nh-fw-600 nh-d-block nh-mb-6">Difficulty</label>
                    <select name="difficulty" id="edit_difficulty" class="form-control nh-fs-13">
                        <option value="easy">Easy</option>
                        <option value="medium">Medium</option>
                        <option value="hard">Hard</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="nh-fw-600 nh-d-block nh-mb-6">Question Type</label>
                    <select name="question_type" id="edit_qtype" class="form-control nh-fs-13">
                        <option value="technical">Technical</option>
                        <option value="behavioral">Behavioral</option>
                        <option value="hr">HR / General</option>
                        <option value="aptitude">Aptitude</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-2 gap-2 nh-mb-16">
                <div class="form-group">
                    <label class="nh-fw-600 nh-d-block nh-mb-6">Target Role Title</label>
                    <input type="text" name="role_title" id="edit_role_title" class="form-control nh-fs-13" required placeholder="e.g. Software Engineer">
                </div>
                <div class="form-group">
                    <label class="nh-fw-600 nh-d-block nh-mb-6">Company Name</label>
                    <input type="text" name="company_name_text" id="edit_company_name" class="form-control nh-fs-13" required placeholder="e.g. Google">
                </div>
            </div>

            <div class="form-group nh-mb-20">
                <label class="nh-fw-600 nh-d-block nh-mb-6">Answer Hint / Solution (Optional)</label>
                <textarea name="answer_hint" id="edit_answer_hint" class="form-control nh-fs-13" rows="2" placeholder="Provide tips or suggested answers..."></textarea>
            </div>
            
            <div class="admin-modal-footer nh-d-flex nh-jc-end nh-gap-8 nh-bt-border nh-pt-16">
                <button type="button" data-csp-click="closeEditQuestionModal" class="btn btn-ghost btn-sm">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<link rel="stylesheet" href="<?= asset('css/admin/interview-questions.css') ?>">

<script nonce="<?= cspNonce() ?>">
function openEditQuestionModal(q) {
    document.getElementById('edit_question').value = q.question;
    document.getElementById('edit_difficulty').value = q.difficulty || 'medium';
    document.getElementById('edit_qtype').value = q.question_type || 'technical';
    document.getElementById('edit_role_title').value = q.role_title || '';
    document.getElementById('edit_company_name').value = q.company_name_text || '';
    document.getElementById('edit_answer_hint').value = q.answer_hint || '';
    
    document.getElementById('editQuestionForm').action = '<?= url("/admin/interview-questions/update") ?>/' + q.id;
    const modal = document.getElementById('editQuestionModal');
    modal.style.display = 'flex';
    setTimeout(() => modal.classList.add('show'), 10);
}

function closeEditQuestionModal() {
    const modal = document.getElementById('editQuestionModal');
    modal.classList.remove('show');
    setTimeout(() => modal.style.display = 'none', 300);
}
if (window.NexHireActions) {
    window.NexHireActions.register({
        openEditQuestionModal: openEditQuestionModal,
        closeEditQuestionModal: closeEditQuestionModal
    });
}
</script>
