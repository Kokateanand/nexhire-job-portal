<?php
$errCode = isset($errorHttpCode) ? (int)$errorHttpCode : 500;
$isDbDown = ($errCode === 503);
$errHeadingText = !empty($errorHeading) ? (string)$errorHeading : 'HTTP 500 • High-Availability Resilience';
$errTitleText = !empty($errorTitle) ? (string)$errorTitle : 'Temporary Platform Hiccup';
$errDescText = !empty($errorMessage) ? (string)$errorMessage : 'Our high-scale resilience system safely contained this event. Our engineers have been automatically notified. Please try returning to your dashboard or homepage.';
if (!headers_sent()) {
    header('X-Robots-Tag: noindex, nofollow');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <title><?= (!$isDbDown && function_exists('formatPageTitle')) ? formatPageTitle($errCode . ' - ' . $errTitleText) : htmlspecialchars($errCode . ' - ' . $errTitleText, ENT_QUOTES, 'UTF-8') ?></title>
    <?= (!$isDbDown && function_exists('renderFaviconTags')) ? renderFaviconTags() : '<link rel="icon" href="/favicon.ico">' ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <?= (!$isDbDown && function_exists('renderDynamicGoogleFontsLink')) ? renderDynamicGoogleFontsLink(false) : '<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">' ?>
    <link rel="stylesheet" href="<?= function_exists('asset') ? asset('vendor/fontawesome/css/all.min.css') : '/assets/vendor/fontawesome/css/all.min.css' ?>">
    <?php $errTokens = (!$isDbDown && function_exists('siteThemeTokens')) ? siteThemeTokens() : ['primary' => '#4f46e5', 'primary_dark' => '#4338ca', 'font_sans' => 'Inter, sans-serif', 'font_heading' => "'Plus Jakarta Sans', sans-serif"]; ?>
    <style nonce="<?= cspNonce() ?>">
        :root {
            --bg-primary: #f8fafc;
            --bg-card: #ffffff;
            --primary: <?= e($errTokens['primary']) ?>;
            --primary-hover: <?= e($errTokens['primary_dark']) ?>;
            --font-sans: <?= e($errTokens['font_sans']) ?>;
            --font-heading: <?= e($errTokens['font_heading']) ?>;
            --text-primary: #0f172a;
            --text-secondary: #64748b;
            --border-color: #e2e8f0;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: var(--font-sans);
            background: var(--bg-primary);
            color: var(--text-primary);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            background-image: 
                radial-gradient(at 0% 0%, rgba(79, 70, 229, 0.08) 0px, transparent 50%),
                radial-gradient(at 100% 100%, rgba(16, 185, 129, 0.05) 0px, transparent 50%);
        }
        .error-card {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: 24px;
            padding: 48px 36px;
            max-width: 580px;
            width: 100%;
            text-align: center;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.06);
        }
        .error-icon-wrap {
            width: 88px;
            height: 88px;
            border-radius: 50%;
            background: rgba(239, 68, 68, 0.08);
            color: #ef4444;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 38px;
            margin: 0 auto 24px;
            border: 1px solid rgba(239, 68, 68, 0.2);
            box-shadow: 0 4px 14px rgba(239, 68, 68, 0.15);
        }
        .error-code {
            font-size: 13px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 2px;
            color: #ef4444;
            margin-bottom: 8px;
        }
        .error-title {
            font-family: var(--font-heading);
            font-size: 28px;
            font-weight: 800;
            color: var(--text-primary);
            margin-bottom: 12px;
        }
        .error-desc {
            font-size: 15px;
            color: var(--text-secondary);
            line-height: 1.6;
            margin-bottom: 32px;
        }
        .btn-group {
            display: flex;
            gap: 14px;
            justify-content: center;
            flex-wrap: wrap;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 24px;
            border-radius: 12px;
            font-weight: 700;
            font-size: 14px;
            text-decoration: none;
            transition: all 0.25s ease;
            cursor: pointer;
        }
        .btn-primary {
            background: var(--primary);
            color: #ffffff;
            box-shadow: 0 4px 18px rgba(79, 70, 229, 0.25);
        }
        .btn-primary:hover {
            background: var(--primary-hover);
            transform: translateY(-2px);
        }
        .btn-outline {
            background: #ffffff;
            color: var(--text-primary);
            border: 1px solid var(--border-color);
        }
        .btn-outline:hover {
            background: #f1f5f9;
            border-color: #cbd5e1;
        }
    </style>
