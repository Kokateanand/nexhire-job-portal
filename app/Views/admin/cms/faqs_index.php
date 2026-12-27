<!-- Quill Rich Text Editor Styles (Self-Hosted v2.0.2) -->
<link href="<?= asset('js/libs/quill@2.0.2/quill.snow.css') ?>" rel="stylesheet" />

<link rel="stylesheet" href="<?= asset('css/admin/cms-faqs_index.css') ?>">

<div class="dashboard-header" style="margin-bottom:30px">
    <div>
        <h1 class="nh-ff-heading nh-fs-2r nh-mb-6">Manage FAQ Accordion</h1>
        <p class="nh-c-sec">Manage and sort frequently asked questions shown on the public help center page.</p>
    </div>
    <div>
        <a href="<?= url('/admin/cms/faqs/create') ?>" class="btn btn-accent nh-d-iflex nh-ai-center nh-gap-8">
            <i class="fas fa-plus"></i> Add New FAQ
        </a>
    </div>
</div>

<div class="glass-card nh-p-24">
    <h3 class="nh-ff-heading nh-mb-20 nh-fs-16">Active FAQs (<?= count($faqs) ?>)</h3>
    
    <?php foreach ($faqs as $f): ?>
    <div style="border:1px solid var(--border-color); border-radius:12px; padding:16px; margin-bottom:12px; background:var(--bg-secondary); transition:border-color 0.2s" class="faq-row">
        <div style="display:flex; justify-content:space-between; align-items:start; gap:16px">
            <div class="nh-flex-1">
                <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-6">
                    <span style="background:rgba(108, 99, 255, 0.1); color:var(--primary, #4338CA); padding:2px 8px; border-radius:8px; font-size:11px; font-weight:700">
                        <?= e($f['category_name'] ?? 'Uncategorized') ?>
                    </span>
                    <span class="nh-fs-11 nh-c-muted">Order: <?= (int)$f['sort_order'] ?></span>
                    <?php if (!$f['is_active']): ?>
                    <span style="background:rgba(239, 68, 68, 0.1); color:var(--danger); padding:2px 8px; border-radius:8px; font-size:10px; font-weight:700">Inactive</span>
                    <?php endif; ?>
                </div>
                <h4 style="margin:0 0 8px 0; font-family:var(--font-heading); font-size:14.5px; color:var(--text-primary)"><?= e($f['question']) ?></h4>
                <div class="faq-answer-rendered nh-m-0 nh-fs-13 nh-c-sec nh-lh-15"><?= nl2br(e($f['answer'])) ?></div>
            </div>
            
            <div class="nh-d-flex nh-gap-4 nh-shrink-0">
                <button type="button" class="btn btn-ghost btn-sm" data-csp-click="toggleFaqEdit" data-csp-arg0="<?= (int)$f['id'] ?>" data-csp-arg0-type="number" title="Edit FAQ"><i class="fas fa-edit"></i></button>
                <form method="POST" action="<?= e(url('/admin/cms/faqs/delete/' . $f['id'])) ?>" data-confirm="Are you sure you want to delete this FAQ?" class="nh-m-0">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-ghost btn-sm nh-c-danger" title="Delete FAQ" aria-label="Delete FAQ"><i class="fas fa-trash"></i></button>
                </form>
            </div>
        </div>
        
        <!-- FAQ Edit Form (hidden by default) -->
        <form method="POST" action="<?= e(url('/admin/cms/faqs/update/' . $f['id'])) ?>" id="faqEdit<?= (int)$f['id'] ?>" style="display:none; margin-top:16px; padding-top:16px; border-top:1px solid var(--border-color)">
            <?= csrf_field() ?>
            <div class="grid grid-2 gap-3">
                <div class="form-group">
                    <label class="nh-fw-600 nh-fs-12 nh-mb-4 nh-d-block">Question</label>
                    <input type="text" name="question" class="form-control nh-fs-13" value="<?= e($f['question']) ?>" required>
                </div>
                
                <div class="form-group">
                    <label class="nh-fw-600 nh-fs-12 nh-mb-4 nh-d-block">Category</label>
                    <select name="category_id" class="form-control nh-fs-13" required>
                        <option value="">-- Choose Category --</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int)$cat['id'] ?>" <?= (($f['category_id'] ?? '') == $cat['id']) ? 'selected' : '' ?>><?= e($cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            
            <div class="form-group nh-mt-8">
                <label class="nh-fw-600 nh-fs-12 nh-mb-4 nh-d-block">Answer</label>
                <input type="hidden" name="answer" id="faqAnswerInput<?= (int)$f['id'] ?>" value="<?= e($f['answer']) ?>">
                <div id="faqEditor<?= (int)$f['id'] ?>" class="faq-edit-editor-box"></div>
            </div>
            
            <div class="grid grid-2 gap-3 nh-mt-8">
                <div class="form-group">
                    <label class="nh-fw-600 nh-fs-12 nh-mb-4 nh-d-block">Sort Order</label>
                    <input type="number" name="sort_order" class="form-control nh-fs-13" value="<?= (int)$f['sort_order'] ?>">
                </div>
                
                <div class="form-group">
                    <label class="nh-fw-600 nh-fs-12 nh-mb-4 nh-d-block">Active Status</label>
                    <select name="is_active" class="form-control nh-fs-13">
                        <option value="1" <?= $f['is_active'] ? 'selected' : '' ?>>Active (Visible)</option>
                        <option value="0" <?= !$f['is_active'] ? 'selected' : '' ?>>Inactive (Hidden)</option>
                    </select>
                </div>
            </div>
            
            <div class="nh-d-flex nh-jc-end nh-gap-8 nh-mt-12">
                <button type="button" class="btn btn-secondary btn-sm" data-csp-click="toggleFaqEdit" data-csp-arg0="<?= (int)$f['id'] ?>" data-csp-arg0-type="number">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm">Save Changes</button>
            </div>
        </form>
    </div>
    <?php endforeach; ?>
    
    <?php if (empty($faqs)): ?>
    <div style="text-align:center; padding:40px; color:var(--text-muted)">
        <i class="far fa-question-circle" style="font-size:2.5rem; color:var(--border-color); display:block; margin-bottom:12px"></i>
        No FAQs created yet.
    </div>
    <?php endif; ?>

    <!-- Modular Server-Side Pagination with Configurable Page Sizes -->
    <?= component('pagination', [
        'currentPage'    => $currentPage ?? 1,
        'totalPages'     => $totalPages ?? 1,
        'totalRecords'   => $totalRecords ?? 0,
        'perPage'        => $perPage ?? 25,
        'perPageOptions' => [10, 25, 50, 100],
        'baseUrl'        => url('/admin/cms/faqs'),
        'queryParams'    => $queryParams ?? ['per_page' => $perPage ?? 25]
    ]) ?>
