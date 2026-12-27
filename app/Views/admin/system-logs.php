<div class="dashboard-header nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16 nh-mb-24">
    <div>
        <h1 class="dashboard-title">System &amp; Application Error Logs</h1>
        <p class="dashboard-subtitle">Inspect daily PHP warnings, uncaught exceptions, and logged diagnostics with per-request correlation IDs.</p>
    </div>
    <div class="nh-d-flex nh-gap-8 nh-ai-center nh-flex-wrap">
        <a href="<?= e(url('/admin/system-logs' . ($selectedFile !== '' ? '?file=' . urlencode($selectedFile) : ''))) ?>" class="btn btn-secondary btn-sm">
            <i class="fas fa-sync-alt"></i> Refresh
        </a>
        <?php if ($selectedFile !== ''): ?>
            <a href="<?= e(url('/admin/system-logs/download?file=' . urlencode($selectedFile))) ?>" class="btn btn-outline btn-sm">
                <i class="fas fa-download"></i> Download Log
            </a>
            <form method="POST" action="<?= e(url('/admin/system-logs/clear')) ?>" id="clearLogForm" class="nh-d-iflex">
                <?= csrfField() ?>
                <input type="hidden" name="file" value="<?= e($selectedFile) ?>">
                <button type="submit" class="btn btn-danger btn-sm">
                    <i class="fas fa-trash-alt"></i> Clear Log
                </button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php
$displayErrorsVal = strtolower((string)($runtimeStatus['display_errors'] ?? '0'));
$displayErrorsOff = in_array($displayErrorsVal, ['0', 'off', 'false', ''], true);
$errReportingLevel = (int)($runtimeStatus['error_reporting'] ?? 0);
?>

<div class="dashboard-card nh-mb-20 nh-p-16-20">
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-12">
        <div class="nh-d-flex nh-gap-12 nh-flex-wrap nh-ai-center">
            <span class="badge <?= $displayErrorsOff ? 'badge-success' : 'badge-warning' ?>">
                display_errors: <?= e((string)($runtimeStatus['display_errors'] ?? '0')) ?> (<?= $displayErrorsOff ? 'Hidden from browser' : 'Visible in debug' ?>)
            </span>
            <span class="badge <?= $errReportingLevel > 0 ? 'badge-success' : 'badge-danger' ?>">
                error_reporting: <?= $errReportingLevel > 0 ? 'Active (0x' . dechex($errReportingLevel) . ')' : '0 (Silenced!)' ?>
            </span>
            <span class="badge badge-info">
                Env: <?= e((string)($runtimeStatus['app_env'] ?? 'production')) ?>
            </span>
        </div>
        <div class="nh-fs-12 nh-c-sec">
            Current Request ID: <code><?= e($currentRequestId) ?></code>
        </div>
    </div>
</div>

<div class="dashboard-card nh-mb-20 nh-p-16-20">
    <form method="GET" action="<?= e(url('/admin/system-logs')) ?>" class="nh-d-flex nh-gap-12 nh-flex-wrap nh-ai-end">
        <div class="nh-min-w-220">
            <label for="logFileSelect" class="form-label nh-fs-12 nh-fw-600">Log File</label>
            <select id="logFileSelect" name="file" class="form-control form-control-sm">
                <?php if (empty($logFiles)): ?>
                    <option value="">No log files yet in writable/logs</option>
                <?php else: ?>
                    <?php foreach ($logFiles as $lf): ?>
                        <?php $lfName = (string)$lf['name']; ?>
                        <option value="<?= e($lfName) ?>" <?= $selectedFile === $lfName ? 'selected' : '' ?>>
                            <?= e($lfName) ?> (<?= e(number_format(((int)$lf['size']) / 1024, 1)) ?> KB)
                        </option>
                    <?php endforeach; ?>
                <?php endif; ?>
            </select>
        </div>

        <div>
            <label for="logSeveritySelect" class="form-label nh-fs-12 nh-fw-600">Severity</label>
            <select id="logSeveritySelect" name="severity" class="form-control form-control-sm">
                <?php foreach (['ALL', 'CRITICAL', 'EXCEPTION', 'ERROR', 'WARNING', 'INFO'] as $sevOpt): ?>
                    <option value="<?= e($sevOpt) ?>" <?= $severity === $sevOpt ? 'selected' : '' ?>><?= e($sevOpt) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label for="logLinesSelect" class="form-label nh-fs-12 nh-fw-600">Lines Tail</label>
            <select id="logLinesSelect" name="lines" class="form-control form-control-sm">
                <?php foreach ([100, 250, 500, 1000] as $lineOpt): ?>
                    <option value="<?= (int)$lineOpt ?>" <?= (int)$maxLines === $lineOpt ? 'selected' : '' ?>>Last <?= (int)$lineOpt ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="nh-flex-1 nh-min-w-220">
            <label for="logSearchInput" class="form-label nh-fs-12 nh-fw-600">Filter by Message / Req ID / Ref ID</label>
            <input id="logSearchInput" type="text" name="q" class="form-control form-control-sm" value="<?= e($search) ?>" placeholder="Search REQ-..., ERR-..., exception class or path...">
        </div>

        <div>
            <button type="submit" class="btn btn-primary btn-sm">
                <i class="fas fa-filter"></i> Apply Filter
            </button>
        </div>
    </form>
