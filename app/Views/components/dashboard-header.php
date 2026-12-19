<?php
/**
 * NexHire - Modular Reusable Dashboard Header Component
 *
 * Usage:
 * <?= component('dashboard-header', [
 *     'title'       => 'Financial Reports & Analytics',
 *     'icon'        => 'fas fa-chart-line',
 *     'subtitle'    => 'Monitor financial performance and user growth.',
 *     'breadcrumbs' => [
 *         ['label' => 'Dashboard', 'url' => url('/admin/dashboard'), 'icon' => 'fas fa-th-large'],
 *         ['label' => 'Financial Reports']
 *     ],
 *     'actions'     => [
 *         ['label' => 'Hiring Statistics', 'url' => url('/admin/hiring-reports'), 'icon' => 'fas fa-user-check', 'class' => 'btn btn-outline btn-sm'],
 *         ['label' => 'Dashboard', 'url' => url('/admin/dashboard'), 'icon' => 'fas fa-th-large', 'class' => 'btn btn-outline btn-sm']
 *     ]
 * ]) ?>
 */

$title       = $title ?? '';
$subtitle    = $subtitle ?? $description ?? '';
$icon        = $icon ?? '';
$breadcrumbs = $breadcrumbs ?? [];
$actions     = $actions ?? [];
$badge       = $badge ?? null;
?>
<div class="dashboard-header nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16 nh-mb-28">
    <div>
        <?php if (!empty($breadcrumbs)): ?>
            <div class="nh-fs-12 nh-c-muted nh-mb-6 nh-d-flex nh-ai-center nh-gap-6 nh-flex-wrap">
                <?php $totalBc = count($breadcrumbs); foreach ($breadcrumbs as $idx => $bc): ?>
                    <?php $isLast = ($idx === $totalBc - 1); ?>
                    <?php if (!empty($bc['url']) && !$isLast): ?>
                        <a href="<?= htmlspecialchars($bc['url']) ?>" class="nh-c-muted nh-td-none nh-d-iflex nh-ai-center nh-gap-4">
                            <?php if (!empty($bc['icon'])): ?><i class="<?= htmlspecialchars($bc['icon']) ?>"></i><?php endif; ?>
                            <?= htmlspecialchars($bc['label']) ?>
                        </a>
                        <span>/</span>
                    <?php else: ?>
                        <span class="nh-c-text nh-fw-600">
                            <?php if (!empty($bc['icon'])): ?><i class="<?= htmlspecialchars($bc['icon']) ?>"></i><?php endif; ?>
                            <?= htmlspecialchars($bc['label']) ?>
                        </span>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <h1 class="dashboard-title" style="margin:0 0 4px 0; font-family:var(--font-heading); display:flex; align-items:center; gap:10px; font-size:1.85rem;">
            <?php if (!empty($icon)): ?>
                <i class="<?= htmlspecialchars($icon) ?> nh-c-primary"></i>
            <?php endif; ?>
            <span><?= htmlspecialchars($title) ?></span>
            <?php if (!empty($badge)): ?>
                <span class="badge badge-<?= htmlspecialchars($badge['type'] ?? 'primary') ?> nh-fs-12 nh-fw-600 nh-p-4-10 nh-br-12">
                    <?= htmlspecialchars(is_array($badge) ? ($badge['text'] ?? '') : $badge) ?>
                </span>
            <?php endif; ?>
        </h1>

        <?php if (!empty($subtitle)): ?>
            <p class="dashboard-subtitle" style="margin:4px 0 0 0; color:var(--text-secondary); font-size:14px;">
                <?= e($subtitle) ?>
            </p>
        <?php endif; ?>
    </div>

    <?php if (!empty($actions)): ?>
        <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap">
            <?php foreach ($actions as $act): ?>
                <a href="<?= htmlspecialchars($act['url']) ?>" 
                   class="<?= htmlspecialchars($act['class'] ?? 'btn btn-outline btn-sm') ?>"
                   <?php if (!empty($act['target'])): ?>target="<?= htmlspecialchars($act['target']) ?>"<?php endif; ?>
                   <?php if (!empty($act['style'])): ?>style="<?= htmlspecialchars($act['style']) ?>"<?php endif; ?>>
                    <?php if (!empty($act['icon'])): ?>
                        <i class="<?= htmlspecialchars($act['icon']) ?>"></i>
                    <?php endif; ?>
                    <?= htmlspecialchars($act['label']) ?>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
