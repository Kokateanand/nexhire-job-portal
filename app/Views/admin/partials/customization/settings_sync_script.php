<?php
$settingsSyncJsCfg = [
    'csrfName' => CSRF_TOKEN_NAME,
    'csrfToken' => csrf_token(),
    'urls' => [
        'settingsPreview' => url('/admin/data-exchange/settings/preview'),
        'settingsImport' => url('/admin/data-exchange/settings/import'),
    ],
];
?>
<script nonce="<?= cspNonce() ?>">
window.__NEXHIRE_CUSTOMIZATION_CFG__ = window.__NEXHIRE_CUSTOMIZATION_CFG__ || {};
window.__NEXHIRE_CUSTOMIZATION_CFG__.csrfName = window.__NEXHIRE_CUSTOMIZATION_CFG__.csrfName || <?= safeJson($settingsSyncJsCfg['csrfName']) ?>;
window.__NEXHIRE_CUSTOMIZATION_CFG__.csrfToken = window.__NEXHIRE_CUSTOMIZATION_CFG__.csrfToken || <?= safeJson($settingsSyncJsCfg['csrfToken']) ?>;
window.__NEXHIRE_CUSTOMIZATION_CFG__.urls = Object.assign(window.__NEXHIRE_CUSTOMIZATION_CFG__.urls || {}, <?= safeJson($settingsSyncJsCfg['urls']) ?>);
</script>
<?php if (empty($GLOBALS['__nexhire_admin_cust_js_emitted'])): $GLOBALS['__nexhire_admin_cust_js_emitted'] = true; ?>
<script nonce="<?= cspNonce() ?>" src="<?= asset('js/modules/admin-customization.js') ?>" defer></script>
<?php endif; ?>
