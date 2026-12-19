<?php
/**
 * NexHire - Modular Reusable Empty State Component
 *
 * Usage:
 * <?= component('empty-state', [
 *     'icon'        => 'fas fa-inbox',
 *     'title'       => 'No Records Found',
 *     'message'     => 'There are currently no items matching your criteria.',
 *     'actionUrl'   => url('/admin/jobs/create'),
 *     'actionLabel' => 'Create Job Posting',
 *     'actionIcon'  => 'fas fa-plus'
 * ]) ?>
 */

$icon        = $icon ?? 'fas fa-folder-open';
$title       = $title ?? 'No records found';
$message     = $message ?? $description ?? '';
$actionUrl   = $actionUrl ?? '';
$actionLabel = $actionLabel ?? '';
$actionIcon  = $actionIcon ?? '';
$customClass = $class ?? '';
$customStyle = $style ?? '';
?>
<div class="empty-state <?= htmlspecialchars($customClass) ?>" style="text-align:center; padding:48px 24px; <?= htmlspecialchars($customStyle) ?>">
    <div class="empty-state-icon nh-mb-16">
        <div style="width:68px; height:68px; border-radius:50%; background:var(--bg-secondary, rgba(108,99,255,0.08)); display:inline-flex; align-items:center; justify-content:center; color:var(--text-muted, #94a3b8); font-size:28px;">
            <i class="<?= htmlspecialchars($icon) ?>"></i>
        </div>
    </div>
    <h3 class="empty-state-title" style="font-size:1.15rem; font-weight:700; color:var(--text-primary); margin:0 0 6px 0; font-family:var(--font-heading);">
        <?= htmlspecialchars($title) ?>
    </h3>
    <?php if (!empty($message)): ?>
        <p class="empty-state-text nh-maxw-440" style="font-size:13.5px; color:var(--text-muted); margin:0 auto 16px auto; line-height:1.5">
            <?= htmlspecialchars($message) ?>
        </p>
    <?php endif; ?>
    <?php if (!empty($actionUrl) && !empty($actionLabel)): ?>
        <div class="empty-state-action nh-mt-16">
            <a href="<?= htmlspecialchars($actionUrl) ?>" class="btn btn-primary btn-sm nh-d-iflex nh-ai-center nh-gap-8">
                <?php if (!empty($actionIcon)): ?>
                    <i class="<?= htmlspecialchars($actionIcon) ?>"></i>
                <?php endif; ?>
                <?= htmlspecialchars($actionLabel) ?>
            </a>
        </div>
    <?php endif; ?>
</div>
