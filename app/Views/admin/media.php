<?php
/**
 * Format file size helper
 */
if (!function_exists('formatBytes')) {
    function formatBytes(int $bytes, int $precision = 1): string {
        $units = ['B', 'KB', 'MB', 'GB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= pow(1024, $pow);
        return round($bytes, $precision) . ' ' . $units[$pow];
    }
}

// Calculate summary stats
$totalFiles = $totalFilesCount ?? count($files);
$totalSize = $totalSizeBytes ?? 0;
if (!isset($totalSizeBytes)) {
    foreach ($files as $file) {
        $totalSize += $file['size'];
    }
}
?>
<link rel="stylesheet" href="<?= asset('css/admin/media.css') ?>">

<div class="dashboard-header media-header">
    <div>
        <h1 class="nh-ff-heading nh-fs-2r nh-mb-6">Media Library</h1>
        <p class="nh-c-sec">Manage and inspect all system-wide media, company logos, user profiles, and blog uploads.</p>
    </div>
</div>

<!-- Stats Counter Rows -->
<div class="media-stats-grid">
    <div class="glass-card media-stat-card">
        <div class="media-stat-icon media-stat-icon--primary">
            <i class="far fa-folder-open"></i>
        </div>
        <div>
            <div class="nh-fs-12 nh-c-sec nh-fw-600">Total Media Files</div>
            <div class="media-stat-val"><?= (int)$totalFiles ?></div>
            <div class="nh-fs-11 nh-c-muted nh-mt-2"><?= (int)($optStats['total_images'] ?? 0) ?> images / <?= max(0, $totalFiles - ($optStats['total_images'] ?? 0)) ?> docs</div>
        </div>
    </div>
    <div class="glass-card media-stat-card">
        <div class="media-stat-icon media-stat-icon--accent">
            <i class="fas fa-server"></i>
        </div>
        <div>
            <div class="nh-fs-12 nh-c-sec nh-fw-600">Storage Used</div>
            <div class="media-stat-val"><?= formatBytes($totalSize) ?></div>
            <div class="nh-fs-11 nh-c-muted nh-mt-2"><?= formatBytes($optStats['total_disk_bytes'] ?? $totalSize) ?> images</div>
        </div>
    </div>
    <div class="glass-card media-stat-card">
        <div class="media-stat-icon media-stat-icon--green">
            <i class="fas fa-bolt"></i>
        </div>
        <div>
            <div class="nh-fs-12 nh-c-sec nh-fw-600">Compressed WebP</div>
            <div class="media-stat-val media-stat-val--green">
                <?= (int)($optStats['compressed_count'] ?? 0) ?> <span class="nh-fs-12 nh-fw-600 nh-c-muted">/ <?= (int)($optStats['total_images'] ?? 0) ?></span>
            </div>
            <div class="nh-fs-11 nh-c-green nh-fw-700 nh-mt-2"><?= (float)($optStats['compression_ratio'] ?? 100) ?>% Optimized</div>
        </div>
    </div>
    <?php $hasUncompressed = ($optStats['uncompressed_count'] ?? 0) > 0; ?>
    <div class="glass-card media-stat-card">
        <div class="media-stat-icon <?= $hasUncompressed ? 'media-stat-icon--amber' : 'media-stat-icon--ok' ?>">
            <i class="fas <?= $hasUncompressed ? 'fa-clock' : 'fa-check-circle' ?>"></i>
        </div>
        <div>
            <div class="nh-fs-12 nh-c-sec nh-fw-600">Uncompressed</div>
            <div class="media-stat-val <?= $hasUncompressed ? 'media-stat-val--amber' : 'media-stat-val--green' ?>"><?= (int)($optStats['uncompressed_count'] ?? 0) ?></div>
            <div class="nh-fs-11 nh-c-muted nh-mt-2"><?= $hasUncompressed ? 'Needs Compression' : 'All Clear' ?></div>
        </div>
    </div>
    <div class="glass-card media-stat-card">
        <div class="media-stat-icon media-stat-icon--indigo">
            <i class="fas fa-piggy-bank"></i>
        </div>
        <div>
            <div class="nh-fs-12 nh-c-sec nh-fw-600">Storage Saved</div>
            <div class="media-stat-val media-stat-val--indigo"><?= formatBytes($optStats['total_saved_bytes'] ?? 0) ?></div>
            <div class="nh-fs-11 nh-c-indigo nh-fw-600 nh-mt-2">Saved via WebP</div>
        </div>
    </div>
</div>

<!-- Direct Media Uploader Card -->
<div class="glass-card nh-p-24 nh-mb-24">
    <h3 class="media-section-title">
        <i class="fas fa-cloud-upload-alt nh-c-primary"></i> Direct Media Uploader
    </h3>
    <form method="POST" action="<?= url('/admin/media/upload') ?>" enctype="multipart/form-data" class="nh-d-flex nh-flex-wrap nh-gap-16 nh-ai-end">
        <?= csrf_field() ?>
        <div class="media-field-sm">
            <label class="nh-d-block nh-fs-12 nh-c-sec nh-mb-6 nh-fw-600">Target Upload Folder:</label>
            <select name="upload_folder" required aria-label="Upload folder" class="media-input-sec">
                <option value="blogs">Blogs (uploads/blogs)</option>
                <option value="avatars">Profile Photos (uploads/avatars)</option>
                <option value="logos">Recruiter/Company Logos (uploads/logos)</option>
                <option value="communities">Communities (uploads/communities)</option>
                <option value="resumes">Resumes (uploads/resumes)</option>
            </select>
        </div>
        <div class="media-field-lg">
            <label for="mediaUploadFileInput" class="nh-d-block nh-fs-12 nh-c-sec nh-mb-6 nh-fw-600">Select File:</label>
            <input type="file" id="mediaUploadFileInput" name="media_file" required class="media-file-sec">
        </div>
        <div>
            <button type="submit" class="btn btn-primary nh-p-10-20 nh-br-8 nh-d-flex nh-ai-center nh-gap-8">
                <i class="fas fa-upload"></i> Upload & Compress
            </button>
        </div>
    </form>
</div>

<!-- Tab Navigation Links -->
<div class="media-tabs-nav">
    <button type="button" id="tabBtnFiles" data-csp-click="switchMediaTab" data-csp-arg0="files" class="tab-link media-tab-btn active">
        <i class="far fa-images nh-mr-6"></i> Media Files
    </button>
    <button type="button" id="tabBtnCompressor" data-csp-click="switchMediaTab" data-csp-arg0="compressor" class="tab-link media-tab-btn">
        <i class="fas fa-compress-arrows-alt nh-mr-6 nh-c-accent"></i> Image Compression Studio
    </button>
    <button type="button" id="tabBtnLogs" data-csp-click="switchMediaTab" data-csp-arg0="logs" class="tab-link media-tab-btn">
        <i class="fas fa-history nh-mr-6"></i> Moderation History Logs
    </button>
</div>

<!-- Tab Content: Media Files -->
<div id="mediaFilesTabContent">
    <!-- Search and Filter Panel -->
    <div class="glass-card nh-p-16-20 nh-mb-24 nh-d-flex nh-flex-wrap nh-jc-between nh-ai-center nh-gap-16">
        <div class="media-search-wrap">
            <label for="mediaSearch" class="sr-only">Search media files by filename or uploader</label>
            <span class="media-search-ico">
                <i class="fas fa-search"></i>
            </span>
            <input type="text" id="mediaSearch" value="<?= e($filterSearch ?? '') ?>" data-csp-keyup="filterMedia" data-csp-keydown="applyServerMediaFilters" data-csp-enter="1" placeholder="Search by filename, uploader..." class="media-search-input">
        </div>
        
        <div class="nh-d-flex nh-gap-16 nh-flex-wrap nh-ai-center">
            <!-- Bulk Image Optimizer Button -->
            <div class="nh-d-flex nh-ai-center">
                <?php if (!($gd_available ?? true)): ?>
                    <button type="button" disabled class="btn btn-secondary media-btn-opt-disabled" title="GD Library extension missing on server">
                        <i class="fas fa-exclamation-triangle nh-c-danger"></i> GD Extension Missing
                    </button>
                <?php elseif (($unoptimizedCount ?? 0) > 0): ?>
                    <button type="button" id="btnOptimizeImages" data-csp-click="startBulkOptimization" data-csp-arg0="<?= (int)$unoptimizedCount ?>" data-csp-arg0-type="number" class="btn btn-accent media-btn-opt-accent">
                        <i class="fas fa-compress-arrows-alt"></i> Optimize Images (<?= (int)$unoptimizedCount ?> pending)
                    </button>
                <?php else: ?>
                    <button type="button" disabled class="btn btn-secondary media-btn-opt-disabled">
                        <i class="fas fa-check-circle nh-c-accent"></i> All Images Optimized
                    </button>
                <?php endif; ?>
            </div>

            <!-- Attachment Placement Filter -->
            <div class="nh-d-flex nh-ai-center nh-gap-6">
                <label for="attachmentFilter" class="nh-fs-12 nh-c-sec">Placement:</label>
                <select id="attachmentFilter" data-csp-change="applyServerMediaFilters" class="media-filter-select">
                    <option value="all" <?= ($filterAttachment ?? 'all') === 'all' ? 'selected' : '' ?>>All Placements</option>
                    <option value="attached" <?= ($filterAttachment ?? 'all') === 'attached' ? 'selected' : '' ?>>Attached / Used</option>
                    <option value="unattached" <?= ($filterAttachment ?? 'all') === 'unattached' ? 'selected' : '' ?>>Unattached / Orphaned</option>
                </select>
            </div>
            
            <!-- Category Filter -->
            <div class="nh-d-flex nh-ai-center nh-gap-6">
                <label for="categoryFilter" class="nh-fs-12 nh-c-sec">Category:</label>
                <select id="categoryFilter" data-csp-change="applyServerMediaFilters" class="media-filter-select">
                    <option value="all" <?= ($filterCategory ?? 'all') === 'all' ? 'selected' : '' ?>>All Types</option>
                    <option value="image" <?= ($filterCategory ?? 'all') === 'image' ? 'selected' : '' ?>>Images</option>
                    <option value="pdf" <?= ($filterCategory ?? 'all') === 'pdf' ? 'selected' : '' ?>>PDFs</option>
                    <option value="document" <?= ($filterCategory ?? 'all') === 'document' ? 'selected' : '' ?>>Other Docs</option>
                </select>
                <button type="button" data-csp-click="applyServerMediaFilters" class="btn btn-secondary btn-sm nh-br-8 nh-ws-nowrap nh-shrink-0">Apply</button>
            </div>
        </div>
    </div>

    <!-- Table Container -->
    <div class="glass-card nh-p-24">
    <?php if (empty($files)): ?>
        <div class="text-center media-empty-wrap">
            <i class="far fa-images media-empty-ico"></i>
            <h3 class="nh-ff-heading nh-c-text">Media Library is Empty</h3>
            <p class="nh-c-muted nh-fs-14">There are no files uploaded inside the uploads directories yet.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive" tabindex="0">
        <table class="table nh-w-100 nh-b-collapse nh-fs-135" id="mediaTable">
            <thead>
                <tr class="media-thead-row">
                    <th scope="col" class="media-th media-th--check">
                        <label class="nh-d-iflex nh-ai-center nh-jc-center nh-m-0 nh-cur-pointer nh-touch-check-wrap">
                            <input type="checkbox" id="selectAllMedia" aria-label="Select all media files on this page" data-csp-click="toggleSelectAllMedia" data-csp-arg0-type="this" class="media-checkbox">
                        </label>
                    </th>
                    <th scope="col" class="media-th media-th--file">File</th>
                    <th scope="col" class="media-th media-th--usage">Usage &amp; Placement</th>
                    <th scope="col" class="media-th media-th--uploader">Uploader Details</th>
                    <th scope="col" class="media-th media-th--comp">Compression Status</th>
                    <th scope="col" class="media-th media-th--size">File Size</th>
                    <th scope="col" class="media-th media-th--date">Uploaded Date</th>
                    <th scope="col" class="media-th media-th--actions">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($files as $file): 
                    $isImage = str_starts_with($file['type'], 'image/');
                    $isPdf = $file['type'] === 'application/pdf';
                    $isDoc = str_contains($file['type'], 'word') || str_contains($file['type'], 'officedocument');
                    
                    $typeCategory = 'other';
                    if ($isImage) $typeCategory = 'image';
                    elseif ($isPdf) $typeCategory = 'pdf';
                    elseif ($isDoc) $typeCategory = 'doc';
                    
                    $iconClass = 'fa-file';
                    $iconMod = '';
                    if ($isPdf) { $iconClass = 'fa-file-pdf'; $iconMod = 'media-thumb-ico--pdf'; }
                    elseif ($isDoc) { $iconClass = 'fa-file-word'; $iconMod = 'media-thumb-ico--doc'; }
                    elseif (str_contains($file['type'], 'zip')) { $iconClass = 'fa-file-archive'; $iconMod = 'media-thumb-ico--zip'; }
                    elseif (str_contains($file['type'], 'audio')) { $iconClass = 'fa-file-audio'; $iconMod = 'media-thumb-ico--audio'; }
                ?>
                <tr class="media-row" data-name="<?= e(strtolower($file['name'])) ?>" data-path="<?= e(strtolower($file['path'])) ?>" data-type="<?= e($typeCategory) ?>" data-uploader="<?= e(strtolower($file['uploader']['name'] . ' ' . $file['uploader']['email'] . ' ' . $file['uploader']['role'])) ?>" data-attached="<?= empty($file['used_in']) ? 'false' : 'true' ?>" data-csp-click="openDetailsModalFromRow" data-csp-arg0-type="event" data-csp-arg1="<?= htmlspecialchars(json_encode($file), ENT_QUOTES, 'UTF-8') ?>" data-csp-arg1-type="json">
                    <td class="media-td media-td--center" data-stop-prop="1">
                        <label class="nh-d-iflex nh-ai-center nh-jc-center nh-m-0 nh-cur-pointer nh-touch-check-wrap">
                            <input type="checkbox" class="media-select-check media-checkbox" aria-label="Select media file <?= e($file['name']) ?>" value="<?= e($file['path']) ?>" data-csp-change="onMediaSelectChange">
                        </label>
                    </td>
                    <td class="media-td media-td--file">
                        <!-- Thumbnail or Icon -->
                        <div class="media-thumb">
                            <?php if ($isImage): ?>
                                <img loading="lazy" decoding="async" src="<?= e($file['url']) ?>" alt="<?= e($file['name']) ?>" width="64" height="48" class="nh-w-100 nh-h-100 nh-obj-cover">
                            <?php else: ?>
                                <i class="fas <?= e($iconClass) ?> media-thumb-ico <?= e($iconMod) ?>"></i>
                            <?php endif; ?>
                        </div>
                        <div>
                            <div class="nh-fw-700 nh-c-text nh-mb-2" title="<?= e($file['name']) ?>"><?= e($file['name']) ?></div>
                            <div class="nh-fs-11 nh-c-muted nh-ff-mono nh-mb-4"><?= e($file['path']) ?></div>
                            <div class="nh-d-flex nh-gap-8 nh-fs-11">
                                <a href="<?= e($file['url']) ?>" target="_blank" class="nh-c-primary-l nh-td-none" data-stop-prop="1"><i class="fas fa-eye"></i> View</a>
                                <span class="media-sep">|</span>
                                <a href="#" data-stop-prop="1" data-csp-stop="1" data-csp-prevent="1" data-csp-click="copyFilePath" data-csp-arg0="<?= e($file['path']) ?>" class="media-copy-link"><i class="far fa-copy"></i> Copy URL</a>
                            </div>
                        </div>
                    </td>
                    <td class="media-td">
                        <?php if (empty($file['used_in'])): ?>
                            <span class="media-unattached-tag">Unattached</span>
                        <?php else: ?>
                            <div class="nh-d-flex nh-flex-col nh-gap-6">
                                <?php foreach ($file['used_in'] as $use): ?>
                                    <div class="nh-fs-12">
                                        <span class="media-usage-tag">
                                            <?= e($use['type']) ?>
                                        </span>
                                        <a href="<?= e($use['url']) ?>" class="hover-link media-usage-link" data-stop-prop="1"><?= e($use['label']) ?></a>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </td>
                    <td class="media-td">
                        <div class="nh-d-flex nh-flex-col nh-gap-4">
                            <div class="nh-fw-700 nh-c-text"><?= e($file['uploader']['name']) ?></div>
                            <div class="nh-fs-11 nh-c-muted"><a href="mailto:<?= e($file['uploader']['email']) ?>" class="nh-c-inherit nh-td-none"><?= e($file['uploader']['email']) ?></a></div>
                            <div>
                                <?php
                                $role = $file['uploader']['role'];
                                $roleMod = match ($role) {
                                    'Administrator' => 'media-role-badge--admin',
                                    'Recruiter'     => 'media-role-badge--recruiter',
                                    'Job Seeker'    => 'media-role-badge--seeker',
                                    default         => '',
                                };
                                ?>
                                <span class="media-role-badge <?= e($roleMod) ?>">
                                    <?= e($role) ?>
                                </span>
                            </div>
                        </div>
                    </td>
                    <td class="media-td">
                        <?php if ($isImage): ?>
                            <?php if (!empty($file['is_compressed'])): ?>
                                <div class="media-comp-stack">
                                    <span class="badge media-comp-pill media-comp-pill--ok">
                                        <i class="fas fa-bolt nh-fs-10"></i> WebP
                                    </span>
                                    <?php if (($file['saved_percent'] ?? 0) > 0): ?>
                                        <span class="nh-fs-11 nh-c-green nh-fw-600">
                                            Saved <?= (int)$file['saved_percent'] ?>% (<?= formatBytes($file['saved_bytes'] ?? 0) ?>)
                                        </span>
                                    <?php else: ?>
                                        <span class="nh-fs-105 nh-c-muted">Lossless optimized</span>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <div class="media-comp-stack">
                                    <span class="badge media-comp-pill media-comp-pill--warn">
                                        <i class="fas fa-clock nh-fs-10"></i> Uncompressed
                                    </span>
                                    <span class="nh-fs-105 nh-c-muted">Original <?= e(strtoupper($file['format'] ?? 'IMG')) ?></span>
                                </div>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="media-doc-na">Document (N/A)</span>
                        <?php endif; ?>
                    </td>
                    <td class="media-td nh-c-sec"><?= formatBytes($file['size']) ?></td>
                    <td class="media-td nh-c-muted"><?= e(formatDateTime((int)$file['time'])) ?></td>
                    <td class="media-td">
                        <div class="nh-d-flex nh-jc-end nh-gap-6 nh-ai-center">
                            <?php if ($isImage): ?>
                            <button type="button" class="btn btn-ghost btn-sm nh-c-accent nh-p-6 nh-bg-none nh-b-none nh-cur-pointer" data-stop-prop="1" data-csp-stop="1" data-csp-click="openInCompressor" data-csp-arg0="<?= htmlspecialchars(json_encode($file), ENT_QUOTES, 'UTF-8') ?>" data-csp-arg0-type="json" title="Compress &amp; convert in Studio">
                                <i class="fas fa-compress-arrows-alt"></i> Compress
                            </button>
                            <?php endif; ?>
                            <button type="button" class="btn btn-ghost btn-sm nh-c-primary-l nh-p-6 nh-bg-none nh-b-none nh-cur-pointer" data-stop-prop="1" data-csp-stop="1" data-csp-click="openDetailsModal" data-csp-arg0="<?= htmlspecialchars(json_encode($file), ENT_QUOTES, 'UTF-8') ?>" data-csp-arg0-type="json" title="View details and moderation info">
                                <i class="fas fa-info-circle"></i> Details
                            </button>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>

        <?php if (($totalPages ?? 1) > 1 || ($filteredCount ?? count($files)) !== $totalFiles): ?>
        <div class="media-pagination-bar">
            <div class="nh-fs-13 nh-c-sec">
                Showing <strong><?= count($files) ?></strong> of <strong><?= (int)($filteredCount ?? $totalFiles) ?></strong> matching files (Page <?= (int)($currentPage ?? 1) ?> of <?= (int)($totalPages ?? 1) ?>)
            </div>
            <?php if (($totalPages ?? 1) > 1): ?>
            <div class="nh-d-flex nh-gap-6 nh-flex-wrap">
                <?php
                $curP = (int)($currentPage ?? 1);
                $totP = (int)($totalPages ?? 1);
                $baseQuery = array_filter([
                    'q' => $filterSearch ?? '',
                    'attachment' => ($filterAttachment ?? 'all') !== 'all' ? $filterAttachment : '',
                    'category' => ($filterCategory ?? 'all') !== 'all' ? $filterCategory : '',
                ], static fn($v) => $v !== '');
                $pageHref = static function(int $p) use ($baseQuery): string {
                    return url('/admin/media') . '?' . http_build_query(array_merge($baseQuery, ['page' => $p]));
                };
                if ($curP > 1): ?>
                    <a href="<?= e($pageHref($curP - 1)) ?>" class="btn btn-secondary btn-sm">&laquo; Prev</a>
                <?php endif;
                for ($p = max(1, $curP - 2); $p <= min($totP, $curP + 2); $p++): ?>
                    <a href="<?= e($pageHref($p)) ?>" class="btn <?= $p === $curP ? 'btn-primary' : 'btn-secondary' ?> btn-sm"><?= (int)$p ?></a>
                <?php endfor;
                if ($curP < $totP): ?>
                    <a href="<?= e($pageHref($curP + 1)) ?>" class="btn btn-secondary btn-sm">Next &raquo;</a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- No Results Fallback -->
        <div id="noResults" class="text-center media-empty-wrap media-hidden">
            <i class="fas fa-search-minus media-empty-ico"></i>
            <h3 class="nh-ff-heading nh-c-text">No Matching Files</h3>
            <p class="nh-c-muted nh-fs-14">Try adjusting your search keywords or active filters.</p>
        </div>
    <?php endif; ?>
</div>

</div> <!-- End of #mediaFilesTabContent -->

<!-- Tab Content: Moderation Logs -->
<div id="mediaLogsTabContent" class="media-hidden">
    <div class="glass-card nh-p-24">
        <h3 class="media-section-title media-section-title--lg">
            <i class="fas fa-history nh-c-danger"></i> Moderation History Logs
        </h3>
        
        <?php if (empty($moderationLogs)): ?>
            <div class="text-center media-empty-wrap">
                <i class="fas fa-shield-alt media-empty-ico"></i>
                <h4 class="nh-ff-heading nh-c-text">No Moderation Logs Recorded</h4>
                <p class="nh-c-muted nh-fs-14">All deletions and moderation events will be historically audited here.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive" tabindex="0">
            <table class="table nh-w-100 nh-b-collapse nh-fs-135">
                <thead>
                    <tr class="media-thead-row">
                        <th scope="col" class="media-th media-th--w20">Deleted File</th>
                        <th scope="col" class="media-th media-th--w20">Relative Path</th>
                        <th scope="col" class="media-th media-th--w20">Moderated By (Admin)</th>
                        <th scope="col" class="media-th media-th--w20">Notified Uploader</th>
                        <th scope="col" class="media-th media-th--w20">Deletion Reason</th>
                        <th scope="col" class="media-th media-th--w15">Moderated At</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($moderationLogs as $log): ?>
                    <tr class="nh-bb-border">
                        <td class="media-td nh-fw-700 nh-c-text"><?= e($log['file_name']) ?></td>
                        <td class="media-td nh-ff-mono nh-c-muted"><?= e($log['file_path']) ?></td>
                        <td class="media-td">
                            <div class="nh-fw-600 nh-c-text"><?= e($log['admin_name'] ?? 'System') ?></div>
                            <div class="nh-fs-11 nh-c-muted"><?= e($log['admin_email'] ?? 'N/A') ?></div>
                        </td>
                        <td class="media-td">
                            <?php if (empty($log['uploader_name'])): ?>
                                <span class="media-muted-italic">Unattached / Orphaned</span>
                            <?php else: ?>
                                <div class="nh-fw-600 nh-c-text"><?= e($log['uploader_name']) ?></div>
                                <div class="nh-fs-11 nh-c-muted"><?= e($log['uploader_email']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="media-td nh-c-sec"><?= e($log['reason']) ?></td>
                        <td class="media-td nh-c-muted"><?= e(formatDateTime((string)$log['deleted_at'])) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Tab Content: Image Compression Studio -->
<div id="mediaCompressorTabContent" class="media-hidden">
    <div class="glass-card nh-p-28 nh-mb-24">
        <div class="nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16 nh-mb-20">
            <div>
                <h3 class="media-section-title media-section-title--studio">
                    <i class="fas fa-compress-arrows-alt nh-c-accent"></i> Image Compression Studio
                </h3>
                <p class="nh-c-sec nh-fs-14 nh-m-0">
                    High-performance image compressor. Compress, resize, and convert images to WebP/JPEG in real-time with visual side-by-side metrics.
                </p>
            </div>
            <div class="nh-d-flex nh-gap-10">
                <button type="button" data-csp-click="resetCompressorStudio" class="btn btn-secondary btn-sm nh-br-8">
                    <i class="fas fa-redo"></i> Reset
                </button>
            </div>
        </div>

        <div class="media-studio-grid">
            <!-- Left: Upload & Controls -->
            <div>
                <!-- Drag & Drop Zone -->
                <div id="studioDropZone" data-csp-click="triggerStudioUpload" class="media-dropzone">
                    <i class="fas fa-cloud-upload-alt media-dropzone-ico"></i>
                    <div class="nh-fw-700 nh-c-text nh-fs-15 nh-mb-4">Click or Drag &amp; Drop Image Here</div>
                    <div class="nh-fs-12 nh-c-muted">Supports PNG, JPG, JPEG, WEBP, GIF (Up to 25MB)</div>
                    <input type="file" id="studioFileInput" accept="image/*" class="media-hidden" data-csp-change="onStudioFileSelect" data-csp-arg0-type="event">
                </div>

                <!-- Compression Controls -->
                <div class="nh-bg-sec nh-b-border nh-br-12 nh-p-18 nh-d-flex nh-flex-col nh-gap-16">
                    <!-- Format -->
                    <div>
                        <label for="studioFormat" class="nh-d-block nh-fs-12 nh-fw-700 nh-c-sec nh-mb-6 nh-tt-upper nh-ls-05">Output Format</label>
                        <select id="studioFormat" data-csp-change="recompressStudioImage" class="media-studio-select">
                            <option value="image/webp" selected>WebP (Recommended - Best Compression &amp; Speed)</option>
                            <option value="image/jpeg">JPEG (Standard Web Format)</option>
                            <option value="image/png">PNG (Lossless / Transparent)</option>
                        </select>
                    </div>

                    <!-- Quality Preset -->
                    <div>
                        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-6">
                            <label for="studioQuality" class="nh-fs-12 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05">Compression Level</label>
                            <span id="studioQualityLabel" class="nh-fs-12 nh-fw-700 nh-c-accent">80% Quality</span>
                        </div>
                        <input type="range" id="studioQuality" min="40" max="95" value="80" step="5" data-csp-input="onStudioQualityInput" data-csp-arg0-type="value" class="media-studio-range">
                        <div class="nh-d-flex nh-jc-between nh-fs-11 nh-c-muted nh-mt-4">
                            <span>Max Compression (40%)</span>
                            <span>Balanced (80%)</span>
                            <span>High Fidelity (95%)</span>
                        </div>
                    </div>

                    <!-- Max Dimension / Resize Preset -->
                    <div>
                        <label for="studioMaxDim" class="nh-d-block nh-fs-12 nh-fw-700 nh-c-sec nh-mb-6 nh-tt-upper nh-ls-05">Max Dimension (Resize)</label>
                        <select id="studioMaxDim" data-csp-change="recompressStudioImage" class="media-studio-select">
                            <option value="original">Keep Original Dimensions</option>
                            <option value="1920" selected>1920px (Full HD / Hero Banners)</option>
                            <option value="1200">1200px (Content &amp; Blog Images)</option>
                            <option value="800">800px (Company Logos)</option>
                            <option value="600">600px (Profile Photos / Avatars)</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Right: Results & Live Comparison -->
            <div id="studioResultsPanel" class="media-studio-results">
                <!-- Stats Summary Row -->
                <div class="media-studio-kpis">
                    <div class="nh-bg-sec nh-b-border nh-br-10 nh-p-14 nh-ta-center">
                        <div class="nh-fs-11 nh-c-muted nh-fw-700 nh-tt-upper">Original Size</div>
                        <div id="studioOriginalSize" class="nh-fs-17 nh-fw-800 nh-c-text nh-mt-4">-</div>
                        <div id="studioOriginalDim" class="nh-fs-11 nh-c-muted">-</div>
                    </div>
                    <div class="nh-bg-sec nh-b-border nh-br-10 nh-p-14 nh-ta-center">
                        <div class="nh-fs-11 nh-c-muted nh-fw-700 nh-tt-upper">Compressed</div>
                        <div id="studioCompressedSize" class="nh-fs-17 nh-fw-800 nh-c-accent nh-mt-4">-</div>
                        <div id="studioCompressedDim" class="nh-fs-11 nh-c-muted">-</div>
                    </div>
                    <div class="media-savings-card">
                        <div class="media-savings-label">Total Savings</div>
                        <div id="studioSavingsPct" class="media-savings-pct">-</div>
                        <div id="studioSavedBytes" class="nh-fs-11 nh-c-muted">-</div>
                    </div>
                </div>

                <!-- Preview Box -->
                <div class="media-preview-box">
                    <img id="studioPreviewImg" alt="Compressed Image Preview" width="400" height="280" style="width:auto; height:auto;" class="media-preview-img" loading="lazy" decoding="async">
                    <span id="studioPreviewBadge" class="media-preview-badge">WebP Preview</span>
                </div>

                <!-- Action Buttons: Download & Save to Media Library -->
                <div class="nh-d-flex nh-flex-wrap nh-gap-12 nh-ai-center">
                    <button type="button" data-csp-click="downloadStudioImage" class="btn btn-secondary nh-flex-1 nh-br-8 nh-d-flex nh-ai-center nh-jc-center nh-gap-8">
                        <i class="fas fa-download"></i> Download File
                    </button>
                    <div class="media-dest-row">
                        <select id="studioSaveDestination" class="media-dest-select">
                            <option value="blogs">Save to /uploads/blogs</option>
                            <option value="avatars">Save to /uploads/avatars</option>
                            <option value="logos">Save to /uploads/logos</option>
                            <option value="communities">Save to /uploads/communities</option>
                        </select>
                        <button type="button" id="btnSaveToLibrary" data-csp-click="saveStudioToLibrary" class="btn btn-primary nh-ws-nowrap nh-br-8 nh-d-flex nh-ai-center nh-gap-8">
                            <i class="fas fa-save"></i> Save to Media
                        </button>
                    </div>
                </div>
            </div>

            <!-- Empty State for Studio -->
            <div id="studioEmptyState" class="media-studio-empty">
                <i class="fas fa-images media-studio-empty-ico"></i>
                <h4 class="nh-ff-heading nh-c-text nh-mb-6">No Image Loaded Yet</h4>
                <p class="media-studio-empty-desc">
                    Upload an image or pick any image from the <strong>Media Files</strong> tab to inspect live compression stats.
                </p>
            </div>
        </div>
    </div>
</div>

<!-- Details Modal -->
<div id="mediaDetailsModal" class="media-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="mediaDetailsModalTitle" data-backdrop-hide="mediaDetailsModal">
    <div class="glass-card media-modal-card">
        <!-- Close Button -->
        <button type="button" data-csp-click="closeDetailsModal" class="hover-link media-modal-close nh-modal-close-44" aria-label="Close">
            <i class="fas fa-times"></i>
        </button>
        
        <h2 id="mediaDetailsModalTitle" class="media-modal-title"><i class="fas fa-info-circle nh-c-primary nh-mr-8"></i>Media Details &amp; Moderation</h2>
        
        <div class="media-modal-grid">
            <!-- Left Side: Preview & Path -->
            <div class="nh-d-flex nh-flex-col nh-gap-16">
                <div class="media-modal-preview">
                    <img id="modalPreviewImg" src="" alt="Media file preview" width="400" height="250" style="width:auto; height:auto;" class="media-preview-img" loading="lazy" decoding="async">
                    <div id="modalPreviewIcon" class="media-modal-preview-icon"></div>
                </div>
                <div>
                    <div class="nh-fs-11 nh-c-muted nh-mb-4 nh-fw-700 nh-tt-upper">Relative Path</div>
                    <code id="modalRelativePath" class="media-modal-code"></code>
                </div>
                <div>
                    <div class="nh-fs-11 nh-c-muted nh-mb-4 nh-fw-700 nh-tt-upper">Full Resource URL</div>
                    <div class="nh-d-flex nh-gap-8">
                        <input type="text" id="modalFullUrl" readonly class="media-modal-url">
                        <button type="button" data-csp-click="copyModalUrl" class="btn btn-secondary btn-sm media-copy-url-btn" title="Copy URL" aria-label="Copy URL"><i class="far fa-copy"></i></button>
                    </div>
                </div>
            </div>
            
            <!-- Right Side: Metadata, Uploader & Placements -->
            <div class="nh-d-flex nh-flex-col nh-gap-20 nh-fs-13">
                <!-- Metadata Group -->
                <div class="nh-d-flex nh-flex-col nh-gap-8">
                    <div><strong class="nh-c-muted">File Name:</strong> <span id="modalFileName" class="nh-c-text nh-fw-600"></span></div>
                    <div><strong class="nh-c-muted">File Size:</strong> <span id="modalFileSize" class="nh-c-text nh-fw-600"></span></div>
                    <div><strong class="nh-c-muted">Mime Type:</strong> <span id="modalFileType" class="nh-c-text nh-fw-600 nh-ff-mono"></span></div>
                    <div><strong class="nh-c-muted">Uploaded On:</strong> <span id="modalUploadTime" class="nh-c-text nh-fw-600"></span></div>
                </div>
                
                <!-- Image Optimization Action -->
                <div id="modalOptimizationSection" class="media-opt-section">
                    <h4 class="nh-fs-12 nh-fw-700 nh-c-primary-l nh-m-0 nh-tt-upper nh-ls-05">Image Optimization</h4>
                    <div class="nh-d-flex nh-ai-center nh-jc-between nh-w-100">
                        <div>
                            <strong class="nh-c-muted">Status:</strong>
                            <span id="modalOptStatusBadge" class="nh-fs-10 nh-fw-700 nh-tt-upper nh-p-2-6 nh-br-4 nh-ml-4"></span>
                        </div>
                        <div id="modalOptActionWrapper"></div>
                    </div>
                    <div id="modalOptSavingsDetails" class="media-opt-savings"></div>
                </div>
                
                <hr class="media-hr">
                
                <!-- Uploader details -->
                <div>
                    <h4 class="nh-fs-12 nh-fw-700 nh-c-primary-l nh-mb-8 nh-tt-upper nh-ls-05">Uploader Ownership</h4>
                    <div class="nh-mb-4"><strong class="nh-c-muted">Name:</strong> <span id="modalUploaderName" class="nh-c-text nh-fw-600"></span></div>
                    <div class="nh-mb-8"><strong class="nh-c-muted">Email:</strong> <span id="modalUploaderEmail" class="nh-c-text nh-fw-600"></span></div>
                    <div>
                        <strong class="nh-c-muted">Role:</strong>
                        <span id="modalUploaderRoleBadge" class="nh-fs-10 nh-fw-700 nh-tt-upper nh-p-2-6 nh-br-4 nh-ml-4"></span>
                    </div>
                </div>
                
                <hr class="media-hr">
                
                <!-- Placements -->
                <div>
                    <h4 class="media-usage-heading">Usage Placements</h4>
                    <div id="modalUsageList" class="nh-d-flex nh-flex-col nh-gap-6"></div>
                </div>
            </div>
        </div>
        
        <hr class="media-hr media-hr--lg">
        
        <!-- Moderation (Delete with Reason) -->
        <div class="media-mod-danger">
            <h3 class="media-mod-danger-title">
                <i class="fas fa-exclamation-triangle"></i> Administrative Moderation &amp; Deletion
            </h3>
            <p class="nh-fs-125 nh-c-sec nh-mb-16">
                If this file violates system policies (e.g. offensive profiles, inappropriate blog photos, or trademark violations), you can delete it permanently. The uploader will receive an active alert notifying them of this action and the reason.
            </p>
            <form method="POST" action="<?= url('/admin/media/delete') ?>" data-confirm="WARNING: You are about to permanently delete this media file and alert the uploader. Are you sure you want to proceed?">
                <?= csrf_field() ?>
                <input type="hidden" name="file_path" id="modalDeleteFilePath">
                <div class="nh-mb-16">
                    <label for="deleteReasonSelect" class="nh-d-block nh-fs-12 nh-c-sec nh-mb-6 nh-fw-600">Select or enter policy violation reason:</label>
                    <select id="deleteReasonSelect" data-csp-change="adjustCustomReason" class="nh-w-100 nh-p-10 nh-br-6 nh-bg-input nh-b-border nh-c-text nh-mb-8">
                        <option value="Policy Violation: Inappropriate, offensive, or graphic profile imagery.">Policy Violation: Inappropriate profile imagery</option>
                        <option value="Policy Violation: Trademark infringement, copyright violation, or fake company brand logo.">Policy Violation: Copyright or trademark violation</option>
                        <option value="Policy Violation: Spam, promotional advertisements, or fraudulent vacancy documents.">Policy Violation: Spam or fraudulent vacancy documents</option>
                        <option value="Policy Violation: Suspicious file content or security threat.">Policy Violation: Security risk / suspicious content</option>
                        <option value="custom">Other / Custom Reason (Specify below)</option>
                    </select>
                    <textarea name="deletion_reason" id="deleteReasonText" placeholder="Enter custom deletion reason for the user alert..." required class="media-reason-textarea"></textarea>
                </div>
                <div class="nh-d-flex nh-jc-end nh-gap-12">
                    <button type="button" data-csp-click="closeDetailsModal" class="btn btn-secondary btn-sm nh-br-6">Cancel</button>
                    <button type="submit" class="btn btn-danger btn-sm media-btn-danger-solid"><i class="far fa-trash-alt"></i> Delete &amp; Notify Uploader</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
(function() {
var bindTab = typeof window.registerTabListener === 'function'
    ? window.registerTabListener
    : function(target, evt, fn, opts) { target.addEventListener(evt, fn, opts); };

function getLiveCsrfToken() {
    var meta = document.querySelector('meta[name="csrf-token"]');
    if (meta && meta.getAttribute('content')) return meta.getAttribute('content');
    var inp = document.querySelector('input[name="_csrf_token"]');
    return (inp && inp.value) ? inp.value : '<?= csrf_token() ?>';
}

function formatBytes(bytes, decimals = 1) {
    if (bytes === 0) return '0 B';
    const k = 1024;
    const dm = decimals < 0 ? 0 : decimals;
    const sizes = ['B', 'KB', 'MB', 'GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return parseFloat((bytes / Math.pow(k, i)).toFixed(dm)) + ' ' + sizes[i];
}

function copyFilePath(path) {
    const cleanPath = String(path || '').replace(/^\/+/, '');
    const url = '<?= rtrim(BASE_URL, '/') ?>/' + cleanPath;
    const fallbackCopy = () => {
        try {
            const ta = document.createElement('textarea');
            ta.value = url;
            ta.setAttribute('readonly', '');
            ta.style.cssText = 'position:fixed;left:-9999px;top:-9999px;opacity:0;';
            document.body.appendChild(ta);
            ta.focus({ preventScroll: true });
            ta.select();
            ta.setSelectionRange(0, url.length);
            const ok = document.execCommand('copy');
            ta.remove();
            if (ok) {
                showToastNotification('File URL copied to clipboard!', 'success');
                return;
            }
        } catch (e) {}
        showToastNotification('Failed to copy URL to clipboard.', 'error');
    };
    if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function' && window.isSecureContext) {
        navigator.clipboard.writeText(url).then(() => {
            showToastNotification('File URL copied to clipboard!', 'success');
        }).catch(fallbackCopy);
    } else {
        fallbackCopy();
    }
}

function showToastNotification(msg, type = 'success') {
    if (typeof window.showToast === 'function') {
        window.showToast(msg, type);
        return;
    }
    const t = document.createElement('div');
    t.textContent = msg;
    const bg = type === 'error' ? 'var(--danger)' : 'var(--accent)';
    const color = type === 'error' ? '#fff' : '#000';
    t.style.cssText = `position:fixed;bottom:24px;right:24px;background:${bg};color:${color};padding:12px 20px;border-radius:12px;font-weight:600;z-index:99999;animation:fadeIn 0.3s;box-shadow:0 8px 24px rgba(0,0,0,0.2)`;
    document.body.appendChild(t);
    setTimeout(()=>t.remove(), 2500);
}

var currentStudioRawFile = null;
var currentStudioImg = null;
var currentStudioCompressedBlob = null;
var currentStudioFileName = '';
var currentStudioOriginalSize = 0;

function switchMediaTab(tabId) {
    const btnFiles = document.getElementById('tabBtnFiles');
    const btnLogs = document.getElementById('tabBtnLogs');
    const btnCompressor = document.getElementById('tabBtnCompressor');
    const contentFiles = document.getElementById('mediaFilesTabContent');
    const contentLogs = document.getElementById('mediaLogsTabContent');
    const contentCompressor = document.getElementById('mediaCompressorTabContent');
    
    [btnFiles, btnLogs, btnCompressor].forEach(b => {
        if (!b) return;
        b.classList.remove('active');
        b.style.color = 'var(--text-secondary)';
        b.style.borderBottom = '3px solid transparent';
        b.style.fontWeight = '600';
    });
    [contentFiles, contentLogs, contentCompressor].forEach(c => {
        if (c) c.style.display = 'none';
    });

    if (tabId === 'files') {
        btnFiles.classList.add('active');
        btnFiles.style.color = '#4338CA';
        btnFiles.style.borderBottom = '3px solid #4338CA';
        btnFiles.style.fontWeight = '700';
        contentFiles.style.display = 'block';
    } else if (tabId === 'logs') {
        btnLogs.classList.add('active');
        btnLogs.style.color = '#4338CA';
        btnLogs.style.borderBottom = '3px solid #4338CA';
        btnLogs.style.fontWeight = '700';
        contentLogs.style.display = 'block';
    } else if (tabId === 'compressor') {
        btnCompressor.classList.add('active');
        btnCompressor.style.color = '#047857';
        btnCompressor.style.borderBottom = '3px solid #047857';
        btnCompressor.style.fontWeight = '700';
        contentCompressor.style.display = 'block';
    }
}

function onStudioFileSelect(event) {
    const file = event.target.files && event.target.files[0];
    if (!file) return;
    loadStudioFile(file);
}

function loadStudioFile(file) {
    currentStudioRawFile = file;
    currentStudioFileName = file.name;
    currentStudioOriginalSize = file.size;

    const reader = new FileReader();
    reader.onload = function(e) {
        const img = new Image();
        img.onload = function() {
            currentStudioImg = img;
            recompressStudioImage();
        };
        img.src = e.target.result;
    };
    reader.readAsDataURL(file);
}

function openInCompressor(fileData) {
    switchMediaTab('compressor');
    currentStudioFileName = fileData.name;
    currentStudioOriginalSize = fileData.size;

    const img = new Image();
    img.crossOrigin = 'anonymous';
    img.onload = function() {
        currentStudioImg = img;
        currentStudioRawFile = null;
        recompressStudioImage();
    };
    img.src = fileData.url;
}

function recompressStudioImage() {
    if (!currentStudioImg) return;

    const img = currentStudioImg;
    const format = document.getElementById('studioFormat').value;
    const quality = parseInt(document.getElementById('studioQuality').value, 10) / 100;
    const maxDimSetting = document.getElementById('studioMaxDim').value;

    let width = img.naturalWidth || img.width;
    let height = img.naturalHeight || img.height;
    const origW = width;
    const origH = height;

    if (maxDimSetting !== 'original') {
        const maxDim = parseInt(maxDimSetting, 10);
        if (width > maxDim || height > maxDim) {
            if (width > height) {
                height = Math.round(height * (maxDim / width));
                width = maxDim;
            } else {
                width = Math.round(width * (maxDim / height));
                height = maxDim;
            }
        }
    }

    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const ctx = canvas.getContext('2d');
    ctx.drawImage(img, 0, 0, width, height);

    canvas.toBlob((blob) => {
        if (!blob) return;
        currentStudioCompressedBlob = blob;

        // Update UI
        document.getElementById('studioEmptyState').style.display = 'none';
        const resultsPanel = document.getElementById('studioResultsPanel');
        resultsPanel.style.display = 'flex';

        const origSize = currentStudioOriginalSize || (currentStudioRawFile ? currentStudioRawFile.size : blob.size);
        const compSize = blob.size;
        const savedBytes = Math.max(0, origSize - compSize);
        const pct = origSize > 0 ? Math.max(0, Math.round(((origSize - compSize) / origSize) * 100)) : 0;

        document.getElementById('studioOriginalSize').textContent = formatBytes(origSize);
        document.getElementById('studioOriginalDim').textContent = `${origW} × ${origH} px`;
        document.getElementById('studioCompressedSize').textContent = formatBytes(compSize);
        document.getElementById('studioCompressedDim').textContent = `${width} × ${height} px`;
        document.getElementById('studioSavingsPct').textContent = `-${pct}%`;
        document.getElementById('studioSavedBytes').textContent = `Saved ${formatBytes(savedBytes)}`;

        const previewImg = document.getElementById('studioPreviewImg');
        const url = URL.createObjectURL(blob);
        previewImg.src = url;
        previewImg.style.display = 'block';

        const formatExt = format.split('/')[1].toUpperCase();
        document.getElementById('studioPreviewBadge').textContent = `${formatExt} (${width}×${height})`;
    }, format, quality);
}

function downloadStudioImage() {
    if (!currentStudioCompressedBlob) {
        showToastNotification('Please load an image first.', 'error');
        return;
    }
    const format = document.getElementById('studioFormat').value;
    const ext = format === 'image/webp' ? 'webp' : (format === 'image/png' ? 'png' : 'jpg');
    const baseName = (currentStudioFileName || 'image').replace(/\.[^/.]+$/, "");
    const dlName = `${baseName}_optimized.${ext}`;

    const a = document.createElement('a');
    a.href = URL.createObjectURL(currentStudioCompressedBlob);
    a.download = dlName;
    document.body.appendChild(a);
    a.click();
    a.remove();
}

function saveStudioToLibrary() {
    if (!currentStudioCompressedBlob) {
        showToastNotification('Please load an image first.', 'error');
        return;
    }

    const btn = document.getElementById('btnSaveToLibrary');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';

    const format = document.getElementById('studioFormat').value;
    const ext = format === 'image/webp' ? 'webp' : (format === 'image/png' ? 'png' : 'jpg');
    const baseName = (currentStudioFileName || 'image').replace(/\.[^/.]+$/, "");
    const uploadName = `${baseName}_optimized.${ext}`;
    const folder = document.getElementById('studioSaveDestination').value;

    const formData = new FormData();
    formData.append('_csrf_token', getLiveCsrfToken());
    formData.append('upload_folder', folder);
    formData.append('media_file', currentStudioCompressedBlob, uploadName);

    fetch('<?= url('/admin/media/upload') ?>', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-save"></i> Save to Media';
        if (data.success) {
            showToastNotification('Compressed image saved to /uploads/' + folder + ' successfully!');
            setTimeout(() => { window.location.reload(); }, 1200);
        } else {
            showToastNotification('Failed to save to media library: ' + (data.error || 'Unknown error'), 'error');
        }
    })
    .catch(err => {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-save"></i> Save to Media';
        console.error('Error saving compressed image:', err);
        showToastNotification('Error saving compressed image. Please try again.', 'error');
    });
}

function resetCompressorStudio() {
    currentStudioRawFile = null;
    currentStudioImg = null;
    currentStudioCompressedBlob = null;
    currentStudioFileName = '';
    currentStudioOriginalSize = 0;
    document.getElementById('studioFileInput').value = '';
    document.getElementById('studioResultsPanel').style.display = 'none';
    document.getElementById('studioEmptyState').style.display = 'flex';
}

document.addEventListener('DOMContentLoaded', function() {
    const dropZone = document.getElementById('studioDropZone');
    if (dropZone) {
        ['dragenter', 'dragover'].forEach(n => {
            dropZone.addEventListener(n, (e) => {
                e.preventDefault();
                e.stopPropagation();
                dropZone.style.borderColor = 'var(--accent)';
                dropZone.style.background = 'rgba(0, 217, 165, 0.1)';
            });
        });
        ['dragleave', 'drop'].forEach(n => {
            dropZone.addEventListener(n, (e) => {
                e.preventDefault();
                e.stopPropagation();
                dropZone.style.borderColor = 'var(--primary)';
                dropZone.style.background = 'rgba(99, 102, 241, 0.05)';
            });
        });
        dropZone.addEventListener('drop', (e) => {
            const dt = e.dataTransfer;
            if (dt && dt.files && dt.files[0]) {
                loadStudioFile(dt.files[0]);
            }
        });
    }
});

function applyServerMediaFilters() {
    const params = new URLSearchParams();
    const q = (document.getElementById('mediaSearch')?.value || '').trim();
    const att = document.getElementById('attachmentFilter')?.value || 'all';
    const cat = document.getElementById('categoryFilter')?.value || 'all';
    if (q) params.set('q', q);
    if (att !== 'all') params.set('attachment', att);
    if (cat !== 'all') params.set('category', cat);
    const qs = params.toString();
    window.location.href = <?= json_encode(url('/admin/media')) ?> + (qs ? '?' + qs : '');
}

function filterMedia() {
    const query = document.getElementById('mediaSearch').value.toLowerCase().trim();
    const placement = document.getElementById('attachmentFilter').value;
    const category = document.getElementById('categoryFilter').value;
    const rows = document.querySelectorAll('.media-row');
    let visibleCount = 0;
    
    rows.forEach(r => {
        const name = r.getAttribute('data-name') || '';
        const path = r.getAttribute('data-path') || '';
        const type = r.getAttribute('data-type') || '';
        const uploader = r.getAttribute('data-uploader') || '';
        const isAttached = r.getAttribute('data-attached') === 'true';
        
        const matchesSearch = !query || name.includes(query) || path.includes(query) || uploader.includes(query);
        
        let matchesPlacement = true;
        if (placement === 'attached') {
            matchesPlacement = isAttached;
        } else if (placement === 'unattached') {
            matchesPlacement = !isAttached;
        }
        
        const matchesCategory = category === 'all' || type === category;
        
        if (matchesSearch && matchesPlacement && matchesCategory) {
            r.style.display = 'table-row';
            visibleCount++;
        } else {
            r.style.display = 'none';
        }
    });
    
    const table = document.getElementById('mediaTable');
    const noResults = document.getElementById('noResults');
    if (table) {
        if (visibleCount === 0) {
            table.style.display = 'none';
            noResults.style.display = 'block';
        } else {
            table.style.display = 'table';
            noResults.style.display = 'none';
        }
    }
}

function openDetailsModal(fileData) {
    const modal = document.getElementById('mediaDetailsModal');
    
    // Set preview
    const previewImg = document.getElementById('modalPreviewImg');
    const previewIcon = document.getElementById('modalPreviewIcon');
    const isImage = fileData.type.startsWith('image/');
    
    if (isImage) {
        previewImg.src = fileData.url;
        previewImg.style.display = 'block';
        previewIcon.style.display = 'none';
    } else {
        previewImg.style.display = 'none';
        previewIcon.style.display = 'block';
        
        let iconClass = 'fa-file';
        let color = 'var(--text-secondary)';
        if (fileData.type === 'application/pdf') {
            iconClass = 'fa-file-pdf';
            color = 'var(--danger)';
        } else if (fileData.type.includes('word') || fileData.type.includes('officedocument')) {
            iconClass = 'fa-file-word';
            color = 'var(--primary-light)';
        } else if (fileData.type.includes('zip')) {
            iconClass = 'fa-file-archive';
            color = 'var(--warning)';
        }
        previewIcon.innerHTML = `<i class="fas ${iconClass}" style="color:${color}"></i>`;
    }
    
    // Set fields
    document.getElementById('modalRelativePath').textContent = fileData.path;
    document.getElementById('modalFullUrl').value = '<?= BASE_URL ?>/' + fileData.path;
    document.getElementById('modalFileName').textContent = fileData.name;
    document.getElementById('modalFileSize').textContent = formatBytes(fileData.size);
    document.getElementById('modalFileType').textContent = fileData.type;
    
    // Format timestamp
    const date = new Date(fileData.time * 1000);
    document.getElementById('modalUploadTime').textContent = date.toLocaleString();
    
    // Set uploader
    document.getElementById('modalUploaderName').textContent = fileData.uploader.name;
    document.getElementById('modalUploaderEmail').textContent = fileData.uploader.email;
    
    const roleBadge = document.getElementById('modalUploaderRoleBadge');
    roleBadge.textContent = fileData.uploader.role;
    
    let badgeStyle = 'background:var(--bg-secondary); color:var(--text-muted);';
    const role = fileData.uploader.role;
    if (role === 'Administrator') {
        badgeStyle = 'background:rgba(108, 99, 255, 0.1); color:var(--primary-light);';
    } else if (role === 'Recruiter') {
        badgeStyle = 'background:rgba(0, 217, 165, 0.1); color:var(--accent-light);';
    } else if (role === 'Job Seeker') {
        badgeStyle = 'background:rgba(54, 162, 235, 0.1); color:#36a2eb;';
    }
    roleBadge.style.cssText = `font-size:10px; font-weight:700; text-transform:uppercase; padding:2px 6px; border-radius:4px; margin-left:4px; ${badgeStyle}`;
    
    // Set usage placement list
    const usageList = document.getElementById('modalUsageList');
    usageList.innerHTML = '';
    if (fileData.used_in.length === 0) {
        usageList.innerHTML = '<span style="color:var(--text-muted); font-size:12px; font-style:italic">Unattached / Unused</span>';
    } else {
        fileData.used_in.forEach(use => {
            const div = document.createElement('div');
            div.style.fontSize = '12px';
            div.innerHTML = `
                <span style="font-size:9.5px; font-weight:700; text-transform:uppercase; background:rgba(108, 99, 255, 0.08); color:var(--primary-light); padding:2px 6px; border-radius:4px; margin-right:4px; display:inline-block">
                     ${use.type}
                </span>
                <a href="${use.url}" style="color:var(--text-primary); text-decoration:none; font-weight:600; border-bottom:1px dashed rgba(255,255,255,0.2)" class="hover-link">${use.label}</a>
            `;
            usageList.appendChild(div);
        });
    }
    
    // Set optimization section
    const optSection = document.getElementById('modalOptimizationSection');
    const optStatusBadge = document.getElementById('modalOptStatusBadge');
    const optActionWrapper = document.getElementById('modalOptActionWrapper');
    const optSavingsDetails = document.getElementById('modalOptSavingsDetails');
    
    if (isImage) {
        optSection.style.display = 'flex';
        const isCompressed = fileData.is_compressed || fileData.optimized;
        if (isCompressed) {
            const fmt = (fileData.format || 'WebP').toUpperCase();
            optStatusBadge.textContent = `Compressed (${fmt})`;
            optStatusBadge.style.cssText = 'font-size:10px; font-weight:700; text-transform:uppercase; padding:2px 6px; border-radius:4px; margin-left:4px; background:rgba(16, 185, 129, 0.15); color:#10b981; border:1px solid rgba(16, 185, 129, 0.3);';
            optActionWrapper.innerHTML = '';
            
            if (optSavingsDetails) {
                optSavingsDetails.style.display = 'block';
                const orig = fileData.original_size ? formatBytes(fileData.original_size) : formatBytes(fileData.size);
                const comp = fileData.compressed_size ? formatBytes(fileData.compressed_size) : formatBytes(fileData.size);
                const savedBytes = fileData.saved_bytes ? formatBytes(fileData.saved_bytes) : '0 B';
                const pct = fileData.saved_percent !== undefined ? fileData.saved_percent : 0;
                
                optSavingsDetails.innerHTML = `
                    <div style="display:flex; justify-content:space-between; margin-bottom:4px">
                        <span>Original Size: <strong>${orig}</strong></span>
                        <span>Compressed: <strong style="color:#10b981">${comp}</strong></span>
                    </div>
                    <div style="display:flex; justify-content:space-between; color:#10b981; font-weight:600">
                        <span>Space Saved: ${savedBytes}</span>
                        <span>Savings: ${pct}%</span>
                    </div>
                `;
            }
        } else {
            optStatusBadge.textContent = 'Uncompressed';
            optStatusBadge.style.cssText = 'font-size:10px; font-weight:700; text-transform:uppercase; padding:2px 6px; border-radius:4px; margin-left:4px; background:rgba(245, 158, 11, 0.15); color:#f59e0b; border:1px solid rgba(245, 158, 11, 0.3);';
            if (optSavingsDetails) {
                optSavingsDetails.style.display = 'none';
            }
            
            <?php if (!($gd_available ?? true)): ?>
                optActionWrapper.innerHTML = `<button type="button" disabled class="btn btn-secondary btn-sm" style="padding:4px 10px; border-radius:4px; font-size:11px; cursor:not-allowed"><i class="fas fa-exclamation-triangle" style="color:var(--danger)"></i> GD Missing</button>`;
            <?php else: ?>
                optActionWrapper.innerHTML = '';
                const optBtn = document.createElement('button');
                optBtn.type = 'button';
                optBtn.className = 'btn btn-accent btn-sm';
                optBtn.style.cssText = 'padding:4px 10px; border-radius:4px; font-size:11px; background:var(--accent); color:#000; border:none; cursor:pointer; font-weight:700';
                optBtn.innerHTML = '<i class="fas fa-compress-arrows-alt"></i> Compress Now';
                optBtn.addEventListener('click', function() { optimizeSingleImage(fileData.path, optBtn); });
                optActionWrapper.appendChild(optBtn);
            <?php endif; ?>
        }
    } else {
        optSection.style.display = 'none';
    }

    // Set form fields
    document.getElementById('modalDeleteFilePath').value = fileData.path;
    
    // Set default select reason
    const select = document.getElementById('deleteReasonSelect');
    select.selectedIndex = 0;
    adjustCustomReason();
    
    // Show modal
    modal.style.display = 'flex';
}

function optimizeSingleImage(filePath, btn) {
    btn.disabled = true;
    btn.textContent = 'Processing...';
    
    const csrfToken = getLiveCsrfToken();
    
    fetch('<?= url('/admin/media/optimize') ?>', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: '_csrf_token=' + encodeURIComponent(csrfToken) + '&file_path=' + encodeURIComponent(filePath)
    })
    .then(response => {
        if (!response.ok) throw new Error('Network response was not ok');
        return response.json();
    })
    .then(data => {
        if (data.success) {
            showToastNotification('Image optimized successfully!');
            setTimeout(() => {
                window.location.reload();
            }, 1000);
        } else {
            showToastNotification('Optimization failed: ' + (data.error || 'Unknown error'), 'error');
            btn.disabled = false;
            btn.textContent = 'Optimize Now';
        }
    })
    .catch(error => {
        console.error('Error in single image optimization:', error);
        showToastNotification('An error occurred during single image optimization. Please try again.', 'error');
        btn.disabled = false;
        btn.textContent = 'Optimize Now';
    });
}

function closeDetailsModal() {
    document.getElementById('mediaDetailsModal').style.display = 'none';
}

function copyModalUrl() {
    const input = document.getElementById('modalFullUrl');
    navigator.clipboard.writeText(input.value).then(() => {
        showToastNotification('File URL copied to clipboard!', 'success');
    }).catch(() => {
        showToastNotification('Failed to copy URL to clipboard.', 'error');
    });
}

function adjustCustomReason() {
    const select = document.getElementById('deleteReasonSelect');
    const textarea = document.getElementById('deleteReasonText');
    if (select.value === 'custom') {
        textarea.value = '';
        textarea.readOnly = false;
        textarea.focus();
    } else {
        textarea.value = select.value;
        textarea.readOnly = true;
    }
}

// Bulk Image Optimization Logic
var totalToOptimize = 0;
var processedSoFar = 0;

function executeStartBulkOptimization(totalPending) {
    totalToOptimize = totalPending;
    processedSoFar = 0;
    
    // Show modal
    const modal = document.getElementById('optimizationProgressModal');
    modal.style.display = 'flex';
    
    document.getElementById('optProgressText').textContent = `Starting optimization of ${totalPending} files...`;
    document.getElementById('optProgressBar').style.width = '0%';
    document.getElementById('optStatusLabel').textContent = `0 / ${totalPending} completed`;
    document.getElementById('optPercentageLabel').textContent = '0%';
    
    runOptimizationBatch();
}

function startBulkOptimization(totalPending) {
    if (totalPending <= 0) return;
    const msg = `Are you sure you want to optimize ${totalPending} image files in-place? This will compress existing images to save storage space while maintaining visual quality.`;
    if (typeof window.confirmModal === 'function') {
        window.confirmModal({
            title: 'Optimize All Media Images',
            message: msg,
            confirmText: 'Start Optimization',
            cancelText: 'Cancel',
            type: 'warning'
        }).then(function(ok) {
            if (ok) executeStartBulkOptimization(totalPending);
        });
        return;
    }
    executeStartBulkOptimization(totalPending);
}

function runOptimizationBatch() {
    const csrfToken = getLiveCsrfToken();
    
    fetch('<?= url('/admin/media/optimize') ?>', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: '_csrf_token=' + encodeURIComponent(csrfToken)
    })
    .then(response => {
        if (!response.ok) {
            throw new Error('Network response was not ok');
        }
        return response.json();
    })
    .then(data => {
        if (data.success) {
            const batchSize = data.batch_size || 0;
            const remaining = data.remaining !== undefined ? data.remaining : 0;
            const total = data.total !== undefined ? data.total : totalToOptimize;
            
            processedSoFar = total - remaining;
            if (processedSoFar < 0) processedSoFar = 0;
            if (processedSoFar > total) processedSoFar = total;
            
            const pct = total > 0 ? Math.round((processedSoFar / total) * 100) : 100;
            
            document.getElementById('optProgressBar').style.width = pct + '%';
            document.getElementById('optStatusLabel').textContent = `${processedSoFar} / ${total} completed`;
            document.getElementById('optPercentageLabel').textContent = pct + '%';
            document.getElementById('optProgressText').textContent = `Compressed batch of ${batchSize} files... ${remaining} remaining.`;
            
            if (remaining > 0 && batchSize > 0) {
                setTimeout(runOptimizationBatch, 500);
            } else {
                document.getElementById('optProgressText').textContent = 'All images optimized successfully!';
                setTimeout(() => {
                    window.location.reload();
                }, 1500);
            }
        } else {
            showToastNotification('Optimization failed: ' + (data.error || 'Unknown error'), 'error');
            document.getElementById('optimizationProgressModal').style.display = 'none';
        }
    })
    .catch(error => {
        console.error('Error in batch optimization:', error);
        showToastNotification('An error occurred during batch optimization. Please check logs and try again.', 'error');
        document.getElementById('optimizationProgressModal').style.display = 'none';
    });
}

// Bulk Selection and Deletion Logic
function toggleSelectAllMedia(masterCheckbox) {
    const query = document.getElementById('mediaSearch').value.toLowerCase().trim();
    const placement = document.getElementById('attachmentFilter').value;
    const category = document.getElementById('categoryFilter').value;
    const rows = document.querySelectorAll('.media-row');
    
    rows.forEach(r => {
        // Only select rows that are currently visible/filtered
        const name = r.getAttribute('data-name') || '';
        const path = r.getAttribute('data-path') || '';
        const type = r.getAttribute('data-type') || '';
        const uploader = r.getAttribute('data-uploader') || '';
        const isAttached = r.getAttribute('data-attached') === 'true';
        
        const matchesSearch = !query || name.includes(query) || path.includes(query) || uploader.includes(query);
        let matchesPlacement = true;
        if (placement === 'attached') {
            matchesPlacement = isAttached;
        } else if (placement === 'unattached') {
            matchesPlacement = !isAttached;
        }
        const matchesCategory = category === 'all' || type === category;
        
        if (matchesSearch && matchesPlacement && matchesCategory) {
            const cb = r.querySelector('.media-select-check');
            if (cb) {
                cb.checked = masterCheckbox.checked;
            }
        }
    });
    
    onMediaSelectChange();
}

function onMediaSelectChange() {
    const checkboxes = document.querySelectorAll('.media-select-check:checked');
    const totalSelected = checkboxes.length;
    
    const bar = document.getElementById('bulkActionsBar');
    if (totalSelected > 0) {
        document.getElementById('selectedCountText').textContent = totalSelected;
        bar.style.display = 'flex';
    } else {
        bar.style.display = 'none';
        document.getElementById('selectAllMedia').checked = false;
    }
}

function clearMediaSelection() {
    const checkboxes = document.querySelectorAll('.media-select-check');
    checkboxes.forEach(cb => cb.checked = false);
    document.getElementById('selectAllMedia').checked = false;
    onMediaSelectChange();
}

function performBulkDelete(checkboxes) {
    const filePaths = Array.from(checkboxes).map(cb => cb.value);
    const csrfToken = getLiveCsrfToken();
    
    fetch('<?= url('/admin/media/delete-bulk') ?>', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: '_csrf_token=' + encodeURIComponent(csrfToken) + '&file_paths=' + encodeURIComponent(JSON.stringify(filePaths))
    })
    .then(response => {
        if (!response.ok) throw new Error('Network response was not ok');
        return response.json();
    })
    .then(data => {
        if (data.success) {
            showToastNotification(data.message || 'Selected files deleted successfully.');
            setTimeout(() => {
                window.location.reload();
            }, 1000);
        } else {
            showToastNotification('Bulk deletion failed: ' + (data.error || 'Unknown error'), 'error');
        }
    })
    .catch(error => {
        console.error('Error during bulk deletion:', error);
        showToastNotification('An error occurred during bulk deletion. Please try again.', 'error');
    });
}

