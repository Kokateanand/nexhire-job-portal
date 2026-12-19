<div class="dashboard-header" style="margin-bottom:30px">
    <div>
        <h1 class="nh-ff-heading nh-fs-2r nh-mb-6">Career Blogs & Articles</h1>
        <p class="nh-c-sec">Manage, write, and curate industry news and candidate tips.</p>
    </div>
    <div>
        <a href="<?= url('/admin/cms/blogs/create') ?>" class="btn btn-primary nh-d-iflex nh-ai-center nh-gap-8">
            <i class="fas fa-plus"></i> Write New Post
        </a>
    </div>
</div>

<div class="glass-card nh-p-24">
    <div class="table-responsive">
        <table class="table nh-w-100 nh-b-collapse nh-fs-135">
            <thead>
                <tr style="border-bottom:2px solid var(--border-color); text-align:left; color:var(--text-muted)">
                    <th scope="col" style="padding:12px 10px; width:45%">Article</th>
                    <th scope="col" style="padding:12px 10px; width:15%">Category</th>
                    <th scope="col" style="padding:12px 10px; width:12%">Author</th>
                    <th scope="col" style="padding:12px 10px; width:10%">Status</th>
                    <th scope="col" style="padding:12px 10px; width:10%">Created</th>
                    <th scope="col" style="padding:12px 10px; width:8%; text-align:right">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($blogs as $b): ?>
                <tr style="border-bottom:1px solid var(--border-color); transition: background 0.2s" class="table-row-hover">
                    <td style="padding:12px 10px; display:flex; align-items:center; gap:12px">
                        <?php if (!empty($b['image_path'])): ?>
                            <img loading="lazy" decoding="async" src="<?= e(asset($b['image_path'])) ?>" width="50" height="35" style="width:50px; height:35px; object-fit:cover; border-radius:6px; border:1px solid var(--border-color)" alt="Featured">
                        <?php else: ?>
                            <div style="width:50px; height:35px; background:var(--bg-secondary); border-radius:6px; display:flex; align-items:center; justify-content:center; border:1px solid var(--border-color); color:var(--text-muted)">
                                <i class="fas fa-image nh-fs-14"></i>
                            </div>
                        <?php endif; ?>
                        <div>
                            <div style="font-weight:700; color:var(--text-primary); margin-bottom:2px; word-break:break-word; overflow-wrap:break-word"><?= e($b['title']) ?></div>
                            <a href="<?= e(url('/blogs/' . $b['slug'])) ?>" target="_blank" style="font-size:11px; color:var(--badge-primary-text, #4338CA); text-decoration:none; display:inline-flex; align-items:center; gap:3px">
                                <i class="fas fa-external-link-alt nh-fs-9"></i> View Published Article
                            </a>
                        </div>
                    </td>
                    <td style="padding:12px 10px">
                        <span class="badge" style="background:var(--bg-secondary); color:var(--primary); border:1px solid var(--border-color); font-size:11px; padding:3px 8px; border-radius:20px"><?= e($b['category_name'] ?: 'Uncategorized') ?></span>
                    </td>
                    <td style="padding:12px 10px; color:var(--text-secondary)"><?= e($b['author_name'] ?: 'Admin') ?></td>
                    <td style="padding:12px 10px">
                        <?php if ($b['status'] === 'published'): ?>
                            <span class="badge" style="background:rgba(0,217,165,0.1); color:var(--badge-success-text, #065f46); border:1px solid rgba(0,217,165,0.2); font-size:11px; padding:3px 8px; border-radius:20px"><i class="fas fa-check-circle"></i> Published</span>
                        <?php else: ?>
                            <span class="badge" style="background:rgba(241,196,15,0.1); color:var(--badge-warning-text, #92400e); border:1px solid rgba(241,196,15,0.2); font-size:11px; padding:3px 8px; border-radius:20px"><i class="fas fa-file-alt"></i> Draft</span>
                        <?php endif; ?>
                    </td>
                    <td style="padding:12px 10px; color:var(--text-muted); font-size:12px"><?= e(formatDate((string)$b['created_at'])) ?></td>
                    <td style="padding:12px 10px; text-align:right">
                        <div class="nh-d-flex nh-jc-end nh-gap-6">
                            <a href="<?= e(url('/admin/cms/blogs/edit/' . $b['id'])) ?>" class="btn btn-ghost btn-sm" title="Edit Article"><i class="fas fa-edit"></i></a>
                            <form method="POST" action="<?= e(url('/admin/cms/blogs/delete/' . $b['id'])) ?>" data-confirm="Are you sure you want to delete this article?" class="nh-d-inline">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-ghost btn-sm nh-c-danger" title="Delete Article" aria-label="Delete Article"><i class="fas fa-trash"></i></button>
                            </form>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($blogs)): ?>
                <tr>
                    <td colspan="6" style="text-align:center; padding:50px; color:var(--text-muted)">
                        <i class="far fa-edit" style="font-size:2.5rem; color:var(--border-color); display:block; margin-bottom:12px"></i>
                        No blog posts published yet. Click "Write New Post" to get started.
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Modular Server-Side Pagination with Configurable Page Sizes -->
    <?= component('pagination', [
        'currentPage'    => $currentPage ?? 1,
        'totalPages'     => $totalPages ?? 1,
        'totalRecords'   => $totalRecords ?? 0,
        'perPage'        => $perPage ?? 25,
        'perPageOptions' => [10, 25, 50, 100],
        'baseUrl'        => url('/admin/cms/blogs'),
        'queryParams'    => $queryParams ?? ['per_page' => $perPage ?? 25]
    ]) ?>
</div>

<link rel="stylesheet" href="<?= asset('css/admin/cms-blogs_index.css') ?>">
