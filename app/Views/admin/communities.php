<div class="dashboard-header" style="margin-bottom:30px">
    <div>
        <h1 class="nh-ff-heading nh-fs-2r nh-mb-6">👥 Communities Management</h1>
        <p class="nh-c-sec">Create, manage, and moderate professional communities.</p>
    </div>
</div>

<div class="grid grid-3 gap-3">
    <!-- Add Community -->
    <div class="glass-card nh-p-24">
        <h3 class="nh-ff-heading nh-fs-18 nh-mb-20"><i class="fas fa-plus-circle"></i> Create Community</h3>
        <form method="POST" action="<?= url('/admin/communities/add') ?>" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <div class="form-group"><label for="addCommName">Community Name</label><input id="addCommName" type="text" name="name" class="form-control" placeholder="e.g. IT & Software Professionals" required></div>
            <div class="form-group"><label for="addCommDesc">Description</label><textarea id="addCommDesc" name="description" class="form-control" style="height:80px" placeholder="What is this community about?"></textarea></div>
            <div class="form-group"><label for="addCommIcon">Icon (Font Awesome) <span class="nh-fw-400 nh-c-muted">(Fallback)</span></label><input id="addCommIcon" type="text" name="icon" class="form-control" value="fa-users" placeholder="fa-laptop-code"></div>
            <div class="form-group"><label for="commImgAdd">Community Logo Image (Optional)</label><input type="file" id="commImgAdd" name="community_image" class="form-control" accept="image/*"></div>
            <div class="form-group"><label for="commColorAdd">Cover Color</label><input type="color" id="commColorAdd" name="cover_color" class="form-control" value="#6c63ff" style="height:40px"></div>
            <div class="form-group">
                <label for="addCommCategory">Category</label>
                <select id="addCommCategory" name="category" aria-label="Community category" class="form-control">
                    <option value="industry">Industry</option>
                    <option value="skill">Skill</option>
                    <option value="career">Career</option>
                    <option value="general">General</option>
                </select>
            </div>
            <button type="submit" class="btn btn-primary btn-block">Create Community</button>
        </form>
    </div>

    <!-- Communities List -->
    <div class="glass-card" style="grid-column:span 2;padding:24px">
        <?php
        $activeCount = 0;
        $inactiveCount = 0;
        foreach ($communities as $c) {
            if ($c['is_active']) {
                $activeCount++;
            } else {
                $inactiveCount++;
            }
        }
        $totalCount = count($communities);
        ?>

        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-24 nh-flex-wrap nh-gap-12 nh-bb-border nh-pb-16">
            <h3 class="nh-ff-heading nh-fs-18 nh-m-0 nh-c-text"><i class="fas fa-users"></i> Communities (<?= (int)$totalCount ?>)</h3>
            
            <div style="display:flex; gap:6px; background:var(--glass-bg); padding:4px; border-radius:10px; border:1px solid var(--border-color)">
                <button type="button" class="community-filter-btn active nh-bg-primary nh-c-white nh-b-none nh-fs-12 nh-fw-700 nh-p-6-14 nh-br-8 nh-cur-pointer nh-tr-all-200 nh-d-flex nh-ai-center nh-gap-6 nh-ff-heading" data-filter="all" data-csp-click="filterCommunities" data-csp-arg0="all" data-csp-arg1-type="this">
                    All <span style="background:rgba(15,23,42,0.42); color:#fff; padding:1px 6px; border-radius:12px; font-size:10px"><?= (int)$totalCount ?></span>
                </button>
                <button type="button" class="community-filter-btn nh-bg-none nh-c-sec nh-b-none nh-fs-12 nh-fw-700 nh-p-6-14 nh-br-8 nh-cur-pointer nh-tr-all-200 nh-d-flex nh-ai-center nh-gap-6 nh-ff-heading" data-filter="active" data-csp-click="filterCommunities" data-csp-arg0="active" data-csp-arg1-type="this">
                    Active <span style="background:rgba(100,116,139,0.16); color:var(--text-primary); padding:1px 6px; border-radius:12px; font-size:10px"><?= (int)$activeCount ?></span>
                </button>
                <button type="button" class="community-filter-btn nh-bg-none nh-c-sec nh-b-none nh-fs-12 nh-fw-700 nh-p-6-14 nh-br-8 nh-cur-pointer nh-tr-all-200 nh-d-flex nh-ai-center nh-gap-6 nh-ff-heading" data-filter="inactive" data-csp-click="filterCommunities" data-csp-arg0="inactive" data-csp-arg1-type="this">
                    Inactive <span style="background:rgba(100,116,139,0.16); color:var(--text-primary); padding:1px 6px; border-radius:12px; font-size:10px"><?= (int)$inactiveCount ?></span>
                </button>
            </div>
        </div>

        <div id="communities-list-container">
            <?php foreach ($communities as $c): ?>
            <div class="community-item-card" data-active="<?= $c['is_active'] ? '1' : '0' ?>" style="border:1px solid var(--border-color);border-radius:12px;padding:16px;margin-bottom:12px;display:flex;align-items:center;gap:16px;transition:all 0.3s ease">
                <div style="width:50px;height:50px;border-radius:12px;background:<?= e($c['cover_color']) ?>;display:flex;align-items:center;justify-content:center;flex-shrink:0;overflow:hidden">
                    <?php if (!empty($c['image_path'])): ?>
                        <img loading="lazy" decoding="async" src="<?= e(asset('uploads/' . $c['image_path'])) ?>" alt="<?= e($c['name']) ?> icon" width="50" height="50" class="nh-w-100 nh-h-100 nh-obj-cover">
                    <?php else: ?>
                        <i class="fas <?= e($c['icon']) ?> nh-c-white nh-fs-20"></i>
                    <?php endif; ?>
                </div>
                <div class="nh-flex-1">
                    <div class="nh-fw-700 nh-fs-15 nh-c-text"><?= e($c['name']) ?></div>
                    <div class="nh-fs-12 nh-c-muted nh-d-flex nh-ai-center nh-gap-16 nh-mt-4">
                        <span><i class="fas fa-users"></i> <?= (int)$c['real_members'] ?> members</span>
                        <span><i class="fas fa-comments"></i> <?= (int)$c['real_posts'] ?> posts</span>
                        <?php if ($c['is_active']): ?>
                            <span style="background:rgba(16,185,129,0.12); color:#047857; padding:2px 8px; border-radius:6px; font-size:11px; font-weight:700; display:inline-flex; align-items:center; gap:5px; border:1px solid rgba(16,185,129,0.2)">
                                <span style="width:6px; height:6px; border-radius:50%; background:#047857; display:inline-block"></span> Active
                            </span>
                        <?php else: ?>
                            <span style="background:rgba(239,68,68,0.12); color:#b91c1c; padding:2px 8px; border-radius:6px; font-size:11px; font-weight:700; display:inline-flex; align-items:center; gap:5px; border:1px solid rgba(239,68,68,0.2)">
                                <span style="width:6px; height:6px; border-radius:50%; background:#b91c1c; display:inline-block"></span> Inactive
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="nh-d-flex nh-gap-6 nh-ai-center">
                    <button type="button" class="btn btn-ghost btn-sm" title="Edit" data-csp-click="openEditCommunityModal" data-csp-arg0="<?= e(json_encode([
                        'id' => $c['id'],
                        'name' => $c['name'],
                        'description' => $c['description'],
                        'icon' => $c['icon'],
                        'cover_color' => $c['cover_color'],
                        'category' => $c['category'],
                        'image_path' => $c['image_path']
                    ])) ?>" data-csp-arg0-type="json"><i class="fas fa-edit"></i></button>
                    <form method="POST" action="<?= e(url('/admin/communities/toggle/' . $c['id'])) ?>" class="nh-m-0">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-ghost btn-sm" title="<?= $c['is_active'] ? 'Deactivate' : 'Activate' ?>"><i class="fas fa-power-off"></i></button>
                    </form>
                    <form method="POST" action="<?= e(url('/admin/communities/delete/' . $c['id'])) ?>" data-confirm="Delete this community and all its posts?" class="nh-m-0">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-ghost btn-sm nh-c-danger" title="Delete" aria-label="Delete"><i class="fas fa-trash"></i></button>
                    </form>
                </div>
            </div>
            <?php endforeach; ?>
            
            <?php if (empty($communities)): ?>
            <div id="community-empty-state" style="text-align:center;padding:40px;color:var(--text-muted)">
                <i class="fas fa-users" style="font-size:32px;margin-bottom:12px;opacity:0.3;display:block"></i>
                <p class="nh-m-0 nh-fs-14">No communities found.</p>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- EDIT COMMUNITY MODAL -->
