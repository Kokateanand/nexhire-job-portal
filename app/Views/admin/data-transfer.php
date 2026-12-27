<?php
/**
 * NexHire - Unified Data Exchange Hub
 * Supports all 20 registered entities (18 Import+Export + 2 Export-Only),
 * CSV/XLSX/JSON formats, encoding detection, column mapping, scheduled remote feeds,
 * Settings JSON sync, per-entity RBAC gating, and atomic full-batch Revert.
 */
$entities = $entities ?? [];
$batches = $batches ?? [];
$counts = $counts ?? [];
$schedules = $schedules ?? [];
$categories = $categories ?? [];
$canSettingsSync = $canSettingsSync ?? false;

$groupedEntities = [];
foreach ($entities as $eKey => $def) {
    $grp = (string)($def['group'] ?? 'Other');
    $groupedEntities[$grp][$eKey] = $def;
}
$firstEntityKey = array_key_first($entities) ?? 'jobs';
$totalImportable = 0;
foreach ($entities as $def) {
    if (!empty($def['importable'])) {
        $totalImportable++;
    }
}
?>
<link rel="stylesheet" href="<?= asset('css/admin/data-transfer.css') ?>">

<div class="dashboard-header nh-mb-20">
    <div>
        <h1 class="dashboard-title"><i class="fas fa-exchange-alt nh-c-primary nh-mr-8"></i> Data Import &amp; Export Hub</h1>
        <p class="nh-fs-135 nh-c-muted nh-mt-4">
            Stream-backed CSV, Excel (.xlsx) &amp; JSON transfers across <?= (int)count($entities) ?> permitted portal datasets with column mapping, encoding detection, scheduled feeds, and full Undo rollback.
        </p>
    </div>
</div>

<!-- Stats Summary Grid -->
<div class="de-stats-grid">
    <div class="stat-card primary nh-bg-card nh-b-border nh-br-14 nh-p-18 nh-d-flex nh-ai-center nh-gap-14 nh-cur-pointer" data-csp-click="switchMainWorkspace" data-csp-arg0="transfer">
        <div class="de-stat-icon de-stat-icon--primary"><i class="fas fa-layer-group"></i></div>
        <div>
            <div class="nh-fs-12 nh-c-muted nh-fw-600">Accessible Datasets</div>
            <div class="nh-fs-22 nh-fw-800"><?= (int)count($entities) ?> <span class="nh-fs-12 nh-c-muted nh-fw-500">(<?= (int)$totalImportable ?> importable)</span></div>
        </div>
    </div>
    <div class="stat-card nh-bg-card nh-b-border nh-br-14 nh-p-18 nh-d-flex nh-ai-center nh-gap-14 nh-cur-pointer" data-csp-click="switchMainWorkspace" data-csp-arg0="schedules">
        <div class="de-stat-icon de-stat-icon--accent"><i class="fas fa-clock"></i></div>
        <div>
            <div class="nh-fs-12 nh-c-muted nh-fw-600">Scheduled Remote Feeds</div>
            <div class="nh-fs-22 nh-fw-800"><?= (int)count($schedules) ?></div>
        </div>
    </div>
    <div class="stat-card nh-bg-card nh-b-border nh-br-14 nh-p-18 nh-d-flex nh-ai-center nh-gap-14 nh-cur-pointer" data-csp-click="switchMainWorkspace" data-csp-arg0="history">
        <div class="de-stat-icon de-stat-icon--blue"><i class="fas fa-history"></i></div>
        <div>
            <div class="nh-fs-12 nh-c-muted nh-fw-600">Recent Import Batches</div>
            <div class="nh-fs-22 nh-fw-800"><?= (int)($counts['total_batches'] ?? count($batches)) ?></div>
        </div>
    </div>
    <div class="stat-card nh-bg-card nh-b-border nh-br-14 nh-p-18 nh-d-flex nh-ai-center nh-gap-14">
        <div class="de-stat-icon de-stat-icon--amber"><i class="fas fa-shield-alt"></i></div>
        <div>
            <div class="nh-fs-12 nh-c-muted nh-fw-600">Transfer Safeguards</div>
            <div class="nh-fs-13 nh-fw-700">25 MB / 50k Rows / CWE-1236</div>
        </div>
    </div>
</div>

