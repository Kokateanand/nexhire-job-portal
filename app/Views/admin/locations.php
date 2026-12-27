<div class="dashboard-header mb-4">
    <div>
        <div class="loc-breadcrumb">
            <a href="<?= url('/admin') ?>"><i class="fas fa-home"></i> Dashboard</a>
            <i class="fas fa-chevron-right loc-sep"></i>
            <span>Locations</span>
        </div>
        <h1 class="dashboard-title">
            <i class="fas fa-map-marked-alt nh-c-primary nh-mr-8"></i>
            Manage Locations
        </h1>
        <p class="dashboard-subtitle">Configure the universal address hierarchy (State &rarr; District &rarr; Taluka &rarr; Village &rarr; PIN Code) used across candidate profiles, job postings, and location filters.</p>
    </div>
</div>

<!-- Location Hierarchy CSV Import Section -->
<div class="dashboard-card loc-bulk-card mb-4">
    <div class="loc-bulk-content">
        <div class="loc-bulk-info">
            <div class="loc-bulk-icon">
                <i class="fas fa-file-csv"></i>
            </div>
            <div>
                <h3 class="loc-bulk-title">Import Locations CSV</h3>
                <p class="loc-bulk-desc">
                    Download the official CSV template, fill in your location data (State, District, Taluka, Village, Pincode), and upload to batch-import entire regions.
                </p>
            </div>
        </div>
        <div class="loc-bulk-actions">
            <a href="<?= url('/admin/data-exchange?entity=locations') ?>" class="btn btn-outline-secondary loc-btn-action">
                <i class="fas fa-exchange-alt"></i>
                <span>Data Exchange (XLSX / Mapping / Undo)</span>
            </a>
            <a href="<?= url('/admin/locations/download-template') ?>" class="btn btn-outline-secondary loc-btn-action">
                <i class="fas fa-download"></i>
                <span>Download Template</span>
            </a>
            <form action="<?= url('/admin/locations/import-csv') ?>" method="POST" enctype="multipart/form-data" class="m-0" id="csvImportForm">
                <?= csrf_field() ?>
                <label class="btn btn-primary loc-btn-action nh-cur-pointer nh-m-0">
                    <i class="fas fa-upload"></i>
                    <span>Upload CSV</span>
                    <input type="file" name="csv_file" accept=".csv" style="display:none" data-auto-submit="1">
                </label>
            </form>
        </div>
    </div>
</div>

<!-- Statistics Cards -->
<div class="loc-stats-grid mb-4">
    <div class="dashboard-card loc-stat-card loc-stat-states">
        <div class="loc-stat-header">
            <span class="loc-stat-label">States</span>
            <div class="loc-stat-icon-wrap"><i class="fas fa-map-marked-alt"></i></div>
        </div>
        <div class="loc-stat-val" id="statCount"><?= number_format($stats['states'] ?? 0) ?></div>
        <div class="loc-stat-sub">Across India</div>
    </div>
    <div class="dashboard-card loc-stat-card loc-stat-districts">
        <div class="loc-stat-header">
            <span class="loc-stat-label">Districts</span>
            <div class="loc-stat-icon-wrap"><i class="fas fa-city"></i></div>
        </div>
        <div class="loc-stat-val" id="distCount"><?= number_format($stats['districts'] ?? 0) ?></div>
        <div class="loc-stat-sub">Configured districts</div>
    </div>
    <div class="dashboard-card loc-stat-card loc-stat-talukas">
        <div class="loc-stat-header">
            <span class="loc-stat-label">Talukas</span>
            <div class="loc-stat-icon-wrap"><i class="fas fa-layer-group"></i></div>
        </div>
        <div class="loc-stat-val" id="talCount"><?= number_format($stats['talukas'] ?? 0) ?></div>
        <div class="loc-stat-sub">Sub-districts / Tehsils</div>
    </div>
    <div class="dashboard-card loc-stat-card loc-stat-villages">
        <div class="loc-stat-header">
            <span class="loc-stat-label">Villages &amp; Towns</span>
            <div class="loc-stat-icon-wrap"><i class="fas fa-home"></i></div>
        </div>
        <div class="loc-stat-val" id="villCount"><?= number_format($stats['villages'] ?? 0) ?></div>
        <div class="loc-stat-sub">With linked PIN codes</div>
    </div>
</div>

<!-- Toast notification -->
<div id="locToast" class="loc-toast" style="display:none;"></div>

