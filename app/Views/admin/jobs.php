<?= component('dashboard-header', [
    'title'    => 'Job Moderation Queue',
    'subtitle' => 'Approve, reject, or feature jobs posted by recruiters on the platform.',
    'actions'  => [
        [
            'label' => 'Data Exchange (Import / Export)',
            'url'   => url('/admin/data-exchange'),
            'icon'  => 'fas fa-exchange-alt',
            'class' => 'btn btn-secondary',
        ],
        [
            'label' => 'Post New Job',
            'url'   => url('/admin/jobs/create'),
            'icon'  => 'fas fa-plus-circle',
            'class' => 'btn btn-primary',
            'style' => 'border-radius:30px; padding:10px 24px; font-size:14px; font-weight:600; white-space:nowrap;'
        ]
    ]
]) ?>

<!-- Status Filters -->
<div class="dashboard-card mb-3 nh-p-10-20">
    <div class="nh-d-flex nh-flex-wrap nh-gap-10 nh-ai-center">
        <span class="nh-fs-14 nh-c-muted nh-fw-600 nh-mr-10">Filter Status:</span>
        <a href="?status=" class="badge <?= empty($currentStatus) ? 'primary' : 'secondary' ?> nh-td-none">
            All Listings
        </a>
        <a href="?status=pending_review" class="badge <?= $currentStatus === 'pending_review' ? 'primary' : 'secondary' ?> nh-td-none">
            Pending Approval
        </a>
        <a href="?status=draft" class="badge <?= $currentStatus === 'draft' ? 'primary' : 'secondary' ?> nh-td-none">
            Drafts
        </a>
        <a href="?status=active" class="badge <?= $currentStatus === 'active' ? 'primary' : 'secondary' ?> nh-td-none">
            Active
        </a>
        <a href="?status=paused" class="badge <?= $currentStatus === 'paused' ? 'primary' : 'secondary' ?> nh-td-none">
            Paused
        </a>
        <a href="?status=rejected" class="badge <?= $currentStatus === 'rejected' ? 'primary' : 'secondary' ?> nh-td-none">
            Rejected
        </a>
        <a href="?status=expired" class="badge <?= $currentStatus === 'expired' ? 'primary' : 'secondary' ?> nh-td-none">
            Expired
        </a>
    </div>
</div>

