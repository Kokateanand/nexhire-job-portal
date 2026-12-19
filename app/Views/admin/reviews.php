<div style="padding:30px 0">
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-24">
        <div>
            <h1 style="font-family:var(--font-heading);font-size:1.8rem;margin-bottom:4px"><i class="fas fa-star nh-c-warning"></i> Company Reviews</h1>
            <p class="nh-c-muted nh-fs-14">Moderate company reviews submitted by job seekers</p>
        </div>
    </div>

    <!-- Status Tabs -->
    <div class="nh-d-flex nh-gap-8 nh-mb-24 nh-flex-wrap">
        <?php foreach (['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'changes_requested' => 'Changes Requested'] as $s => $label): ?>
        <a href="?status=<?= e($s) ?>" class="btn <?= $status === $s ? 'btn-primary' : 'btn-outline' ?> nh-gap-8">
            <?= e($label) ?>
            <?php if (isset($counts[$s])): ?><span style="background:rgba(255,255,255,0.2);padding:2px 7px;border-radius:20px;font-size:12px"><?= (int)$counts[$s] ?></span><?php endif; ?>
        </a>
        <?php endforeach; ?>
    </div>

    <div class="glass-card">
        <?php if (empty($reviews)): ?>
        <div class="empty-state">
            <div class="empty-state-icon"><i class="fas fa-star-half-alt"></i></div>
            <div class="empty-state-title">No <?= e($status) ?> reviews</div>
        </div>
        <?php else: ?>
        <div class="nh-d-flex nh-flex-col nh-gap-16">
            <?php foreach ($reviews as $review): ?>
            <div class="nh-bg-sec nh-b-border nh-br-14 nh-p-18">
                <div class="nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-10 nh-mb-12">
                    <div>
                        <div class="nh-fw-700 nh-fs-15"><?= e($review['company_name']) ?></div>
                        <div class="nh-fs-13 nh-c-muted">
                            By <?= $review['is_anonymous'] ? 'Anonymous' : e($review['reviewer_name']) ?>
                            <?php if (!$review['is_anonymous']): ?>(<?= e($review['reviewer_email']) ?>)<?php endif; ?>
                            · <?= $review['designation'] ? e($review['designation']) : 'N/A' ?>
                            · <?= timeAgo($review['created_at']) ?>
                        </div>
                    </div>
                    <div class="nh-d-flex nh-ai-center nh-gap-8">
                        <span class="nh-fs-18"><?= str_repeat('⭐', min(5, (int)$review['overall_rating'])) ?></span>
                        <span class="nh-fw-700 nh-c-warning"><?= (int)$review['overall_rating'] ?>/5</span>
                    </div>
                </div>
                <?php if ($review['title']): ?><div class="nh-fw-600 nh-mb-8">"<?= e($review['title']) ?>"</div><?php endif; ?>
                <?php if ($review['pros']): ?><div class="nh-mb-6 nh-fs-14"><span class="nh-c-accent nh-fw-600">✅ Pros:</span> <?= e($review['pros']) ?></div><?php endif; ?>
                <?php if ($review['cons']): ?><div class="nh-mb-12 nh-fs-14"><span class="nh-c-danger nh-fw-600">❌ Cons:</span> <?= e($review['cons']) ?></div><?php endif; ?>

                <div class="nh-d-flex nh-gap-10 nh-mt-10 nh-flex-wrap">
                    <?php if ($status !== 'approved'): ?>
                        <form method="POST" action="<?= e(url('/admin/reviews/approve/' . $review['id'])) ?>">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-success btn-sm"><i class="fas fa-check"></i> Approve & Publish</button>
                        </form>
                    <?php endif; ?>
                    
                    <?php if ($status !== 'changes_requested'): ?>
                        <form method="POST" action="<?= e(url('/admin/reviews/request-changes/' . $review['id'])) ?>" data-confirm="Request changes for this review?">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-warning btn-sm" style="color:#212529;font-weight:700"><i class="fas fa-edit"></i> Request Changes</button>
                        </form>
                    <?php endif; ?>

                    <?php if ($status !== 'rejected'): ?>
                        <form method="POST" action="<?= e(url('/admin/reviews/reject/' . $review['id'])) ?>" data-confirm="Reject/Remove this review?">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-danger btn-sm" aria-label="Dismiss"><i class="fas fa-times"></i> <?= $status === 'approved' ? 'Remove' : 'Reject' ?></button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Modular Server-Side Pagination -->
        <?= component('pagination', [
            'currentPage'    => $currentPage ?? 1,
            'totalPages'     => $totalPages ?? 1,
            'totalRecords'   => $totalRecords ?? 0,
            'perPage'        => $perPage ?? 25,
            'perPageOptions' => [10, 25, 50, 100],
            'baseUrl'        => url('/admin/reviews'),
            'queryParams'    => $queryParams ?? ['status' => $status ?? 'pending', 'per_page' => $perPage ?? 25]
        ]) ?>
        <?php endif; ?>
    </div>
</div>