<!-- 4-Panel Hierarchy CRUD Container -->
<div class="dashboard-card loc-hierarchy-card p-0">
    <div class="loc-hierarchy-header">
        <div class="loc-hierarchy-title-wrap">
            <div class="loc-hierarchy-icon"><i class="fas fa-sitemap"></i></div>
            <div>
                <h3 class="loc-hierarchy-title">
                    <span>State</span>
                    <i class="fas fa-chevron-right loc-title-sep"></i>
                    <span>District</span>
                    <i class="fas fa-chevron-right loc-title-sep"></i>
                    <span>Taluka</span>
                    <i class="fas fa-chevron-right loc-title-sep"></i>
                    <span>Village &amp; PIN</span>
                </h3>
                <p class="loc-hierarchy-desc">
                    Click an item to view sub-locations. Add, edit, or remove items at any tier. Updates are synchronized immediately across all portals.
                </p>
            </div>
        </div>
        <div class="loc-hierarchy-badge-wrap">
            <span class="loc-badge-live"><i class="fas fa-circle"></i> Live Sync</span>
        </div>
    </div>

    <!-- Mobile & Tablet Stage Navigation Tabs -->
    <div class="loc-stage-tabs" id="locStageTabs">
        <button type="button" class="loc-stage-tab active" data-stage="0" data-csp-click="switchStage" data-csp-arg0="0" data-csp-arg0-type="number">
            <i class="fas fa-map-marked-alt"></i>
            <span class="loc-tab-text">States</span>
            <span class="loc-tab-badge" id="tabStatesCount"><?= count($allStates) ?></span>
        </button>
        <button type="button" class="loc-stage-tab" data-stage="1" data-csp-click="switchStage" data-csp-arg0="1" data-csp-arg0-type="number">
            <i class="fas fa-city"></i>
            <span class="loc-tab-text">Districts</span>
            <span class="loc-tab-badge" id="tabDistCount">&mdash;</span>
        </button>
        <button type="button" class="loc-stage-tab" data-stage="2" data-csp-click="switchStage" data-csp-arg0="2" data-csp-arg0-type="number">
            <i class="fas fa-layer-group"></i>
            <span class="loc-tab-text">Talukas</span>
            <span class="loc-tab-badge" id="tabTalCount">&mdash;</span>
        </button>
        <button type="button" class="loc-stage-tab" data-stage="3" data-csp-click="switchStage" data-csp-arg0="3" data-csp-arg0-type="number">
            <i class="fas fa-home"></i>
            <span class="loc-tab-text">Villages</span>
            <span class="loc-tab-badge" id="tabVillCount">&mdash;</span>
        </button>
    </div>

    <!-- 4 Panels Grid / Swipe Track -->
    <div class="loc-panels-track" id="hierarchyGrid">
        <!-- Panel 1: States -->
        <div class="loc-panel loc-panel-1" id="panelStates">
            <div class="loc-panel-header">
                <span class="loc-panel-title"><i class="fas fa-map-marked-alt"></i> States</span>
                <span class="loc-panel-count" id="statesPanelCount"><?= count($allStates) ?></span>
            </div>
            <div class="loc-panel-add">
                <div class="loc-input-group">
                    <label for="addStateInput" class="sr-only">New state name</label>
                    <input type="text" id="addStateInput" class="form-control form-control-sm" placeholder="New state name...">
                    <button type="button" class="btn btn-sm btn-primary" data-csp-click="addStateItem" title="Add State" aria-label="Add State"><i class="fas fa-plus"></i></button>
                </div>
            </div>
            <div class="loc-panel-search">
                <div class="loc-search-wrap">
                    <label for="searchStatesInput" class="sr-only">Search states</label>
                    <i class="fas fa-search loc-search-icon"></i>
                    <input type="text" id="searchStatesInput" class="form-control form-control-sm loc-search-input" placeholder="Search states..." data-csp-input="filterPanel" data-csp-arg0-type="this" data-csp-arg1="statesList">
                </div>
            </div>
            <div class="loc-panel-list" id="statesList">
                <?php foreach ($allStates as $s): ?>
                <div class="loc-item" data-id="<?= (int)$s['id'] ?>" data-name="<?= htmlspecialchars($s['name']) ?>" data-csp-click="selectStateRow" data-csp-arg0="<?= (int)$s['id'] ?>" data-csp-arg0-type="number" data-csp-arg1-type="this" data-csp-arg2-type="event">
                    <span class="loc-item-name" title="<?= htmlspecialchars($s['name']) ?>"><?= htmlspecialchars($s['name']) ?></span>
                    <span class="loc-item-meta">
                        <span class="loc-badge" title="Districts count"><?= (int)$s['district_count'] ?> dist</span>
                        <button type="button" class="loc-action-btn" data-stop-prop="1" data-csp-stop="1" data-csp-click="openEditModal" data-csp-arg0="states" data-csp-arg1="<?= (int)$s['id'] ?>" data-csp-arg1-type="number" data-csp-arg2="<?= e($s['name']) ?>" title="Edit" aria-label="Edit <?= e($s['name']) ?>"><i class="fas fa-pen"></i></button>
                        <button type="button" class="loc-action-btn loc-action-danger" data-stop-prop="1" data-csp-stop="1" data-csp-click="deleteItem" data-csp-arg0="states" data-csp-arg1="<?= (int)$s['id'] ?>" data-csp-arg1-type="number" data-csp-arg2="<?= e($s['name']) ?>" title="Delete" aria-label="Delete <?= e($s['name']) ?>"><i class="fas fa-trash"></i></button>
                    </span>
                    <i class="fas fa-chevron-right loc-item-arrow"></i>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Panel 2: Districts -->
        <div class="loc-panel loc-panel-2" id="panelDistricts">
            <div class="loc-mobile-nav">
                <button type="button" class="loc-btn-back" data-csp-click="switchStage" data-csp-arg0="0" data-csp-arg0-type="number"><i class="fas fa-arrow-left"></i> Back to States</button>
            </div>
            <div class="loc-panel-header">
                <span class="loc-panel-title"><i class="fas fa-city"></i> Districts</span>
                <span class="loc-panel-count" id="districtsPanelCount">&mdash;</span>
            </div>
            <div class="loc-panel-add" id="districtAddRow" style="display:none;">
                <div class="loc-input-group">
                    <label for="addDistrictInput" class="sr-only">New district name</label>
                    <input type="text" id="addDistrictInput" class="form-control form-control-sm" placeholder="New district name...">
                    <button type="button" class="btn btn-sm btn-primary" data-csp-click="addDistrictItem" title="Add District" aria-label="Add District"><i class="fas fa-plus"></i></button>
                </div>
            </div>
            <div class="loc-panel-search" id="districtSearchRow" style="display:none;">
                <div class="loc-search-wrap">
                    <label for="searchDistrictsInput" class="sr-only">Search districts</label>
                    <i class="fas fa-search loc-search-icon"></i>
                    <input type="text" id="searchDistrictsInput" class="form-control form-control-sm loc-search-input" placeholder="Search districts..." data-csp-input="filterPanel" data-csp-arg0-type="this" data-csp-arg1="districtsList">
                </div>
            </div>
            <div class="loc-panel-list" id="districtsList">
                <div class="loc-empty"><i class="fas fa-arrow-left"></i> Select a state to view districts</div>
            </div>
        </div>

        <!-- Panel 3: Talukas -->
        <div class="loc-panel loc-panel-3" id="panelTalukas">
            <div class="loc-mobile-nav">
                <button type="button" class="loc-btn-back" data-csp-click="switchStage" data-csp-arg0="1" data-csp-arg0-type="number"><i class="fas fa-arrow-left"></i> Back to Districts</button>
            </div>
            <div class="loc-panel-header">
                <span class="loc-panel-title"><i class="fas fa-layer-group"></i> Talukas</span>
                <span class="loc-panel-count" id="talukasPanelCount">&mdash;</span>
            </div>
            <div class="loc-panel-add" id="talukaAddRow" style="display:none;">
                <div class="loc-input-group">
                    <label for="addTalukaInput" class="sr-only">New taluka name</label>
                    <input type="text" id="addTalukaInput" class="form-control form-control-sm" placeholder="New taluka name...">
                    <button type="button" class="btn btn-sm btn-primary" data-csp-click="addTalukaItem" title="Add Taluka" aria-label="Add Taluka"><i class="fas fa-plus"></i></button>
                </div>
            </div>
            <div class="loc-panel-search" id="talukaSearchRow" style="display:none;">
                <div class="loc-search-wrap">
                    <label for="searchTalukasInput" class="sr-only">Search talukas</label>
                    <i class="fas fa-search loc-search-icon"></i>
                    <input type="text" id="searchTalukasInput" class="form-control form-control-sm loc-search-input" placeholder="Search talukas..." data-csp-input="filterPanel" data-csp-arg0-type="this" data-csp-arg1="talukasList">
                </div>
            </div>
            <div class="loc-panel-list" id="talukasList">
                <div class="loc-empty"><i class="fas fa-arrow-left"></i> Select a district to view talukas</div>
            </div>
        </div>

        <!-- Panel 4: Villages -->
        <div class="loc-panel loc-panel-4" id="panelVillages">
            <div class="loc-mobile-nav">
                <button type="button" class="loc-btn-back" data-csp-click="switchStage" data-csp-arg0="2" data-csp-arg0-type="number"><i class="fas fa-arrow-left"></i> Back to Talukas</button>
            </div>
            <div class="loc-panel-header">
                <span class="loc-panel-title"><i class="fas fa-home"></i> Villages &amp; PIN</span>
                <span class="loc-panel-count" id="villagesPanelCount">&mdash;</span>
            </div>
            <div class="loc-panel-add" id="villageAddRow" style="display:none;">
                <div class="loc-input-group loc-village-add-group">
                    <label for="addVillageInput" class="sr-only">Village or town name</label>
                    <input type="text" id="addVillageInput" class="form-control form-control-sm" placeholder="Village name..." style="flex: 2; min-width: 90px;">
                    <label for="addVillagePincode" class="sr-only">Pincode (optional)</label>
                    <input type="text" id="addVillagePincode" class="form-control form-control-sm" placeholder="PIN (opt)" maxlength="10" style="flex: 1; max-width: 85px;">
                    <button type="button" class="btn btn-sm btn-primary" data-csp-click="addVillageItem" title="Add Village" aria-label="Add Village"><i class="fas fa-plus"></i></button>
                </div>
            </div>
            <div class="loc-panel-search" id="villageSearchRow" style="display:none;">
                <div class="loc-search-wrap">
                    <label for="searchVillagesInput" class="sr-only">Search villages or PIN</label>
                    <i class="fas fa-search loc-search-icon"></i>
                    <input type="text" id="searchVillagesInput" class="form-control form-control-sm loc-search-input" placeholder="Search villages or PIN..." data-csp-input="filterVillagePanel" data-csp-arg0-type="this">
                </div>
            </div>
            <div class="loc-panel-list" id="villagesList">
                <div class="loc-empty"><i class="fas fa-arrow-left"></i> Select a taluka to view villages</div>
            </div>
        </div>
    </div>