</head>
<body>
    <div class="error-card">
        <div style="margin-bottom: 20px;">
            <a href="<?= function_exists('url') ? url('/') : '/' ?>" style="text-decoration:none; display:inline-flex; align-items:center; gap:8px;">
                <?= (!$isDbDown && function_exists('renderSiteLogo')) ? renderSiteLogo('nav') : '<span style="font-weight:800; font-size:1.4rem; color:var(--primary);">' . htmlspecialchars((!$isDbDown && function_exists('siteBrandName')) ? siteBrandName() : (defined('APP_NAME') ? APP_NAME : 'Job Portal'), ENT_QUOTES, 'UTF-8') . '</span>' ?>
            </a>
        </div>
        <div class="error-icon-wrap">
            <i class="fas fa-shield-alt"></i>
        </div>
        <div class="error-code"><?= htmlspecialchars($errHeadingText, ENT_QUOTES, 'UTF-8') ?></div>
        <h1 class="error-title"><?= htmlspecialchars($errTitleText, ENT_QUOTES, 'UTF-8') ?></h1>
        <p class="error-desc">
            <?= htmlspecialchars($errDescText, ENT_QUOTES, 'UTF-8') ?>
        </p>

        <?php if (!empty($errorRefId)): ?>
        <div class="nh-maxw-420" style="background:var(--bg-primary, #f8fafc); border:1px dashed var(--border-color, #e2e8f0); border-radius:12px; padding:12px 18px; margin:0 auto 28px; display:flex; align-items:center; justify-content:space-between; gap:10px">
            <div style="text-align:left;">
                <span style="font-size:11px; font-weight:700; color:var(--text-secondary, #64748b); text-transform:uppercase; letter-spacing:1px; display:block;">Reference ID</span>
                <code style="font-size:14px; font-weight:700; color:#ef4444; letter-spacing:1px; user-select:all;"><?= htmlspecialchars($errorRefId, ENT_QUOTES, 'UTF-8') ?></code>
            </div>
            <button type="button" id="btn500CopyRef" data-ref="<?= htmlspecialchars($errorRefId, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-outline" style="padding:6px 14px; font-size:12px; border-radius:8px;">Copy ID</button>
        </div>
        <p style="font-size:12.5px; color:var(--text-secondary, #64748b); margin:-14px 0 24px 0;">Please mention this Reference ID when contacting support to help us quickly locate the server diagnostic logs.</p>
        <?php endif; ?>

        <div class="btn-group">
            <a href="<?= function_exists('url') ? url('/dashboard') : '/dashboard' ?>" class="btn btn-primary"><i class="fas fa-th-large"></i> Go to Dashboard</a>
            <a href="<?= function_exists('url') ? url('/') : '/' ?>" class="btn btn-outline"><i class="fas fa-home"></i> Home</a>
            <a href="<?= function_exists('url') ? url('/contact') : '/contact' ?>" class="btn btn-outline"><i class="fas fa-headset"></i> Support</a>
        </div>
    </div>
    <script nonce="<?= cspNonce() ?>">
        document.addEventListener('DOMContentLoaded', function() {
            var btn = document.getElementById('btn500CopyRef');
            if (btn && navigator.clipboard) {
                btn.addEventListener('click', function() {
                    navigator.clipboard.writeText(btn.getAttribute('data-ref') || '').then(function() { btn.innerText = 'Copied!'; }).catch(function() {});
                });
            }
        });
    </script>
</body>
</html>
