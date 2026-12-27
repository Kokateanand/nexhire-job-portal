<!-- Quill Rich Text Editor Styles (Self-Hosted v2.0.2) -->
<link href="<?= asset('js/libs/quill@2.0.2/quill.snow.css') ?>" rel="stylesheet" />

<link rel="stylesheet" href="<?= asset('css/admin/cms-blogs_create.css') ?>">

<div class="dashboard-header nh-mb-24">
    <div>
        <h1 class="nh-ff-heading nh-fs-2r nh-mb-6"><?= isset($blog) ? 'Edit Blog Post' : 'Write a New Blog Post' ?></h1>
        <p class="nh-c-sec">Publish career insights, ATS optimization tips, or industry updates.</p>
    </div>
    <div>
        <a href="<?= url('/admin/cms/blogs') ?>" class="btn btn-secondary nh-d-iflex nh-ai-center nh-gap-8">
            <i class="fas fa-arrow-left"></i> Back to list
        </a>
    </div>
</div>

<form action="<?= e(isset($blog) ? url('/admin/cms/blogs/update/' . (int)$blog['id']) : url('/admin/cms/blogs/add')) ?>" method="POST" enctype="multipart/form-data" id="blogEditorForm" data-autosave="admin_blog_<?= isset($blog['id']) ? (int)$blog['id'] : 'new' ?>">
    <?= csrf_field() ?>
    <?php if (isset($blog['updated_at'])): ?>
        <input type="hidden" name="expected_updated_at" value="<?= e((string)$blog['updated_at']) ?>">
    <?php endif; ?>
    
    <div class="editor-grid">
        <!-- Main Column (Left) -->
        <div class="editor-main-column">
            <!-- Main Writing Canvas (Title & Content) -->
            <div class="writing-canvas">
                <!-- Blog Title -->
                <label for="titleInput" class="sr-only">Blog post title</label>
                <input type="text" name="title" id="titleInput" class="editor-title-input" placeholder="Add Title (e.g. Enter Post Title Here)" value="<?= e($blog['title'] ?? '') ?>" required autocomplete="off">
                
                <!-- Blog Post Content Editor -->
                <label class="editor-label nh-fs-11 nh-mb-10">Post Content / Article Body</label>
                <input type="hidden" name="content" id="blogContentInput" value="<?= e($blog['content'] ?? '') ?>">
                <div id="blogEditor"></div>
            </div>

            <!-- Post Excerpt / Short Summary -->
            <div class="editor-card">
                <div class="card-header-simple">
                    <i class="fas fa-align-left"></i>
                    <span>Post Excerpt (Short Description)</span>
                </div>
                <p class="field-helper-text">Provide a brief 1-2 sentence teaser/summary of the post. This snippet will be displayed on the blog catalog list page and used by search engines if no custom description is set.</p>
                <label for="excerptInput" class="sr-only">Post excerpt / short description</label>
                <textarea name="excerpt" id="excerptInput" class="editor-textarea" placeholder="Start typing a summary of your post..."><?= e($blog['excerpt'] ?? '') ?></textarea>
            </div>

            <!-- Rank Math SEO Panel -->
            <div class="editor-card">
                <div class="seo-header">
                    <div class="seo-header-title">
                        <i class="fas fa-search-plus"></i> Rank Math SEO Settings
                    </div>
                    <div class="seo-score-container">
                        <span class="seo-score-label">SEO Score:</span>
                        <div class="seo-score-circle" id="seoScoreCircle">
                            <span id="seoScoreText">0</span>
                        </div>
                    </div>
                </div>
                
                <div class="seo-body">
                    <p class="field-helper-text" style="margin-top:-10px">Optimize your post metadata. Customize how your article will appear on Google and other search engines.</p>
                    
                    <div class="grid grid-2 gap-3">
                        <div class="form-group">
                            <label for="focusKeyword" class="editor-label">Focus Keyword</label>
                            <input type="text" id="focusKeyword" class="editor-input" placeholder="Primary keyword to search rank on (e.g. ATS Resume)" autocomplete="off">
                        </div>
                        <div class="form-group">
                            <label for="metaTitleInput" class="editor-label">SEO Title Override (Optional)</label>
                            <input type="text" name="meta_title" id="metaTitleInput" class="editor-input" placeholder="Custom SEO title. Leaves empty to use Title." value="<?= e($blog['meta_title'] ?? '') ?>" autocomplete="off">
                        </div>
                    </div>
                    
                    <div class="form-group nh-mt-14">
                        <label for="metaDescriptionInput" class="editor-label">SEO Description Override (Optional)</label>
                        <textarea name="meta_description" id="metaDescriptionInput" class="editor-input" placeholder="Custom SEO meta description. Leaves empty to use Excerpt." style="min-height:70px"><?= e($blog['meta_description'] ?? '') ?></textarea>
                    </div>

                    <!-- Search Result Preview -->
                    <?php
                    $blogSnippetBaseUrl = (defined('BASE_URL') && BASE_URL !== '' ? rtrim((string)BASE_URL, '/') : ('https://' . (function_exists('siteDomainHost') ? siteDomainHost() : 'yourdomain.com'))) . '/blogs/';
                    ?>
                    <div class="seo-snippet-preview">
                        <div class="snippet-header">
                            <span>Google Snippet Preview</span>
                            <span>Live Rendering</span>
                        </div>
                        <div class="snippet-title" id="snippetTitle">Google Search Result Title</div>
                        <div class="snippet-url" id="snippetUrl"><?= e($blogSnippetBaseUrl) ?>your-slug-here</div>
                        <div class="snippet-desc" id="snippetDesc">Google search snippet description based on excerpt or content...</div>
                    </div>

                    <!-- SEO Live Checklist -->
                    <div class="seo-checklist">
                        <div class="checklist-item" id="chkKeywordInTitle"><i class="fas fa-times-circle"></i> Keyword in Title</div>
                        <div class="checklist-item" id="chkKeywordInContent"><i class="fas fa-times-circle"></i> Keyword in Content</div>
                        <div class="checklist-item" id="chkKeywordInExcerpt"><i class="fas fa-times-circle"></i> Keyword in Excerpt</div>
                        <div class="checklist-item" id="chkKeywordInSlug"><i class="fas fa-times-circle"></i> Keyword in URL Slug</div>
                        <div class="checklist-item" id="chkTitleLength"><i class="fas fa-times-circle"></i> Title Length optimal (40-60 chars)</div>
                        <div class="checklist-item" id="chkContentLength"><i class="fas fa-times-circle"></i> Word Count optimal (>300 words)</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Sidebar Column (Right) -->
        <div class="editor-sidebar-column">
            <!-- Publish card -->
            <div class="editor-card sidebar-card">
                <div class="sidebar-card-header">
                    <i class="fas fa-paper-plane"></i> Publish Settings
                </div>
                <div class="sidebar-card-body">
                    <div class="form-group nh-mb-16">
                        <label for="statusSelect" class="editor-label">Publishing Status</label>
                        <select name="status" aria-label="Blog post status" class="editor-select" id="statusSelect">
                            <option value="published" <?= ($blog['status'] ?? '') === 'published' ? 'selected' : '' ?>>Published</option>
                            <option value="draft" <?= ($blog['status'] ?? '') === 'draft' ? 'selected' : '' ?>>Draft</option>
                        </select>
                    </div>
                    
                    <div class="nh-d-flex nh-flex-col nh-gap-8">
                        <?php if (isset($blog)): ?>
                            <a href="<?= e(url('/blogs/' . $blog['slug'])) ?>" target="_blank" class="btn btn-outline nh-ta-center nh-d-block nh-p-10">
                                <i class="fas fa-eye"></i> View Live Post
                            </a>
                        <?php endif; ?>
                        
                        <button type="submit" class="btn btn-primary" style="width:100%; padding: 11px" aria-label="<?= isset($blog) ? 'Update Post' : 'Publish Post' ?>">
                            <i class="fas fa-save"></i> <?= isset($blog) ? 'Update Post' : 'Publish Post' ?>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Categories Card -->
            <div class="editor-card sidebar-card">
                <div class="sidebar-card-header">
                    <i class="fas fa-folder-open nh-c-accent"></i> Category
                </div>
                <div class="sidebar-card-body">
                    <div class="form-group nh-mb-10">
                        <select name="category_id" aria-label="Blog category" class="editor-select" required id="categorySelect">
                            <option value="">-- Choose Category --</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= (int)$cat['id'] ?>" <?= (($blog['category_id'] ?? '') == $cat['id']) ? 'selected' : '' ?>><?= e($cat['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="nh-ta-right">
                        <a href="<?= url('/admin/cms/blogs/categories') ?>" target="_blank" class="category-manage-link">
                            <i class="fas fa-cog"></i> Manage Categories
                        </a>
                    </div>
                </div>
            </div>

            <!-- Featured Image Card -->
            <div class="editor-card sidebar-card">
                <div class="sidebar-card-header">
                    <i class="fas fa-image" style="color:var(--teal)"></i> Featured Image
                </div>
                <div class="sidebar-card-body">
                    <p class="field-helper-text" style="margin-top:-6px">This cover photo displays at the top of the blog article and as a listing thumbnail.</p>
                    
                    <div class="image-upload-wrapper">
                        <!-- Dropzone for choosing file -->
                        <div class="image-dropzone" id="imageDropzone" <?= (isset($blog) && !empty($blog['image_path'])) ? 'style="display:none"' : '' ?>>
                            <i class="fas fa-cloud-upload-alt dropzone-icon"></i>
                            <div class="dropzone-text">Click to choose image or drag here</div>
                            <input type="file" name="blog_image" id="blogImageInput" accept="image/*" style="display:none">
                        </div>
                        
                        <!-- Image Preview Container -->
                        <?php $hasBlogImg = isset($blog) && !empty($blog['image_path']); ?>
                        <div class="image-preview-container" id="imagePreviewContainer" style="display:<?= $hasBlogImg ? 'block' : 'none' ?>;">
                            <img loading="lazy" decoding="async" width="480" height="270" <?= $hasBlogImg ? 'src="' . e(asset('uploads/' . $blog['image_path'])) . '" style="width:100%; height:auto;"' : 'style="display:none; width:100%; height:auto;"' ?> id="imagePreview" alt="Preview">
                            <button type="button" class="btn-remove-image" id="btnRemoveImage" title="Remove image" aria-label="Remove image">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    </div>
                    <span class="tags-help nh-mt-8 nh-d-block">Supports JPG, PNG, WebP (Max 2MB).</span>
                </div>
            </div>

            <!-- Tags Card -->
            <div class="editor-card sidebar-card">
                <div class="sidebar-card-header">
                    <i class="fas fa-tags" style="color:var(--purple)"></i> Tags
                </div>
                <div class="sidebar-card-body">
                    <div class="tags-input-container" id="tagsContainer">
                        <!-- visual tags pills inserted here dynamically -->
                        <label for="tagInputField" class="sr-only">Add blog tag</label>
                        <input type="text" id="tagInputField" class="tag-input-field" placeholder="Add a tag..." autocomplete="off">
                    </div>
                    <!-- Hidden field to hold the comma separated tags values -->
                    <input type="hidden" name="tags" id="tagsInput" value="<?= e($blog['tags'] ?? '') ?>">
                    <span class="tags-help">Press Enter or comma to save tag.</span>
                </div>
            </div>
        </div>
    </div>
