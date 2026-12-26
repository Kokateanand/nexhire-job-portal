<div style="padding-top:calc(var(--header-height) + 40px)">
<div class="container">
    <!-- Header -->
    <div style="text-align:center; margin-bottom:45px" class="fade-in-up">
        <h1 style="font-family:var(--font-heading); font-size:2.6rem; margin-bottom:12px">🏢 Company Interview Questions Database</h1>
        <p class="nh-c-sec nh-fs-16 nh-mw-600 nh-mx-auto">Real interview questions and selection processes shared by candidates at India's top employers.</p>
    </div>

    <!-- Company Categories & Grid -->
    <div class="glass-card mb-4 fade-in-up nh-p-24">
        <h2 class="nh-ff-heading nh-fs-18 nh-mb-24"><i class="fas fa-th-large nh-c-primary"></i> Top Interview Preparation Directories</h2>

        <div class="nh-d-flex nh-flex-col nh-gap-24">
            <!-- IT Services -->
            <div>
                <h3 class="nh-ff-heading nh-fs-14 nh-c-muted nh-tt-upper nh-mb-12 nh-ls-05">💻 IT Services & Outsourcing</h3>
                <div class="nh-grid-fill-200 nh-gap-12">
                    <a href="<?= url('/interview-questions/company/tcs') ?>" class="company-prep-card">
                        <div class="c-logo">T</div>
                        <div>
                            <div class="c-name">TCS</div>
                            <div class="c-qcount">4 Questions</div>
                        </div>
                    </a>
                    <a href="<?= url('/interview-questions/company/infosys') ?>" class="company-prep-card">
                        <div class="c-logo">I</div>
                        <div>
                            <div class="c-name">Infosys</div>
                            <div class="c-qcount">1 Question</div>
                        </div>
                    </a>
                    <a href="<?= url('/interview-questions/company/wipro') ?>" class="company-prep-card">
                        <div class="c-logo">W</div>
                        <div>
                            <div class="c-name">Wipro</div>
                            <div class="c-qcount">Prep Guide</div>
                        </div>
                    </a>
                    <a href="<?= url('/interview-questions/company/capgemini') ?>" class="company-prep-card">
                        <div class="c-logo">C</div>
                        <div>
                            <div class="c-name">Capgemini</div>
                            <div class="c-qcount">Prep Guide</div>
                        </div>
                    </a>
                </div>
            </div>

            <!-- Big Tech -->
            <div>
                <h3 class="nh-ff-heading nh-fs-14 nh-c-muted nh-tt-upper nh-mb-12 nh-ls-05">🚀 Big Tech & Product Companies</h3>
                <div class="nh-grid-fill-200 nh-gap-12">
                    <a href="<?= url('/interview-questions/company/google') ?>" class="company-prep-card">
                        <div class="c-logo" style="background:#b91c1c">G</div>
                        <div>
                            <div class="c-name">Google</div>
                            <div class="c-qcount">3 Questions</div>
                        </div>
                    </a>
                    <a href="<?= url('/interview-questions/company/microsoft') ?>" class="company-prep-card">
                        <div class="c-logo" style="background:#0369a1">M</div>
                        <div>
                            <div class="c-name">Microsoft</div>
                            <div class="c-qcount">2 Questions</div>
                        </div>
                    </a>
                    <a href="<?= url('/interview-questions/company/amazon') ?>" class="company-prep-card">
                        <div class="c-logo" style="background:#b45309">A</div>
                        <div>
                            <div class="c-name">Amazon</div>
                            <div class="c-qcount">2 Questions</div>
                        </div>
                    </a>
                </div>
            </div>

            <!-- Consulting & Fintech -->
            <div>
                <h3 class="nh-ff-heading nh-fs-14 nh-c-muted nh-tt-upper nh-mb-12 nh-ls-05">🏦 Consulting & Fintech</h3>
                <div class="nh-grid-fill-200 nh-gap-12">
                    <a href="<?= url('/interview-questions/company/mckinsey') ?>" class="company-prep-card">
                        <div class="c-logo" style="background:#005c8d">Mc</div>
                        <div>
                            <div class="c-name">McKinsey</div>
                            <div class="c-qcount">Prep Guide</div>
                        </div>
                    </a>
                    <a href="<?= url('/interview-questions/company/pwc') ?>" class="company-prep-card">
                        <div class="c-logo" style="background:#c2410c">P</div>
                        <div>
                            <div class="c-name">PwC</div>
                            <div class="c-qcount">Prep Guide</div>
                        </div>
                    </a>
                    <a href="<?= url('/interview-questions/company/paytm') ?>" class="company-prep-card">
                        <div class="c-logo" style="background:#0369a1">Py</div>
                        <div>
                            <div class="c-name">Paytm</div>
                            <div class="c-qcount">Prep Guide</div>
                        </div>
                    </a>
                    <a href="<?= url('/interview-questions/company/phonepe') ?>" class="company-prep-card">
                        <div class="c-logo" style="background:#5f259f">Ph</div>
                        <div>
                            <div class="c-name">PhonePe</div>
                            <div class="c-qcount">Prep Guide</div>
                        </div>
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Questions & Submission Feed Split -->
    <div class="grid responsive-split-sidebar nh-split-left-280 nh-gap-30">
        <!-- Sidebar Filters -->
        <aside>
            <div class="glass-card" style="padding:20px; position:sticky; top:calc(var(--header-height) + 20px)">
                <h2 class="nh-mb-16 nh-fs-16"><i class="fas fa-filter"></i> Search Feed</h2>
                <form method="GET" action="<?= url('/interview-questions') ?>">
                    <div class="form-group">
                        <label for="iq-company" class="nh-fs-12">Company</label>
                        <input type="text" id="iq-company" name="company" class="form-control nh-fs-13" value="<?= e($company) ?>" placeholder="e.g. TCS, Google">
                    </div>
                    <div class="form-group">
                        <label for="iq-role" class="nh-fs-12">Role</label>
                        <input type="text" id="iq-role" name="role" class="form-control nh-fs-13" value="<?= e($role) ?>" placeholder="e.g. Software Engineer">
                    </div>
                    <div class="form-group">
                        <label for="iq-type" class="nh-fs-12">Type</label>
                        <select id="iq-type" name="type" aria-label="Question type" class="form-control nh-fs-13">
                            <option value="">All Types</option>
                            <option value="technical" <?= $type==='technical'?'selected':'' ?>>Technical</option>
                            <option value="hr" <?= $type==='hr'?'selected':'' ?>>HR</option>
                            <option value="behavioral" <?= $type==='behavioral'?'selected':'' ?>>Behavioral</option>
                            <option value="aptitude" <?= $type==='aptitude'?'selected':'' ?>>Aptitude</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="iq-difficulty" class="nh-fs-12">Difficulty</label>
                        <select id="iq-difficulty" name="difficulty" aria-label="Difficulty level" class="form-control nh-fs-13">
                            <option value="">All</option>
                            <option value="easy" <?= $difficulty==='easy'?'selected':'' ?>>Easy</option>
                            <option value="medium" <?= $difficulty==='medium'?'selected':'' ?>>Medium</option>
                            <option value="hard" <?= $difficulty==='hard'?'selected':'' ?>>Hard</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block btn-sm">Filter Questions</button>
                </form>
            </div>
        </aside>

        <!-- Feed Content -->
        <div>
            <!-- Share Question -->
            <?php if (Session::isLoggedIn()): ?>
            <div class="glass-card mb-4 nh-p-20">
                <h2 class="nh-mb-14 nh-fs-15"><i class="fas fa-plus-circle nh-c-accent"></i> Share Your Interview Experience</h2>
                <form method="POST" action="<?= url('/interview-questions/submit') ?>">
                    <?= csrf_field() ?>
                    <div class="grid grid-2 gap-2">
                        <div class="form-group">
                            <input type="text" name="company_name" aria-label="Company name" class="form-control nh-fs-13" placeholder="Company name (e.g. Wipro)" required>
                        </div>
                        <div class="form-group">
                            <input type="text" name="role_title" aria-label="Role title" class="form-control nh-fs-13" placeholder="Role (e.g. Software Engineer)" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <textarea name="question" aria-label="Interview question asked" class="form-control" style="height:60px; font-size:13px" placeholder="What question were you asked?" required></textarea>
                    </div>
                    <div class="form-group">
                        <textarea name="answer_hint" aria-label="Answer or solution hint" class="form-control" style="height:50px; font-size:13px" placeholder="Answer or solution hint (optional)"></textarea>
                    </div>
                    <div class="nh-d-flex nh-gap-10 nh-flex-wrap">
                        <select name="question_type" aria-label="Question category" class="form-control nh-maxw-130 nh-w-auto nh-fs-12">
                            <option value="technical">Technical</option>
                            <option value="hr">HR</option>
                            <option value="behavioral">Behavioral</option>
                            <option value="aptitude">Aptitude</option>
                        </select>
                        <select name="difficulty" aria-label="Difficulty level" class="form-control nh-maxw-110 nh-w-auto nh-fs-12">
                            <option value="easy">Easy</option>
                            <option value="medium" selected>Medium</option>
                            <option value="hard">Hard</option>
                        </select>
                        <button type="submit" class="btn btn-primary btn-sm nh-flex-1"><i class="fas fa-paper-plane"></i> Post Question</button>
                    </div>
                </form>
            </div>
            <?php endif; ?>

            <!-- Feed Header -->
            <p class="nh-fs-14 nh-c-muted nh-mb-16">Showing <strong><?= (int)$total ?></strong> crowdsourced questions:</p>

            <!-- Questions list -->
            <?php foreach ($questions as $q): ?>
            <div class="glass-card fade-in-up nh-p-20 nh-mb-12">
                <div class="nh-d-flex nh-gap-10 nh-mb-8 nh-flex-wrap nh-ai-center">
                    <span class="badge-status info nh-fs-10"><?= e(ucfirst($q['question_type'])) ?></span>
                    <span class="badge-status <?= $q['difficulty']==='easy'?'success':($q['difficulty']==='hard'?'danger':'warning') ?> nh-fs-10"><?= e(ucfirst($q['difficulty'])) ?></span>
                    <?php if ($q['company_name'] ?? $q['company_name_text']): ?>
                    <span class="nh-fs-12 nh-c-primary nh-fw-700">
                        <i class="fas fa-building"></i> <?= e($q['company_name'] ?? $q['company_name_text']) ?>
                    </span>
                    <?php endif; ?>
                    <span class="nh-fs-11 nh-c-muted"><i class="fas fa-briefcase"></i> <?= e($q['role_title']) ?></span>
                </div>
                
                <p class="nh-fs-15 nh-fw-600 nh-c-text nh-mb-8 nh-lh-15"><?= e($q['question']) ?></p>
                
                <?php if ($q['answer_hint']): ?>
                <details class="nh-mb-10">
                    <summary class="nh-fs-13 nh-c-accent nh-cur-pointer nh-fw-600">💡 Show Answer / Explanatory Hint</summary>
                    <div style="font-size:13px; color:var(--text-secondary); margin-top:6px; padding:12px; background:var(--bg-secondary); border:1px solid var(--border-color); border-radius:8px; white-space:pre-wrap; line-height:1.6"><?= e($q['answer_hint']) ?></div>
                </details>
                <?php endif; ?>
                
                <div style="display:flex; justify-content:space-between; font-size:12px; color:var(--text-muted); border-top:1px solid rgba(255,255,255,0.02); padding-top:10px">
                    <?php $isUpvoted = in_array($q['id'], $myUpvotes ?? []); ?>
                    <span><button type="button" data-csp-click="upvoteQuestion" data-csp-arg0="<?= (int)$q['id'] ?>" data-csp-arg0-type="number" data-csp-arg1-type="this" class="btn-ghost upvote-btn" style="color:<?= $isUpvoted ? 'var(--accent)' : 'var(--text-muted)' ?>; cursor:pointer; border:none; background:none"><i class="<?= $isUpvoted ? 'fas' : 'far' ?> fa-thumbs-up"></i> <span class="vote-count"><?= (int)$q['upvotes'] ?></span> Upvotes</button></span>
                    <span>By <?= e($q['submitter_name'] ?? 'Anonymous') ?> · <?= timeAgo($q['created_at']) ?></span>
                </div>
            </div>
            <?php endforeach; ?>

            <?php if (empty($questions)): ?>
            <div class="glass-card text-center" style="padding:50px; color:var(--text-muted)">
                <i class="far fa-question-circle" style="font-size:3rem; color:var(--border-color); margin-bottom:15px; display:block"></i>
                <?php if (!empty($totalPages) && (int)($currentPage ?? 1) > (int)$totalPages): ?>
                    <p>Page <?= (int)$currentPage ?> is beyond the <?= (int)$totalPages ?> available page(s).</p>
                    <a href="?<?= e(http_build_query(['page' => 1, 'company' => $company, 'role' => $role, 'type' => $type, 'difficulty' => $difficulty])) ?>" class="btn btn-primary btn-sm mt-2">Back to Page 1</a>
                <?php else: ?>
                    <p>No query matching interview questions in our database yet. Be the first to share one!</p>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
            <div class="nh-d-flex nh-gap-8 nh-jc-center nh-mt-24">
                <?php for ($i = 1; $i <= min($totalPages, 10); $i++): ?>
                <a href="?page=<?= (int)$i ?>&company=<?= urlencode($company) ?>&role=<?= urlencode($role) ?>&type=<?= urlencode($type) ?>&difficulty=<?= urlencode($difficulty) ?>" class="btn <?= $i === $currentPage ? 'btn-primary' : 'btn-ghost' ?> btn-sm"><?= (int)$i ?></a>
                <?php endfor; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
