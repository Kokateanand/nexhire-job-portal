<?php
$rawGroup = $_GET['group'] ?? 'public_header';
$allowedGroups = ['public_header','public_footer_seekers','public_footer_employers','public_footer_company','public_tools','seeker_dashboard','recruiter_dashboard'];
$activeGroup = in_array($rawGroup, $allowedGroups, true) ? $rawGroup : 'public_header';
$groups = [
    'public_header' => 'Public Header',
    'public_footer_seekers' => 'Footer - Seekers',
    'public_footer_employers' => 'Footer - Employers',
    'public_footer_company' => 'Footer - Company',
    'public_tools' => 'Public Tools',
    'seeker_dashboard' => 'Seeker Sidebar',
    'recruiter_dashboard' => 'Recruiter Sidebar'
];
?>
<div class="dashboard-header">
    <div>
        <h1 class="dashboard-title">Navigation Menus Management</h1>
        <p class="dashboard-subtitle">Control the layout and ordering of links across public navigation headers, footers, and dashboard sidebars.</p>
    </div>
    <div>
        <button type="button" data-csp-click="openAddModal" class="btn btn-primary"><i class="fas fa-plus"></i> Add Menu Link</button>
    </div>
</div>

<div class="grid grid-3 gap-3">
    <!-- Left Group Navigation Tabs -->
    <div class="grid-col-1">
        <div class="dashboard-card nh-p-10">
            <ul class="profile-tabs nh-list-none nh-p-0 nh-m-0" role="tablist">
                <?php foreach ($groups as $grpKey => $grpName): ?>
                    <li class="profile-tab <?= $activeGroup === $grpKey ? 'active' : '' ?> nh-p-12-16 nh-br-8 nh-cur-pointer nh-d-flex nh-ai-center nh-gap-12 nh-tr-300 nh-mb-4" data-tab="<?= e($grpKey) ?>">
                        <i class="fas <?= match($grpKey) {
                            'public_header' => 'fa-bars',
                            'public_footer_seekers' => 'fa-graduation-cap',
                            'public_footer_employers' => 'fa-briefcase',
                            'public_footer_company' => 'fa-building',
                            'public_tools' => 'fa-wrench',
                            'seeker_dashboard' => 'fa-user-graduate',
                            'recruiter_dashboard' => 'fa-user-tie',
                            default => 'fa-link'
                        } ?>" style="width:20px; text-align:center; color:var(--primary)"></i>
                        <strong><?= e($grpName) ?></strong>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>

    <!-- Right Listings Panel -->
    <div class="grid-col-2">
        <?php foreach ($groups as $grpKey => $grpName): ?>
            <div class="tab-content-panel <?= $activeGroup === $grpKey ? 'active' : '' ?>" id="tab-<?= e($grpKey) ?>" style="display: <?= $activeGroup === $grpKey ? 'block' : 'none' ?>">
                <form action="<?= url('/admin/menus/reorder') ?>" method="POST">
                    <?= csrf_field() ?>
                    <div class="dashboard-card">
                        <div class="dashboard-card-header" style="display:flex; justify-content:between; align-items:center">
                            <h3 class="dashboard-card-title"><?= e($grpName) ?> Links</h3>
                            <button type="submit" class="btn btn-secondary btn-sm nh-ml-auto"><i class="fas fa-sort-amount-down"></i> Save Sort Order</button>
                        </div>
                        
                        <div class="table-responsive">
                            <table class="table nh-w-100">
                                <thead>
                                    <tr>
                                        <th scope="col" style="width:68px">Seq</th>
                                        <th scope="col">Label / Name</th>
                                        <th scope="col">Target Path</th>
                                        <th scope="col" style="width:64px">Icon</th>
                                        <th scope="col" style="width:110px">Visibility</th>
                                        <th scope="col" style="width:82px">Status</th>
                                        <th scope="col" class="nh-ta-right" style="min-width:130px">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($menus[$grpKey])): ?>
                                        <tr>
                                            <td colspan="7" style="text-align:center; padding:30px; color:var(--text-muted)">
                                                <i class="fas fa-link nh-fs-24 nh-d-block nh-mb-8"></i>
                                                No menu links found in this category. Click 'Add Menu Link' to create one.
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($menus[$grpKey] as $item): ?>
                                            <tr>
                                                <td class="nh-d-flex nh-ai-center nh-gap-6 nh-b-none">
                                                    <input type="number" name="sort_orders[<?= (int)$item['id'] ?>]" class="sort-order-input" aria-label="Sort order for <?= e($item['label']) ?>" value="<?= e($item['sort_order']) ?>" style="width:52px; min-width:48px; padding:4px; border-radius:4px; text-align:center; border:1px solid var(--border-color)">
                                                    <div style="display:flex; flex-direction:column; gap:2px">
                                                        <button type="button" data-csp-click="moveMenuRow" data-csp-arg0-type="this" data-csp-arg1="up" class="menu-reorder-btn" style="background:none; border:none; padding:0; line-height:1; cursor:pointer; font-size:12px; transition:color 0.15s;" title="Move Up" aria-label="Move Up"><i class="fas fa-caret-up"></i></button>
                                                        <button type="button" data-csp-click="moveMenuRow" data-csp-arg0-type="this" data-csp-arg1="down" class="menu-reorder-btn" style="background:none; border:none; padding:0; line-height:1; cursor:pointer; font-size:12px; transition:color 0.15s;" title="Move Down" aria-label="Move Down"><i class="fas fa-caret-down"></i></button>
                                                    </div>
                                                </td>
                                                <td>
                                                    <strong><?= e($item['label']) ?></strong>
                                                    <?php if (strpos($item['link_path'], '#section:') === 0): ?>
                                                        <span class="badge" style="background:#5856d6; color:white; font-size:10px; margin-left:6px">Section Header</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <code class="nh-bg-sec nh-p-2-6 nh-br-4"><?= e($item['link_path']) ?></code>
                                                </td>
                                                <td class="nh-ta-center">
                                                    <?php if ($item['icon_class']): ?>
                                                        <i class="<?= e($item['icon_class']) ?> nh-fs-16 nh-c-primary" title="<?= e($item['icon_class']) ?>"></i>
                                                    <?php else: ?>
                                                        <span class="nh-c-muted nh-fs-12">-</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php
                                                    $visScope = (string)($item['visibility_scope'] ?? 'all');
                                                    $visLabel = match($visScope) {
                                                        'guest' => 'Guests Only',
                                                        'authenticated' => 'Logged-In',
                                                        'jobseeker' => 'Job Seekers',
                                                        'recruiter' => 'Recruiters',
                                                        'recruiter_owner_admin' => 'Owner / Admin',
                                                        'recruiter_hiring' => 'Hiring Team',
                                                        default => 'All'
                                                    };
                                                    $visColor = match($visScope) {
                                                        'guest' => '#64748b',
                                                        'authenticated' => '#0284c7',
                                                        'jobseeker' => '#10b981',
                                                        'recruiter', 'recruiter_owner_admin', 'recruiter_hiring' => '#8b5cf6',
                                                        default => '#4f46e5'
                                                    };
                                                    ?>
                                                    <span class="badge" style="background:<?= e($visColor) ?>1a; color:<?= e($visColor) ?>; border:1px solid <?= e($visColor) ?>40; font-size:11px; font-weight:600;"><?= e($visLabel) ?></span>
                                                </td>
                                                <td>
                                                    <span class="badge badge-<?= $item['is_active'] ? 'success' : 'danger' ?>">
                                                        <?= $item['is_active'] ? 'Active' : 'Disabled' ?>
                                                    </span>
                                                </td>
                                                <td class="nh-ta-right">
                                                    <button type="button" class="btn btn-ghost btn-sm nh-p-4-8 nh-fs-12 nh-c-primary" data-csp-click="openEditModal" data-csp-arg0="<?= e(json_encode($item)) ?>" data-csp-arg0-type="json" title="Edit item"><i class="fas fa-edit"></i> Edit</button>
                                                    <button type="button" class="btn btn-ghost btn-sm nh-p-4-8 nh-fs-12 nh-c-danger" data-csp-click="confirmDelete" data-csp-arg0="<?= (int)$item['id'] ?>" data-csp-arg0-type="number" title="Delete item"><i class="fas fa-trash-alt"></i> Delete</button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </form>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<link rel="stylesheet" href="<?= asset('css/admin/menus.css') ?>">

