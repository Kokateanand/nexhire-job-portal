<div class="dashboard-header" style="margin-bottom:30px">
    <div>
        <h1 class="nh-ff-heading nh-fs-2r nh-mb-6">FAQ Categories</h1>
        <p class="nh-c-sec">Manage categories to classify frequently asked questions on the front-end.</p>
    </div>
</div>

<div class="grid grid-3 gap-3">
    <!-- FAQ Categories List (2 Columns) -->
    <div style="grid-column: span 2">
        <div class="glass-card nh-p-24">
            <h3 class="nh-ff-heading nh-mb-20 nh-fs-16">FAQ Categories</h3>
            <div class="table-responsive">
                <table class="table nh-w-100 nh-b-collapse nh-fs-135">
                <thead>
                    <tr style="border-bottom:2px solid var(--border-color); text-align:left; color:var(--text-muted)">
                        <th scope="col" style="padding:10px 8px; width:45%">Category Name</th>
                        <th scope="col" style="padding:10px 8px; width:35%">Slug</th>
                        <th scope="col" style="padding:10px 8px; width:12%">FAQs Count</th>
                        <th scope="col" style="padding:10px 8px; width:8%; text-align:right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($categories as $cat): ?>
                    <tr class="nh-bb-border">
                        <td class="nh-p-10-8 nh-fw-600 nh-c-text"><?= e($cat['name']) ?></td>
                        <td class="nh-p-10-8 nh-c-sec nh-ff-mono"><?= e($cat['slug']) ?></td>
                        <td class="nh-p-10-8">
                            <span style="background:rgba(0, 217, 165, 0.14); color:var(--badge-success-text, #065f46); padding:2px 8px; border-radius:10px; font-size:11.5px; font-weight:700">
                                <?= (int)$cat['faq_count'] ?>
                            </span>
                        </td>
                        <td class="nh-p-10-8">
                            <div class="nh-d-flex nh-jc-end">
                                <form method="POST" action="<?= e(url('/admin/cms/faqs/categories/delete/' . $cat['id'])) ?>" data-confirm="Are you sure you want to delete this FAQ category? Associated FAQs will be set to uncategorized." class="nh-m-0">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-ghost btn-sm nh-c-danger" title="Delete Category" aria-label="Delete Category"><i class="fas fa-trash"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($categories)): ?>
                    <tr><td colspan="4" style="text-align:center; padding:30px; color:var(--text-muted)">No FAQ categories created yet.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
            </div>
        </div>
    </div>

    <!-- Add FAQ Category (1 Column) -->
    <div>
        <div class="glass-card nh-p-24">
            <h3 class="nh-ff-heading nh-mb-20 nh-fs-16"><i class="fas fa-plus"></i> Add Category</h3>
            
            <form action="<?= url('/admin/cms/faqs/categories/add') ?>" method="POST">
                <?= csrf_field() ?>
                
                <div class="form-group">
                    <label for="faqCategoryName" class="nh-fw-600 nh-fs-13 nh-mb-6 nh-d-block">Category Name</label>
                    <input type="text" id="faqCategoryName" name="name" class="form-control" placeholder="e.g. Account Security" required>
                </div>
                
                <button type="submit" class="btn btn-accent btn-block nh-mt-20">Create Category</button>
            </form>
        </div>
    </div>
</div>