</div>
<div style="height:60px"></div>

<link rel="stylesheet" href="<?= asset('css/pages-interview-questions.css') ?>">

<script nonce="<?= cspNonce() ?>">
function upvoteQuestion(id, btn) {
    if (typeof window.isLoggedIn !== 'undefined' && !window.isLoggedIn) {
        if (typeof window.showAuthPromptModal === 'function') {
            window.showAuthPromptModal(
                'Sign In to Upvote',
                'Sign in or create a free account to vote on crowdsourced interview questions and help other job seekers find the best answers.'
            );
        } else {
            window.location.href = '<?= url("/login") ?>';
        }
        return;
    }

    fetch('<?= url('/interview-questions/upvote/') ?>' + id, {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': '<?= csrf_token() ?>'
        }
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            const countEl = btn.querySelector('.vote-count');
            if (data.upvotes !== undefined) {
                countEl.textContent = data.upvotes;
            }
            const icon = btn.querySelector('i');
            if (data.upvoted) {
                btn.style.color = 'var(--accent)';
                if (icon) icon.className = 'fas fa-thumbs-up';
            } else {
                btn.style.color = 'var(--text-muted)';
                if (icon) icon.className = 'far fa-thumbs-up';
            }
            if (data.message && typeof showToast === 'function') {
                showToast(data.message, data.upvoted ? 'success' : 'info');
            }
        } else {
            alert(data.error || 'Failed to upvote.');
        }
    })
    .catch(() => {
        alert('Network request failed. Please check connection.');
    });
}
if (window.NexHireActions) {
    window.NexHireActions.register({ upvoteQuestion: upvoteQuestion });
}
</script>
