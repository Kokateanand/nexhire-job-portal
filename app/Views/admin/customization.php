<?php
/**
 * NexHire - Unified Site Customizer & Settings
 * All-in-one centralized administrative control panel.
 */
$adminEmail = $adminUser['email'] ?? (function_exists('siteAdminEmail') ? siteAdminEmail() : 'admin@example.com');
$adminMobile = $adminUser['mobile'] ?? '';
$currentTab = $activeTab ?? 'header_nav';
if ($currentTab === 'branding') $currentTab = 'header_nav';

$navTabs = [
    'header_nav' => ['label' => 'Header & Navigation', 'icon' => 'fa-compass'],
    'hero'       => ['label' => 'Hero Section', 'icon' => 'fa-rocket'],
    'stats'      => ['label' => 'Stats Bar', 'icon' => 'fa-chart-bar'],
    'about'      => ['label' => 'About Section', 'icon' => 'fa-user-tie'],
    'sections'   => ['label' => 'Section Headers', 'icon' => 'fa-heading'],
    'contact'    => ['label' => 'Contact & Social', 'icon' => 'fa-envelope-open-text'],
    'footer'     => ['label' => 'CTA & Footer', 'icon' => 'fa-paw'],
    'seo'        => ['label' => 'SEO & Meta', 'icon' => 'fa-search'],
    'appearance' => ['label' => 'Colors & Fonts', 'icon' => 'fa-palette'],
    'chatbot'    => ['label' => 'AI Chatbot', 'icon' => 'fa-robot'],
    'payments'   => ['label' => 'Payments & Billing', 'icon' => 'fa-credit-card'],
    'growth_pwa' => ['label' => 'Calendar, Teams & Push', 'icon' => 'fa-sliders-h'],
    'policies'   => ['label' => 'Limits & Visibility', 'icon' => 'fa-user-shield'],
    'gateways'   => ['label' => 'OTP & Gateways', 'icon' => 'fa-paper-plane'],
    'settings_sync' => ['label' => 'History & JSON Sync', 'icon' => 'fa-history'],
    'security'   => ['label' => 'Change Password', 'icon' => 'fa-shield-alt'],
];
?>

<link rel="stylesheet" href="<?= asset('css/admin-customization.css') ?>">

<div class="dashboard-header nh-mb-20 nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-16">
    <div>
        <h1 class="dashboard-title" style="font-size:26px; font-weight:800; color:var(--text-primary); margin-bottom:4px;">
            <i class="fas fa-sliders-h nh-c-indigo-d nh-mr-8"></i> Site Customizer & Settings
        </h1>
        <p class="dashboard-subtitle nh-fs-14 nh-c-muted nh-m-0">
            Edit every detail, link, text, logo, menu, and section on your live portfolio.
        </p>
    </div>
    <div class="nh-d-flex nh-gap-10">
        <a href="<?= url('/') ?>" target="_blank" class="btn btn-outline" style="border-radius:10px; font-weight:600; font-size:13.5px; padding:9px 18px; display:inline-flex; align-items:center; gap:8px;">
            <i class="fas fa-eye"></i> View Live Site
        </a>
    </div>
</div>

<!-- Horizontal Scrolling Tabs Bar with Navigation Controls -->
<div class="customizer-tabs-wrapper">
    <button type="button" class="cust-tabs-arrow" id="custTabScrollLeft" aria-label="Scroll tabs left" data-csp-click="scrollCustTabs" data-csp-arg0="-220" data-csp-arg0-type="number" title="Scroll tabs left">
        <i class="fas fa-chevron-left"></i>
    </button>
    <div class="customizer-tabs-scroll" id="custTabsNav">
        <?php foreach ($navTabs as $tabKey => $tab): ?>
            <button type="button" class="cust-horizontal-btn <?= $currentTab === $tabKey ? 'active' : '' ?>" data-csp-click="switchTab" data-csp-arg0="<?= e($tabKey) ?>" id="tabBtn_<?= e($tabKey) ?>">
                <i class="fas <?= e($tab['icon']) ?>"></i> <span><?= htmlspecialchars($tab['label']) ?></span>
            </button>
        <?php endforeach; ?>
    </div>
    <button type="button" class="cust-tabs-arrow" id="custTabScrollRight" aria-label="Scroll tabs right" data-csp-click="scrollCustTabs" data-csp-arg0="220" data-csp-arg0-type="number" title="Scroll tabs right">
        <i class="fas fa-chevron-right"></i>
    </button>
</div>

<!-- Main Customization Form for Site Settings -->
<form action="<?= url('/admin/customization') ?>" method="POST" enctype="multipart/form-data" id="mainCustomizerForm">
    <?= csrf_field() ?>
    <input type="hidden" name="active_tab" id="formActiveTab" value="<?= htmlspecialchars($currentTab) ?>">

    <?php require __DIR__ . '/partials/customization/tabs_site_layout.php'; ?>
    <?php require __DIR__ . '/partials/customization/tabs_seo_ai_billing.php'; ?>
    <?php require __DIR__ . '/partials/customization/tabs_growth_policies_gateways.php'; ?>

    <!-- Sticky Save Bar for Site Customization Form -->
    <div class="save-bar" id="custSaveBar" style="display:<?= $currentTab === 'security' ? 'none' : 'flex' ?>;">
        <div class="nh-c-white nh-fs-135">
            <i class="fas fa-sync-alt fa-spin" style="display:none; margin-right:8px;" id="saveSpinner"></i>
            <span>Changes will be applied dynamically across the website.</span>
        </div>
        <button type="submit" class="btn btn-primary" style="background:#4f46e5; border:none; padding:10px 24px; font-weight:700; border-radius:10px; box-shadow:0 4px 14px rgba(79,70,229,0.4);">
            <i class="fas fa-save"></i> Save Customizer Settings
        </button>
    </div>
</form>

<?php require __DIR__ . '/partials/customization/tab_security.php'; ?>

<div class="cust-panel" id="panel_settings_sync" style="display:<?= $currentTab === 'settings_sync' ? 'block' : 'none' ?>;">
    <?php $syncContext = 'customization'; require __DIR__ . '/partials/customization/tab_settings_sync.php'; ?>
</div>

<?php require __DIR__ . '/partials/customization/scripts.php'; ?>
<?php require __DIR__ . '/partials/customization/settings_sync_script.php'; ?>
