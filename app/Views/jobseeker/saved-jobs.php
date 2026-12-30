<div class="dashboard-header">
    <div>
        <h1 class="dashboard-title">Saved Jobs</h1>
        <p class="dashboard-subtitle">Manage and apply to your bookmarked job postings.</p>
    </div>
</div>

<div class="dashboard-card">
    <?php if (empty($savedJobs['data'])): ?>
        <div class="empty-state" style="padding:60px 20px">
            <div class="empty-state-icon"><i class="far fa-heart"></i></div>
            <div class="empty-state-title">No saved jobs</div>
            <p class="empty-state-text">Explore jobs and bookmark the ones you're interested in for later.</p>
            <a href="<?= url('/jobs') ?>" class="btn btn-primary mt-2"><i class="fas fa-search"></i> Search Jobs</a>
        </div>
    <?php else: ?>
        <div class="grid grid-2 gap-3" id="savedJobsGrid">
            <?php foreach ($savedJobs['data'] as $saved): ?>
                <div class="job-card" id="saved-card-<?= (int)$saved['job_id'] ?>" style="background:var(--bg-card); border:1px solid var(--border-color); border-radius:16px; padding:20px; display:flex; flex-direction:column; justify-content:space-between; transition:0.3s ease; position:relative; box-shadow:0 4px 15px rgba(0,0,0,0.02)">
                    <div style="display:flex; justify-content:space-between; align-items:start; margin-bottom:12px">
                        <div class="nh-d-flex nh-gap-12 nh-ai-center">
                            <div class="company-logo" style="width:40px; height:40px; border-radius:8px; background:var(--bg-secondary); border:1px solid var(--border-color); display:flex; align-items:center; justify-content:center; overflow:hidden">
                                <?php if (!empty($saved['company_logo'])): ?>
                                    <img loading="lazy" decoding="async" src="<?= e(asset('uploads/' . $saved['company_logo'])) ?>" alt="<?= e($saved['company_name'] ?? 'Company') ?> logo" width="40" height="40" class="nh-w-100 nh-h-100 nh-obj-cover">
                                <?php else: ?>
                                    <span class="nh-fw-700 nh-c-primary"><?= e(mb_substr((string)$saved['company_name'], 0, 1)) ?></span>
                                <?php endif; ?>
                            </div>
                            <div>
                                <h2 class="nh-fs-16 nh-mb-2 nh-ff-heading">
                                    <a href="<?= e(jobUrl($saved)) ?>" class="nh-td-none nh-c-text">
                                        <?= e($saved['title']) ?>
                                    </a>
                                </h2>
                                <p class="nh-fs-13 nh-c-muted"><?= e($saved['company_name']) ?></p>
                            </div>
                        </div>
                        
                        <button type="button" class="btn btn-ghost btn-unsave-job nh-p-6 nh-c-danger nh-br-50" data-job-id="<?= (int)$saved['job_id'] ?>" title="Remove from saved">
                            <i class="fas fa-heart"></i>
                        </button>
                    </div>
                    
                    <div class="nh-d-flex nh-flex-wrap nh-gap-8 nh-mb-16">
                        <span class="badge secondary nh-fs-11"><i class="fas fa-map-marker-alt"></i> <?= e(!empty($saved['city']) ? $saved['city'] : (($saved['work_type'] ?? '') === 'remote' ? 'Remote' : 'India')) ?></span>
                        <span class="badge secondary nh-fs-11"><i class="fas fa-briefcase"></i> <?= e(ucfirst(str_replace('_', ' ', $saved['work_type']))) ?></span>
                        <?php if ($saved['salary_min'] || $saved['salary_max']): ?>
                            <span class="badge secondary nh-fs-11 nh-c-accent">
                                <i class="fas fa-money-bill-wave"></i> <?= e(formatSalaryRange($saved['salary_min'] !== null ? (float)$saved['salary_min'] : null, $saved['salary_max'] !== null ? (float)$saved['salary_max'] : null)) ?>
                            </span>
                        <?php endif; ?>
                        <?php $match = calculateJobMatchScore($saved['job_id'], null, false, $saved); ?>
                        <span class="badge" style="font-size:11px; font-weight:700; background:<?= $match['score'] >= 80 ? 'rgba(0,217,165,0.12)' : 'rgba(246,173,85,0.14)' ?>; color:<?= $match['score'] >= 80 ? '#047857' : '#92400E' ?>; border:1px solid <?= $match['score'] >= 80 ? 'rgba(4,120,87,0.28)' : 'rgba(146,64,14,0.28)' ?>"><i class="fas fa-circle-notch fa-spin-slow" style="font-size:9px; margin-right:2px"></i> <?= (int)$match['score'] ?>% Match</span>
                    </div>
                    
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-top:auto; padding-top:12px; border-top:1px solid rgba(255,255,255,0.05)">
                        <span class="nh-fs-11 nh-c-muted">Saved <?= timeAgo($saved['saved_at']) ?></span>
                        <?php if ($saved['job_status'] === 'active'): ?>
                            <a href="<?= e(jobUrl($saved)) ?>" class="btn btn-primary btn-sm">Apply Now <i class="fas fa-arrow-right"></i></a>
                        <?php else: ?>
                            <span class="badge error">No longer active</span>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        
        <!-- Modular Server-Side Pagination with Configurable Page Sizes -->
        <?= component('pagination', [
            'currentPage'    => $savedJobs['current_page'] ?? 1,
            'totalPages'     => $savedJobs['total_pages'] ?? 1,
            'totalRecords'   => $savedJobs['total'] ?? 0,
            'perPage'        => $perPage ?? ($savedJobs['per_page'] ?? 10),
            'perPageOptions' => [5, 10, 25, 50],
            'baseUrl'        => url('/seeker/saved-jobs'),
            'queryParams'    => $queryParams ?? ['per_page' => $perPage ?? 10]
        ]) ?>
    <?php endif; ?>