<!-- ADD MODAL -->
<div id="addMenuModal" class="admin-modal" style="display:none" role="dialog" aria-modal="true" aria-labelledby="addMenuModalTitle">
    <div class="admin-modal-overlay" data-csp-click="closeAddModal" aria-hidden="true"></div>
    <div class="admin-modal-container nh-maxw-450" >
        <div class="admin-modal-header">
            <h3 id="addMenuModalTitle">Add Menu Link</h3>
            <button type="button" class="admin-modal-close nh-modal-close-44" data-csp-click="closeAddModal" aria-label="Close">&times;</button>
        </div>
        
        <form action="<?= url('/admin/menus/store') ?>" method="POST">
            <?= csrf_field() ?>
            
            <div class="form-group nh-mb-16">
                <label for="add_menu_group" class="nh-fw-600 nh-d-block nh-mb-6 nh-c-text">Menu Category / Group</label>
                <select name="menu_group" id="add_menu_group" style="width:100%; padding:10px; border-radius:8px; border:1px solid var(--border-color); background:var(--bg-primary); color:var(--text-primary)">
                    <?php foreach ($groups as $grpKey => $grpName): ?>
                        <option value="<?= e($grpKey) ?>" <?= $activeGroup === $grpKey ? 'selected' : '' ?>><?= e($grpName) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group nh-mb-16">
                <label for="add_label" class="nh-fw-600 nh-d-block nh-mb-6 nh-c-text">Link Label</label>
                <input type="text" id="add_label" name="label" required placeholder="e.g. Home, Dashboard" style="width:100%; padding:10px; border-radius:8px; border:1px solid var(--border-color); background:var(--bg-primary); color:var(--text-primary)">
            </div>
            
            <div class="form-group nh-mb-16">
                <label for="add_link_path" class="nh-fw-600 nh-d-block nh-mb-6 nh-c-text">Target Link Path</label>
                <input type="text" id="add_link_path" name="link_path" required placeholder="e.g. /jobs, or #section:AI Career Suite" style="width:100%; padding:10px; border-radius:8px; border:1px solid var(--border-color); background:var(--bg-primary); color:var(--text-primary)">
                <small class="nh-c-muted nh-d-block nh-mt-4">For section separators in sidebars, use prefix <code>#section:Section Name</code></small>
            </div>
            
            <div class="form-group nh-mb-16">
                <label for="add_icon_class" class="nh-fw-600 nh-d-block nh-mb-6 nh-c-text">FontAwesome Icon Class</label>
                <input type="text" id="add_icon_class" name="icon_class" placeholder="e.g. fas fa-th-large (optional)" style="width:100%; padding:10px; border-radius:8px; border:1px solid var(--border-color); background:var(--bg-primary); color:var(--text-primary)">
            </div>
            
            <div class="form-group nh-mb-16 nh-d-flex nh-gap-16">
                <div class="nh-flex-1">
                    <label for="add_sort_order" class="nh-fw-600 nh-d-block nh-mb-6 nh-c-text">Sort Order</label>
                    <input type="number" id="add_sort_order" name="sort_order" value="0" style="width:100%; padding:10px; border-radius:8px; border:1px solid var(--border-color); background:var(--bg-primary); color:var(--text-primary)">
                </div>
                <div class="nh-flex-1">
                    <label for="add_is_active" class="nh-fw-600 nh-d-block nh-mb-6 nh-c-text">Status</label>
                    <select id="add_is_active" name="is_active" style="width:100%; padding:10px; border-radius:8px; border:1px solid var(--border-color); background:var(--bg-primary); color:var(--text-primary)">
                        <option value="1">Active</option>
                        <option value="0">Disabled</option>
                    </select>
                </div>
            </div>

            <div class="form-group nh-mb-16">
                <label for="add_visibility_scope" class="nh-fw-600 nh-d-block nh-mb-6 nh-c-text">Role / Audience Visibility</label>
                <select name="visibility_scope" id="add_visibility_scope" style="width:100%; padding:10px; border-radius:8px; border:1px solid var(--border-color); background:var(--bg-primary); color:var(--text-primary)">
                    <?php $visOpts = function_exists('getMenuVisibilityOptions') ? getMenuVisibilityOptions() : ['all' => 'Everyone (Guests & All Users)']; ?>
                    <?php foreach ($visOpts as $vKey => $vText): ?>
                        <option value="<?= e($vKey) ?>"><?= e($vText) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div style="display:flex; justify-content:end; gap:10px; margin-top:24px; border-top:1px solid var(--border-color); padding-top:16px">
                <button type="button" data-csp-click="closeAddModal" class="btn btn-ghost">Cancel</button>
                <button type="submit" class="btn btn-primary">Create Item</button>
            </div>
        </form>
    </div>
