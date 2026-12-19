<?php
/**
 * NexHire - Modular Reusable Stat / KPI Metric Card Component
 *
 * Usage:
 * <?= component('stat-card', [
 *     'title'   => 'Total Hires',
 *     'value'   => 128,
 *     'icon'    => 'fas fa-handshake',
 *     'variant' => 'primary', // primary | success | info | warning | danger | accent
 *     'subtext' => 'Updated just now',
 *     'glass'   => false
 * ]) ?>
 */

$title    = $title ?? $label ?? '';
$value    = $value ?? 0;
$icon     = $icon ?? '';
$variant  = $variant ?? $type ?? 'primary';
$subtext  = $subtext ?? $description ?? '';
$subicon  = $subicon ?? '';
$trend    = $trend ?? null;
$glass    = !empty($glass);
$id       = $id ?? '';
$valueId  = $valueId ?? '';
$customStyle = $style ?? '';
$customClass = $class ?? '';
$attrs    = $attrs ?? '';

// Determine CSS classes and styles
$cardClass = $glass ? 'glass-card stat-card-glass' : 'stat-card';
$cardClass .= ' ' . $variant;
if (!empty($customClass)) {
    $cardClass .= ' ' . $customClass;
}

// Built-in color palettes for glass/custom highlights
$variantColors = [
    'primary' => ['bg' => 'rgba(108, 99, 255, 0.1)',  'border' => 'rgba(108, 99, 255, 0.2)', 'text' => '#4338CA'],
    'success' => ['bg' => 'rgba(16, 185, 129, 0.1)',  'border' => 'rgba(16, 185, 129, 0.2)', 'text' => '#065F46'],
    'info'    => ['bg' => 'rgba(14, 165, 233, 0.1)',  'border' => 'rgba(14, 165, 233, 0.2)', 'text' => '#0369A1'],
    'warning' => ['bg' => 'rgba(245, 158, 11, 0.1)',  'border' => 'rgba(245, 158, 11, 0.2)', 'text' => '#92400E'],
    'danger'  => ['bg' => 'rgba(239, 68, 68, 0.1)',   'border' => 'rgba(239, 68, 68, 0.2)',  'text' => '#B91C1C'],
    'accent'  => ['bg' => 'rgba(0, 217, 165, 0.1)',   'border' => 'rgba(0, 217, 165, 0.2)',  'text' => '#0F766E'],
];
$colors = $variantColors[$variant] ?? $variantColors['primary'];
?>
<div class="<?= e($cardClass) ?>" <?php if (!empty($id)): ?>id="<?= htmlspecialchars($id) ?>"<?php endif; ?> <?php if (!empty($customStyle)): ?>style="<?= htmlspecialchars($customStyle) ?>"<?php endif; ?> <?= $attrs ?>>
    <?php if ($glass): ?>
        <div class="nh-square-120 nh-pe-none" style="position:absolute; top:-20px; right:-20px; background:radial-gradient(circle, <?= e($colors['bg']) ?> 0%, transparent 70%);"></div>
        <div class="nh-d-flex nh-jc-between nh-ai-start nh-mb-12">
            <h3 class="nh-fs-11 nh-fw-700 nh-tt-upper nh-ls-1 nh-c-sec nh-m-0">
                <?= htmlspecialchars($title) ?>
            </h3>
            <?php if (!empty($icon)): ?>
                <div style="width:36px; height:36px; border-radius:50%; background:<?= e($colors['bg']) ?>; display:flex; align-items:center; justify-content:center; color:<?= e($colors['text']) ?>;">
                    <i class="<?= htmlspecialchars($icon) ?> nh-fs-16"></i>
                </div>
            <?php endif; ?>
        </div>
        <div class="stat-card-value" <?php if (!empty($valueId)): ?>id="<?= htmlspecialchars($valueId) ?>"<?php endif; ?> style="font-size:2.2rem; font-weight:800; color:<?= e($colors['text']) ?>; font-family:var(--font-heading);">
            <?= htmlspecialchars((string)$value) ?>
        </div>
        <?php if (!empty($subtext)): ?>
            <p class="nh-fs-12 nh-c-muted nh-mt-8 nh-d-flex nh-ai-center nh-gap-4 nh-mb-0">
                <?php if (!empty($subicon)): ?>
                    <i class="<?= htmlspecialchars($subicon) ?>" style="color:<?= e($colors['text']) ?>;"></i>
                <?php else: ?>
                    <span style="width:6px; height:6px; border-radius:50%; background:<?= e($colors['text']) ?>; display:inline-block;"></span>
                <?php endif; ?>
                <?= htmlspecialchars($subtext) ?>
            </p>
        <?php endif; ?>
    <?php else: ?>
        <?php if (!empty($icon)): ?>
            <div class="stat-card-icon"><i class="<?= htmlspecialchars($icon) ?>"></i></div>
        <?php endif; ?>
        <div class="stat-card-value" <?php if (!empty($valueId)): ?>id="<?= htmlspecialchars($valueId) ?>"<?php endif; ?>><?= htmlspecialchars((string)$value) ?></div>
        <div class="stat-card-label"><?= htmlspecialchars($title) ?></div>
        <?php if (!empty($subtext)): ?>
            <div class="stat-card-subtext nh-fs-12 nh-c-muted nh-mt-4">
                <?= htmlspecialchars($subtext) ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