</div>

<!-- Manual Compile & Import Section -->
<div class="loc-bottom-grid mt-4">
    <div class="dashboard-card loc-tool-card">
        <div class="loc-tool-header">
            <div class="loc-tool-icon loc-icon-sync"><i class="fas fa-sync-alt"></i></div>
            <div>
                <h3 class="loc-tool-title">Force Recompile Cache</h3>
                <p class="loc-tool-desc">
                    JSON cache files are recompiled automatically whenever you add, edit, or delete. Use this manual sync button only if the cache falls out of sync.
                </p>
            </div>
        </div>
        <form action="<?= url('/admin/locations/compile') ?>" method="POST" class="mt-3">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-primary loc-btn-full">
                <i class="fas fa-file-export"></i> Force Compile DB &rarr; JSON
            </button>
        </form>
    </div>

    <div class="dashboard-card loc-tool-card">
        <div class="loc-tool-header">
            <div class="loc-tool-icon loc-icon-pin"><i class="fas fa-cloud-upload-alt"></i></div>
            <div>
                <h3 class="loc-tool-title">Import Pincode Dataset</h3>
                <p class="loc-tool-desc">
                    Upload an official JSON or ZIP pincode dataset to auto-enrich all villages with accurate 6-digit Indian Postal PIN codes.
                </p>
            </div>
        </div>
        <form action="<?= url('/admin/locations/import-pincode') ?>" method="POST" enctype="multipart/form-data" class="mt-3">
            <?= csrf_field() ?>
            <div class="form-group mb-2">
                <input type="file" name="pincode_file" accept=".json,.zip" required class="form-control loc-file-input" aria-label="Pincode dataset JSON or ZIP file">
            </div>
            <button type="submit" class="btn btn-accent loc-btn-full">
                <i class="fas fa-upload"></i> Upload &amp; Import Dataset
            </button>
        </form>
    </div>
