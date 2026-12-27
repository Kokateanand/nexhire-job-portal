<div class="dashboard-header">
    <div>
        <h1 class="dashboard-title">Categories Management</h1>
        <p class="dashboard-subtitle">Manage job categories and classification groupings displayed on the search filters and homepage.</p>
    </div>
</div>

<div class="grid grid-3 gap-3">
    <!-- Left Column: Add Category Form -->
    <div class="grid-col-1">
        <div class="dashboard-card">
            <h3 style="margin-bottom:16px; font-family:var(--font-display)" id="formHeading">Add Job Category</h3>
            
            <form id="categoryForm" action="<?= url('/admin/categories') ?>" method="POST">
                <?= csrf_field() ?>
                
                <div class="form-group">
                    <label for="catName">Category Name <span class="nh-c-danger">*</span></label>
                    <input type="text" name="name" id="catName" required placeholder="e.g. Software Development">
                </div>
                
                <div class="form-group">
                    <label for="catIcon">FontAwesome Icon Class</label>
                    <input type="text" name="icon" id="catIcon" placeholder="e.g. fa-code" value="fa-briefcase">
                    <span class="nh-fs-11 nh-c-muted nh-d-block nh-mt-4">See FontAwesome for icons (e.g., fa-laptop, fa-chart-line)</span>
                </div>
                
                <div class="form-group">
                    <label for="catSort">Sort Order</label>
                    <input type="number" name="sort_order" id="catSort" value="0">
                </div>
                
                <button type="submit" class="btn btn-primary btn-block" id="submitBtn"><i class="fas fa-plus"></i> Create Category</button>
                <button type="button" class="btn btn-secondary btn-block" id="cancelEditBtn" style="display:none; margin-top:8px" data-csp-click="resetForm">Cancel Edit</button>
            </form>
        </div>
    </div>
    
    <!-- Right Column: Categories List -->
    <div class="grid-col-2">
        <div class="dashboard-card">
            <div class="dashboard-card-header">
                <h3 class="dashboard-card-title">Active Job Categories</h3>
            </div>
            
            <?php if (empty($categories)): ?>
                <div class="empty-state" style="padding:40px 20px">
                    <div class="empty-state-icon"><i class="fas fa-tags"></i></div>
                    <div class="empty-state-title">No categories defined</div>
                </div>
            <?php else: ?>
                <div class="nh-ovx-auto">
                    <table class="table nh-w-100 nh-b-collapse nh-ta-left">
                        <thead>
                            <tr class="nh-bb-border nh-c-muted">
                                <th scope="col" style="padding:16px; width:60px">Icon</th>
                                <th scope="col" class="nh-p-16">Category Name</th>
                                <th scope="col" class="nh-p-16">Sort Order</th>
                                <th scope="col" class="nh-p-16 nh-ta-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($categories as $cat): ?>
                                <tr class="nh-bb-border">
                                    <td class="nh-p-16 nh-ta-center">
                                        <div class="nh-w-36 nh-h-36 nh-br-8 nh-bg-sec nh-d-flex nh-ai-center nh-jc-center nh-b-border nh-c-primary">
                                            <i class="fas <?= e($cat['icon'] ?? 'fa-briefcase') ?>"></i>
                                        </div>
                                    </td>
                                    <td class="nh-p-16">
                                        <strong style="color:var(--text-color)"><?= e($cat['name']) ?></strong>
                                        <div class="nh-fs-12 nh-c-muted nh-mt-2">Slug: <?= e($cat['slug']) ?></div>
                                    </td>
                                    <td class="nh-p-16"><?= e($cat['sort_order']) ?></td>
                                    <td class="nh-p-16 nh-ta-right">
                                        <div class="nh-d-iflex nh-gap-8">
                                            <button type="button" class="btn btn-ghost btn-edit-category nh-p-6-12 nh-fs-13 nh-c-accent" style="min-height:44px;min-width:44px" data-id="<?= (int)$cat['id'] ?>" data-name="<?= e($cat['name']) ?>" data-icon="<?= e($cat['icon']) ?>" data-sort="<?= (int)$cat['sort_order'] ?>" title="Edit">
                                                <i class="fas fa-edit"></i> Edit
                                            </button>
                                            
                                            <form action="<?= e(url('/admin/categories/delete/' . $cat['id'])) ?>" method="POST" class="nh-m-0" data-confirm="Are you sure you want to delete this category? Jobs under this category may become uncategorized.">
                                                <?= csrf_field() ?>
                                                <button type="submit" class="btn btn-ghost nh-p-6-12 nh-fs-13 nh-c-danger" style="min-height:44px;min-width:44px" title="Delete" aria-label="Delete">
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
            <?php endif; ?>
        </div>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
function initAdminCategoriesPage() {
    document.querySelectorAll('.btn-edit-category').forEach(function(btn) {
        if (btn.dataset.catBound === '1') return;
        btn.dataset.catBound = '1';
        btn.addEventListener('click', function() {
            editCategory(this.dataset.id, this.dataset.name, this.dataset.icon, this.dataset.sort);
        });
    });
}
if (document.readyState !== 'loading') {
    initAdminCategoriesPage();
} else {
    document.addEventListener('DOMContentLoaded', initAdminCategoriesPage);
}
window.addEventListener('tab:loaded', initAdminCategoriesPage);

function editCategory(id, name, icon, sortOrder) {
    document.getElementById('formHeading').innerText = 'Edit Job Category';
    document.getElementById('categoryForm').action = '<?= url('/admin/categories/edit/') ?>' + id;
    document.getElementById('catName').value = name;
    document.getElementById('catIcon').value = icon;
    document.getElementById('catSort').value = sortOrder;
    document.getElementById('submitBtn').innerHTML = '<i class="fas fa-save"></i> Save Changes';
    document.getElementById('cancelEditBtn').style.display = 'block';
}

function resetForm() {
    document.getElementById('formHeading').innerText = 'Add Job Category';
    document.getElementById('categoryForm').action = '<?= url('/admin/categories') ?>';
    document.getElementById('categoryForm').reset();
    document.getElementById('submitBtn').innerHTML = '<i class="fas fa-plus"></i> Create Category';
    document.getElementById('cancelEditBtn').style.display = 'none';
}
if (window.NexHireActions) {
    window.NexHireActions.register({ resetForm: resetForm });
}
</script>
