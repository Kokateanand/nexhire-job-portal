<?php
/**
 * NexHire - Email Campaign & Automation Suite
 * FluentCRM Inspired Premium Administrative Interface
 */
$rawTab = $_GET['tab'] ?? 'dashboard';
$allowedTabs = ['dashboard','queue','templates','campaigns','automations'];
$activeTab = in_array($rawTab, $allowedTabs, true) ? $rawTab : 'dashboard';
?>

<!-- Include self-hosted Chart.js (Pinned UMD Release v4.4.7) and FontAwesome -->
<script id="chartJsCdn" nonce="<?= cspNonce() ?>" src="<?= asset('js/libs/chart.js@4.4.7/chart.umd.min.js') ?>" async></script>

<div class="suite-container">
    <!-- Header Banner -->
    <div class="suite-header-banner">
        <div class="suite-header-left">
            <div class="suite-brand-icon">
                <i class="fas fa-paper-plane"></i>
            </div>
            <div>
                <div class="suite-title-wrap">
                    <h1 class="suite-main-heading">NexMail Suite</h1>
                    <span class="suite-badge-pro"><i class="fas fa-bolt"></i> PRO ENTERPRISE</span>
                </div>
                <p class="suite-sub-text">Unified administrative hub for email broadcasts, subscriber automation funnels, dynamic templates, and dispatch queue telemetry.</p>
            </div>
        </div>
        
        <!-- Tab Navigation Bar -->
        <div class="suite-tab-nav">
            <a href="?tab=dashboard" class="suite-tab-btn <?= $activeTab === 'dashboard' ? 'active' : '' ?>">
                <i class="fas fa-chart-pie"></i> <span>Dashboard</span>
            </a>
            <a href="?tab=campaigns" class="suite-tab-btn <?= $activeTab === 'campaigns' ? 'active' : '' ?>">
                <i class="fas fa-bullhorn"></i> <span>Campaigns</span>
                <?php if (!empty($stats['campaigns'])): ?>
                    <span class="suite-tab-pill"><?= (int)$stats['campaigns'] ?></span>
                <?php endif; ?>
            </a>
            <a href="?tab=templates" class="suite-tab-btn <?= $activeTab === 'templates' ? 'active' : '' ?>">
                <i class="fas fa-file-code"></i> <span>Templates</span>
                <?php if (!empty($stats['templates'])): ?>
                    <span class="suite-tab-pill"><?= (int)$stats['templates'] ?></span>
                <?php endif; ?>
            </a>
            <a href="?tab=automations" class="suite-tab-btn <?= $activeTab === 'automations' ? 'active' : '' ?>">
                <i class="fas fa-project-diagram"></i> <span>Automations</span>
                <?php if (!empty($stats['automations'])): ?>
                    <span class="suite-tab-pill"><?= (int)$stats['automations'] ?></span>
                <?php endif; ?>
            </a>
            <a href="?tab=queue" class="suite-tab-btn <?= $activeTab === 'queue' ? 'active' : '' ?>">
                <i class="fas fa-history"></i> <span>Queue Logs</span>
            </a>
        </div>
    </div>
    
    <?php if (!Mailer::isSmtpConfigured()): ?>
        <div class="alert alert-warning" style="background:#fff3cd; color:#856404; border:1px solid #ffeeba; border-radius:12px; padding:14px 18px; margin-bottom:18px; display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px;" role="alert">
            <div class="nh-fs-13 nh-flex-min-260">
                <i class="fas fa-exclamation-triangle nh-c-amber-d"></i>
                <strong>SMTP Outbound Mail Not Connected:</strong> Authenticated SMTP is currently disabled or missing credentials, so queued emails will report as <strong>Failed</strong> until configured.
            </div>
            <a href="<?= url('/admin/customization?tab=gateways') ?>" class="btn btn-warning btn-sm" style="flex-shrink:0; white-space:nowrap; background:#b45309; color:#fff; border:none; padding:7px 14px; border-radius:8px; font-weight:700; text-decoration:none;">
                Configure SMTP
            </a>
        </div>
    <?php endif; ?>


<?php require __DIR__ . '/partials/email_queue/tabs_content.php'; ?>

</div>

<?php require __DIR__ . '/partials/email_queue/modals.php'; ?>

<?php require __DIR__ . '/partials/email_queue/scripts.php'; ?>
