<div style="padding-top:calc(var(--header-height) + 40px)">
<div class="container">
    <div style="text-align:center;margin-bottom:40px" class="fade-in-up">
        <h1 style="font-family:var(--font-heading);font-size:2.5rem;margin-bottom:12px">👥 Professional Communities</h1>
        <p class="nh-maxw-600" style="color:var(--text-secondary);font-size:16px;margin:0 auto">Connect with professionals in your industry. Share knowledge, ask questions, and grow your network.</p>
    </div>

    <!-- Filters -->
    <div style="display:flex;gap:10px;margin-bottom:30px;flex-wrap:wrap;justify-content:center">
        <a href="<?= url('/communities') ?>" class="btn <?= !$category ? 'btn-primary' : 'btn-ghost' ?>">All</a>
        <a href="<?= url('/communities?category=industry') ?>" class="btn <?= $category==='industry' ? 'btn-primary' : 'btn-ghost' ?>">🏢 Industry</a>
        <a href="<?= url('/communities?category=career') ?>" class="btn <?= $category==='career' ? 'btn-primary' : 'btn-ghost' ?>">🎯 Career</a>
        <a href="<?= url('/communities?category=skill') ?>" class="btn <?= $category==='skill' ? 'btn-primary' : 'btn-ghost' ?>">💡 Skills</a>
        <a href="<?= url('/communities?category=general') ?>" class="btn <?= $category==='general' ? 'btn-primary' : 'btn-ghost' ?>">🌐 General</a>
    </div>

    <!-- Search -->
    <form class="nh-maxw-500" method="GET" action="<?= url('/communities') ?>" style="margin:0 auto 30px">
        <?php if (!empty($category)): ?>
            <input type="hidden" name="category" value="<?= e($category) ?>">
        <?php endif; ?>
        <div class="nh-d-flex nh-gap-8">
            <label for="communitySearchInput" class="sr-only">Search communities</label>
            <input type="text" id="communitySearchInput" name="search" class="form-control nh-fs-15" placeholder="Search communities..." value="<?= e($search) ?>">
            <button type="submit" class="btn btn-primary" aria-label="Search"><i class="fas fa-search"></i></button>
        </div>
    </form>

    <!-- Communities Grid -->
    <div class="grid grid-3 gap-3 stagger-children">
        <?php foreach ($communities as $c): ?>
        <div class="glass-card fade-in-up" style="padding:0;overflow:hidden;border:1px solid var(--border-color);transition:all 0.3s">
            <!-- Header -->
            <div style="background:linear-gradient(rgba(15,23,42,0.52), rgba(15,23,42,0.68)), <?= e($c['cover_color']) ?>;padding:24px;text-align:center;position:relative">
                <div style="width:60px;height:60px;border-radius:16px;background:rgba(15,23,42,0.45);backdrop-filter:blur(10px);display:flex;align-items:center;justify-content:center;margin:0 auto 12px;overflow:hidden">
                    <?php if (!empty($c['image_path'])): ?>
                        <img loading="lazy" decoding="async" src="<?= e(webpAsset('uploads/' . $c['image_path'])) ?>" alt="<?= e($c['name']) ?> community cover" width="60" height="60" class="nh-w-100 nh-h-100 nh-obj-cover">
                    <?php else: ?>
                        <i class="fas <?= e($c['icon']) ?>" style="font-size:26px;color:#fff"></i>
                    <?php endif; ?>
                </div>
                <h2 class="nh-c-white nh-fs-17 nh-mb-4"><?= e($c['name']) ?></h2>
                <span style="background:rgba(15,23,42,0.62);color:#fff;padding:2px 10px;border-radius:12px;font-size:11px"><?= e(ucfirst($c['category'])) ?></span>
            </div>
            <!-- Body -->
            <div class="nh-p-18">
                <p class="nh-fs-13 nh-c-sec nh-mb-14 nh-lh-15"><?= e(substr($c['description'], 0, 120)) ?></p>
                <div class="nh-d-flex nh-jc-between nh-mb-14 nh-fs-12 nh-c-muted">
                    <span><i class="fas fa-users"></i> <?= number_format($c['member_count']) ?> members</span>
                    <span><i class="fas fa-comments"></i> <?= number_format($c['post_count']) ?> posts</span>
                </div>
                <?php if (in_array($c['id'], $myMemberships)): ?>
                    <a href="<?= e(url('/communities/' . $c['slug'])) ?>" class="btn btn-accent btn-block btn-sm">View Community</a>
                <?php elseif (Session::isLoggedIn()): ?>
                    <div class="nh-d-flex nh-gap-8">
                        <a href="<?= e(url('/communities/' . $c['slug'])) ?>" class="btn btn-ghost btn-sm nh-flex-1">View</a>
                        <form method="POST" action="<?= e(url('/communities/join/' . $c['id'])) ?>" class="nh-flex-1"><?= csrf_field() ?><button type="submit" class="btn btn-primary btn-sm btn-block">Join</button></form>
                    </div>
                <?php else: ?>
                    <a href="<?= e(url('/communities/' . $c['slug'])) ?>" class="btn btn-outline btn-block btn-sm">View Community</a>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <?php if (empty($communities)): ?>
    <div style="text-align:center;padding:60px;color:var(--text-muted)">
        <i class="fas fa-users" style="font-size:50px;margin-bottom:16px;display:block;opacity:0.3"></i>
        <p>No communities found.</p>
    </div>
    <?php endif; ?>
</div>
</div>
<div style="height:60px"></div>