<!-- Main Container Card -->
<div class="dashboard-card nh-p-0 nh-ov-hidden nh-br-16 nh-mb-24">
    <div class="de-tabs-bar" role="tablist" aria-label="Data Exchange Workspaces">
        <button type="button" role="tab" aria-selected="true" aria-controls="workspace_transfer" class="entity-tab-btn active" id="wsTab_transfer" data-csp-click="switchMainWorkspace" data-csp-arg0="transfer">
            <i class="fas fa-exchange-alt"></i> <span>Data Transfer</span>
        </button>
        <button type="button" role="tab" aria-selected="false" aria-controls="workspace_schedules" class="entity-tab-btn" id="wsTab_schedules" data-csp-click="switchMainWorkspace" data-csp-arg0="schedules">
            <i class="fas fa-calendar-alt"></i> <span>Scheduled URL / Sheet Feeds</span>
        </button>
        <button type="button" role="tab" aria-selected="false" aria-controls="workspace_history" class="entity-tab-btn" id="wsTab_history" data-csp-click="switchMainWorkspace" data-csp-arg0="history">
            <i class="fas fa-history"></i> <span>Batch History &amp; Undo</span>
        </button>
        <?php if ($canSettingsSync): ?>
        <button type="button" role="tab" aria-selected="false" aria-controls="workspace_settings" class="entity-tab-btn" id="wsTab_settings" data-csp-click="switchMainWorkspace" data-csp-arg0="settings">
            <i class="fas fa-sliders-h"></i> <span>Site Settings JSON</span>
        </button>
        <?php endif; ?>
    </div>

    <!-- ===================================================================== -->
    <!-- WORKSPACE 1: DYNAMIC ENTITY TRANSFER (20 ENTITIES)                    -->
    <!-- ===================================================================== -->
    <div id="workspace_transfer" class="de-panel is-active">
        <?php if (empty($entities)): ?>
            <div class="nh-p-24 nh-ta-center nh-c-muted">
                No Data Exchange datasets are permitted for your admin role scope.
            </div>
        <?php else: ?>
            <!-- Grouped Entity Selector -->
            <div class="de-groups-wrap">
                <?php foreach ($groupedEntities as $groupName => $grpItems): ?>
                <div class="de-group-card">
                    <h2 class="de-group-title"><?= e((string)$groupName) ?></h2>
                    <div class="de-entity-list">
                        <?php foreach ($grpItems as $eKey => $eDef): ?>
                        <?php $isActivePill = ($eKey === $firstEntityKey); ?>
                        <button type="button"
                                class="de-entity-pill<?= $isActivePill ? ' is-active' : '' ?>"
                                id="entityPill_<?= e((string)$eKey) ?>"
                                data-csp-click="selectTransferEntity"
                                data-csp-arg0="<?= e((string)$eKey) ?>">
                            <span><?= e((string)$eDef['label']) ?></span>
                            <span class="de-pill-count"><?= (int)($counts[$eKey] ?? 0) ?></span>
                            <?php if (!empty($eDef['export_only'])): ?>
                                <span class="de-pill-badge">Export</span>
                            <?php endif; ?>
                        </button>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- Active Entity Context Banner + Sample Downloads -->
            <div class="de-active-banner">
                <div>
                    <div class="nh-d-flex nh-ai-center nh-gap-8 nh-flex-wrap">
                        <h2 id="deEntityTitle" class="nh-fs-18 nh-fw-800 nh-m-0"></h2>
                        <span id="deEntityModeBadge" class="badge"></span>
                        <span id="deEntityModuleBadge" class="nh-fs-11 nh-c-muted nh-ff-mono"></span>
                    </div>
                    <p id="deEntityDesc" class="nh-fs-13 nh-c-muted nh-mt-4 nh-mb-0"></p>
                    <div class="nh-fs-115 nh-c-muted nh-mt-6">
                        <strong>Canonical fields:</strong> <code id="deEntityHeadersPreview"></code>
                    </div>
                </div>
                <div class="de-btn-group">
                    <a id="deSampleCsvLink" href="#" class="btn btn-outline btn-sm"><i class="fas fa-file-csv"></i> Sample CSV</a>
                    <a id="deSampleXlsxLink" href="#" class="btn btn-outline btn-sm"><i class="fas fa-file-excel"></i> Sample XLSX</a>
                    <a id="deSampleJsonLink" href="#" class="btn btn-outline btn-sm"><i class="fas fa-file-code"></i> Sample JSON</a>
                </div>
            </div>

            <!-- Sub-tab Switcher (Import vs Export) -->
            <div class="de-btn-group nh-mb-18">
                <button type="button" class="btn btn-primary btn-sm" id="deSubtabImportBtn" data-csp-click="switchTransferSubtab" data-csp-arg0="import">
                    <i class="fas fa-file-import"></i> Import <span id="deImportBtnLabel"></span>
                </button>
                <button type="button" class="btn btn-secondary btn-sm" id="deSubtabExportBtn" data-csp-click="switchTransferSubtab" data-csp-arg0="export">
                    <i class="fas fa-file-export"></i> Export <span id="deExportBtnLabel"></span>
                </button>
            </div>

            <div id="deTransferNotice" class="de-hidden nh-mb-14 nh-p-12 nh-br-10 nh-b-border nh-fs-13" role="status" aria-live="polite"></div>

            <!-- IMPORT PANEL -->
            <div id="deImportPanel">
                <form id="deImportForm" enctype="multipart/form-data">
                    <div class="de-two-col">
                        <div>
                            <label for="deDuplicateRule" class="nh-fs-13 nh-fw-700 nh-mb-6 nh-d-block">Duplicate Handling Policy</label>
                            <select id="deDuplicateRule" name="duplicate_rule" class="form-control" data-csp-change="onDuplicateRuleChanged" data-csp-arg0-type="value">
                                <option value="skip" selected>Skip Duplicates (Insert new records only — Safe)</option>
                                <option value="update">Update Existing Records (Saves rollback snapshot)</option>
                                <option value="reject">Reject Entire File on Any Duplicate (Strict atomic rollback)</option>
                            </select>
                        </div>
                        <div id="deWelcomeWrap" class="de-hidden">
                            <label class="nh-fs-13 nh-fw-700 nh-mb-6 nh-d-block">Onboarding Notification</label>
                            <label class="de-field-chip">
                                <input type="checkbox" id="deSendWelcomeEmail" name="send_welcome_email" value="1">
                                <span>Queue welcome/setup emails for newly created accounts</span>
                            </label>
                        </div>
                    </div>

                    <!-- Updatable Fields Selector (shown when duplicate_rule = update) -->
                    <div id="deUpdateFieldsBox" class="de-subbox de-hidden nh-mb-18">
                        <div class="nh-fs-13 nh-fw-700">Allowed Fields to Overwrite on Update</div>
                        <div class="nh-fs-12 nh-c-muted nh-mt-4">Check columns allowed to update when matching an existing database record (leave all unchecked for default entity policy).</div>
                        <div id="deUpdateFieldsList" class="de-update-grid"></div>
                    </div>

                    <!-- Upload Dropzone -->
                    <div class="upload-dropzone" id="deUploadDropzone">
                        <i class="fas fa-cloud-upload-alt nh-fs-32 nh-c-primary nh-mb-8"></i>
                        <div class="nh-fs-15 nh-fw-700">Drop CSV, Excel (.xlsx) or JSON file here, or click to browse</div>
                        <div class="nh-fs-12 nh-c-muted nh-mt-4">
                            Supports UTF-8, UTF-8 BOM, UTF-16 &amp; Windows-1252 auto-transcoding &bull; Max 25 MB &bull; Max 50,000 rows
                        </div>
                        <input type="file" id="deFileInput" name="import_file" accept=".csv,.xlsx,.json" class="de-hidden">
                        <div id="deSelectedFileBadge" class="nh-mt-10 nh-fs-13 nh-fw-700 nh-c-primary de-hidden"></div>
                    </div>

                    <div class="de-actions-row">
                        <button type="button" class="btn btn-secondary btn-sm" data-csp-click="resetTransferState">
                            <i class="fas fa-times"></i> Clear File
                        </button>
                        <div class="de-btn-group">
                            <button type="button" id="deBtnInspect" class="btn btn-outline" data-csp-click="runInspectUpload">
                                <i class="fas fa-columns"></i> <span>Step 1: Inspect &amp; Map Columns</span>
                            </button>
                            <button type="button" id="deBtnValidate" class="btn btn-primary" data-csp-click="runDryRunValidation">
                                <i class="fas fa-search"></i> <span>Step 2: Validate File (Dry-Run)</span>
                            </button>
                        </div>
                    </div>
                </form>

                <!-- Step 1: Column Mapping & Encoding Panel -->
                <div id="deMappingCard" class="de-subbox de-hidden">
                    <div class="de-actions-row nh-mt-0 nh-mb-12">
                        <div>
                            <h3 class="nh-fs-15 nh-fw-800 nh-m-0"><i class="fas fa-columns nh-c-primary nh-mr-6"></i> Column Mapping &amp; Encoding Detection</h3>
                            <div id="deInspectMeta" class="nh-fs-12 nh-c-muted nh-mt-4"></div>
                        </div>
                        <button type="button" class="btn btn-primary btn-sm" data-csp-click="runDryRunValidation">
                            <i class="fas fa-check-double"></i> Apply Mapping &amp; Run Dry-Run Preview
                        </button>
                    </div>
                    <div id="deMappingGrid" class="de-mapping-grid"></div>
                    <div id="deInspectSampleWrap" class="nh-ovx-auto nh-mt-14 de-hidden">
                        <table class="table nh-fs-12">
                            <thead id="deInspectSampleHead"></thead>
                            <tbody id="deInspectSampleBody"></tbody>
                        </table>
                    </div>
                </div>

                <!-- Step 2: Dry-Run Preview Results -->
                <div id="dePreviewCard" class="de-subbox de-hidden">
                    <div class="de-actions-row nh-mt-0 nh-mb-14">
                        <div>
                            <h3 class="nh-fs-15 nh-fw-800 nh-m-0"><i class="fas fa-clipboard-check nh-c-primary nh-mr-6"></i> Dry-Run Validation Results</h3>
                            <div id="dePreviewMeta" class="nh-fs-12 nh-c-muted nh-mt-4"></div>
                        </div>
                        <div class="de-btn-group">
                            <button type="button" id="deBtnDownloadPreviewErrors" class="btn btn-outline btn-sm de-hidden" data-csp-click="downloadPreviewErrors">
                                <i class="fas fa-file-download"></i> Download Invalid Rows CSV
                            </button>
                            <button type="button" id="deBtnProceedImport" class="btn btn-primary btn-sm" data-csp-click="executeChunkedImport">
                                <i class="fas fa-play"></i> Proceed with Live Import
                            </button>
                        </div>
                    </div>

                    <div class="de-metric-grid">
                        <div class="de-metric-box">
                            <div class="nh-fs-11 nh-c-muted nh-fw-700">Total Rows</div>
                            <div id="dePrevTotal" class="nh-fs-20 nh-fw-800">0</div>
                        </div>
                        <div class="de-metric-box">
                            <div class="nh-fs-11 nh-c-green nh-fw-700">Valid New</div>
                            <div id="dePrevValid" class="nh-fs-20 nh-fw-800 nh-c-green">0</div>
                        </div>
                        <div class="de-metric-box">
                            <div class="nh-fs-11 nh-c-blue nh-fw-700">DB Duplicates</div>
                            <div id="dePrevDupDb" class="nh-fs-20 nh-fw-800 nh-c-blue">0</div>
                        </div>
                        <div class="de-metric-box">
                            <div class="nh-fs-11 nh-c-amber nh-fw-700">In-File Dups</div>
                            <div id="dePrevDupFile" class="nh-fs-20 nh-fw-800 nh-c-amber">0</div>
                        </div>
                        <div class="de-metric-box">
                            <div class="nh-fs-11 nh-c-red nh-fw-700">Invalid Rows</div>
                            <div id="dePrevInvalid" class="nh-fs-20 nh-fw-800 nh-c-red">0</div>
                        </div>
                    </div>

                    <div id="dePrevErrorSummary" class="nh-p-12 nh-br-10 nh-b-border nh-mb-14 nh-fs-125 nh-c-red de-hidden"></div>

                    <div class="nh-ovx-auto" tabindex="0">
                        <table class="table nh-fs-125">
                            <thead>
                                <tr>
                                    <th scope="col">Line</th>
                                    <th scope="col">Record Label / Title</th>
                                    <th scope="col">Identifier</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Note / Errors</th>
                                </tr>
                            </thead>
                            <tbody id="dePreviewTableBody"></tbody>
                        </table>
                    </div>
                </div>

                <!-- Step 3: Live Chunk Progress & Summary -->
                <div id="deProgressCard" class="de-subbox de-hidden">
                    <div class="de-actions-row nh-mt-0">
                        <div>
                            <h3 class="nh-fs-15 nh-fw-800 nh-m-0" id="deProgressTitle">Processing Chunked Import...</h3>
                            <div class="nh-fs-12 nh-c-muted nh-mt-4" id="deProgressSubtitle">Initializing...</div>
                        </div>
                        <strong id="deProgressPct" class="nh-fs-18 nh-fw-800 nh-c-primary">0%</strong>
                    </div>
                    <div class="de-progress-track">
                        <div class="de-progress-fill" id="deProgressBar"></div>
                    </div>
                    <div class="de-metric-grid">
                        <div class="de-metric-box"><div class="nh-fs-11 nh-c-green nh-fw-700">Imported</div><div id="deProgImp" class="nh-fs-18 nh-fw-800 nh-c-green">0</div></div>
                        <div class="de-metric-box"><div class="nh-fs-11 nh-c-blue nh-fw-700">Updated</div><div id="deProgUpd" class="nh-fs-18 nh-fw-800 nh-c-blue">0</div></div>
                        <div class="de-metric-box"><div class="nh-fs-11 nh-c-amber nh-fw-700">Skipped</div><div id="deProgSkip" class="nh-fs-18 nh-fw-800 nh-c-amber">0</div></div>
                        <div class="de-metric-box"><div class="nh-fs-11 nh-c-red nh-fw-700">Failed</div><div id="deProgFail" class="nh-fs-18 nh-fw-800 nh-c-red">0</div></div>
                    </div>
                    <div id="deProgressActions" class="de-btn-group de-hidden">
                        <button type="button" class="btn btn-secondary btn-sm" data-csp-click="switchMainWorkspace" data-csp-arg0="history">
                            <i class="fas fa-history"></i> View Batch History
                        </button>
                        <button type="button" id="deBtnBatchErrors" class="btn btn-outline btn-sm de-hidden" data-csp-click="downloadCompletedBatchErrors">
                            <i class="fas fa-download"></i> Download Failed Rows (errors.csv)
                        </button>
                    </div>
                </div>
            </div>

            <!-- EXPORT PANEL (Available for ALL 20 entities, including Export-Only) -->
            <div id="deExportPanel" class="de-hidden">
                <form id="deExportForm" method="GET" action="<?= url('/admin/data-exchange/export') ?>">
                    <input type="hidden" name="entity_type" id="deExportEntityInput" value="<?= e((string)$firstEntityKey) ?>">
                    <input type="hidden" name="format" id="deExportFormatInput" value="csv">

                    <div class="de-two-col">
                        <div>
                            <label for="deExportSearch" class="nh-fs-13 nh-fw-700 nh-mb-6 nh-d-block">Search Query (Optional)</label>
                            <input type="text" id="deExportSearch" name="q" class="form-control" placeholder="Filter by keyword, email, slug, or title...">
                        </div>
                        <div>
                            <label for="deExportStatus" class="nh-fs-13 nh-fw-700 nh-mb-6 nh-d-block">Status / State Filter</label>
                            <select id="deExportStatus" name="status" class="form-control">
                                <option value="">All Statuses</option>
                                <option value="active">Active</option>
                                <option value="published">Published</option>
                                <option value="draft">Draft</option>
                                <option value="open">Open / New</option>
                                <option value="resolved">Resolved</option>
                                <option value="pending">Pending / Unverified</option>
                                <option value="suspended">Suspended / Closed</option>
                            </select>
                        </div>
                        <div>
                            <label for="deExportDateFrom" class="nh-fs-13 nh-fw-700 nh-mb-6 nh-d-block">Created From</label>
                            <input type="date" id="deExportDateFrom" name="date_from" class="form-control">
                        </div>
                        <div>
                            <label for="deExportDateTo" class="nh-fs-13 nh-fw-700 nh-mb-6 nh-d-block">Created To</label>
                            <input type="date" id="deExportDateTo" name="date_to" class="form-control">
                        </div>
                    </div>

                    <div class="nh-mb-16">
                        <label class="de-field-chip">
                            <input type="checkbox" id="deExportAllToggle" name="export_all" value="1">
                            <span>Ignore filters and export complete dataset</span>
                        </label>
                    </div>

                    <div class="nh-fs-12 nh-c-muted nh-mb-14">
                        <i class="fas fa-lock nh-c-green nh-mr-6"></i>
                        Security Guarantee: Password hashes, 2FA secrets, recovery codes, tokens, and KYC document hashes are stripped automatically across CSV, XLSX, and JSON.
                    </div>

                    <div class="de-btn-group">
                        <button type="button" class="btn btn-primary" data-csp-click="triggerEntityExport" data-csp-arg0="csv">
                            <i class="fas fa-file-csv"></i> Download CSV (UTF-8 BOM)
                        </button>
                        <button type="button" class="btn btn-outline" data-csp-click="triggerEntityExport" data-csp-arg0="xlsx">
                            <i class="fas fa-file-excel"></i> Download Excel (.xlsx)
                        </button>
                        <button type="button" class="btn btn-secondary" data-csp-click="triggerEntityExport" data-csp-arg0="json">
                            <i class="fas fa-file-code"></i> Download JSON
                        </button>
                    </div>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <!-- ===================================================================== -->
    <!-- WORKSPACE 2: SCHEDULED URL / GOOGLE SHEET CSV IMPORTS                 -->
    <!-- ===================================================================== -->
    <div id="workspace_schedules" class="de-panel">
        <div class="de-two-col">
            <div class="de-subbox nh-mt-0">
                <h2 class="nh-fs-16 nh-fw-800 nh-m-0 nh-mb-12"><i class="fas fa-plus-circle nh-c-primary nh-mr-6"></i> Add Scheduled Remote Feed</h2>
                <form id="deScheduleForm">
                    <div class="nh-mb-12">
                        <label for="schedName" class="nh-fs-125 nh-fw-700 nh-mb-4 nh-d-block">Feed Name</label>
                        <input type="text" id="schedName" name="name" class="form-control" required maxlength="150" placeholder="e.g. Daily Partner Jobs Sheet">
                    </div>
                    <div class="de-two-col nh-mb-12">
                        <div>
                            <label for="schedEntity" class="nh-fs-125 nh-fw-700 nh-mb-4 nh-d-block">Target Entity</label>
                            <select id="schedEntity" name="entity_type" class="form-control" required>
                                <?php foreach ($entities as $eKey => $eDef): ?>
                                    <?php if (!empty($eDef['importable'])): ?>
                                        <option value="<?= e((string)$eKey) ?>"><?= e((string)$eDef['label']) ?></option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="schedSourceType" class="nh-fs-125 nh-fw-700 nh-mb-4 nh-d-block">Source Type</label>
                            <select id="schedSourceType" name="source_type" class="form-control">
                                <option value="url">Direct Feed URL (CSV / XLSX / JSON)</option>
                                <option value="google_sheet">Google Sheet (Share or Published CSV URL)</option>
                            </select>
                        </div>
                    </div>
                    <div class="nh-mb-12">
                        <label for="schedUrl" class="nh-fs-125 nh-fw-700 nh-mb-4 nh-d-block">Source URL (SSRF-Protected Public http/https Only)</label>
                        <input type="url" id="schedUrl" name="source_url" class="form-control" required maxlength="1000" placeholder="https://docs.google.com/spreadsheets/d/.../edit#gid=0">
                    </div>
                    <div class="de-two-col nh-mb-14">
                        <div>
                            <label for="schedFormat" class="nh-fs-125 nh-fw-700 nh-mb-4 nh-d-block">Format</label>
                            <select id="schedFormat" name="file_format" class="form-control">
                                <option value="csv" selected>CSV</option>
                                <option value="xlsx">XLSX</option>
                                <option value="json">JSON</option>
                            </select>
                        </div>
                        <div>
                            <label for="schedRule" class="nh-fs-125 nh-fw-700 nh-mb-4 nh-d-block">Duplicate Policy</label>
                            <select id="schedRule" name="duplicate_rule" class="form-control">
                                <option value="skip" selected>Skip</option>
                                <option value="update">Update</option>
                                <option value="reject">Reject</option>
                            </select>
                        </div>
                        <div>
                            <label for="schedFrequency" class="nh-fs-125 nh-fw-700 nh-mb-4 nh-d-block">Cron Frequency</label>
                            <select id="schedFrequency" name="frequency" class="form-control">
                                <option value="hourly">Hourly</option>
                                <option value="daily" selected>Daily</option>
                                <option value="weekly">Weekly</option>
                                <option value="disabled">Manual Only (Disabled)</option>
                            </select>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary" id="deBtnCreateSchedule">
                        <i class="fas fa-save"></i> Save Scheduled Feed
                    </button>
                    <div id="deSchedCreateStatus" class="nh-mt-10 nh-fs-125"></div>
                </form>
            </div>

            <div class="de-subbox nh-mt-0">
                <h2 class="nh-fs-16 nh-fw-800 nh-m-0 nh-mb-10"><i class="fas fa-terminal nh-c-primary nh-mr-6"></i> Hostinger Cron Execution</h2>
                <p class="nh-fs-13 nh-c-muted nh-lh-15">
                    Due feeds run automatically inside the unified Hostinger scheduler (`HostingerCronService`) and can also be invoked on a dedicated cron schedule:
                </p>
                <div class="nh-p-12 nh-br-10 nh-b-border nh-ff-mono nh-fs-12 nh-bg-card nh-mb-12">
                    0 * * * * /usr/local/bin/php <?= e(defined('ROOT_PATH') ? ROOT_PATH : '') ?>/bin/cron_scheduled_imports.php
                </div>
                <p class="nh-fs-12 nh-c-muted nh-mb-0">
                    <i class="fas fa-shield-alt nh-c-green nh-mr-4"></i>
                    All remote URLs pass <code>SsrfProtector</code> (loopback/private IP block + manual redirect check + 25 MB limit). Google Sheets share links auto-convert to <code>/export?format=csv</code>.
                </p>
            </div>
        </div>

        <div id="deSchedActionStatus" class="nh-mt-14 nh-fs-13"></div>

        <div class="nh-ovx-auto nh-mt-16">
            <table class="table nh-fs-13">
                <thead>
                    <tr>
                        <th scope="col">Name</th>
                        <th scope="col">Entity</th>
                        <th scope="col">Source &amp; Format</th>
                        <th scope="col">Frequency</th>
                        <th scope="col">State</th>
                        <th scope="col">Last Run</th>
                        <th scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody id="deScheduleTableBody">
                    <?php if (empty($schedules)): ?>
                        <tr><td colspan="7" class="nh-ta-center nh-c-muted nh-p-18">No scheduled remote imports configured yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($schedules as $s): ?>
                        <tr id="schedRow_<?= (int)$s['id'] ?>">
                            <td>
                                <strong><?= e((string)$s['name']) ?></strong>
                                <div class="nh-fs-11 nh-c-muted">Rule: <?= e((string)$s['duplicate_rule']) ?></div>
                            </td>
                            <td><span class="badge"><?= e((string)$s['entity_type']) ?></span></td>
                            <td>
                                <span class="nh-fs-12 nh-fw-600"><?= e(strtoupper((string)$s['file_format'])) ?> (<?= e((string)$s['source_type']) ?>)</span>
                                <div class="nh-fs-11 nh-c-muted"><?= e(truncate((string)$s['source_url'], 55)) ?></div>
                            </td>
                            <td><?= e(ucfirst((string)$s['frequency'])) ?></td>
                            <td>
                                <span class="badge" id="schedStateBadge_<?= (int)$s['id'] ?>">
                                    <?= !empty($s['is_active']) ? 'Active' : 'Paused' ?>
                                </span>
                            </td>
                            <td>
                                <?php if (!empty($s['last_run_at'])): ?>
                                    <div class="nh-fs-12"><?= e((string)$s['last_run_at']) ?></div>
                                    <div class="nh-fs-11 nh-c-muted"><?= e((string)($s['last_status'] ?? '')) ?>: <?= e(truncate((string)($s['last_summary'] ?? ''), 60)) ?></div>
                                <?php else: ?>
                                    <span class="nh-c-muted nh-fs-12">Never run</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="de-btn-group">
                                    <button type="button" class="btn btn-primary btn-sm" data-csp-click="runScheduledFeed" data-csp-arg0="<?= (int)$s['id'] ?>" data-csp-arg0-type="number">
                                        <i class="fas fa-play"></i> Run Now
                                    </button>
                                    <button type="button" class="btn btn-secondary btn-sm" data-csp-click="toggleScheduledFeed" data-csp-arg0="<?= (int)$s['id'] ?>" data-csp-arg0-type="number">
                                        <?= !empty($s['is_active']) ? 'Pause' : 'Resume' ?>
                                    </button>
                                    <button type="button" class="btn btn-outline btn-sm nh-c-red" data-csp-click="deleteScheduledFeed" data-csp-arg0="<?= (int)$s['id'] ?>" data-csp-arg0-type="number" aria-label="Delete scheduled feed <?= e((string)$s['name']) ?>" title="Delete scheduled feed">
                                        <i class="fas fa-trash" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- ===================================================================== -->
    <!-- WORKSPACE 3: BATCH HISTORY & UNDO ROLLBACK                            -->
    <!-- ===================================================================== -->
    <div id="workspace_history" class="de-panel">
        <?php if (empty($batches)): ?>
            <div class="nh-p-24 nh-ta-center nh-c-muted">No import batches recorded yet.</div>
        <?php else: ?>
            <div class="nh-ovx-auto" tabindex="0">
                <table class="table nh-fs-13">
                    <thead>
                        <tr>
                            <th scope="col">Batch Code</th>
                            <th scope="col">Entity &amp; Format</th>
                            <th scope="col">File / Feed</th>
                            <th scope="col">Rule</th>
                            <th scope="col">Counters</th>
                            <th scope="col">Status</th>
                            <th scope="col">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($batches as $b): ?>
                        <tr>
                            <td>
                                <strong class="nh-ff-mono"><?= e((string)$b['batch_code']) ?></strong>
                                <div class="nh-fs-11 nh-c-muted"><?= e((string)$b['created_at']) ?></div>
                            </td>
                            <td>
                                <span class="badge"><?= e((string)$b['entity_type']) ?></span>
                                <span class="nh-fs-11 nh-c-muted nh-ml-4"><?= e(strtoupper((string)$b['file_format'])) ?> / <?= e((string)($b['source_encoding'] ?? 'UTF-8')) ?></span>
                            </td>
                            <td>
                                <div class="nh-fs-125"><?= e((string)$b['file_name']) ?></div>
                                <?php if (!empty($b['creator_name'])): ?>
                                    <div class="nh-fs-11 nh-c-muted">By <?= e((string)$b['creator_name']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= e((string)$b['duplicate_rule']) ?></td>
                            <td>
                                <span class="nh-c-green nh-fw-700">+<?= (int)$b['imported_count'] ?></span> /
                                <span class="nh-c-blue nh-fw-700">~<?= (int)$b['updated_count'] ?></span> /
                                <span class="nh-c-amber">=<?= (int)$b['skipped_count'] ?></span> /
                                <span class="nh-c-red nh-fw-700">!<?= (int)$b['failed_count'] ?></span>
                            </td>
                            <td><span class="badge"><?= e(strtoupper((string)$b['status'])) ?></span></td>
                            <td>
                                <div class="de-btn-group">
                                    <?php if ((int)$b['failed_count'] > 0): ?>
                                        <a href="<?= url('/admin/data-exchange/errors/' . (int)$b['id']) ?>" class="btn btn-outline btn-sm">
                                            <i class="fas fa-download"></i> Errors CSV
                                        </a>
                                    <?php endif; ?>
                                    <?php if (in_array((string)$b['status'], ['completed', 'processing', 'failed'], true)): ?>
                                        <button type="button"
                                                class="btn btn-outline btn-sm nh-c-red"
                                                data-csp-click="openUndoModal"
                                                data-csp-arg0="<?= (int)$b['id'] ?>" data-csp-arg0-type="number"
                                                data-csp-arg1="<?= e((string)$b['batch_code']) ?>"
                                                data-csp-arg2="<?= e((string)$b['entity_type']) ?>"
                                                data-csp-arg3="<?= (int)$b['imported_count'] ?>" data-csp-arg3-type="number"
                                                data-csp-arg4="<?= (int)$b['updated_count'] ?>" data-csp-arg4-type="number">
                                            <i class="fas fa-undo"></i> <?= ((string)$b['status'] === 'completed') ? 'Undo' : 'Undo Partial' ?>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($canSettingsSync): ?>
    <!-- ===================================================================== -->
    <!-- WORKSPACE 4: SITE SETTINGS JSON SYNC                                  -->
    <!-- ===================================================================== -->
    <div id="workspace_settings" class="de-panel">
        <?php $syncContext = 'data_exchange'; require __DIR__ . '/partials/customization/tab_settings_sync.php'; ?>
    </div>
    <?php endif; ?>
</div>

<!-- MODAL: CONFIRM BATCH UNDO ROLLBACK -->
<div id="undoModal" class="de-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="undoModalTitle" aria-hidden="true" data-backdrop-hide="undoModal">
    <div class="de-modal-card">
        <button type="button" class="modal-close-btn nh-modal-close-44" data-csp-click="closeUndoModal" aria-label="Close dialog" title="Close (Esc)">
            <i class="fas fa-times" aria-hidden="true"></i>
        </button>
        <div class="de-stat-icon nh-mb-14 nh-c-red" style="background:rgba(239,68,68,0.12);">
            <i class="fas fa-undo" aria-hidden="true"></i>
        </div>
        <h3 id="undoModalTitle" class="nh-m-0 nh-mb-8 nh-fs-18 nh-fw-800">
            Undo Batch <span id="undoBatchCodeText" class="nh-c-red nh-ff-mono"></span>?
        </h3>
        <p class="nh-fs-135 nh-c-sec nh-lh-15 nh-mb-14">Are you sure you want to revert this import batch?</p>
        <div class="nh-bg-sec nh-b-border nh-br-10 nh-p-12-16 nh-fs-13 nh-lh-16 nh-mb-18">
            <div>&bull; Permanently delete <strong id="undoCreatedCount" class="nh-c-red">0</strong> newly created records.</div>
            <div>&bull; Restore <strong id="undoUpdatedCount" class="nh-c-blue">0</strong> updated records to pre-import snapshots.</div>
            <div>&bull; Mark batch audit state as <strong>Reverted</strong>.</div>
        </div>
        <form id="undoForm" method="POST" action="">
            <input type="hidden" name="<?= CSRF_TOKEN_NAME ?>" value="<?= csrf_token() ?>">
            <div class="de-btn-group nh-jc-end">
                <button type="button" class="btn btn-secondary" data-csp-click="closeUndoModal">Cancel</button>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-undo"></i> Confirm Undo &amp; Rollback
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Hidden POST Form for Staged Preview Errors CSV -->
<form id="dePreviewErrorsPostForm" method="POST" action="<?= url('/admin/data-exchange/download-preview-errors') ?>" class="de-hidden">
    <input type="hidden" name="<?= CSRF_TOKEN_NAME ?>" value="<?= csrf_token() ?>">
    <input type="hidden" name="entity_type" id="deErrEntityInput" value="">
    <input type="hidden" name="staging_key" id="deErrStagingKeyInput" value="">
    <input type="hidden" name="column_mapping" id="deErrMappingInput" value="">
</form>

<script nonce="<?= cspNonce() ?>">
(function() {
    const ENTITIES = <?= json_encode($entities, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    const CSRF_NAME = <?= json_encode(CSRF_TOKEN_NAME) ?>;
    const CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;
    const URLS = {
        inspect: <?= json_encode(url('/admin/data-exchange/inspect')) ?>,
        preview: <?= json_encode(url('/admin/data-exchange/preview')) ?>,
        startBatch: <?= json_encode(url('/admin/data-exchange/start-batch')) ?>,
        processChunk: <?= json_encode(url('/admin/data-exchange/process-chunk')) ?>,
        finishBatch: <?= json_encode(url('/admin/data-exchange/finish-batch')) ?>,
        sampleBase: <?= json_encode(url('/admin/data-exchange/sample')) ?>,
        errorsBase: <?= json_encode(url('/admin/data-exchange/errors')) ?>,
        revertBase: <?= json_encode(url('/admin/data-exchange/revert')) ?>,
        schedCreate: <?= json_encode(url('/admin/data-exchange/schedules/create')) ?>,
        schedRunBase: <?= json_encode(url('/admin/data-exchange/schedules/run')) ?>,
        schedToggleBase: <?= json_encode(url('/admin/data-exchange/schedules/toggle')) ?>,
        schedDeleteBase: <?= json_encode(url('/admin/data-exchange/schedules/delete')) ?>,
    };

    const state = {
        activeEntity: <?= json_encode((string)$firstEntityKey) ?>,
        stagingKey: null,
        lastBatchId: null,
        columnMapping: null,
        subtab: 'import',
    };

    function escHtml(s) {
        return String(s ?? '').replace(/[&<>"']/g, function(c) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
        });
    }

    function getLiveCsrf() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        if (meta && meta.getAttribute('content')) return meta.getAttribute('content');
        const inp = document.querySelector('#undoForm input[name="' + CSRF_NAME + '"]') || document.querySelector('input[name="' + CSRF_NAME + '"]');
        return (inp && inp.value) ? inp.value : CSRF_TOKEN;
    }

    function showDeNotice(msg, isError) {
        const box = document.getElementById('deTransferNotice');
        if (box) {
            box.textContent = msg;
            box.classList.remove('de-hidden', 'nh-c-red', 'nh-c-green');
            box.classList.add(isError ? 'nh-c-red' : 'nh-c-green');
            box.style.background = isError ? 'rgba(185, 28, 28, 0.08)' : 'rgba(4, 120, 87, 0.08)';
            box.style.borderColor = isError ? 'rgba(185, 28, 28, 0.28)' : 'rgba(4, 120, 87, 0.28)';
        }
        if (typeof window.showToast === 'function') {
            window.showToast(msg, isError ? 'error' : 'success');
        }
    }

    function clearDeNotice() {
        const box = document.getElementById('deTransferNotice');
        if (box) {
            box.classList.add('de-hidden');
            box.textContent = '';
        }
    }

    function switchMainWorkspace(wsKey) {
        document.querySelectorAll('.de-panel').forEach(p => p.classList.remove('is-active'));
        document.querySelectorAll('.entity-tab-btn').forEach(b => {
            b.classList.remove('active');
            b.setAttribute('aria-selected', 'false');
        });
        const p = document.getElementById('workspace_' + wsKey);
        const t = document.getElementById('wsTab_' + wsKey);
        if (p) p.classList.add('is-active');
        if (t) {
            t.classList.add('active');
            t.setAttribute('aria-selected', 'true');
        }
    }

    function switchTransferSubtab(tab) {
        const def = ENTITIES[state.activeEntity] || {};
        if (tab === 'import' && def.export_only) {
            tab = 'export';
        }
        state.subtab = tab;
        const impP = document.getElementById('deImportPanel');
        const expP = document.getElementById('deExportPanel');
        const impB = document.getElementById('deSubtabImportBtn');
        const expB = document.getElementById('deSubtabExportBtn');
        if (!impP || !expP) return;

        if (tab === 'import') {
            impP.classList.remove('de-hidden');
            expP.classList.add('de-hidden');
            impB.className = 'btn btn-primary btn-sm';
            expB.className = 'btn btn-secondary btn-sm';
        } else {
            impP.classList.add('de-hidden');
            expP.classList.remove('de-hidden');
            impB.className = 'btn btn-secondary btn-sm';
            expB.className = 'btn btn-primary btn-sm';
        }
    }

    function selectTransferEntity(entityKey) {
        const def = ENTITIES[entityKey];
        if (!def) return;
        state.activeEntity = entityKey;
        resetTransferState();

        document.querySelectorAll('.de-entity-pill').forEach(el => el.classList.remove('is-active'));
        const pill = document.getElementById('entityPill_' + entityKey);
        if (pill) pill.classList.add('is-active');

        document.getElementById('deEntityTitle').textContent = def.label;
        document.getElementById('deEntityDesc').textContent = def.description || '';
        document.getElementById('deEntityModuleBadge').textContent = 'module:' + (def.module || 'system');
        document.getElementById('deEntityHeadersPreview').textContent = (def.headers || []).join(', ');

        const modeBadge = document.getElementById('deEntityModeBadge');
        const impBtn = document.getElementById('deSubtabImportBtn');
        if (def.export_only) {
            modeBadge.textContent = 'Export Only';
            impBtn.classList.add('de-hidden');
            switchTransferSubtab('export');
        } else {
            modeBadge.textContent = 'Import + Export';
            impBtn.classList.remove('de-hidden');
            switchTransferSubtab('import');
        }

        document.getElementById('deImportBtnLabel').textContent = def.label;
        document.getElementById('deExportBtnLabel').textContent = def.label;
        document.getElementById('deExportEntityInput').value = entityKey;

        document.getElementById('deSampleCsvLink').href = URLS.sampleBase + '/' + encodeURIComponent(entityKey) + '?format=csv';
        document.getElementById('deSampleXlsxLink').href = URLS.sampleBase + '/' + encodeURIComponent(entityKey) + '?format=xlsx';
        document.getElementById('deSampleJsonLink').href = URLS.sampleBase + '/' + encodeURIComponent(entityKey) + '?format=json';

        const welcomeWrap = document.getElementById('deWelcomeWrap');
        if (entityKey === 'users' || entityKey === 'recruiters') {
            welcomeWrap.classList.remove('de-hidden');
        } else {
            welcomeWrap.classList.add('de-hidden');
        }

        const list = document.getElementById('deUpdateFieldsList');
        const fields = def.updatable_fields || [];
        list.innerHTML = fields.map(f =>
            '<label class="de-field-chip"><input type="checkbox" name="allowed_update_fields[]" value="' + escHtml(f) + '"> <span>' + escHtml(f) + '</span></label>'
        ).join('');
    }

    function onDuplicateRuleChanged(rule) {
        const box = document.getElementById('deUpdateFieldsBox');
        if (!box) return;
        const def = ENTITIES[state.activeEntity] || {};
        if (rule === 'update' && (def.updatable_fields || []).length > 0) {
            box.classList.remove('de-hidden');
        } else {
            box.classList.add('de-hidden');
        }
    }

    function resetTransferState() {
        state.stagingKey = null;
        state.columnMapping = null;
        const fi = document.getElementById('deFileInput');
        if (fi) fi.value = '';
        const badge = document.getElementById('deSelectedFileBadge');
        if (badge) { badge.textContent = ''; badge.classList.add('de-hidden'); }
        ['deMappingCard', 'dePreviewCard', 'deProgressCard'].forEach(id => {
            const el = document.getElementById(id);
            if (el) el.classList.add('de-hidden');
        });
    }

    function showSelectedFile(file) {
        if (!file) return;
        state.stagingKey = null;
        state.columnMapping = null;
        const badge = document.getElementById('deSelectedFileBadge');
        badge.textContent = file.name + ' (' + (file.size / 1024).toFixed(1) + ' KB)';
        badge.classList.remove('de-hidden');
        document.getElementById('deMappingCard').classList.add('de-hidden');
        document.getElementById('dePreviewCard').classList.add('de-hidden');
    }

    function collectColumnMapping() {
        const map = {};
        document.querySelectorAll('#deMappingGrid select[data-src-col]').forEach(sel => {
            const src = sel.getAttribute('data-src-col');
            if (src) map[src] = sel.value || '';
        });
        return Object.keys(map).length > 0 ? map : null;
    }

    async function runInspectUpload() {
        clearDeNotice();
        const fi = document.getElementById('deFileInput');
        if (!fi || !fi.files || !fi.files[0]) {
            showDeNotice('Please select a CSV, XLSX, or JSON file first.', true);
            return;
        }
        const fd = new FormData();
        fd.append(CSRF_NAME, getLiveCsrf());
        fd.append('entity_type', state.activeEntity);
        fd.append('import_file', fi.files[0]);

        const btn = document.getElementById('deBtnInspect');
        btn.disabled = true;
        try {
            const res = await fetch(URLS.inspect, { method: 'POST', headers: {'X-Requested-With':'XMLHttpRequest'}, body: fd });
            const data = await res.json();
            if (!data.success || !data.inspection) {
                showDeNotice(data.error || 'Could not inspect file.', true);
                return;
            }
            const ins = data.inspection;
            state.stagingKey = ins.staging_key;
            state.columnMapping = ins.auto_mapping || {};

            document.getElementById('deInspectMeta').textContent =
                'Encoding: ' + (ins.encoding || 'UTF-8') + ' | Delimiter: ' + (ins.delimiter === '\t' ? 'TAB' : (ins.delimiter || ',')) +
                ' | Detected Columns: ' + (ins.headers || []).length;

            const canonical = ins.canonical_fields || [];
            const grid = document.getElementById('deMappingGrid');
            grid.innerHTML = (ins.headers || []).map(h => {
                const chosen = (ins.auto_mapping && ins.auto_mapping[h]) ? ins.auto_mapping[h] : '';
                const opts = ['<option value="__ignore__">-- Ignore / Skip --</option>'].concat(
                    canonical.map(cf => '<option value="' + escHtml(cf) + '"' + (chosen === cf ? ' selected' : '') + '>' + escHtml(cf) + '</option>')
                ).join('');
                return '<div class="nh-bg-card nh-b-border nh-br-10 nh-p-10">' +
                    '<div class="nh-fs-115 nh-c-muted nh-mb-4">Source: <code>' + escHtml(h) + '</code></div>' +
                    '<select class="form-control nh-fs-125" data-src-col="' + escHtml(h) + '">' + opts + '</select>' +
                    '</div>';
            }).join('');

            const sw = document.getElementById('deInspectSampleWrap');
            if ((ins.sample_rows || []).length > 0 && (ins.headers || []).length > 0) {
                document.getElementById('deInspectSampleHead').innerHTML = '<tr>' + ins.headers.map(h => '<th scope="col">' + escHtml(h) + '</th>').join('') + '</tr>';
                document.getElementById('deInspectSampleBody').innerHTML = ins.sample_rows.map(r =>
                    '<tr>' + ins.headers.map(h => '<td>' + escHtml(r[h] ?? '') + '</td>').join('') + '</tr>'
                ).join('');
                sw.classList.remove('de-hidden');
            } else {
                sw.classList.add('de-hidden');
            }

            document.getElementById('deMappingCard').classList.remove('de-hidden');
        } catch (err) {
            showDeNotice('Inspect error: ' + err.message, true);
        } finally {
            btn.disabled = false;
        }
    }

    async function runDryRunValidation() {
        clearDeNotice();
        const fi = document.getElementById('deFileInput');
        if (!state.stagingKey && (!fi || !fi.files || !fi.files[0])) {
            showDeNotice('Please select a file first.', true);
            return;
        }
        const fd = new FormData();
        fd.append(CSRF_NAME, getLiveCsrf());
        fd.append('entity_type', state.activeEntity);
        fd.append('duplicate_rule', document.getElementById('deDuplicateRule').value);
        const cm = collectColumnMapping();
        if (cm) {
            state.columnMapping = cm;
            fd.append('column_mapping', JSON.stringify(cm));
        }
        if (state.stagingKey) {
            fd.append('staging_key', state.stagingKey);
            if (fi && fi.files && fi.files[0]) fd.append('file_name', fi.files[0].name);
        } else {
            fd.append('import_file', fi.files[0]);
        }

        const btn = document.getElementById('deBtnValidate');
        btn.disabled = true;
        try {
            const res = await fetch(URLS.preview, { method: 'POST', headers: {'X-Requested-With':'XMLHttpRequest'}, body: fd });
            const data = await res.json();
            if (!data.success || !data.preview) {
                showDeNotice(data.error || 'Dry-run validation failed.', true);
                return;
            }
            const p = data.preview;
            state.stagingKey = p.staging_key;

            document.getElementById('dePreviewMeta').textContent =
                'Encoding: ' + (p.encoding || 'UTF-8') + ' | Format: ' + String(p.format || '').toUpperCase() +
                ' | Policy: ' + p.duplicate_rule;
            document.getElementById('dePrevTotal').textContent = p.total_rows || 0;
            document.getElementById('dePrevValid').textContent = p.valid_count || 0;
            document.getElementById('dePrevDupDb').textContent = p.duplicate_db_count || 0;
            document.getElementById('dePrevDupFile').textContent = p.duplicate_file_count || 0;
            document.getElementById('dePrevInvalid').textContent = p.invalid_count || 0;

            const errBtn = document.getElementById('deBtnDownloadPreviewErrors');
            if ((p.invalid_count || 0) > 0) errBtn.classList.remove('de-hidden');
            else errBtn.classList.add('de-hidden');

            const sumBox = document.getElementById('dePrevErrorSummary');
            if ((p.error_summary || []).length > 0) {
                sumBox.innerHTML = p.error_summary.map(e => '<div>&bull; ' + escHtml(e) + '</div>').join('');
                sumBox.classList.remove('de-hidden');
            } else {
                sumBox.classList.add('de-hidden');
            }

            const proceedBtn = document.getElementById('deBtnProceedImport');
            proceedBtn.disabled = !p.can_execute;

            document.getElementById('dePreviewTableBody').innerHTML = (p.preview_rows || []).map(r =>
                '<tr><td>' + escHtml(r.line) + '</td><td><strong>' + escHtml(r.title) + '</strong></td><td>' +
                escHtml(r.identifier || '') + '</td><td><span class="badge">' + escHtml(r.status) + '</span></td><td>' +
                escHtml(r.status_note || '') + '</td></tr>'
            ).join('');

            document.getElementById('dePreviewCard').classList.remove('de-hidden');
        } catch (err) {
            showDeNotice('Validation error: ' + err.message, true);
        } finally {
            btn.disabled = false;
        }
    }

    async function executeChunkedImport() {
        clearDeNotice();
        if (!state.stagingKey) {
            showDeNotice('Please run validation first.', true);
            return;
        }
        const entity = state.activeEntity;
        const rule = document.getElementById('deDuplicateRule').value;
        const fd = new FormData();
        fd.append(CSRF_NAME, getLiveCsrf());
        fd.append('entity_type', entity);
        fd.append('duplicate_rule', rule);
        fd.append('staging_key', state.stagingKey);
        if (state.columnMapping) fd.append('column_mapping', JSON.stringify(state.columnMapping));
        if (document.getElementById('deSendWelcomeEmail')?.checked) fd.append('send_welcome_email', '1');
        document.querySelectorAll('#deUpdateFieldsList input[type="checkbox"]:checked').forEach(cb => {
            fd.append('allowed_update_fields[]', cb.value);
        });

        const progCard = document.getElementById('deProgressCard');
        progCard.classList.remove('de-hidden');
        document.getElementById('deProgressActions').classList.add('de-hidden');
        document.getElementById('deBtnProceedImport').disabled = true;

        try {
            const startRes = await fetch(URLS.startBatch, { method: 'POST', headers: {'X-Requested-With':'XMLHttpRequest'}, body: fd });
            const startData = await startRes.json();
            if (!startData.success || !startData.batch) {
                throw new Error(startData.error || 'Could not initialize batch.');
            }
            const batch = startData.batch;
            state.lastBatchId = batch.batch_id;
            const total = batch.total_rows;
            const cSize = batch.chunk_size || 250;
            let offset = 0;
            let agg = { imported: 0, updated: 0, skipped: 0, failed: 0 };

            while (offset < total) {
                const cfd = new FormData();
                cfd.append(CSRF_NAME, getLiveCsrf());
                cfd.append('batch_id', batch.batch_id);
                cfd.append('staging_key', state.stagingKey);
                cfd.append('offset', offset);
                cfd.append('limit', cSize);
                cfd.append('duplicate_rule', rule);

                const cRes = await fetch(URLS.processChunk, { method: 'POST', headers: {'X-Requested-With':'XMLHttpRequest'}, body: cfd });
                const cData = await cRes.json();
                if (!cData.success || !cData.chunk) {
                    throw new Error(cData.error || 'Chunk failure.');
                }
                const ch = cData.chunk;
                agg.imported += ch.imported || 0;
                agg.updated += ch.updated || 0;
                agg.skipped += ch.skipped || 0;
                agg.failed += ch.failed || 0;
                offset = ch.next_offset;

                const pct = Math.min(100, Math.round((offset / total) * 100));
                document.getElementById('deProgressBar').style.width = pct + '%';
                document.getElementById('deProgressPct').textContent = pct + '%';
                document.getElementById('deProgressSubtitle').textContent = 'Batch ' + batch.batch_code + ' (' + Math.min(offset, total) + ' / ' + total + ')';
                document.getElementById('deProgImp').textContent = agg.imported;
                document.getElementById('deProgUpd').textContent = agg.updated;
                document.getElementById('deProgSkip').textContent = agg.skipped;
                document.getElementById('deProgFail').textContent = agg.failed;
                if (ch.is_done) break;
            }

            const ffd = new FormData();
            ffd.append(CSRF_NAME, getLiveCsrf());
            ffd.append('batch_id', batch.batch_id);
            ffd.append('staging_key', state.stagingKey);
            ffd.append('success', '1');
            await fetch(URLS.finishBatch, { method: 'POST', headers: {'X-Requested-With':'XMLHttpRequest'}, body: ffd });

            document.getElementById('deProgressTitle').textContent = 'Import Completed (' + batch.batch_code + ')';
            document.getElementById('deProgressActions').classList.remove('de-hidden');
            if (agg.failed > 0) document.getElementById('deBtnBatchErrors').classList.remove('de-hidden');
            else document.getElementById('deBtnBatchErrors').classList.add('de-hidden');
        } catch (err) {
            document.getElementById('deProgressTitle').textContent = 'Import Failed';
            document.getElementById('deProgressSubtitle').textContent = err.message;
        }
    }

    function downloadPreviewErrors() {
        if (!state.stagingKey) return;
        document.getElementById('deErrEntityInput').value = state.activeEntity;
        document.getElementById('deErrStagingKeyInput').value = state.stagingKey;
        document.getElementById('deErrMappingInput').value = state.columnMapping ? JSON.stringify(state.columnMapping) : '';
        document.getElementById('dePreviewErrorsPostForm').submit();
    }

    function downloadCompletedBatchErrors() {
        if (!state.lastBatchId) return;
        window.location.href = URLS.errorsBase + '/' + encodeURIComponent(state.lastBatchId);
    }

    function triggerEntityExport(fmt) {
        document.getElementById('deExportEntityInput').value = state.activeEntity;
        document.getElementById('deExportFormatInput').value = fmt || 'csv';
        document.getElementById('deExportForm').submit();
    }

    function openUndoModal(batchId, batchCode, entity, imp, upd) {
        document.getElementById('undoBatchCodeText').textContent = batchCode + ' (' + entity + ')';
        document.getElementById('undoCreatedCount').textContent = imp;
        document.getElementById('undoUpdatedCount').textContent = upd;
        document.getElementById('undoForm').action = URLS.revertBase + '/' + encodeURIComponent(batchId);
        const modal = document.getElementById('undoModal');
        if (modal) {
            modal.style.display = 'flex';
            modal.setAttribute('aria-hidden', 'false');
            const closeBtn = modal.querySelector('.modal-close-btn');
            if (closeBtn) closeBtn.focus();
        }
    }

    function closeUndoModal() {
        const modal = document.getElementById('undoModal');
        if (modal) {
            modal.style.display = 'none';
            modal.setAttribute('aria-hidden', 'true');
        }
    }

    async function scheduleApi(url, statusEl) {
        const fd = new FormData();
        fd.append(CSRF_NAME, getLiveCsrf());
        const res = await fetch(url, { method: 'POST', headers: {'X-Requested-With':'XMLHttpRequest'}, body: fd });
        const data = await res.json();
        if (!data.success) {
            if (statusEl) statusEl.innerHTML = '<span class="nh-c-red">' + escHtml(data.error || 'Action failed') + '</span>';
            return null;
        }
        return data;
    }

    async function runScheduledFeed(id) {
        const st = document.getElementById('deSchedActionStatus');
        st.innerHTML = '<span class="nh-c-indigo-d">Executing remote feed #' + escHtml(id) + '...</span>';
        const data = await scheduleApi(URLS.schedRunBase + '/' + id, st);
        if (data && data.result) {
            st.innerHTML = '<span class="nh-c-green">' + escHtml(data.result.summary || 'Scheduled import completed.') + '</span>';
        }
    }

    async function toggleScheduledFeed(id) {
        const st = document.getElementById('deSchedActionStatus');
        const data = await scheduleApi(URLS.schedToggleBase + '/' + id, st);
        if (data && data.schedule) {
            const b = document.getElementById('schedStateBadge_' + id);
            if (b) b.textContent = Number(data.schedule.is_active) ? 'Active' : 'Paused';
            st.innerHTML = '<span class="nh-c-green">Updated schedule #' + escHtml(id) + ' status.</span>';
        }
    }

    async function executeDeleteScheduledFeed(id) {
        const st = document.getElementById('deSchedActionStatus');
        const data = await scheduleApi(URLS.schedDeleteBase + '/' + id, st);
        if (data) {
            const row = document.getElementById('schedRow_' + id);
            if (row) row.remove();
            st.innerHTML = '<span class="nh-c-green">Deleted scheduled feed #' + escHtml(id) + '.</span>';
            if (typeof window.showToast === 'function') {
                window.showToast('Scheduled feed #' + id + ' deleted.', 'success');
            }
        }
    }

    function deleteScheduledFeed(id) {
        if (typeof window.confirmModal === 'function') {
            window.confirmModal({
                title: 'Delete Scheduled Feed?',
                message: 'Are you sure you want to remove scheduled feed #' + id + '? Past imported batches remain unaffected.',
                confirmLabel: 'Delete Feed',
                danger: true,
                onConfirm: function() {
                    executeDeleteScheduledFeed(id);
                }
            });
            return;
        }
        executeDeleteScheduledFeed(id);
    }

    // Bind file upload, drag-drop, modal Escape/backdrop, and schedule creation via CSP-safe listeners
    const undoModalEl = document.getElementById('undoModal');
    if (undoModalEl && !undoModalEl.dataset.deBound) {
        undoModalEl.dataset.deBound = '1';
        undoModalEl.addEventListener('click', function(e) {
            if (e.target === undoModalEl) closeUndoModal();
        });
    }

    const onUndoKeydown = function(e) {
        if (e.key === 'Escape') closeUndoModal();
    };
    if (typeof window.registerTabListener === 'function') {
        window.registerTabListener('keydown', onUndoKeydown, document);
    } else if (!window.__nhDeEscBound) {
        window.__nhDeEscBound = true;
        document.addEventListener('keydown', onUndoKeydown);
    }

    const dz = document.getElementById('deUploadDropzone');
    const fi = document.getElementById('deFileInput');
    if (dz && fi && !dz.dataset.deBound) {
        dz.dataset.deBound = '1';
        dz.addEventListener('click', function() { fi.click(); });
        dz.addEventListener('dragover', function(e) { e.preventDefault(); dz.classList.add('dragover'); });
        dz.addEventListener('dragleave', function() { dz.classList.remove('dragover'); });
        dz.addEventListener('drop', function(e) {
            e.preventDefault();
            dz.classList.remove('dragover');
            if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0]) {
                fi.files = e.dataTransfer.files;
                showSelectedFile(fi.files[0]);
            }
        });
        fi.addEventListener('change', function() {
            if (fi.files && fi.files[0]) showSelectedFile(fi.files[0]);
        });
    }

    const schedForm = document.getElementById('deScheduleForm');
    if (schedForm && !schedForm.dataset.deBound) {
        schedForm.dataset.deBound = '1';
        schedForm.addEventListener('submit', async function(e) {
            e.preventDefault();
            const status = document.getElementById('deSchedCreateStatus');
            status.innerHTML = '<span class="nh-c-indigo-d">Validating SSRF rules &amp; saving feed...</span>';
            const fd = new FormData(schedForm);
            fd.append(CSRF_NAME, getLiveCsrf());
            try {
                const res = await fetch(URLS.schedCreate, { method: 'POST', headers: {'X-Requested-With':'XMLHttpRequest'}, body: fd });
                const data = await res.json();
                if (!data.success) {
                    status.innerHTML = '<span class="nh-c-red">' + escHtml(data.error || 'Could not save feed.') + '</span>';
                    return;
                }
                status.innerHTML = '<span class="nh-c-green">Saved scheduled feed! Reloading...</span>';
                window.location.reload();
            } catch (err) {
                status.innerHTML = '<span class="nh-c-red">' + escHtml(err.message) + '</span>';
            }
        });
    }

    const urlParams = new URLSearchParams(window.location.search || '');
    const reqEntity = urlParams.get('entity');
    if (reqEntity && ENTITIES[reqEntity]) {
        state.activeEntity = reqEntity;
    }
    const reqWorkspace = urlParams.get('workspace');
    if (reqWorkspace && document.getElementById('workspace_' + reqWorkspace)) {
        switchMainWorkspace(reqWorkspace);
    }

    if (Object.keys(ENTITIES).length > 0) {
        selectTransferEntity(state.activeEntity);
    }

    if (window.NexHireActions && typeof window.NexHireActions.register === 'function') {
        window.NexHireActions.register({
            switchMainWorkspace: switchMainWorkspace,
            selectTransferEntity: selectTransferEntity,
            switchTransferSubtab: switchTransferSubtab,
            onDuplicateRuleChanged: onDuplicateRuleChanged,
            resetTransferState: resetTransferState,
            runInspectUpload: runInspectUpload,
            runDryRunValidation: runDryRunValidation,
            executeChunkedImport: executeChunkedImport,
            downloadPreviewErrors: downloadPreviewErrors,
            downloadCompletedBatchErrors: downloadCompletedBatchErrors,
            triggerEntityExport: triggerEntityExport,
            openUndoModal: openUndoModal,
            closeUndoModal: closeUndoModal,
            runScheduledFeed: runScheduledFeed,
            toggleScheduledFeed: toggleScheduledFeed,
            deleteScheduledFeed: deleteScheduledFeed,
        });
    }
})();
</script>
<?php if ($canSettingsSync): ?>
<?php require __DIR__ . '/partials/customization/settings_sync_script.php'; ?>
<?php endif; ?>