function bulkDeleteSelected() {
    const checkboxes = document.querySelectorAll('.media-select-check:checked');
    const totalSelected = checkboxes.length;
    if (totalSelected === 0) return;

    const msg = `Are you sure you want to permanently delete the ${totalSelected} selected files? This action cannot be undone, and NO notifications will be sent to the uploaders.`;
    if (typeof window.confirmModal === 'function') {
        window.confirmModal({
            title: 'Bulk Delete Selected Media',
            message: msg,
            confirmText: 'Delete Selected',
            cancelText: 'Cancel',
            type: 'danger'
        }).then(function(ok) {
            if (ok) performBulkDelete(checkboxes);
        });
        return;
    }
    performBulkDelete(checkboxes);
}

function openDetailsModalFromRow(evt, fileData) {
    if (evt && evt.target && evt.target.closest('a, button, input[type="checkbox"], [data-stop-prop="1"]')) {
        return;
    }
    openDetailsModal(fileData);
}

function triggerStudioUpload() {
    const input = document.getElementById('studioFileInput');
    if (input) input.click();
}

function onStudioQualityInput(val) {
    const label = document.getElementById('studioQualityLabel');
    if (label) label.textContent = val + '% Quality';
    recompressStudioImage();
}

    bindTab(document, 'keydown', function(ev) {
        if (ev.key === 'Escape') {
            closeDetailsModal();
            var prog = document.getElementById('optimizationProgressModal');
            if (prog) prog.style.display = 'none';
        }
    });

    if (window.NexHireActions && typeof window.NexHireActions.register === 'function') {
    window.NexHireActions.register({
        switchMediaTab: switchMediaTab,
        filterMedia: filterMedia,
        applyServerMediaFilters: applyServerMediaFilters,
        startBulkOptimization: startBulkOptimization,
        toggleSelectAllMedia: toggleSelectAllMedia,
        openDetailsModalFromRow: openDetailsModalFromRow,
        onMediaSelectChange: onMediaSelectChange,
        copyFilePath: copyFilePath,
        openInCompressor: openInCompressor,
        openDetailsModal: openDetailsModal,
        resetCompressorStudio: resetCompressorStudio,
        triggerStudioUpload: triggerStudioUpload,
        onStudioFileSelect: onStudioFileSelect,
        recompressStudioImage: recompressStudioImage,
        onStudioQualityInput: onStudioQualityInput,
        downloadStudioImage: downloadStudioImage,
        saveStudioToLibrary: saveStudioToLibrary,
        closeDetailsModal: closeDetailsModal,
        copyModalUrl: copyModalUrl,
        adjustCustomReason: adjustCustomReason,
        bulkDeleteSelected: bulkDeleteSelected,
        clearMediaSelection: clearMediaSelection
    });
}
})();
</script>

