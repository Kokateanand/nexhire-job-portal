<?php
$reqUrl = $_SERVER['REQUEST_URI'] ?? '/';
$cleanUrl = parse_url($reqUrl, PHP_URL_PATH) ?? '/';
$pageTitle = 'Page Expired (419) | ' . (function_exists('siteBrandName') ? siteBrandName() : (defined('APP_NAME') ? APP_NAME : 'Job Portal'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="stylesheet" href="<?= function_exists('asset') ? asset('vendor/fontawesome/css/all.min.css') : '/vendor/fontawesome/css/all.min.css' ?>">
    <link rel="stylesheet" href="<?= function_exists('asset') ? asset('css/error-standalone.css') : '/css/error-standalone.css' ?>">
</head>
<body class="nh-err-419">
    <div class="error-card">
        <div class="icon-wrapper">
            <div class="icon-circle">
                <i class="fas fa-shield-halved"></i>
            </div>
            <span class="code-badge">419</span>
        </div>
        <h1>Security Token Expired</h1>
        <p>
            Your session security token (CSRF) has expired or was not recognized. This standard security safeguard protects your account from unauthorized third-party cross-site submissions. Any form draft you were typing in this browser stays preserved locally.
        </p>
        <div class="btn-group">
            <button type="button" id="btn419Refresh" class="btn btn-primary">
                <i class="fas fa-arrows-rotate"></i> Refresh Page
            </button>
            <button type="button" id="btn419Back" class="btn btn-outline">
                <i class="fas fa-arrow-left"></i> Go Back
            </button>
            <a href="<?= function_exists('url') ? url('/') : '/' ?>" class="btn btn-outline">
                <i class="fas fa-home"></i> Home
            </a>
        </div>
        <div class="security-note">
            <i class="fas fa-lock"></i> <?= htmlspecialchars(function_exists('siteBrandName') ? siteBrandName() : 'Platform', ENT_QUOTES, 'UTF-8') ?> CSRF Defense Engine &bull; Protected under OWASP ASVS 4.0
        </div>
    </div>
    <script nonce="<?= cspNonce() ?>">
        try { sessionStorage.removeItem('nh_pending_draft_clear'); } catch (e) {}
        document.addEventListener('DOMContentLoaded', function() {
            var r = document.getElementById('btn419Refresh');
            if (r) r.addEventListener('click', function() { window.location.reload(); });
            var b = document.getElementById('btn419Back');
            if (b) b.addEventListener('click', function() { window.history.back(); });
        });
    </script>
</body>
</html>