<!-- Jobs Table -->
<div class="dashboard-card">
    <?php if (empty($jobs['data'])): ?>
        <?= component('empty-state', [
            'icon'    => 'fas fa-briefcase',
            'title'   => 'No job postings found',
            'message' => 'No jobs match the specified criteria.',
            'style'   => 'padding:60px 20px;'
        ]) ?>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-stacked nh-w-100 nh-b-collapse nh-ta-left">
                <thead>
                    <tr class="nh-bb-border nh-c-muted">
                        <th scope="col" class="nh-p-16">Job Details</th>
                        <th scope="col" class="nh-p-16">Recruiter / Company</th>
                        <th scope="col" class="nh-p-16">Date Posted</th>
                        <th scope="col" class="nh-p-16">Featured</th>
                        <th scope="col" class="nh-p-16">Status</th>
                        <th scope="col" class="nh-p-16 nh-ta-right">Actions</th>
                    </tr>
                </thead>
                <tbody id="adminJobsTbody">
                    <?php foreach ($jobs['data'] as $j): ?>
                        <tr id="admin-job-row-<?= (int)$j['id'] ?>" class="nh-bb-border nh-cur-pointer" data-csp-click="openJobRowUrl" data-csp-arg0-type="event" data-csp-arg1="<?= e(jobUrl($j)) ?>" title="View job: <?= e($j['title']) ?>">
                            <td class="nh-p-16" data-label="Job Details">
                                <div>
                                    <a href="<?= e(jobUrl($j)) ?>" target="_blank" class="nh-fw-600 nh-c-primary-l nh-td-none" data-stop-prop="1">
                                        <?= e($j['title']) ?>
                                    </a>
                                    <div class="nh-fs-12 nh-c-muted nh-mt-2">
                                        <?= e(ucfirst(str_replace('_', ' ', $j['job_type']))) ?> · <?= e(ucfirst($j['work_type'])) ?>
                                    </div>
                                </div>
                            </td>
                            <td class="nh-p-16" data-label="Recruiter / Company">
                                <div class="nh-fs-14">
                                    <strong><?= e($j['company_name'] ?? 'Unknown Company') ?></strong>
                                    <div class="nh-fs-11 nh-c-muted">By: <?= e($j['recruiter_name'] ?? 'Unknown') ?></div>
                                </div>
                            </td>
                            <td class="nh-p-16" data-label="Date Posted"><?= e(formatDate((string)$j['created_at'])) ?></td>
                            <td class="nh-p-16" data-label="Featured">
                                <?php if ($j['is_featured']): ?>
                                    <span class="nh-c-accent nh-fw-600"><i class="fas fa-star"></i> Featured</span>
                                <?php else: ?>
                                    <span class="nh-c-muted">No</span>
                                <?php endif; ?>
                            </td>
                            <td class="nh-p-16" data-label="Status">
                                <span class="badge job-status-badge <?= match($j['status']) {
                                    'active' => 'success',
                                    'pending_review' => 'warning',
                                    'draft', 'paused' => 'secondary',
                                    'expired' => 'warning',
                                    default => 'error'
                                } ?>">
                                    <?= e($j['status'] === 'pending_review' ? 'Pending Approval' : ucfirst($j['status'])) ?>
                                </span>
                            </td>
                            <td class="nh-p-16 nh-ta-right" data-label="Actions" data-stop-prop="1">
                                <div class="nh-d-iflex nh-gap-6 nh-ai-center">
                                    <!-- Approve / Reject for pending_review & draft -->
                                    <?php if (in_array($j['status'], ['pending_review', 'draft'], true)): ?>
                                        <form action="<?= e(url('/admin/jobs/approve/' . $j['id'])) ?>" method="POST" class="admin-job-ajax-action nh-m-0" data-job-id="<?= (int)$j['id'] ?>" data-next-status="active">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-primary btn-sm" title="Approve" aria-label="Approve"><i class="fas fa-check"></i></button>
                                        </form>
                                        <form action="<?= e(url('/admin/jobs/reject/' . $j['id'])) ?>" method="POST" class="admin-job-ajax-action nh-m-0" data-job-id="<?= (int)$j['id'] ?>" data-next-status="rejected" data-confirm="Reject this job listing?">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-danger btn-sm" title="Reject" aria-label="Reject"><i class="fas fa-times"></i></button>
                                        </form>
                                    <?php endif; ?>

                                    <!-- Feature Form (Active jobs only) -->
                                    <?php if ($j['status'] === 'active'): ?>
                                        <form action="<?= e(url('/admin/jobs/feature/' . $j['id'])) ?>" method="POST" class="nh-m-0">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-ghost btn-sm nh-c-accent nh-p-6" title="<?= $j['is_featured'] ? 'Unfeature' : 'Feature' ?>" aria-label="<?= $j['is_featured'] ? 'Unfeature Job' : 'Feature Job' ?>">
                                                <i class="fa<?= $j['is_featured'] ? 's' : 'r' ?> fa-star"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <!-- Publish/Unpublish toggle (Active / Paused only; pending jobs use Approve/Reject) -->
                                    <?php if (in_array($j['status'], ['active', 'paused'], true)): ?>
                                    <form action="<?= e(url('/admin/jobs/toggle-status/' . $j['id'])) ?>" method="POST" class="nh-m-0">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-ghost btn-sm nh-c-sec nh-p-6" title="<?= $j['status'] === 'active' ? 'Unpublish (Pause)' : 'Publish (Activate)' ?>" aria-label="<?= $j['status'] === 'active' ? 'Unpublish Job' : 'Publish Job' ?>">
                                            <i class="fas <?= $j['status'] === 'active' ? 'fa-eye-slash' : 'fa-paper-plane' ?>"></i>
                                        </button>
                                    </form>
                                    <?php endif; ?>

                                    <!-- Edit Button -->
                                     <button type="button" class="btn btn-ghost btn-sm nh-c-primary nh-p-6" data-csp-click="openEditJobModal" data-csp-arg0="<?= e(json_encode($j)) ?>" data-csp-arg0-type="json" title="Edit Job" aria-label="Edit Job">
                                        <i class="fas fa-edit"></i>
                                    </button>

                                    <!-- Delete Form -->
                                    <form action="<?= e(url('/admin/jobs/delete/' . $j['id'])) ?>" method="POST" class="nh-m-0" data-confirm="Are you sure you want to delete this job listing permanently?">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-ghost btn-sm nh-c-danger nh-p-6" title="Delete Job" aria-label="Delete Job">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Modular Server-Side Pagination with Configurable Page Sizes -->
        <?= component('pagination', [
            'currentPage'    => $jobs['current_page'] ?? 1,
            'totalPages'     => $jobs['total_pages'] ?? 1,
            'totalRecords'   => $jobs['total'] ?? 0,
            'perPage'        => $perPage ?? ($jobs['per_page'] ?? 25),
            'perPageOptions' => [10, 25, 50, 100],
            'baseUrl'        => url('/admin/jobs'),
            'queryParams'    => $queryParams ?? [
                'status'      => $currentStatus ?? '',
                'search'      => $search ?? '',
                'category_id' => $categoryId ?? '',
                'date_from'   => $dateFrom ?? '',
                'date_to'     => $dateTo ?? '',
                'per_page'    => $perPage ?? 25,
            ]
        ]) ?>
    <?php endif; ?>
