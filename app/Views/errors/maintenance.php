<?php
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
    <title><?= function_exists('formatPageTitle') ? formatPageTitle('Scheduled Maintenance - Back Soon') : 'Scheduled Maintenance' ?></title>
    <?= function_exists('renderFaviconTags') ? renderFaviconTags() : '<link rel="icon" href="/favicon.ico">' ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <?= function_exists('renderDynamicGoogleFontsLink') ? renderDynamicGoogleFontsLink(false) : '<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">' ?>
    <link rel="stylesheet" href="<?= function_exists('asset') ? asset('vendor/fontawesome/css/all.min.css') : '/assets/vendor/fontawesome/css/all.min.css' ?>">
    <?php $maintTokens = function_exists('siteThemeTokens') ? siteThemeTokens() : ['primary' => '#4f46e5', 'primary_dark' => '#4338ca', 'font_sans' => 'Inter, sans-serif', 'font_heading' => "'Plus Jakarta Sans', sans-serif"]; ?>
    <style nonce="<?= cspNonce() ?>">
        :root {
            --bg-primary: #f8fafc;
            --bg-card: #ffffff;
            --primary: <?= e($maintTokens['primary']) ?>;
            --primary-hover: <?= e($maintTokens['primary_dark']) ?>;
            --font-sans: <?= e($maintTokens['font_sans']) ?>;
            --font-heading: <?= e($maintTokens['font_heading']) ?>;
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
                radial-gradient(at 100% 100%, rgba(245, 158, 11, 0.06) 0px, transparent 50%);
        }
        .maintenance-card {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: 24px;
            padding: 48px 36px;
            max-width: 580px;
            width: 100%;
            text-align: center;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.06);
            position: relative;
            overflow: hidden;
        }
        .maintenance-icon-wrap {
            width: 88px;
            height: 88px;
            border-radius: 50%;
            background: rgba(245, 158, 11, 0.1);
            color: #d97706;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 38px;
            margin: 0 auto 24px;
            border: 1px solid rgba(245, 158, 11, 0.25);
            box-shadow: 0 4px 14px rgba(245, 158, 11, 0.15);
            animation: pulse-ring 2s infinite ease-in-out;
        }
        @keyframes pulse-ring {
            0% { transform: scale(0.98); box-shadow: 0 0 0 0 rgba(245, 158, 11, 0.3); }
            70% { transform: scale(1.02); box-shadow: 0 0 0 12px rgba(245, 158, 11, 0); }
            100% { transform: scale(0.98); box-shadow: 0 0 0 0 rgba(245, 158, 11, 0); }
        }
        .maintenance-badge {
            display: inline-block;
            padding: 4px 12px;
            background: rgba(245, 158, 11, 0.12);
            color: #b45309;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 12px;
        }
        .maintenance-title {
            font-family: var(--font-heading);
            font-size: 26px;
            font-weight: 800;
            color: var(--text-primary);
            margin-bottom: 12px;
            line-height: 1.3;
        }
        .maintenance-desc {
            color: var(--text-secondary);
            font-size: 15px;
            line-height: 1.6;
            margin-bottom: 28px;
        }
        .btn-refresh {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 44px;
            padding: 12px 28px;
            background: #4338ca;
            color: #ffffff;
            border: none;
            border-radius: 12px;
            font-size: 14.5px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: all 0.2s ease;
            box-shadow: 0 4px 12px rgba(67, 56, 202, 0.28);
        }
        .btn-refresh:hover {
            background: #3730a3;
            transform: translateY(-1px);
        }
        .maintenance-meta {
            margin-top: 32px;
            padding-top: 20px;
            border-top: 1px solid var(--border-color);
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 12px;
            color: var(--text-secondary);
            flex-wrap: wrap;
            gap: 8px;
        }
    </style>
</head>
<body>
    <main class="maintenance-card">
        <div class="maintenance-icon-wrap">
            <i class="fas fa-tools"></i>
        </div>
        <span class="maintenance-badge">System Upgrade &amp; Restore</span>
        <h1 class="maintenance-title">Scheduled System Maintenance</h1>
        <?php
        $maintBrand = function_exists('siteBrandName') ? siteBrandName() : (defined('APP_NAME') ? APP_NAME : 'Our Platform');
        $customMaintMessage = '';
        $maintMetaPath = (defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 3)) . '/writable/maintenance_message.json';
        if (is_file($maintMetaPath) && is_readable($maintMetaPath)) {
            $rawMaintMeta = file_get_contents($maintMetaPath);
            $maintMeta = is_string($rawMaintMeta) ? json_decode($rawMaintMeta, true) : null;
            if (is_array($maintMeta) && !empty($maintMeta['message'])) {
                $customMaintMessage = trim((string)$maintMeta['message']);
            }
        }
        ?>
        <p class="maintenance-desc">
            <?= $customMaintMessage !== ''
                ? htmlspecialchars($customMaintMessage, ENT_QUOTES, 'UTF-8')
                : ('We are performing essential database updates and integrity verifications to ensure maximum performance, security, and data consistency. ' . htmlspecialchars($maintBrand, ENT_QUOTES, 'UTF-8') . ' will be back online shortly!') ?>
        </p>
        <div>
            <button type="button" id="btnMaintRefresh" class="btn-refresh">
                <i class="fas fa-sync-alt"></i> Refresh Page
            </button>
        </div>
        <div class="maintenance-meta">
            <span>&copy; <?= date('Y') ?> <?= htmlspecialchars($maintBrand, ENT_QUOTES, 'UTF-8') ?> Portal</span>
            <span>Status: <strong style="color: #92400e;">Restoration in Progress</strong></span>
        </div>
    </main>
    <script nonce="<?= cspNonce() ?>">
        document.addEventListener('DOMContentLoaded', function() {
            var b = document.getElementById('btnMaintRefresh');
            if (b) b.addEventListener('click', function() { window.location.reload(); });
        });
    </script>
</body>
</html>