</form>

<!-- Quill Rich Text Editor Script (Self-Hosted v2.0.2) -->
<script nonce="<?= cspNonce() ?>" src="<?= asset('js/libs/quill@2.0.2/quill.js') ?>" defer></script>

<script nonce="<?= cspNonce() ?>">
(function() {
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

    function initBlogEditor() {
        var editorEl = document.getElementById('blogEditor');
        if (!editorEl || editorEl.dataset.nhQuillInit === '1' || typeof window.Quill === 'undefined') {
            return;
        }
        editorEl.dataset.nhQuillInit = '1';
        // -------------------------------------------------------------
        // 1. Quill Editor Init
        // -------------------------------------------------------------
        var toolbarOptions = [
            [{ 'font': [] }],
            [{ 'size': ['small', false, 'large', 'huge'] }],
            ['bold', 'italic', 'underline', 'strike'],
            [{ 'color': [] }, { 'background': [] }],
            [{ 'script': 'sub'}, { 'script': 'super' }],
            [{ 'header': [1, 2, 3, 4, 5, 6, false] }],
            [{ 'list': 'ordered'}, { 'list': 'bullet' }],
            [{ 'indent': '-1'}, { 'indent': '+1' }],
            [{ 'align': [] }],
            ['link', 'image', 'video'],
            ['clean']
        ];

        var quill = new Quill('#blogEditor', {
            modules: {
                toolbar: toolbarOptions
            },
            theme: 'snow',
            placeholder: 'Write your post content here...'
        });

        // Accessible labels on Quill toolbar picker buttons
        var editorToolbar = document.querySelector('#blogEditor')?.previousElementSibling;
        if (editorToolbar && editorToolbar.classList.contains('ql-toolbar')) {
            var pickerMap = {
                'ql-font': 'Font family',
                'ql-size': 'Text size',
                'ql-color': 'Text color',
                'ql-background': 'Highlight color',
                'ql-header': 'Heading level',
                'ql-align': 'Text alignment'
            };
            editorToolbar.querySelectorAll('.ql-picker-label').forEach(function(lbl) {
                var picker = lbl.closest('.ql-picker');
                var cls = picker ? Object.keys(pickerMap).find(function(k) { return picker.classList.contains(k); }) : null;
                lbl.setAttribute('aria-label', cls ? pickerMap[cls] : 'Formatting options');
            });
        }

        var contentInput = document.getElementById('blogContentInput');
        if (contentInput && contentInput.value) {
            quill.root.innerHTML = contentInput.value;
        }

        // -------------------------------------------------------------
        // 2. Featured Image Preview & Upload Dropzone Handler
        // -------------------------------------------------------------
        const dropzone = document.getElementById("imageDropzone");
        const fileInput = document.getElementById("blogImageInput");
        const previewContainer = document.getElementById("imagePreviewContainer");
        const imagePreview = document.getElementById("imagePreview");
        const removeBtn = document.getElementById("btnRemoveImage");
        
        // Clicking on dropzone fires click on hidden input
        dropzone.addEventListener("click", () => fileInput.click());
        
        // Drag Over highlights
        dropzone.addEventListener("dragover", (e) => {
            e.preventDefault();
            dropzone.classList.add("dragover");
        });
        
        dropzone.addEventListener("dragleave", () => {
            dropzone.classList.remove("dragover");
        });
        
        dropzone.addEventListener("drop", (e) => {
            e.preventDefault();
            dropzone.classList.remove("dragover");
            if (e.dataTransfer.files.length > 0) {
                fileInput.files = e.dataTransfer.files;
                handleFileSelect(e.dataTransfer.files[0]);
            }
        });

        fileInput.addEventListener("change", (e) => {
            if (e.target.files.length > 0) {
                handleFileSelect(e.target.files[0]);
            }
        });
        
        function handleFileSelect(file) {
            if (!file.type.match('image.*')) return;
            const reader = new FileReader();
            reader.onload = (e) => {
                imagePreview.src = e.target.result;
                imagePreview.style.display = "block";
                dropzone.style.display = "none";
                previewContainer.style.display = "block";
            };
            reader.readAsDataURL(file);
        }
        
        removeBtn.addEventListener("click", (e) => {
            e.stopPropagation();
            fileInput.value = "";
            imagePreview.removeAttribute("src");
            imagePreview.style.display = "none";
            previewContainer.style.display = "none";
            dropzone.style.display = "block";
        });

        // -------------------------------------------------------------
        // 3. Dynamic Visual Tag Pills Input
        // -------------------------------------------------------------
        const tagsContainer = document.getElementById("tagsContainer");
        const tagInputField = document.getElementById("tagInputField");
        const tagsHiddenInput = document.getElementById("tagsInput");
        let tagList = [];

        // Parse initial tags from hidden input
        if (tagsHiddenInput.value.trim() !== "") {
            tagList = tagsHiddenInput.value.split(",").map(t => t.trim()).filter(t => t !== "");
            renderTagPills();
        }

        tagInputField.addEventListener("keydown", function(e) {
            if (e.key === "Enter" || e.key === ",") {
                e.preventDefault();
                addTagFromInput();
            }
        });

        tagInputField.addEventListener("blur", function() {
            addTagFromInput();
        });

        function addTagFromInput() {
            const val = tagInputField.value.replace(/,/g, "").trim();
            if (val !== "" && !tagList.includes(val)) {
                tagList.push(val);
                renderTagPills();
                updateTagsHiddenValue();
                runSeoCheck(); // SEO depends on tags as keyword matches too
            }
            tagInputField.value = "";
        }

        function renderTagPills() {
            // Remove existing pills
            const existingPills = tagsContainer.querySelectorAll(".tag-pill");
            existingPills.forEach(p => p.remove());

            // Insert new pills before the input field
            tagList.forEach(tag => {
                const pill = document.createElement("div");
                pill.className = "tag-pill";
                pill.innerHTML = `<span>${escapeHTML(tag)}</span><i class="fas fa-times-circle" data-tag="${escapeHTML(tag)}"></i>`;
                
                pill.querySelector("i").addEventListener("click", function(e) {
                    const tagToRemove = e.target.getAttribute("data-tag");
                    tagList = tagList.filter(t => t !== tagToRemove);
                    renderTagPills();
                    updateTagsHiddenValue();
                    runSeoCheck();
                });

                tagsContainer.insertBefore(pill, tagInputField);
            });
        }

        function updateTagsHiddenValue() {
            tagsHiddenInput.value = tagList.join(",");
        }

        function escapeHTML(str) {
            return str.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
        }

        // -------------------------------------------------------------
        // 4. Rank Math SEO Live Analysis & Preview
        // -------------------------------------------------------------
        const titleInput = document.getElementById("titleInput");
        const excerptInput = document.getElementById("excerptInput");
        const metaTitleInput = document.getElementById("metaTitleInput");
        const metaDescriptionInput = document.getElementById("metaDescriptionInput");
        const focusKeywordInput = document.getElementById("focusKeyword");
        
        const snippetTitle = document.getElementById("snippetTitle");
        const snippetUrl = document.getElementById("snippetUrl");
        const snippetDesc = document.getElementById("snippetDesc");
        
        const seoScoreText = document.getElementById("seoScoreText");
        const seoScoreCircle = document.getElementById("seoScoreCircle");

        // Events to trigger snippet update and SEO score re-calc
        [titleInput, excerptInput, metaTitleInput, metaDescriptionInput, focusKeywordInput].forEach(elem => {
            elem.addEventListener("input", () => {
                updateSnippetPreview();
                runSeoCheck();
            });
        });

        var nhSyncingBlogQuill = false;
        quill.on('text-change', function() {
            if (!nhSyncingBlogQuill && contentInput) {
                nhSyncingBlogQuill = true;
                contentInput.value = quill.root.innerHTML;
                var blogForm = document.getElementById('blogEditorForm');
                if (blogForm) {
                    blogForm.dispatchEvent(new Event('input', { bubbles: true }));
                }
                nhSyncingBlogQuill = false;
            }
            runSeoCheck();
        });

        var form = document.getElementById('blogEditorForm');
        if (form) {
            form.addEventListener('nh:draft-restored', function() {
                if (!contentInput) return;
                nhSyncingBlogQuill = true;
                quill.root.innerHTML = contentInput.value || '';
                nhSyncingBlogQuill = false;
                updateSnippetPreview();
                runSeoCheck();
            });
            form.addEventListener('nh:draft-discarded', function() {
                if (!contentInput) return;
                nhSyncingBlogQuill = true;
                quill.root.innerHTML = contentInput.value || '';
                nhSyncingBlogQuill = false;
                updateSnippetPreview();
                runSeoCheck();
            });
        }

        const blogSnippetBaseUrl = <?= json_encode($blogSnippetBaseUrl ?? (rtrim((string) url('/blogs'), '/') . '/'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

        function updateSnippetPreview() {
            const titleText = titleInput.value.trim() || "Google Search Result Title";
            const customTitle = metaTitleInput.value.trim();
            const excerptText = excerptInput.value.trim() || "Provide a summary to display details here in the search results snippet...";
            const customDesc = metaDescriptionInput.value.trim();

            // 1. Title Preview
            snippetTitle.innerText = customTitle || titleText;

            // 2. Slug preview
            const slug = slugify(titleText);
            snippetUrl.innerText = blogSnippetBaseUrl + (slug || "your-slug-here");

            // 3. Description preview
            snippetDesc.innerText = customDesc || excerptText;
        }

        function slugify(text) {
            return text.toString().toLowerCase()
                .replace(/\s+/g, '-')           // Replace spaces with -
                .replace(/[^\w\-]+/g, '')       // Remove all non-word chars
                .replace(/\-\-+/g, '-')         // Replace multiple - with single -
                .replace(/^-+/, '')             // Trim - from start
                .replace(/-+$/, '');            // Trim - from end
        }

        function runSeoCheck() {
            const focusKey = focusKeywordInput.value.trim().toLowerCase();
            const titleVal = titleInput.value.trim().toLowerCase();
            const excerptVal = excerptInput.value.trim().toLowerCase();
            const contentVal = quill.root.innerHTML.trim().toLowerCase();
            const textOnlyContent = quill.getText().trim();
            
            let score = 0;
            
            // Reset checklist items to default (fail)
            const items = {
                chkKeywordInTitle: false,
                chkKeywordInContent: false,
                chkKeywordInExcerpt: false,
                chkKeywordInSlug: false,
                chkTitleLength: false,
                chkContentLength: false
            };

            if (focusKey !== "") {
                // Check Keyword in Title
                if (titleVal.includes(focusKey)) {
                    items.chkKeywordInTitle = true;
                    score += 20;
                }

                // Check Keyword in Content Body
                if (contentVal.includes(focusKey)) {
                    items.chkKeywordInContent = true;
                    score += 25;
                }

                // Check Keyword in Excerpt
                if (excerptVal.includes(focusKey)) {
                    items.chkKeywordInExcerpt = true;
                    score += 15;
                }

                // Check Keyword in Slug
                const slugKeyword = slugify(focusKey);
                const slugTitle = slugify(titleVal);
                if (slugTitle.includes(slugKeyword)) {
                    items.chkKeywordInSlug = true;
                    score += 15;
                }
            }

            // Check Title Length (optimal: between 40 and 60 chars)
            if (titleVal.length >= 40 && titleVal.length <= 60) {
                items.chkTitleLength = true;
                score += 10;
            }

            // Check Content Word Count (optimal: >300 words)
            const wordCount = textOnlyContent.split(/\s+/).filter(w => w.length > 0).length;
            if (wordCount > 300) {
                items.chkContentLength = true;
                score += 15;
            } else {
                // Give partial points for some content
                if (wordCount > 100) score += 5;
            }

            // Update UI checklist check/cross classes
            Object.keys(items).forEach(id => {
                const el = document.getElementById(id);
                if (items[id]) {
                    el.className = "checklist-item pass";
                    el.querySelector("i").className = "fas fa-check-circle";
                } else {
                    el.className = "checklist-item fail";
                    el.querySelector("i").className = "fas fa-times-circle";
                }
            });

            // Set Score Text & Color
            seoScoreText.innerText = score;
            
            seoScoreCircle.className = "seo-score-circle";
            if (score >= 80) {
                seoScoreCircle.classList.add("success");
            } else if (score >= 50) {
                seoScoreCircle.classList.add("warning");
            }
        }

        // Run initial previews
        updateSnippetPreview();
        runSeoCheck();

        // -------------------------------------------------------------
        // 5. Form Submit Sync
        // -------------------------------------------------------------
        var blogFormEl = document.getElementById('blogEditorForm');
        if (blogFormEl && contentInput) {
            blogFormEl.addEventListener('submit', function(e) {
                // Save Quill html to hidden field
                contentInput.value = quill.root.innerHTML;
            });
        }
    }

    // Initialize editor safely across full load and PJAX transitions
    if (document.readyState === 'loading') {
        document.addEventListener("DOMContentLoaded", function() { ensureQuillReady(initBlogEditor); });
    } else {
        ensureQuillReady(initBlogEditor);
    }
})();
</script>