<div id="editCommunityModal" class="admin-modal" style="display:none" role="dialog" aria-modal="true" aria-labelledby="editCommunityModalTitle">
    <div class="admin-modal-overlay" data-csp-click="closeEditCommunityModal" aria-hidden="true"></div>
    <div class="admin-modal-container glass-card nh-maxw-480" >
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-20 nh-bb-border nh-pb-12">
            <h3 id="editCommunityModalTitle" class="nh-m-0 nh-ff-heading nh-c-text"><i class="fas fa-edit"></i> Edit Community</h3>
            <button type="button" data-csp-click="closeEditCommunityModal" class="admin-modal-close nh-modal-close-44" aria-label="Close">&times;</button>
        </div>
        
        <form id="editCommunityForm" method="POST" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <div class="form-group">
                <label for="edit_name">Community Name</label>
                <input type="text" name="name" id="edit_name" class="form-control" required>
            </div>
            <div class="form-group">
                <label for="edit_description">Description</label>
                <textarea name="description" id="edit_description" class="form-control" style="height:80px"></textarea>
            </div>
            <div class="form-group">
                <label for="edit_icon">Icon (Font Awesome) <span class="nh-fw-400 nh-c-muted">(Fallback)</span></label>
                <input type="text" name="icon" id="edit_icon" class="form-control">
            </div>
            
            <div class="form-group">
                <label for="edit_community_image">Community Logo Image (Optional)</label>
                <div class="nh-d-flex nh-ai-center nh-gap-12 nh-mb-8">
                    <div id="edit_image_preview_container" style="width:40px; height:40px; border-radius:8px; display:flex; align-items:center; justify-content:center; overflow:hidden; background:var(--border-color)">
                        <img id="edit_image_preview" src="" width="40" height="40" style="width:100%; height:100%; object-fit:cover; display:none" loading="lazy" decoding="async" alt="Image preview">
                        <i id="edit_icon_preview" class="fas fa-users nh-c-muted nh-fs-16"></i>
                    </div>
                    <span class="nh-fs-12 nh-c-muted">Current logo</span>
                </div>
                <input type="file" id="edit_community_image" name="community_image" class="form-control" accept="image/*">
                <div id="remove_image_wrapper" style="margin-top:8px; display:none">
                    <label for="edit_remove_image" class="nh-d-iflex nh-ai-center nh-gap-6 nh-fw-400 nh-cur-pointer">
                        <input type="checkbox" name="remove_image" id="edit_remove_image" value="1">
                        <span class="nh-fs-13 nh-c-danger">Remove existing logo image</span>
                    </label>
                </div>
            </div>
            
            <div class="form-group">
                <label for="edit_cover_color">Cover Color</label>
                <input type="color" name="cover_color" id="edit_cover_color" class="form-control" style="height:40px">
            </div>
            <div class="form-group">
                <label for="edit_category">Category</label>
                <select name="category" id="edit_category" aria-label="Edit community category" class="form-control">
                    <option value="industry">Industry</option>
                    <option value="skill">Skill</option>
                    <option value="career">Career</option>
                    <option value="general">General</option>
                </select>
            </div>
            
            <div class="admin-modal-footer mt-4 nh-d-flex nh-jc-end nh-gap-8 nh-bt-border nh-pt-12">
                <button type="button" data-csp-click="closeEditCommunityModal" class="btn btn-ghost btn-sm">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<link rel="stylesheet" href="<?= asset('css/admin/communities.css') ?>">

