<?php
/**
 * NexHire - Modular Reusable Status Badge Component
 *
 * Usage:
 * <?= component('status-badge', ['status' => 'applied']) ?>
 * <?= component('status-badge', ['status' => 'active', 'icon' => 'fas fa-check']) ?>
 */

$status = (string)($status ?? 'default');
$label  = $label ?? (function_exists('statusLabel') ? statusLabel($status) : ucwords(str_replace('_', ' ', $status)));
$type   = $type ?? $class ?? (function_exists('statusBadgeClass') ? statusBadgeClass($status) : 'badge-secondary');
$icon   = $icon ?? '';
$pill   = $pill ?? true;

// Normalize class name
if (!str_starts_with($type, 'badge-') && !str_starts_with($type, 'badge_')) {
    $type = 'badge-' . $type;
}
?>
<span class="badge <?= htmlspecialchars($type) ?><?= $pill ? ' badge-pill' : '' ?>" style="display:inline-flex; align-items:center; gap:5px; font-size:12px; font-weight:600; padding:4px 10px; border-radius:12px; text-transform:capitalize;">
    <?php if (!empty($icon)): ?>
        <i class="<?= htmlspecialchars($icon) ?> nh-fs-10"></i>
    <?php endif; ?>
    <?= htmlspecialchars($label) ?>
</span>
