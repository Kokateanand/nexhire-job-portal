<?php
/**
 * NexHire - Modular Reusable Accessible Modal Dialog Component
 *
 * Usage:
 * <?= component('modal', [
 *     'id'      => 'confirmActionModal',
 *     'title'   => 'Confirm Action',
 *     'icon'    => 'fas fa-exclamation-triangle',
 *     'body'    => '<p>Are you sure you want to proceed?</p>',
 *     'footer'  => '<button type="button" class="btn btn-outline" data-dismiss="modal">Cancel</button><button type="button" class="btn btn-primary">Proceed</button>'
 * ]) ?>
 */

$id      = $id ?? 'modal-' . bin2hex(random_bytes(4));
$title   = $title ?? '';
$icon    = $icon ?? '';
$size    = $size ?? 'md'; // sm | md | lg | xl
$body    = $body ?? $content ?? '';
$footer  = $footer ?? '';

$maxWidth = match ($size) {
    'sm' => '400px',
    'lg' => '720px',
    'xl' => '960px',
    default => '540px'
};
?>
<div class="modal-overlay modal-component" id="<?= htmlspecialchars($id) ?>" role="dialog" aria-modal="true" aria-labelledby="<?= htmlspecialchars($id) ?>Label" style="display:none; position:fixed; inset:0; z-index:10000; overflow-y:auto; background:rgba(0,0,0,0.55); backdrop-filter:blur(4px); align-items:center; justify-content:center; padding:16px;">
    <div class="modal-dialog" style="background:var(--bg-card, #ffffff); border-radius:16px; border:1px solid var(--border-color, #e2e8f0); width:100%; max-width:<?= e($maxWidth) ?>; box-shadow:0 20px 45px rgba(0,0,0,0.18); overflow:hidden; animation:modalPop 0.22s cubic-bezier(0.16, 1, 0.3, 1);">
        
        <!-- Modal Header -->
        <div class="modal-header" style="display:flex; justify-content:space-between; align-items:center; padding:18px 24px; border-bottom:1px solid var(--border-color, #e2e8f0); background:var(--bg-secondary, #f8fafc);">
            <h3 id="<?= htmlspecialchars($id) ?>Label" style="margin:0; font-size:1.15rem; font-weight:700; color:var(--text-primary, #1e293b); font-family:var(--font-heading); display:flex; align-items:center; gap:8px;">
                <?php if (!empty($icon)): ?>
                    <i class="<?= htmlspecialchars($icon) ?>" style="color:var(--primary, #6c63ff);"></i>
                <?php endif; ?>
                <span><?= htmlspecialchars($title) ?></span>
            </h3>
            <button type="button" class="modal-close" data-hide-target="<?= htmlspecialchars($id) ?>" aria-label="Close dialog" style="background:none; border:none; color:var(--text-muted, #64748b); font-size:18px; cursor:pointer; width:32px; height:32px; border-radius:8px; display:inline-flex; align-items:center; justify-content:center; transition:all 0.15s;">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <!-- Modal Body -->
        <div class="modal-body" style="padding:24px; color:var(--text-primary, #1e293b); line-height:1.6; font-size:14px;">
            <?= $body ?>
        </div>

        <!-- Modal Footer -->
        <?php if (!empty($footer)): ?>
            <div class="modal-footer" style="display:flex; justify-content:flex-end; gap:10px; padding:16px 24px; border-top:1px solid var(--border-color, #e2e8f0); background:var(--bg-secondary, #f8fafc);">
                <?= $footer ?>
            </div>
        <?php endif; ?>

    </div>
</div>