</div>

<!-- EDIT MODAL -->
<div id="editMenuModal" class="admin-modal" style="display:none" role="dialog" aria-modal="true" aria-labelledby="editMenuModalTitle">
    <div class="admin-modal-overlay" data-csp-click="closeEditModal" aria-hidden="true"></div>
    <div class="admin-modal-container nh-maxw-450" >
        <div class="admin-modal-header">
            <h3 id="editMenuModalTitle">Edit Menu Link</h3>
            <button type="button" class="admin-modal-close nh-modal-close-44" data-csp-click="closeEditModal" aria-label="Close">&times;</button>
        </div>
        
        <form id="editForm" action="" method="POST">
            <?= csrf_field() ?>
            
            <div class="form-group nh-mb-16">
                <label for="edit_label" class="nh-fw-600 nh-d-block nh-mb-6 nh-c-text">Link Label</label>
                <input type="text" name="label" id="edit_label" required style="width:100%; padding:10px; border-radius:8px; border:1px solid var(--border-color); background:var(--bg-primary); color:var(--text-primary)">
            </div>
            
            <div class="form-group nh-mb-16">
                <label for="edit_link_path" class="nh-fw-600 nh-d-block nh-mb-6 nh-c-text">Target Link Path</label>
                <input type="text" name="link_path" id="edit_link_path" required style="width:100%; padding:10px; border-radius:8px; border:1px solid var(--border-color); background:var(--bg-primary); color:var(--text-primary)">
            </div>
            
            <div class="form-group nh-mb-16">
                <label for="edit_icon_class" class="nh-fw-600 nh-d-block nh-mb-6 nh-c-text">FontAwesome Icon Class</label>
                <input type="text" name="icon_class" id="edit_icon_class" style="width:100%; padding:10px; border-radius:8px; border:1px solid var(--border-color); background:var(--bg-primary); color:var(--text-primary)">
            </div>
            
            <div class="form-group nh-mb-16 nh-d-flex nh-gap-16">
                <div class="nh-flex-1">
                    <label for="edit_sort_order" class="nh-fw-600 nh-d-block nh-mb-6 nh-c-text">Sort Order</label>
                    <input type="number" name="sort_order" id="edit_sort_order" style="width:100%; padding:10px; border-radius:8px; border:1px solid var(--border-color); background:var(--bg-primary); color:var(--text-primary)">
                </div>
                <div class="nh-flex-1">
                    <label for="edit_is_active" class="nh-fw-600 nh-d-block nh-mb-6 nh-c-text">Status</label>
                    <select name="is_active" id="edit_is_active" style="width:100%; padding:10px; border-radius:8px; border:1px solid var(--border-color); background:var(--bg-primary); color:var(--text-primary)">
                        <option value="1">Active</option>
                        <option value="0">Disabled</option>
                    </select>
                </div>
            </div>

            <div class="form-group nh-mb-16">
                <label for="edit_visibility_scope" class="nh-fw-600 nh-d-block nh-mb-6 nh-c-text">Role / Audience Visibility</label>
                <select name="visibility_scope" id="edit_visibility_scope" style="width:100%; padding:10px; border-radius:8px; border:1px solid var(--border-color); background:var(--bg-primary); color:var(--text-primary)">
                    <?php $visOptsEdit = function_exists('getMenuVisibilityOptions') ? getMenuVisibilityOptions() : ['all' => 'Everyone (Guests & All Users)']; ?>
                    <?php foreach ($visOptsEdit as $vKey => $vText): ?>
                        <option value="<?= e($vKey) ?>"><?= e($vText) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div style="display:flex; justify-content:end; gap:10px; margin-top:24px; border-top:1px solid var(--border-color); padding-top:16px">
                <button type="button" data-csp-click="closeEditModal" class="btn btn-ghost">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<!-- DELETE FORM (HIDDEN) -->
