<?php
/**
 * NexHire - Modular Reusable Server-Side Pagination Component
 *
 * Usage:
 * <?= component('pagination', [
 *     'currentPage'    => $currentPage ?? 1,
 *     'totalPages'     => $totalPages ?? 1,
 *     'totalRecords'   => $totalRecords ?? 0,
 *     'perPage'        => $perPage ?? 25,
 *     'perPageOptions' => [10, 25, 50, 100],
 *     'baseUrl'        => url('/admin/users'),
 *     'queryParams'    => ['status' => 'active', 'search' => $search]
 * ]) ?>
 */

$currentPage    = max(1, (int)($currentPage ?? 1));
$totalPages     = max(1, (int)($totalPages ?? 1));
$totalRecords   = isset($totalRecords) ? (int)$totalRecords : (isset($total) ? (int)$total : null);
$perPage        = max(1, min(100, (int)($perPage ?? 25)));
$perPageOptions = $perPageOptions ?? [10, 25, 50, 100];
$queryParams    = $queryParams ?? [];
$baseUrl        = $baseUrl ?? strtok($_SERVER['REQUEST_URI'] ?? '', '?') ?: '';

// Filter out internal CSRF or empty params from queryParams
$cleanParams = [];
foreach ($queryParams as $k => $v) {
    if ($k !== 'page' && $v !== '' && $v !== null && !str_starts_with($k, '_csrf')) {
        $cleanParams[$k] = $v;
    }
}

$buildPageUrl = function(int $page, ?int $customPerPage = null) use ($baseUrl, $cleanParams, $perPage): string {
    $params = $cleanParams;
    $params['page'] = $page;
    if ($customPerPage !== null) {
        $params['per_page'] = $customPerPage;
    } elseif (isset($cleanParams['per_page'])) {
        $params['per_page'] = $cleanParams['per_page'];
    } elseif ($perPage !== 25) {
        $params['per_page'] = $perPage;
    }
    return $baseUrl . '?' . http_build_query($params);
};

// Calculate sliding page window (e.g. 1 ... 4 5 6 ... 10)
$windowSize = 2;
$startPage  = max(1, $currentPage - $windowSize);
$endPage    = min($totalPages, $currentPage + $windowSize);

if ($totalPages <= 1 && ($totalRecords === null || $totalRecords <= 10)) {
    return;
}
?>
<nav class="pagination-container nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-16 nh-mt-24 nh-pt-16 nh-bt-border" aria-label="Pagination Navigation">
    <div class="nh-d-flex nh-ai-center nh-gap-16 nh-flex-wrap">
        <div class="nh-fs-13 nh-c-muted">
            <?php if ($totalRecords !== null): 
                $from = ($totalRecords > 0) ? (($currentPage - 1) * $perPage + 1) : 0;
                $to = min($totalRecords, $currentPage * $perPage);
            ?>
                Showing <strong class="nh-c-text"><?= number_format($from) ?></strong> to <strong class="nh-c-text"><?= number_format($to) ?></strong> of <strong class="nh-c-text"><?= number_format($totalRecords) ?></strong> records
                <span style="opacity:0.6;">·</span>
            <?php endif; ?>
            Page <strong class="nh-c-text"><?= (int)$currentPage ?></strong> of <strong class="nh-c-text"><?= (int)$totalPages ?></strong>
        </div>

        <?php if (!empty($perPageOptions) && ($totalRecords === null || $totalRecords > 10)): ?>
        <div class="nh-d-iflex nh-ai-center nh-gap-6 nh-fs-125 nh-c-muted">
            <label for="perPageSelect_<?= md5($baseUrl) ?>" class="nh-m-0">Per page:</label>
            <select id="perPageSelect_<?= md5($baseUrl) ?>" data-select-redirect="1" class="form-control nh-w-auto nh-p-4-8 nh-fs-125 nh-br-6 nh-bg-sec nh-b-border nh-c-text nh-cur-pointer">
                <?php foreach ($perPageOptions as $opt): ?>
                    <option value="<?= htmlspecialchars($buildPageUrl(1, $opt)) ?>" <?= $perPage === $opt ? 'selected' : '' ?>>
                        <?= (int)$opt ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
    </div>

    <?php if ($totalPages > 1): ?>
    <ul class="pagination nh-d-flex nh-list-none nh-p-0 nh-m-0 nh-gap-4 nh-ai-center">
        <!-- Previous Page Link -->
        <?php if ($currentPage > 1): ?>
            <li>
                <a href="<?= htmlspecialchars($buildPageUrl($currentPage - 1)) ?>" class="btn btn-sm btn-outline pagination-btn" aria-label="Previous Page">
                    <i class="fas fa-chevron-left nh-fs-11"></i>
                </a>
            </li>
        <?php else: ?>
            <li>
                <span class="btn btn-sm btn-outline disabled pagination-btn pagination-btn--disabled" aria-disabled="true">
                    <i class="fas fa-chevron-left nh-fs-11"></i>
                </span>
            </li>
        <?php endif; ?>

        <!-- First Page Link if not in window -->
        <?php if ($startPage > 1): ?>
            <li>
                <a href="<?= htmlspecialchars($buildPageUrl(1)) ?>" class="btn btn-sm btn-outline pagination-btn">1</a>
            </li>
            <?php if ($startPage > 2): ?>
                <li style="padding:0 4px; color:var(--text-muted);">&hellip;</li>
            <?php endif; ?>
        <?php endif; ?>

        <!-- Page Numbers Window -->
        <?php for ($p = $startPage; $p <= $endPage; $p++): ?>
            <?php if ($p === $currentPage): ?>
                <li>
                    <span class="btn btn-sm btn-primary pagination-btn pagination-btn--active" aria-current="page">
                        <?= (int)$p ?>
                    </span>
                </li>
            <?php else: ?>
                <li>
                    <a href="<?= htmlspecialchars($buildPageUrl($p)) ?>" class="btn btn-sm btn-outline pagination-btn">
                        <?= (int)$p ?>
                    </a>
                </li>
            <?php endif; ?>
        <?php endfor; ?>

        <!-- Last Page Link if not in window -->
        <?php if ($endPage < $totalPages): ?>
            <?php if ($endPage < $totalPages - 1): ?>
                <li style="padding:0 4px; color:var(--text-muted);">&hellip;</li>
            <?php endif; ?>
            <li>
                <a href="<?= htmlspecialchars($buildPageUrl($totalPages)) ?>" class="btn btn-sm btn-outline pagination-btn"><?= (int)$totalPages ?></a>
            </li>
        <?php endif; ?>

        <!-- Next Page Link -->
        <?php if ($currentPage < $totalPages): ?>
            <li>
                <a href="<?= htmlspecialchars($buildPageUrl($currentPage + 1)) ?>" class="btn btn-sm btn-outline pagination-btn" aria-label="Next Page">
                    <i class="fas fa-chevron-right nh-fs-11"></i>
                </a>
            </li>
        <?php else: ?>
            <li>
                <span class="btn btn-sm btn-outline disabled pagination-btn pagination-btn--disabled" aria-disabled="true">
                    <i class="fas fa-chevron-right nh-fs-11"></i>
                </span>
            </li>
        <?php endif; ?>
    </ul>
    <?php endif; ?>
</nav>
