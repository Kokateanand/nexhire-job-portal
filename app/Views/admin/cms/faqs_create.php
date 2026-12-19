<!-- Quill Rich Text Editor Styles -->
<link href="https://cdn.jsdelivr.net/npm/quill@2.0.2/dist/quill.snow.css" rel="stylesheet" integrity="sha384-VvSC4PGxeMkOaAmyuDGZECjY2dkqdO/IdBYBUK+BCYNc3WIvRxHLUzQ5OSgUaMA7" crossorigin="anonymous" />

<link rel="stylesheet" href="<?= asset('css/admin/cms-faqs_create.css') ?>">

<div class="dashboard-header" style="margin-bottom:30px">
    <div>
        <h1 class="nh-ff-heading nh-fs-2r nh-mb-6">Add New FAQ</h1>
        <p class="nh-c-sec">Publish quick troubleshooting answers or guide questions for users.</p>
    </div>
    <div>
        <a href="<?= url('/admin/cms/faqs') ?>" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back to list
        </a>
    </div>
</div>

<div class="glass-card nh-maxw-800" style="padding:28px; margin:0 auto">
    <form action="<?= url('/admin/cms/faqs/add') ?>" method="POST" id="faqForm">
        <?= csrf_field() ?>
        
        <div class="grid grid-2 gap-3">
            <div class="form-group">
                <label for="faqQuestionInput" class="nh-fw-600 nh-fs-13 nh-mb-6 nh-d-block">Question</label>
                <input type="text" id="faqQuestionInput" name="question" class="form-control" placeholder="e.g. How do I change my subscription?" required>
            </div>
            
            <div class="form-group">
                <label for="faqCategorySelect" class="nh-fw-600 nh-fs-13 nh-mb-6 nh-d-block">FAQ Category</label>
                <select id="faqCategorySelect" name="category_id" class="form-control" required>
                    <option value="">-- Choose Category --</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int)$cat['id'] ?>"><?= e($cat['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-group nh-mt-16">
            <label class="nh-fw-600 nh-fs-13 nh-mb-6 nh-d-block">Answer Description</label>
            <input type="hidden" name="answer" id="faqAnswerInput">
            <div id="faqEditor"></div>
        </div>

        <div class="form-group nh-maxw-380" style="margin-top:16px">
            <label for="faqSortOrder" class="nh-fw-600 nh-fs-13 nh-mb-6 nh-d-block">Sort Order Index</label>
            <input type="number" id="faqSortOrder" name="sort_order" class="form-control" value="0">
            <small class="nh-c-muted">Lower values will display first on the help list.</small>
        </div>

        <div style="display:flex; gap:12px; justify-content:flex-end; margin-top:30px">
            <a href="<?= url('/admin/cms/faqs') ?>" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">Add FAQ</button>
        </div>
    </form>
</div>

<!-- Quill Rich Text Editor Script -->
<script nonce="<?= cspNonce() ?>" src="https://cdn.jsdelivr.net/npm/quill@2.0.2/dist/quill.js" integrity="sha384-hcxmSutM10NL6iGBAA0LStIhy+kWJxfrhqWVMRuABZH5Vqztexq2nBz/Xnfllly9" crossorigin="anonymous" defer></script>

<script nonce="<?= cspNonce() ?>">
(function() {
    function initFaqEditor() {
        var toolbarOptions = [
            ['bold', 'italic', 'underline', 'strike'],
            [{ 'color': [] }, { 'background': [] }],
            [{ 'list': 'ordered'}, { 'list': 'bullet' }],
            ['link', 'clean']
        ];

        var quill = new Quill('#faqEditor', {
            modules: {
                toolbar: toolbarOptions
            },
            theme: 'snow',
            placeholder: 'Provide answer instructions...'
        });
        document.querySelectorAll('#faqEditor').forEach(function(ed) {
            var tb = ed.previousElementSibling;
            if (tb) {
                tb.querySelectorAll('.ql-picker-label').forEach(function(lbl, idx) {
                    if (!lbl.getAttribute('aria-label')) {
                        var picker = lbl.closest('.ql-picker');
                        var kind = picker && picker.classList.contains('ql-color') ? 'Text color' : (picker && picker.classList.contains('ql-background') ? 'Highlight color' : 'Format option ' + (idx + 1));
                        lbl.setAttribute('aria-label', kind);
                    }
                });
            }
        });

        var form = document.getElementById('faqForm');
        var answerInput = document.getElementById('faqAnswerInput');
        if (form && answerInput) {
            form.addEventListener('submit', function(e) {
                // Fetch editor HTML content
                var html = quill.root.innerHTML;
                
                // If it is just an empty editor paragraph, set it to blank
                if (html === '<p><br></p>') {
                    html = '';
                }
                
                answerInput.value = html;
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener("DOMContentLoaded", initFaqEditor);
    } else {
        initFaqEditor();
    }
})();
</script>