</div>


<!-- Modal: Edit Job Listing -->
<div id="editJobModal" role="dialog" aria-modal="true" aria-labelledby="editJobModalTitle" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.6); backdrop-filter:blur(5px); z-index:9999; align-items:center; justify-content:center">
    <div class="nh-modal-panel nh-mw-650" style="background:var(--bg-secondary); border:1px solid var(--border-color); border-radius:16px; padding:24px; box-shadow:var(--shadow-lg);">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-12">
            <h3 id="editJobModalTitle" class="nh-ff-heading">Edit Job Listing</h3>
            <button type="button" data-csp-click="closeEditJobModal" class="nh-bg-none nh-b-none nh-c-muted nh-cur-pointer nh-fs-20 nh-modal-close-44" aria-label="Close"><i class="fas fa-times"></i></button>
        </div>
        <hr style="border:0; border-top:1px solid var(--border-color); margin-bottom:16px">
        
        <form id="editJobForm" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="expected_updated_at" id="editJobExpectedUpdatedAt" value="">
            
            <div class="form-group nh-mb-16">
                <label for="editJobTitle" class="form-label">Job Title</label>
                <input type="text" name="title" id="editJobTitle" class="form-control" required style="background-color:var(--bg-input); color:var(--text-primary); border:1px solid var(--border-color)">
            </div>
            
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:16px; margin-bottom:16px">
                <div class="form-group nh-mb-0">
                    <label for="editJobCategory" class="form-label">Category</label>
                    <select name="category_id" id="editJobCategory" class="form-control" style="background-color:var(--bg-input); color:var(--text-primary); border:1px solid var(--border-color)">
                        <option value="" class="nh-bg-sec nh-c-text">Select Category</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int)$cat['id'] ?>" class="nh-bg-sec nh-c-text"><?= e($cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group nh-mb-0">
                    <label for="editJobLocationText" class="form-label">Location</label>
                    <input type="text" name="location_text" id="editJobLocationText" class="form-control" placeholder="e.g. Pune, Maharashtra" style="background-color:var(--bg-input); color:var(--text-primary); border:1px solid var(--border-color)">
                </div>
                <div class="form-group nh-mb-0">
                    <label for="editJobApplyUrl" class="form-label">External Apply URL</label>
                    <input type="url" name="apply_url" id="editJobApplyUrl" class="form-control" placeholder="https://company.com/apply (leave empty for in-app apply)" style="background-color:var(--bg-input); color:var(--text-primary); border:1px solid var(--border-color)">
                </div>
            </div>
            
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:16px; margin-bottom:16px">
                <div class="form-group nh-mb-0">
                    <label for="editJobType" class="form-label">Job Type</label>
                    <select name="job_type" id="editJobType" class="form-control" style="background-color:var(--bg-input); color:var(--text-primary); border:1px solid var(--border-color)">
                        <option value="full_time" class="nh-bg-sec nh-c-text">Full Time</option>
                        <option value="part_time" class="nh-bg-sec nh-c-text">Part Time</option>
                        <option value="internship" class="nh-bg-sec nh-c-text">Internship</option>
                        <option value="contract" class="nh-bg-sec nh-c-text">Contract</option>
                        <option value="freelance" class="nh-bg-sec nh-c-text">Freelance</option>
                    </select>
                </div>
                <div class="form-group nh-mb-0">
                    <label for="editJobWorkType" class="form-label">Work Mode</label>
                    <select name="work_type" id="editJobWorkType" class="form-control" style="background-color:var(--bg-input); color:var(--text-primary); border:1px solid var(--border-color)">
                        <option value="onsite" class="nh-bg-sec nh-c-text">On-site</option>
                        <option value="remote" class="nh-bg-sec nh-c-text">Remote</option>
                        <option value="hybrid" class="nh-bg-sec nh-c-text">Hybrid</option>
                    </select>
                </div>
            </div>

            <?php $curSym = function_exists('currencySymbol') ? currencySymbol() : '₹'; $minSalFloor = max(0, (int)getSetting('min_job_salary', 10000)); ?>
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:16px; margin-bottom:16px">
                <div class="form-group nh-mb-0">
                    <label class="form-label">Salary Range (Monthly <?= e($curSym) ?>)</label>
                    <div class="nh-d-flex nh-gap-8 nh-ai-center">
                        <input type="number" step="500" min="<?= (int)$minSalFloor ?>" name="salary_min" id="editJobSalaryMin" placeholder="Min (<?= number_format($minSalFloor) ?>)" class="form-control" style="background-color:var(--bg-input); color:var(--text-primary); border:1px solid var(--border-color); margin-bottom:0">
                        <span class="nh-c-muted">to</span>
                        <input type="number" step="500" min="<?= (int)$minSalFloor ?>" name="salary_max" id="editJobSalaryMax" placeholder="Max" class="form-control" style="background-color:var(--bg-input); color:var(--text-primary); border:1px solid var(--border-color); margin-bottom:0">
                    </div>
                </div>
                <div class="form-group nh-mb-0">
                    <label class="form-label">Experience Required (Years)</label>
                    <div class="nh-d-flex nh-gap-8 nh-ai-center">
                        <input type="number" step="0.5" name="experience_min" id="editJobExpMin" placeholder="Min" class="form-control" style="background-color:var(--bg-input); color:var(--text-primary); border:1px solid var(--border-color); margin-bottom:0">
                        <span class="nh-c-muted">to</span>
                        <input type="number" step="0.5" name="experience_max" id="editJobExpMax" placeholder="Max" class="form-control" style="background-color:var(--bg-input); color:var(--text-primary); border:1px solid var(--border-color); margin-bottom:0">
                    </div>
                </div>
            </div>

            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:16px; margin-bottom:16px">
                <div class="form-group nh-mb-0">
                    <label for="editJobVacancies" class="form-label">Vacancies</label>
                    <input type="number" name="vacancies" id="editJobVacancies" class="form-control" min="1" style="background-color:var(--bg-input); color:var(--text-primary); border:1px solid var(--border-color)">
                </div>
                <div class="form-group nh-mb-0">
                    <label for="editJobDeadline" class="form-label">Deadline</label>
                    <input type="date" name="deadline" id="editJobDeadline" class="form-control" style="background-color:var(--bg-input); color:var(--text-primary); border:1px solid var(--border-color)">
                </div>
            </div>

            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:16px; margin-bottom:16px">
                <div class="form-group nh-mb-0">
                    <label for="editJobSkills" class="form-label">Required Skills (Comma separated)</label>
                    <input type="text" name="skills_required" id="editJobSkills" class="form-control" placeholder="e.g. PHP, Laravel, Javascript" style="background-color:var(--bg-input); color:var(--text-primary); border:1px solid var(--border-color)">
                </div>
                <div class="form-group nh-mb-0">
                    <label for="editJobQual" class="form-label">Required Qualification</label>
                    <select name="qualification" id="editJobQual" class="form-control" style="background-color:var(--bg-input); color:var(--text-primary); border:1px solid var(--border-color)">
                        <option value="">Select Education Qualification</option>
                        <?php foreach (getEducationList() as $eduKey => $eduLabel): ?>
                            <option value="<?= e($eduKey) ?>"><?= e($eduLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:16px; margin-bottom:16px">
                <div class="form-group nh-mb-0">
                    <label for="editJobStatus" class="form-label">Job Status</label>
                    <select name="status" id="editJobStatus" class="form-control" style="background-color:var(--bg-input); color:var(--text-primary); border:1px solid var(--border-color)">
                        <option value="active" class="nh-bg-sec nh-c-text">Active</option>
                        <option value="pending_review" class="nh-bg-sec nh-c-text">Pending Approval</option>
                        <option value="draft" class="nh-bg-sec nh-c-text">Draft</option>
                        <option value="paused" class="nh-bg-sec nh-c-text">Paused</option>
                        <option value="expired" class="nh-bg-sec nh-c-text">Expired</option>
                        <option value="rejected" class="nh-bg-sec nh-c-text">Rejected</option>
                        <option value="closed" class="nh-bg-sec nh-c-text">Closed</option>
                    </select>
                </div>
                <div class="form-group nh-mb-0 nh-d-flex nh-flex-col nh-jc-center">
                    <label class="form-label">Listing Badges</label>
                    <div class="nh-d-flex nh-gap-16">
                        <label class="nh-d-flex nh-ai-center nh-gap-6 nh-cur-pointer nh-fs-14">
                            <input type="checkbox" name="is_featured" id="editJobFeatured" value="1"> Featured
                        </label>
                        <label class="nh-d-flex nh-ai-center nh-gap-6 nh-cur-pointer nh-fs-14">
                            <input type="checkbox" name="is_urgent" id="editJobUrgent" value="1"> Urgent
                        </label>
                        <label class="nh-d-flex nh-ai-center nh-gap-6 nh-cur-pointer nh-fs-14">
                            <input type="checkbox" name="is_walk_in" id="editJobWalkIn" value="1"> Walk-in
                        </label>
                    </div>
                </div>
            </div>
            
            <div class="nh-d-flex nh-jc-end nh-gap-10 nh-mt-24">
                <button type="button" data-csp-click="closeEditJobModal" class="btn btn-secondary">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
function openEditJobModal(job) {
    document.getElementById('editJobForm').action = '<?= url('/admin/jobs/edit/') ?>' + job.id;
    var expJobEl = document.getElementById('editJobExpectedUpdatedAt');
    if (expJobEl) expJobEl.value = job.updated_at || '';
    document.getElementById('editJobTitle').value = job.title || '';
    document.getElementById('editJobCategory').value = job.category_id || '';
    document.getElementById('editJobLocationText').value = job.location_text || '';
    document.getElementById('editJobApplyUrl').value = job.apply_url || '';
    document.getElementById('editJobType').value = job.job_type || 'full_time';
    document.getElementById('editJobWorkType').value = job.work_type || 'onsite';
    document.getElementById('editJobSalaryMin').value = job.salary_min || '';
    document.getElementById('editJobSalaryMax').value = job.salary_max || '';
    document.getElementById('editJobExpMin').value = job.experience_min || '';
    document.getElementById('editJobExpMax').value = job.experience_max || '';
    document.getElementById('editJobVacancies').value = job.vacancies || 1;
    document.getElementById('editJobDeadline').value = job.deadline || '';
    document.getElementById('editJobStatus').value = job.status || 'draft';
    document.getElementById('editJobFeatured').checked = parseInt(job.is_featured) === 1;
    document.getElementById('editJobUrgent').checked = parseInt(job.is_urgent) === 1;
    document.getElementById('editJobWalkIn').checked = parseInt(job.is_walk_in) === 1;
    
    let skills = '';
    if (job.skills_required) {
        try {
            let parsed = JSON.parse(job.skills_required);
            if (Array.isArray(parsed)) {
                skills = parsed.join(', ');
            } else {
                skills = job.skills_required;
            }
        } catch(e) {
            skills = job.skills_required;
        }
    }
    document.getElementById('editJobSkills').value = skills;
    document.getElementById('editJobQual').value = job.qualification || '';
    
    document.getElementById('editJobModal').style.display = 'flex';
}

function closeEditJobModal() {
    document.getElementById('editJobModal').style.display = 'none';
}

(function initAdminJobsRealtime() {
    const tbody = document.getElementById('adminJobsTbody');
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, m => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;' }[m]));

    if (tbody) {
        tbody.addEventListener('submit', function(e) {
            const form = e.target.closest('.admin-job-ajax-action');
            if (!form) return;
            e.preventDefault();
            const jobId = form.dataset.jobId;
            const nextStatus = form.dataset.nextStatus;
            const btn = form.querySelector('button[type="submit"]');
            if (btn) btn.disabled = true;

            fetch(form.action, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: new FormData(form),
                credentials: 'same-origin'
            })
            .then(r => r.json())
            .then(res => {
                if (btn) btn.disabled = false;
                if (res && res.success) {
                    const row = document.getElementById('admin-job-row-' + jobId);
                    if (row) {
                        const badge = row.querySelector('.job-status-badge');
                        if (badge) {
                            badge.className = 'badge job-status-badge ' + (nextStatus === 'active' ? 'success' : 'error');
                            badge.textContent = nextStatus.charAt(0).toUpperCase() + nextStatus.slice(1);
                        }
                        row.querySelectorAll('.admin-job-ajax-action').forEach(f => f.remove());
                    }
                    if (typeof showToast === 'function') showToast(res.message || 'Job updated!', 'success');
                    if (window.NexHireRealtime) window.NexHireRealtime.notifyTabsSync();
                } else {
                    if (typeof showToast === 'function') showToast((res && res.message) || 'Action failed.', 'error');
                }
            })
            .catch(() => { if (btn) btn.disabled = false; });
        });
    }

    const onNewJob = (e) => {
        const j = e.detail;
        if (!j || !j.job_id || !tbody || document.getElementById('admin-job-row-' + j.job_id)) return;
        const badgeCls = j.status === 'active' ? 'success' : ((j.status === 'draft' || j.status === 'pending_review') ? 'warning' : 'secondary');
        const tr = document.createElement('tr');
        tr.id = 'admin-job-row-' + parseInt(j.job_id, 10);
        tr.className = 'live-card-highlight';
        tr.style.borderBottom = '1px solid var(--border-color)';
        tr.innerHTML = `
            <td style="padding:16px" data-label="Job Details"><strong style="color:var(--primary-light)">${esc(j.title)}</strong><div style="font-size:12px; color:var(--text-muted)">Just submitted</div></td>
            <td style="padding:16px" data-label="Recruiter / Company"><strong>${esc(j.company_name || 'Company')}</strong></td>
            <td style="padding:16px" data-label="Date Posted">Just now</td>
            <td style="padding:16px" data-label="Featured"><span style="color:var(--text-muted)">No</span></td>
            <td style="padding:16px" data-label="Status"><span class="badge job-status-badge ${badgeCls}">${esc(j.status_label || j.status || 'Draft')}</span></td>
            <td style="padding:16px; text-align:right" data-label="Actions"><button type="button" class="btn btn-ghost btn-sm" data-reload="1"><i class="fas fa-sync"></i> Review</button></td>
        `;
        tbody.insertBefore(tr, tbody.firstChild);
    };

    if (typeof window.registerTabListener === 'function') {
        window.registerTabListener(window, 'nexhire:new_job_posted', onNewJob);
    } else {
        window.addEventListener('nexhire:new_job_posted', onNewJob);
    }

    const editModal = document.getElementById('editJobModal');
    if (editModal && !editModal.dataset.modalBound) {
        editModal.dataset.modalBound = '1';
        editModal.addEventListener('click', function(ev) {
            if (ev.target === editModal) closeEditJobModal();
        });
    }
    const onEscEditModal = function(ev) {
        if (ev.key === 'Escape') closeEditJobModal();
    };
    if (typeof window.registerTabListener === 'function') {
        window.registerTabListener(document, 'keydown', onEscEditModal);
    } else {
        document.addEventListener('keydown', onEscEditModal);
    }
})();

function openJobRowUrl(evt, url) {
    if (evt && evt.target && evt.target.closest('[data-stop-prop="1"], a, button, form, input, select')) {
        return;
    }
    if (url) {
        window.open(url, '_blank', 'noopener');
    }
}

if (window.NexHireActions && typeof window.NexHireActions.register === 'function') {
    window.NexHireActions.register({
        openJobRowUrl: openJobRowUrl,
        openEditJobModal: openEditJobModal,
        closeEditJobModal: closeEditJobModal
    });
}
</script>