</div>

<!-- Clean In-App Modal for Editing Item -->
<div id="locEditModal" class="loc-modal" role="dialog" aria-modal="true" aria-labelledby="locModalTitle" style="display: none;" data-backdrop-hide="locEditModal">
    <div class="loc-modal-dialog">
        <div class="loc-modal-header">
            <h4 class="loc-modal-title" id="locModalTitle"><i class="fas fa-pen"></i> Edit Location</h4>
            <button type="button" class="loc-modal-close nh-modal-close-44" data-csp-click="closeEditModal" aria-label="Close">&times;</button>
        </div>
        <form id="locEditForm" data-csp-submit="submitEditModal" data-csp-arg0-type="event" data-csp-prevent="1">
            <div class="loc-modal-body">
                <input type="hidden" id="editItemType" value="">
                <input type="hidden" id="editItemId" value="">
                <div class="form-group mb-3">
                    <label class="form-label" for="editItemName">Name <span class="text-danger">*</span></label>
                    <input type="text" id="editItemName" class="form-control" required placeholder="Enter location name...">
                </div>
                <div class="form-group mb-3" id="editItemPincodeGroup" style="display: none;">
                    <label class="form-label" for="editItemPincode">PIN Code (Optional)</label>
                    <input type="text" id="editItemPincode" class="form-control" maxlength="10" placeholder="e.g. 414001">
                    <small class="text-muted">6-digit postal code linked to this village</small>
                </div>
            </div>
            <div class="loc-modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-csp-click="closeEditModal">Cancel</button>
                <button type="submit" class="btn btn-primary" id="editModalSaveBtn"><i class="fas fa-save"></i> Save Changes</button>
            </div>
        </form>
    </div>
</div>

<link rel="stylesheet" href="<?= asset('css/admin/locations.css') ?>">

