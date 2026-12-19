<?php
/**
 * Settings Registry JSON Export / Diff Preview Import & Audit Change Log Partial
 * Shared across Site Customizer (History & JSON Sync tab) and Data Exchange Hub.
 */
$syncHistory = $settingsHistory ?? (\App\Core\SettingsRegistry::getChangeHistory(30));
$syncContext = $syncContext ?? 'customization';
?>
<div class="cust-grid-2 nh-mb-20">
    <!-- Export Site Settings -->
    <div class="cust-card">
        <div class="cust-card-title">
            <i class="fas fa-file-export nh-c-indigo-d"></i> Export Site Settings (JSON)
        </div>
        <p class="cust-hint nh-mb-16">
            Download a portable JSON bundle of site settings. <strong>Private keys, API tokens, passwords, and webhook secrets are excluded by default.</strong> You may optionally include secrets in their encrypted-at-rest ciphertext form for same-key migration.
        </p>
        <div class="nh-d-flex nh-gap-10 nh-flex-wrap">
            <a href="<?= url('/admin/data-exchange/settings/export') ?>" class="btn btn-primary btn-sm nh-br-8">
                <i class="fas fa-download"></i> Export Public Settings JSON
            </a>
            <a href="<?= url('/admin/data-exchange/settings/export?include_secrets=1') ?>" class="btn btn-outline btn-sm nh-br-8">
                <i class="fas fa-lock"></i> Export With Encrypted Secrets
            </a>
        </div>
    </div>

    <!-- Import Site Settings with Diff Preview -->
    <div class="cust-card">
        <div class="cust-card-title">
            <i class="fas fa-file-import nh-c-green"></i> Import Site Settings (Dry-Run Diff Preview)
        </div>
        <div class="form-group nh-mb-12">
            <label for="settingsImportFile" class="cust-input-label">Upload Settings JSON File (.json, max 2 MB)</label>
            <input type="file" id="settingsImportFile" accept=".json,application/json" class="form-control nh-br-8">
        </div>
        <div class="form-group nh-mb-12">
            <label for="settingsImportJson" class="cust-input-label">Or Paste JSON Payload</label>
            <textarea id="settingsImportJson" rows="3" class="form-control nh-br-8 nh-ff-mono nh-fs-12" placeholder='{"schema":"nexhire.settings.v1","settings":{"site_name":{"value":"Acme Jobs"}}}'></textarea>
        </div>
        <div class="nh-d-flex nh-gap-14 nh-flex-wrap nh-ai-center nh-mb-14">
            <select id="settingsImportRule" aria-label="Settings duplicate rule" class="form-control nh-br-8 nh-maxw-210" >
                <option value="update">Overwrite existing settings</option>
                <option value="skip">Only fill empty/missing keys</option>
            </select>
            <label class="nh-d-inline-flex nh-ai-center nh-gap-6 nh-fs-125 nh-fw-600 nh-cur-pointer">
                <input type="checkbox" id="settingsAllowPrivate" value="1">
                <span>Allow private/encrypted keys</span>
            </label>
        </div>
        <div class="nh-d-flex nh-gap-10 nh-flex-wrap">
            <button type="button" id="btnPreviewSettingsImport" class="btn btn-outline btn-sm nh-br-8" data-csp-click="previewSettingsJsonImport">
                <i class="fas fa-search"></i> Preview Diff
            </button>
            <button type="button" id="btnApplySettingsImport" class="btn btn-primary btn-sm nh-br-8" data-csp-click="applySettingsJsonImport" disabled>
                <i class="fas fa-check"></i> Apply Import
            </button>
        </div>
        <div id="settingsImportStatus" class="nh-mt-12 nh-fs-13"></div>
    </div>
</div>

<!-- Diff Preview Container -->
<div class="cust-card nh-mb-20" id="settingsDiffCard" style="display:none;">
    <div class="cust-card-title">
        <i class="fas fa-code-branch nh-c-amber"></i> Settings Diff Preview
    </div>
    <div id="settingsDiffSummary" class="nh-fs-13 nh-c-sec nh-mb-12"></div>
    <div class="nh-ovx-auto" tabindex="0">
        <table class="table nh-w-100 nh-b-collapse nh-fs-125">
            <thead>
                <tr class="nh-bb-border nh-c-muted nh-ta-left">
                    <th scope="col" class="nh-p-10">Setting Key</th>
                    <th scope="col" class="nh-p-10">Group / Visibility</th>
                    <th scope="col" class="nh-p-10">Current Value</th>
                    <th scope="col" class="nh-p-10">New Value</th>
                    <th scope="col" class="nh-p-10">Status</th>
                </tr>
            </thead>
            <tbody id="settingsDiffBody"></tbody>
        </table>
    </div>
</div>

<!-- Who Changed What Audit Trail -->
<div class="cust-card">
    <div class="cust-card-title nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-10">
        <span><i class="fas fa-history nh-c-indigo-d"></i> Settings Change History ("Who Changed What")</span>
        <a href="<?= url('/admin/activity-log?filter=admin') ?>" class="btn btn-outline btn-sm nh-br-8">
            <i class="fas fa-external-link-alt"></i> Full Audit Log
        </a>
    </div>
    <?php if (empty($syncHistory)): ?>
        <p class="nh-fs-13 nh-c-muted">No recorded settings modifications yet.</p>
    <?php else: ?>
        <div class="nh-ovx-auto" tabindex="0">
            <table class="table nh-w-100 nh-b-collapse nh-fs-125">
                <thead>
                    <tr class="nh-bb-border nh-c-muted nh-ta-left">
                        <th scope="col" class="nh-p-10">When</th>
                        <th scope="col" class="nh-p-10">Who</th>
                        <th scope="col" class="nh-p-10">Summary</th>
                        <th scope="col" class="nh-p-10">Changed Keys (Old &rarr; New)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($syncHistory as $hist): ?>
                    <tr class="nh-bb-border">
                        <td class="nh-p-10 nh-ws-nowrap"><?= e(function_exists('formatDateTime') ? formatDateTime((string)$hist['created_at']) : date('d M Y H:i', strtotime((string)$hist['created_at']))) ?></td>
                        <td class="nh-p-10">
                            <strong><?= e((string)($hist['actor_name'] ?? 'Admin')) ?></strong>
                            <?php if (!empty($hist['actor_email'])): ?>
                                <div class="nh-fs-11 nh-c-muted"><?= e((string)$hist['actor_email']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="nh-p-10"><?= e((string)($hist['description'] ?? $hist['action'])) ?></td>
                        <td class="nh-p-10">
                            <?php if (empty($hist['diffs'])): ?>
                                <span class="nh-c-muted">Logged without per-key diff</span>
                            <?php else: ?>
                                <?php foreach (array_slice($hist['diffs'], 0, 6) as $dItem): ?>
                                    <div class="nh-mb-4">
                                        <code><?= e($dItem['key']) ?></code>:
                                        <span class="nh-c-muted"><?= e(truncate($dItem['old'], 36)) ?></span> &rarr;
                                        <strong class="nh-c-text"><?= e(truncate($dItem['new'], 36)) ?></strong>
                                    </div>
                                <?php endforeach; ?>
                                <?php if (count($hist['diffs']) > 6): ?>
                                    <span class="nh-fs-11 nh-c-muted">+<?= (int)(count($hist['diffs']) - 6) ?> more keys</span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