<script nonce="<?= cspNonce() ?>">
(function() {
    var bindTab = typeof window.registerTabListener === 'function'
        ? window.registerTabListener
        : function(target, evt, fn, opts) { target.addEventListener(evt, fn, opts); };

    function openEditCommunityModal(c) {
        document.getElementById('edit_name').value = c.name;
        document.getElementById('edit_description').value = c.description || '';
        document.getElementById('edit_icon').value = c.icon || 'fa-users';
        document.getElementById('edit_cover_color').value = c.cover_color || '#6c63ff';
        document.getElementById('edit_category').value = c.category || 'general';

        var imgPreview = document.getElementById('edit_image_preview');
        var iconPreview = document.getElementById('edit_icon_preview');
        var removeWrapper = document.getElementById('remove_image_wrapper');
        var removeCheckbox = document.getElementById('edit_remove_image');

        removeCheckbox.checked = false;

        if (c.image_path) {
            imgPreview.src = '<?= asset("uploads") ?>/' + c.image_path;
            imgPreview.style.display = 'block';
            iconPreview.style.display = 'none';
            removeWrapper.style.display = 'block';
        } else {
            imgPreview.style.display = 'none';
            iconPreview.className = 'fas ' + (c.icon || 'fa-users');
            iconPreview.style.display = 'block';
            removeWrapper.style.display = 'none';
        }

        document.getElementById('editCommunityForm').action = '<?= url("/admin/communities/update") ?>/' + c.id;
        var modal = document.getElementById('editCommunityModal');
        if (!modal) return;
        modal.style.display = 'flex';
        setTimeout(function() { modal.classList.add('show'); }, 10);
    }

    function closeEditCommunityModal() {
        var modal = document.getElementById('editCommunityModal');
        if (!modal) return;
        modal.classList.remove('show');
        setTimeout(function() { modal.style.display = 'none'; }, 300);
    }

    function filterCommunities(filter, btn) {
        var buttons = document.querySelectorAll('.community-filter-btn');
        buttons.forEach(function(b) {
            b.style.background = 'none';
            b.style.color = 'var(--text-secondary)';
            b.classList.remove('active');
            var badge = b.querySelector('span');
            if (badge) {
                badge.style.background = 'rgba(100,116,139,0.16)';
                badge.style.color = 'var(--text-primary)';
            }
        });

        btn.style.background = 'var(--primary)';
        btn.style.color = '#fff';
        btn.classList.add('active');
        var activeBadge = btn.querySelector('span');
        if (activeBadge) {
            activeBadge.style.background = 'rgba(15,23,42,0.42)';
            activeBadge.style.color = '#fff';
        }

        var items = document.querySelectorAll('.community-item-card');
        var visibleCount = 0;
        items.forEach(function(item) {
            var isActive = item.getAttribute('data-active') === '1';
            if (filter === 'all' || (filter === 'active' && isActive) || (filter === 'inactive' && !isActive)) {
                item.style.display = 'flex';
                visibleCount++;
            } else {
                item.style.display = 'none';
            }
        });

        var emptyState = document.getElementById('community-empty-state');
        if (visibleCount === 0) {
            if (!emptyState) {
                var container = document.getElementById('communities-list-container');
                emptyState = document.createElement('div');
                emptyState.id = 'community-empty-state';
                emptyState.style.textAlign = 'center';
                emptyState.style.padding = '40px';
                emptyState.style.color = 'var(--text-muted)';
                emptyState.innerHTML = '<i class="fas fa-users" style="font-size:32px;margin-bottom:12px;opacity:0.3;display:block"></i><p style="margin:0;font-size:14px">No ' + filter + ' communities found.</p>';
                container.appendChild(emptyState);
            } else {
                emptyState.style.display = 'block';
                emptyState.querySelector('p').textContent = 'No ' + filter + ' communities found.';
            }
        } else if (emptyState) {
            emptyState.style.display = 'none';
        }
    }

    bindTab(window, 'click', function(event) {
        var modal = document.getElementById('editCommunityModal');
        if (event.target === modal) {
            closeEditCommunityModal();
        }
    });

    bindTab(document, 'keydown', function(ev) {
        if (ev.key === 'Escape') {
            closeEditCommunityModal();
        }
    });

    if (window.NexHireActions && typeof window.NexHireActions.register === 'function') {
        window.NexHireActions.register({
            filterCommunities: filterCommunities,
            openEditCommunityModal: openEditCommunityModal,
            closeEditCommunityModal: closeEditCommunityModal
        });
    }
})();
</script>