<!-- Floating Bulk Actions Bar -->
<div id="bulkActionsBar" class="media-bulk-bar">
    <div class="nh-fs-14 nh-fw-600 nh-c-text">
        <span id="selectedCountText" class="nh-c-primary-l">0</span> files selected
    </div>
    <div class="media-bulk-divider"></div>
    <div class="nh-d-flex nh-gap-12">
        <button type="button" data-csp-click="bulkDeleteSelected" class="btn btn-danger media-btn-bulk-del">
            <i class="far fa-trash-alt"></i> Delete Selected (No Alerts)
        </button>
        <button type="button" data-csp-click="clearMediaSelection" class="btn btn-secondary nh-bg-sec nh-b-border nh-c-sec nh-p-8-16 nh-br-8 nh-fs-13 nh-fw-600 nh-cur-pointer">
            Cancel
        </button>
    </div>
</div>

<!-- Optimization Progress Modal -->
<div id="optimizationProgressModal" class="media-prog-overlay" role="dialog" aria-modal="true" aria-labelledby="optProgressModalTitle" data-backdrop-hide="optimizationProgressModal">
    <div class="glass-card media-prog-card">
        <button type="button" class="modal-close-btn nh-modal-close-44 media-prog-close" data-hide-target="optimizationProgressModal" aria-label="Dismiss dialog" title="Dismiss">
            <i class="fas fa-times"></i>
        </button>
        <div class="media-prog-ico">
            <i class="fas fa-magic"></i>
        </div>
        <h3 id="optProgressModalTitle" class="media-prog-title">Optimizing Image Files</h3>
        <p id="optProgressText" class="nh-c-sec nh-fs-14 nh-mb-24">Preparing bulk compression engine...</p>
        
        <!-- Progress Bar Container -->
        <div class="media-prog-track">
            <div id="optProgressBar" class="media-prog-fill"></div>
        </div>
        
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-fs-12 nh-c-muted nh-ff-mono">
            <span id="optStatusLabel">Pending...</span>
            <span id="optPercentageLabel">0%</span>
        </div>
    </div>
</div>