<script nonce="<?= cspNonce() ?>">
(function() {
function getCsrfTokenValue() {
    var meta = document.querySelector('meta[name="csrf-token"]');
    return (meta && meta.getAttribute('content')) ? meta.getAttribute('content') : '<?= csrf_token() ?>';
}
const BASE = '<?= rtrim(BASE_URL, '/') ?>';
let selectedStateId = null, selectedDistrictId = null, selectedTalukaId = null;
let currentStageIndex = 0;

// ── Toast Notification ──────────────────────────────────────────
function showToast(msg, ok) {
    const t = document.getElementById('locToast');
    const icon = ok ? '<i class="fas fa-check-circle" style="font-size:16px;"></i>' : '<i class="fas fa-exclamation-circle" style="font-size:16px;"></i>';
    t.innerHTML = `${icon} <span>${escHtml(msg)}</span>`;
    t.style.background = ok ? '#059669' : '#dc2626';
    t.style.color = '#ffffff';
    t.style.display = 'flex';
    clearTimeout(t._timer);
    t._timer = setTimeout(() => { t.style.display = 'none'; }, 3500);
}

// ── Mobile/Tablet Stage Switching & Smooth Scroll ───────────────
function switchStage(stageIdx) {
    currentStageIndex = stageIdx;
    
    // Update Stage Tab active classes
    document.querySelectorAll('.loc-stage-tab').forEach((tab, idx) => {
        if (idx === stageIdx) {
            tab.classList.add('active');
        } else {
            tab.classList.remove('active');
        }
    });

    // On mobile / tablet screens, scroll track to the active panel
    const track = document.getElementById('hierarchyGrid');
    const panelIds = ['panelStates', 'panelDistricts', 'panelTalukas', 'panelVillages'];
    const targetPanel = document.getElementById(panelIds[stageIdx]);
    if (targetPanel && window.innerWidth <= 991) {
        track.scrollTo({
            left: targetPanel.offsetLeft,
            behavior: 'smooth'
        });
    }
}

// Update scroll position listener on mobile to keep tabs in sync if user swipes manually
function initLocationsScrollSync() {
    const track = document.getElementById('hierarchyGrid');
    if (track && !track.dataset.scrollBound) {
        track.dataset.scrollBound = '1';
        let scrollTimeout;
        track.addEventListener('scroll', () => {
            if (window.innerWidth > 991) return;
            clearTimeout(scrollTimeout);
            scrollTimeout = setTimeout(() => {
                const scrollLeft = track.scrollLeft;
                const panelWidth = track.clientWidth || 1;
                const activeIndex = Math.round(scrollLeft / panelWidth);
                if (activeIndex >= 0 && activeIndex <= 3 && activeIndex !== currentStageIndex) {
                    currentStageIndex = activeIndex;
                    document.querySelectorAll('.loc-stage-tab').forEach((tab, idx) => {
                        tab.classList.toggle('active', idx === activeIndex);
                    });
                }
            }, 80);
        });
    }
}
if (document.readyState !== 'loading') {
    initLocationsScrollSync();
} else {
    document.addEventListener('DOMContentLoaded', initLocationsScrollSync);
}
window.addEventListener('tab:loaded', initLocationsScrollSync);

// ── Search & Filter ─────────────────────────────────────────────
let locPanelFilterTimer = null;
function filterPanel(input, listId) {
    clearTimeout(locPanelFilterTimer);
    locPanelFilterTimer = setTimeout(() => {
        const q = input.value.toLowerCase().trim();
        document.querySelectorAll(`#${listId} .loc-item`).forEach(el => {
            const name = (el.dataset.name || '').toLowerCase();
            const targetDisplay = (!q || name.includes(q)) ? '' : 'none';
            if (el.style.display !== targetDisplay) el.style.display = targetDisplay;
        });
    }, 180);
}

let locVillageFilterTimer = null;
function filterVillagePanel(input) {
    clearTimeout(locVillageFilterTimer);
    locVillageFilterTimer = setTimeout(() => {
        const q = input.value.toLowerCase().trim();
        document.querySelectorAll('#villagesList .loc-item').forEach(el => {
            const name = (el.dataset.name || '').toLowerCase();
            const pin = (el.dataset.pincode || '').toLowerCase();
            const targetDisplay = (!q || name.includes(q) || pin.includes(q)) ? '' : 'none';
            if (el.style.display !== targetDisplay) el.style.display = targetDisplay;
        });
    }, 180);
}

// ── Ajax Helpers ────────────────────────────────────────────────
async function postAjax(url, data) {
    const fd = new FormData();
    fd.append('_csrf_token', getCsrfTokenValue());
    for (const k in data) fd.append(k, data[k]);
    try {
        const r = await fetch(BASE + url, { method: 'POST', body: fd, credentials: 'same-origin' });
        return await r.json();
    } catch (err) {
        return { success: false, message: 'Network request failed.' };
    }
}

async function getAjax(url) {
    try {
        const r = await fetch(BASE + url, { credentials: 'same-origin' });
        return await r.json();
    } catch (err) {
        return [];
    }
}

// ── Add Handlers ────────────────────────────────────────────────
function addStateItem() {
    const input = document.getElementById('addStateInput');
    const name = (input.value || '').trim();
    if (!name) { showToast('Please enter a state name.', false); return; }
    addItem('states', { name });
}

function addDistrictItem() {
    const input = document.getElementById('addDistrictInput');
    const name = (input.value || '').trim();
    if (!name) { showToast('Please enter a district name.', false); return; }
    if (!selectedStateId) { showToast('Please select a state first.', false); return; }
    addItem('districts', { name, state_id: selectedStateId });
}

function addTalukaItem() {
    const input = document.getElementById('addTalukaInput');
    const name = (input.value || '').trim();
    if (!name) { showToast('Please enter a taluka name.', false); return; }
    if (!selectedDistrictId) { showToast('Please select a district first.', false); return; }
    addItem('talukas', { name, district_id: selectedDistrictId });
}

function addVillageItem() {
    const input = document.getElementById('addVillageInput');
    const pinInput = document.getElementById('addVillagePincode');
    const name = (input.value || '').trim();
    const pincode = (pinInput.value || '').trim();
    if (!name) { showToast('Please enter a village name.', false); return; }
    if (!selectedTalukaId) { showToast('Please select a taluka first.', false); return; }
    addItem('villages', { name, taluka_id: selectedTalukaId, pincode });
}

async function addItem(type, data) {
    const res = await postAjax(`/admin/locations/${type}/add`, data);
    showToast(res.message, res.success);
    if (res.success) {
        if (type === 'states') {
            document.getElementById('addStateInput').value = '';
            location.reload();
        } else if (type === 'districts') {
            document.getElementById('addDistrictInput').value = '';
            selectState(selectedStateId);
        } else if (type === 'talukas') {
            document.getElementById('addTalukaInput').value = '';
            selectDistrict(selectedDistrictId);
        } else if (type === 'villages') {
            document.getElementById('addVillageInput').value = '';
            document.getElementById('addVillagePincode').value = '';
            selectTaluka(selectedTalukaId);
        }
    }
}

// ── In-App Modal Edit Operations ────────────────────────────────
function openEditModal(type, id, currentName, currentPincode = '') {
    document.getElementById('editItemType').value = type;
    document.getElementById('editItemId').value = id;
    document.getElementById('editItemName').value = currentName;
    
    const typeLabel = type === 'states' ? 'State' : (type === 'districts' ? 'District' : (type === 'talukas' ? 'Taluka' : 'Village'));
    document.getElementById('locModalTitle').innerHTML = `<i class="fas fa-pen"></i> Edit ${typeLabel}`;
    
    const pinGroup = document.getElementById('editItemPincodeGroup');
    const pinInput = document.getElementById('editItemPincode');
    if (type === 'villages') {
        pinGroup.style.display = 'block';
        pinInput.value = currentPincode || '';
    } else {
        pinGroup.style.display = 'none';
        pinInput.value = '';
    }
    
    document.getElementById('locEditModal').style.display = 'flex';
    document.getElementById('editItemName').focus();
}

function closeEditModal() {
    document.getElementById('locEditModal').style.display = 'none';
}

function handleModalBackdropClick(e) {
    if (e.target.id === 'locEditModal') {
        closeEditModal();
    }
}

async function submitEditModal(e) {
    e.preventDefault();
    const type = document.getElementById('editItemType').value;
    const id = document.getElementById('editItemId').value;
    const name = document.getElementById('editItemName').value.trim();
    const pincode = document.getElementById('editItemPincode').value.trim();
    
    if (!name) {
        showToast('Name cannot be empty.', false);
        return;
    }
    
    const payload = { name };
    if (type === 'villages') {
        payload.pincode = pincode;
    }
    
    const saveBtn = document.getElementById('editModalSaveBtn');
    saveBtn.disabled = true;
    saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
    
    const res = await postAjax(`/admin/locations/${type}/edit/${id}`, payload);
    saveBtn.disabled = false;
    saveBtn.innerHTML = '<i class="fas fa-save"></i> Save Changes';
    
    showToast(res.message, res.success);
    if (res.success) {
        closeEditModal();
        if (type === 'states') location.reload();
        else if (type === 'districts') selectState(selectedStateId);
        else if (type === 'talukas') selectDistrict(selectedDistrictId);
        else if (type === 'villages') selectTaluka(selectedTalukaId);
    }
}

// ── Delete Operation ────────────────────────────────────────────
async function deleteItem(type, id, name) {
    const confirmed = (typeof window.confirmModal === 'function')
        ? await window.confirmModal({
            title: 'Confirm Deletion',
            message: `Delete "${name}"? This cannot be undone.`,
            confirmText: 'Delete',
            type: 'danger'
        })
        : false;
    if (!confirmed) return;
    const res = await postAjax(`/admin/locations/${type}/delete/${id}`, {});
    showToast(res.message, res.success);
    if (res.success) {
        if (type === 'states') location.reload();
        else if (type === 'districts') selectState(selectedStateId);
        else if (type === 'talukas') selectDistrict(selectedDistrictId);
        else if (type === 'villages') selectTaluka(selectedTalukaId);
    }
}

// ── Cascade Selection ───────────────────────────────────────────

function selectState(id, el) {
    selectedStateId = id;
    selectedDistrictId = null;
    selectedTalukaId = null;

    // Highlight active state
    document.querySelectorAll('#statesList .loc-item').forEach(e => e.classList.remove('active'));
    if (el) el.classList.add('active');
    else document.querySelector(`#statesList .loc-item[data-id="${id}"]`)?.classList.add('active');

    // Reset downstream
    document.getElementById('talukasList').innerHTML = '<div class="loc-empty"><i class="fas fa-arrow-left"></i> Select a district to view talukas</div>';
    document.getElementById('villagesList').innerHTML = '<div class="loc-empty"><i class="fas fa-arrow-left"></i> Select a taluka to view villages</div>';
    document.getElementById('talukaAddRow').style.display = 'none';
    document.getElementById('talukaSearchRow').style.display = 'none';
    document.getElementById('villageAddRow').style.display = 'none';
    document.getElementById('villageSearchRow').style.display = 'none';
    document.getElementById('talukasPanelCount').innerHTML = '&mdash;';
    document.getElementById('villagesPanelCount').innerHTML = '&mdash;';
    document.getElementById('tabTalCount').innerHTML = '&mdash;';
    document.getElementById('tabVillCount').innerHTML = '&mdash;';

    // Show add/search for districts
    document.getElementById('districtAddRow').style.display = 'block';
    document.getElementById('districtSearchRow').style.display = 'block';

    // Load districts
    document.getElementById('districtsList').innerHTML = '<div class="loc-empty"><i class="fas fa-spinner fa-spin"></i> Loading districts...</div>';
    getAjax(`/admin/api/districts?state_id=${id}`).then(data => {
        const count = data ? data.length : 0;
        document.getElementById('districtsPanelCount').textContent = count;
        document.getElementById('tabDistCount').textContent = count;
        
        if (!count) {
            document.getElementById('districtsList').innerHTML = '<div class="loc-empty"><i class="fas fa-info-circle"></i> No districts found in this state. Add one above.</div>';
            return;
        }
        document.getElementById('districtsList').innerHTML = data.map(d => `
            <div class="loc-item" data-id="${d.id}" data-name="${escHtml(d.name)}" data-csp-click="selectDistrictRow" data-csp-arg0="${d.id}" data-csp-arg0-type="number" data-csp-arg1-type="this" data-csp-arg2-type="event">
                <span class="loc-item-name" title="${escHtml(d.name)}">${escHtml(d.name)}</span>
                <span class="loc-item-meta">
                    <span class="loc-badge">${d.taluka_count} tal</span>
                    <button type="button" class="loc-action-btn" data-stop-prop="1" data-csp-stop="1" data-csp-click="openEditModal" data-csp-arg0="districts" data-csp-arg1="${d.id}" data-csp-arg1-type="number" data-csp-arg2="${escHtml(d.name)}" title="Edit" aria-label="Edit"><i class="fas fa-pen"></i></button>
                    <button type="button" class="loc-action-btn loc-action-danger" data-stop-prop="1" data-csp-stop="1" data-csp-click="deleteItem" data-csp-arg0="districts" data-csp-arg1="${d.id}" data-csp-arg1-type="number" data-csp-arg2="${escHtml(d.name)}" title="Delete" aria-label="Delete"><i class="fas fa-trash"></i></button>
                </span>
                <i class="fas fa-chevron-right loc-item-arrow"></i>
            </div>
        `).join('');
    });

    // Switch to Districts tab on mobile/tablet
    switchStage(1);
}

function selectDistrict(id, el) {
    selectedDistrictId = id;
    selectedTalukaId = null;

    // Highlight active district
    document.querySelectorAll('#districtsList .loc-item').forEach(e => e.classList.remove('active'));
    if (el) el.classList.add('active');
    else document.querySelector(`#districtsList .loc-item[data-id="${id}"]`)?.classList.add('active');

    // Reset downstream
    document.getElementById('villagesList').innerHTML = '<div class="loc-empty"><i class="fas fa-arrow-left"></i> Select a taluka to view villages</div>';
    document.getElementById('villageAddRow').style.display = 'none';
    document.getElementById('villageSearchRow').style.display = 'none';
    document.getElementById('villagesPanelCount').innerHTML = '&mdash;';
    document.getElementById('tabVillCount').innerHTML = '&mdash;';

    // Show add/search for talukas
    document.getElementById('talukaAddRow').style.display = 'block';
    document.getElementById('talukaSearchRow').style.display = 'block';

    // Load talukas
    document.getElementById('talukasList').innerHTML = '<div class="loc-empty"><i class="fas fa-spinner fa-spin"></i> Loading talukas...</div>';
    getAjax(`/admin/api/talukas?district_id=${id}`).then(data => {
        const count = data ? data.length : 0;
        document.getElementById('talukasPanelCount').textContent = count;
        document.getElementById('tabTalCount').textContent = count;
        
        if (!count) {
            document.getElementById('talukasList').innerHTML = '<div class="loc-empty"><i class="fas fa-info-circle"></i> No talukas found in this district. Add one above.</div>';
            return;
        }
        document.getElementById('talukasList').innerHTML = data.map(t => `
            <div class="loc-item" data-id="${t.id}" data-name="${escHtml(t.name)}" data-csp-click="selectTalukaRow" data-csp-arg0="${t.id}" data-csp-arg0-type="number" data-csp-arg1-type="this" data-csp-arg2-type="event">
                <span class="loc-item-name" title="${escHtml(t.name)}">${escHtml(t.name)}</span>
                <span class="loc-item-meta">
                    <span class="loc-badge">${t.village_count} vill</span>
                    <button type="button" class="loc-action-btn" data-stop-prop="1" data-csp-stop="1" data-csp-click="openEditModal" data-csp-arg0="talukas" data-csp-arg1="${t.id}" data-csp-arg1-type="number" data-csp-arg2="${escHtml(t.name)}" title="Edit" aria-label="Edit"><i class="fas fa-pen"></i></button>
                    <button type="button" class="loc-action-btn loc-action-danger" data-stop-prop="1" data-csp-stop="1" data-csp-click="deleteItem" data-csp-arg0="talukas" data-csp-arg1="${t.id}" data-csp-arg1-type="number" data-csp-arg2="${escHtml(t.name)}" title="Delete" aria-label="Delete"><i class="fas fa-trash"></i></button>
                </span>
                <i class="fas fa-chevron-right loc-item-arrow"></i>
            </div>
        `).join('');
    });

    // Switch to Talukas tab on mobile/tablet
    switchStage(2);
}

function selectTaluka(id, el) {
    selectedTalukaId = id;

    // Highlight active taluka
    document.querySelectorAll('#talukasList .loc-item').forEach(e => e.classList.remove('active'));
    if (el) el.classList.add('active');
    else document.querySelector(`#talukasList .loc-item[data-id="${id}"]`)?.classList.add('active');

    // Show add/search for villages
    document.getElementById('villageAddRow').style.display = 'block';
    document.getElementById('villageSearchRow').style.display = 'block';

    // Load villages
    document.getElementById('villagesList').innerHTML = '<div class="loc-empty"><i class="fas fa-spinner fa-spin"></i> Loading villages...</div>';
    getAjax(`/admin/api/villages?taluka_id=${id}`).then(data => {
        const count = data ? data.length : 0;
        document.getElementById('villagesPanelCount').textContent = count;
        document.getElementById('tabVillCount').textContent = count;
        
        if (!count) {
            document.getElementById('villagesList').innerHTML = '<div class="loc-empty"><i class="fas fa-info-circle"></i> No villages found in this taluka. Add one above.</div>';
            return;
        }
        document.getElementById('villagesList').innerHTML = data.map(v => {
            const pinBadge = v.pincode ? `<span class="loc-pin-badge" title="PIN: ${escHtml(v.pincode)}"><i class="fas fa-map-pin"></i> ${escHtml(v.pincode)}</span>` : '';
            return `
            <div class="loc-item" data-id="${v.id}" data-name="${escHtml(v.name)}" data-pincode="${escHtml(v.pincode || '')}">
                <span class="loc-item-name" title="${escHtml(v.name)}">${escHtml(v.name)}</span>
                <span class="loc-item-meta">
                    ${pinBadge}
                    <button type="button" class="loc-action-btn" data-stop-prop="1" data-csp-stop="1" data-csp-click="openEditModal" data-csp-arg0="villages" data-csp-arg1="${v.id}" data-csp-arg1-type="number" data-csp-arg2="${escHtml(v.name)}" data-csp-arg3="${escHtml(v.pincode || '')}" title="Edit" aria-label="Edit"><i class="fas fa-pen"></i></button>
                    <button type="button" class="loc-action-btn loc-action-danger" data-stop-prop="1" data-csp-stop="1" data-csp-click="deleteItem" data-csp-arg0="villages" data-csp-arg1="${v.id}" data-csp-arg1-type="number" data-csp-arg2="${escHtml(v.name)}" title="Delete" aria-label="Delete"><i class="fas fa-trash"></i></button>
                </span>
            </div>
            `;
        }).join('');
    });

    // Switch to Villages tab on mobile/tablet
    switchStage(3);
}

// ── Helpers ─────────────────────────────────────────────────────
function escHtml(s) {
    if (!s) return '';
    const d = document.createElement('div');
    d.textContent = s;
    return d.innerHTML;
}
function escJs(s) {
    if (!s) return '';
    return s.replace(/\\/g, '\\\\').replace(/'/g, "\\'").replace(/"/g, '\\"');
}

// ── Enter key listeners ─────────────────────────────────────────
const onLocKeydown = function(e) {
    if (e.key === 'Escape') {
        closeEditModal();
        return;
    }
    if (e.key !== 'Enter') return;
    if (e.target.id === 'addStateInput') addStateItem();
    if (e.target.id === 'addDistrictInput') addDistrictItem();
    if (e.target.id === 'addTalukaInput') addTalukaItem();
    if (e.target.id === 'addVillageInput' || e.target.id === 'addVillagePincode') addVillageItem();
};
if (typeof window.registerTabListener === 'function') {
    window.registerTabListener(document, 'keydown', onLocKeydown);
} else {
    document.addEventListener('keydown', onLocKeydown);
}

function selectStateRow(id, el, evt) {
    if (evt && evt.target && evt.target.closest('button, a, input, [data-stop-prop="1"]')) return;
    selectState(id, el);
}
function selectDistrictRow(id, el, evt) {
    if (evt && evt.target && evt.target.closest('button, a, input, [data-stop-prop="1"]')) return;
    selectDistrict(id, el);
}
function selectTalukaRow(id, el, evt) {
    if (evt && evt.target && evt.target.closest('button, a, input, [data-stop-prop="1"]')) return;
    selectTaluka(id, el);
}

if (window.NexHireActions && typeof window.NexHireActions.register === 'function') {
    window.NexHireActions.register({
        switchStage: switchStage,
        addStateItem: addStateItem,
        addDistrictItem: addDistrictItem,
        addTalukaItem: addTalukaItem,
        addVillageItem: addVillageItem,
        filterPanel: filterPanel,
        filterVillagePanel: filterVillagePanel,
        selectStateRow: selectStateRow,
        selectDistrictRow: selectDistrictRow,
        selectTalukaRow: selectTalukaRow,
        openEditModal: openEditModal,
        closeEditModal: closeEditModal,
        submitEditModal: submitEditModal,
        deleteItem: deleteItem
    });
}
})();
</script>