</div>

<script nonce="<?= cspNonce() ?>">
document.addEventListener('DOMContentLoaded', function() {
    const grid = document.getElementById('savedJobsGrid');
    if (grid) {
        // Event delegation for all unsave actions on the grid (single listener)
        grid.addEventListener('click', function(e) {
            const btn = e.target.closest('.btn-unsave-job');
            if (btn && btn.dataset.jobId) {
                e.preventDefault();
                unsaveJob(btn.dataset.jobId);
            }
        });
    }
});

async function unsaveJob(jobId) {
    const ok = await confirmModal({
        title: 'Remove Bookmark',
        message: 'Are you sure you want to remove this job from your saved bookmarks?',
        type: 'danger',
        confirmText: 'Remove'
    });
    if (!ok) return;
    
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    
    fetch('<?= url('/seeker/unsave-job/') ?>' + jobId, {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': token,
            'Content-Type': 'application/json'
        }
    })
    .then(response => response.json())
    .then(data => {
        if(data.success) {
            const card = document.getElementById('saved-card-' + jobId);
            if(card) {
                card.style.transition = 'opacity 0.25s ease, transform 0.25s ease';
                card.style.transform = 'scale(0.92)';
                card.style.opacity = '0';
                setTimeout(() => {
                    card.remove();
                    // Targeted DOM update: If on page 2+, go back to previous page; otherwise render empty state (A06-BUG-06)
                    const remainingCards = document.querySelectorAll('#savedJobsGrid .job-card');
                    if(remainingCards.length === 0) {
                        const params = new URLSearchParams(window.location.search);
                        const curPage = parseInt(params.get('page') || '1', 10);
                        if (curPage > 1) {
                            params.set('page', String(curPage - 1));
                            window.location.href = window.location.pathname + '?' + params.toString();
                            return;
                        }
                        const container = document.querySelector('.dashboard-card');
                        if (container) {
                            container.innerHTML = `
                                <div class="empty-state" style="padding:60px 20px; animation: fadeIn 0.3s ease;">
                                    <div class="empty-state-icon"><i class="far fa-heart"></i></div>
                                    <div class="empty-state-title">No saved jobs</div>
                                    <p class="empty-state-text">Explore jobs and bookmark the ones you're interested in for later.</p>
                                    <a href="<?= url('/jobs') ?>" class="btn btn-primary mt-2"><i class="fas fa-search"></i> Search Jobs</a>
                                </div>
                            `;
                        }
                    }
                    if (typeof showToast === 'function') {
                        showToast('Job removed from bookmarks.', 'info');
                    }
                }, 250);
            }
        } else {
            alert('Failed to remove bookmark. Please try again.');
        }
    })
    .catch(err => {
        console.error('Error unsaving job:', err);
        alert('An error occurred. Please try again.');
    });
}
window.unsaveJob = unsaveJob;
</script>