<form id="deleteForm" action="" method="POST" style="display:none">
    <?= csrf_field() ?>
</form>

<script nonce="<?= cspNonce() ?>">
(function() {
    var bindTab = typeof window.registerTabListener === 'function'
        ? window.registerTabListener
        : function(target, evt, fn, opts) { target.addEventListener(evt, fn, opts); };

    function initMenuTabs() {
        var tabs = document.querySelectorAll('.profile-tab');
        var panels = document.querySelectorAll('.tab-content-panel');

        function activateTab(tabEl) {
            if (!tabEl) return;
            tabs.forEach(function(t) {
                t.classList.remove('active');
                t.setAttribute('aria-selected', 'false');
            });
            panels.forEach(function(p) { p.style.display = 'none'; });

            tabEl.classList.add('active');
            tabEl.setAttribute('aria-selected', 'true');
            var grp = tabEl.dataset.tab;
            var targetPanel = document.getElementById('tab-' + grp);
            if (targetPanel) targetPanel.style.display = 'block';

            var selectEl = document.getElementById('add_menu_group');
            if (selectEl) selectEl.value = grp;

            var nextUrl = new URL(window.location.href);
            nextUrl.searchParams.set('group', grp);
            window.history.replaceState({}, '', nextUrl);
        }

        tabs.forEach(function(tab) {
            if (tab.dataset.nhTabBound === '1') return;
            tab.dataset.nhTabBound = '1';
            tab.setAttribute('tabindex', '0');
            tab.setAttribute('role', 'tab');
            tab.setAttribute('aria-selected', tab.classList.contains('active') ? 'true' : 'false');
            tab.addEventListener('click', function() { activateTab(this); });
            tab.addEventListener('keydown', function(e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    activateTab(this);
                }
            });
        });
    }

    function openAddModal() {
        var modal = document.getElementById('addMenuModal');
        if (!modal) return;
        modal.style.display = 'flex';
        setTimeout(function() { modal.classList.add('show'); }, 10);
    }

    function closeAddModal() {
        var modal = document.getElementById('addMenuModal');
        if (!modal) return;
        modal.classList.remove('show');
        setTimeout(function() { modal.style.display = 'none'; }, 300);
    }

    function openEditModal(item) {
        document.getElementById('edit_label').value = item.label;
        document.getElementById('edit_link_path').value = item.link_path;
        document.getElementById('edit_icon_class').value = item.icon_class || '';
        document.getElementById('edit_sort_order').value = item.sort_order;
        document.getElementById('edit_is_active').value = item.is_active;
        var visSelect = document.getElementById('edit_visibility_scope');
        if (visSelect) visSelect.value = item.visibility_scope || 'all';

        var form = document.getElementById('editForm');
        form.action = "<?= url('/admin/menus/update') ?>/" + item.id;

        var modal = document.getElementById('editMenuModal');
        if (!modal) return;
        modal.style.display = 'flex';
        setTimeout(function() { modal.classList.add('show'); }, 10);
    }

    function closeEditModal() {
        var modal = document.getElementById('editMenuModal');
        if (!modal) return;
        modal.classList.remove('show');
        setTimeout(function() { modal.style.display = 'none'; }, 300);
    }

    function submitDeleteMenu(id) {
        var form = document.getElementById('deleteForm');
        if (!form) return;
        var metaCsrf = document.querySelector('meta[name="csrf-token"]');
        var csrfInput = form.querySelector('input[name="_csrf_token"]');
        if (metaCsrf && metaCsrf.getAttribute('content') && csrfInput) {
            csrfInput.value = metaCsrf.getAttribute('content');
        }
        form.action = "<?= url('/admin/menus/delete') ?>/" + id;
        form.submit();
    }

    function confirmDelete(id) {
        var msg = 'Are you sure you want to delete this menu link? This action cannot be undone.';
        if (typeof window.confirmModal === 'function') {
            window.confirmModal({
                title: 'Delete Menu Link',
                message: msg,
                confirmText: 'Delete Link',
                cancelText: 'Cancel',
                type: 'danger'
            }).then(function(confirmed) {
                if (confirmed) submitDeleteMenu(id);
            });
            return;
        }
        submitDeleteMenu(id);
    }

    function moveMenuRow(btn, direction) {
        var row = btn.closest('tr');
        if (!row) return;
        var tbody = row.parentNode;
        if (direction === 'up') {
            var prev = row.previousElementSibling;
            if (prev) tbody.insertBefore(row, prev);
        } else {
            var next = row.nextElementSibling;
            if (next) tbody.insertBefore(next, row);
        }
        var seq = 10;
        tbody.querySelectorAll('.sort-order-input').forEach(function(input) {
            input.value = seq;
            seq += 10;
        });
    }

    initMenuTabs();

    bindTab(document, 'keydown', function(ev) {
        if (ev.key === 'Escape') {
            closeAddModal();
            closeEditModal();
        }
    });

    if (window.NexHireActions && typeof window.NexHireActions.register === 'function') {
        window.NexHireActions.register({
            openAddModal: openAddModal,
            closeAddModal: closeAddModal,
            openEditModal: openEditModal,
            closeEditModal: closeEditModal,
            confirmDelete: confirmDelete,
            moveMenuRow: moveMenuRow
        });
    }
})();
</script>