</div>

<!-- Quill Rich Text Editor Script (Self-Hosted v2.0.2) -->
<script nonce="<?= cspNonce() ?>" src="<?= asset('js/libs/quill@2.0.2/quill.js') ?>" defer></script>

<script nonce="<?= cspNonce() ?>">
(function() {
    var activeQuills = {};

    function ensureQuillReady(cb, tries) {
        if (typeof window.Quill !== 'undefined') {
            cb();
            return;
        }
        var attempt = tries || 0;
        if (attempt === 0 && !document.querySelector('script[src*="quill"]')) {
            var s = document.createElement('script');
            s.src = '<?= asset("js/libs/quill@2.0.2/quill.js") ?>';
            var nonceEl = document.querySelector('script[nonce]');
            var nv = nonceEl ? (nonceEl.nonce || nonceEl.getAttribute('nonce') || '') : '';
            if (nv) s.setAttribute('nonce', nv);
            document.head.appendChild(s);
        }
        if (attempt < 100) {
            setTimeout(function() { ensureQuillReady(cb, attempt + 1); }, 50);
        }
    }

    function toggleFaqEdit(id) {
        var el = document.getElementById('faqEdit' + id);
        if (!el) return;
        var isShowing = el.style.display === 'none' ? 'block' : 'none';
        el.style.display = isShowing;

        if (isShowing === 'block' && !activeQuills[id]) {
            ensureQuillReady(function() {
                if (activeQuills[id] || typeof window.Quill === 'undefined') return;
                var toolbarOptions = [
                    ['bold', 'italic', 'underline', 'strike'],
                    [{ 'color': [] }, { 'background': [] }],
                    [{ 'list': 'ordered'}, { 'list': 'bullet' }],
                    ['link', 'clean']
                ];

                var quill = new Quill('#faqEditor' + id, {
                    modules: { toolbar: toolbarOptions },
                    theme: 'snow',
                    placeholder: 'Provide answer instructions...'
                });

                var answerInput = document.getElementById('faqAnswerInput' + id);
                if (answerInput && answerInput.value) {
                    quill.root.innerHTML = answerInput.value;
                }

                var form = document.getElementById('faqEdit' + id);
                if (form) {
                    form.addEventListener('submit', function() {
                        var html = quill.root.innerHTML;
                        if (html === '<p><br></p>') {
                            html = '';
                        }
                        if (answerInput) answerInput.value = html;
                    });
                }

                activeQuills[id] = quill;
            });
        }
    }

    if (window.NexHireActions && typeof window.NexHireActions.register === 'function') {
        window.NexHireActions.register({ toggleFaqEdit: toggleFaqEdit });
    }
})();
</script>