</div>

<div class="dashboard-card nh-p-16-20">
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-8 nh-mb-12">
        <div class="nh-fw-600 nh-fs-14">
            <?php if ($selectedFile !== ''): ?>
                Showing <?= count($tailData['entries'] ?? []) ?> of <?= (int)($tailData['matched_lines'] ?? 0) ?> matching lines
                (total <?= (int)($tailData['total_lines'] ?? 0) ?> lines in <code><?= e($selectedFile) ?></code>)
            <?php else: ?>
                No error logs recorded yet
            <?php endif; ?>
        </div>
        <?php if (!empty($tailData['modified_at'])): ?>
            <div class="nh-fs-12 nh-c-sec">Last updated: <?= e(formatDateTime((int)$tailData['modified_at'])) ?></div>
        <?php endif; ?>
    </div>

    <?php if (empty($tailData['entries'])): ?>
        <div class="nh-ta-center nh-p-32 nh-c-sec">
            <i class="fas fa-check-circle nh-fs-28 nh-c-success nh-mb-8"></i>
            <p class="nh-mb-0">No log entries match your current selection.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover nh-fs-13">
                <thead>
                    <tr>
                        <th scope="col" class="nh-col-155">Timestamp</th>
                        <th scope="col" class="nh-col-105">Level</th>
                        <th scope="col" class="nh-col-180">Correlation</th>
                        <th scope="col">Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($tailData['entries'] as $entry): ?>
                        <?php
                        $lvl = strtoupper((string)($entry['level'] ?? 'INFO'));
                        $badgeCls = match ($lvl) {
                            'CRITICAL', 'FATAL', 'EXCEPTION' => 'badge-danger',
                            'ERROR' => 'badge-warning',
                            'WARNING' => 'badge-secondary',
                            default => 'badge-info',
                        };
                        ?>
                        <tr>
                            <td class="nh-fs-12 nh-c-sec" style="white-space:nowrap;"><?= e((string)($entry['timestamp'] ?: '—')) ?></td>
                            <td><span class="badge <?= e($badgeCls) ?>"><?= e($lvl) ?></span></td>
                            <td class="nh-fs-12">
                                <?php if (!empty($entry['request_id'])): ?>
                                    <div><code><?= e((string)$entry['request_id']) ?></code></div>
                                <?php endif; ?>
                                <?php if (!empty($entry['ref_id'])): ?>
                                    <div><code><?= e((string)$entry['ref_id']) ?></code></div>
                                <?php endif; ?>
                                <?php if (empty($entry['request_id']) && empty($entry['ref_id'])): ?>
                                    <span class="nh-c-sec">—</span>
                                <?php endif; ?>
                            </td>
                            <td style="word-break:break-word; font-family:monospace; font-size:12px;">
                                <?= e((string)($entry['message'] !== '' ? $entry['message'] : $entry['raw'])) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<script nonce="<?= cspNonce() ?>">
(function initSystemLogsControls() {
    const clearForm = document.getElementById('clearLogForm');
    if (clearForm && clearForm.dataset.logBound !== '1') {
        clearForm.dataset.logBound = '1';
        clearForm.addEventListener('submit', function (e) {
            if (clearForm.dataset.logConfirmed === '1') {
                return;
            }
            e.preventDefault();
            const msg = 'Clear all entries in the selected log file? Download a copy first if you need historical diagnostics.';
            if (typeof window.confirmModal === 'function') {
                window.confirmModal({
                    title: 'Clear System Log File',
                    message: msg,
                    confirmText: 'Clear Log',
                    type: 'danger'
                }).then(function (ok) {
                    if (ok) {
                        clearForm.dataset.logConfirmed = '1';
                        clearForm.submit();
                    }
                });
            }
        });
    }
    const fileSelect = document.getElementById('logFileSelect');
    if (fileSelect && fileSelect.form && fileSelect.dataset.logBound !== '1') {
        fileSelect.dataset.logBound = '1';
        fileSelect.addEventListener('change', function () {
            fileSelect.form.submit();
        });
    }
})();
</script>
