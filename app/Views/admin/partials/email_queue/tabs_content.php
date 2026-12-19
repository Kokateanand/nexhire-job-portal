    <!-- ============================================
         1. DASHBOARD TAB
         ============================================ -->
    <?php if ($activeTab === 'dashboard'): ?>
        <!-- Modern 6-Column KPI Grid -->
        <div class="suite-stats-grid">
            <!-- 1. Active Contacts -->
            <div class="suite-kpi-card theme-primary">
                <div class="kpi-card-top">
                    <div class="kpi-icon-pill">
                        <i class="fas fa-users"></i>
                    </div>
                    <span class="kpi-status-tag"><i class="fas fa-circle live-dot"></i> Live Pool</span>
                </div>
                <div class="kpi-card-body">
                    <div class="kpi-number"><?= number_format($stats['contacts'] ?? 0) ?></div>
                    <div class="kpi-label">Active Contacts</div>
                </div>
                <div class="kpi-card-footer">
                    <span>Verified Subscribers</span>
                    <i class="fas fa-arrow-right kpi-arrow"></i>
                </div>
            </div>

            <!-- 2. Campaigns -->
            <div class="suite-kpi-card theme-accent">
                <div class="kpi-card-top">
                    <div class="kpi-icon-pill">
                        <i class="fas fa-bullhorn"></i>
                    </div>
                    <span class="kpi-status-tag">Broadcasts</span>
                </div>
                <div class="kpi-card-body">
                    <div class="kpi-number"><?= number_format($stats['campaigns'] ?? 0) ?></div>
                    <div class="kpi-label">Email Campaigns</div>
                </div>
                <div class="kpi-card-footer">
                    <span>All-Time Broadcasts</span>
                    <i class="fas fa-arrow-right kpi-arrow"></i>
                </div>
            </div>

            <!-- 3. Emails Sent -->
            <div class="suite-kpi-card theme-success">
                <div class="kpi-card-top">
                    <div class="kpi-icon-pill">
                        <i class="fas fa-paper-plane"></i>
                    </div>
                    <span class="kpi-status-tag"><i class="fas fa-check"></i> Sent</span>
                </div>
                <div class="kpi-card-body">
                    <div class="kpi-number"><?= number_format($stats['emails_sent'] ?? 0) ?></div>
                    <div class="kpi-label">Emails Delivered</div>
                </div>
                <div class="kpi-card-footer">
                    <span>Verified Deliveries</span>
                    <i class="fas fa-arrow-right kpi-arrow"></i>
                </div>
            </div>

            <!-- 4. Subscriber Segments -->
            <div class="suite-kpi-card theme-warning">
                <div class="kpi-card-top">
                    <div class="kpi-icon-pill">
                        <i class="fas fa-tags"></i>
                    </div>
                    <span class="kpi-status-tag">Segments</span>
                </div>
                <div class="kpi-card-body">
                    <div class="kpi-number"><?= number_format($stats['tags'] ?? 0) ?></div>
                    <div class="kpi-label">User Roles Filter</div>
                </div>
                <div class="kpi-card-footer">
                    <span>Role-Based Targeting</span>
                    <i class="fas fa-arrow-right kpi-arrow"></i>
                </div>
            </div>

            <!-- 5. Email Templates -->
            <div class="suite-kpi-card theme-purple">
                <div class="kpi-card-top">
                    <div class="kpi-icon-pill">
                        <i class="fas fa-file-invoice"></i>
                    </div>
                    <span class="kpi-status-tag">Dynamic</span>
                </div>
                <div class="kpi-card-body">
                    <div class="kpi-number"><?= number_format($stats['templates'] ?? 0) ?></div>
                    <div class="kpi-label">Email Templates</div>
                </div>
                <div class="kpi-card-footer">
                    <span>WYSIWYG & HTML</span>
                    <i class="fas fa-arrow-right kpi-arrow"></i>
                </div>
            </div>

            <!-- 6. Active Automations -->
            <div class="suite-kpi-card theme-info">
                <div class="kpi-card-top">
                    <div class="kpi-icon-pill">
                        <i class="fas fa-robot"></i>
                    </div>
                    <span class="kpi-status-tag"><i class="fas fa-sync-alt fa-spin"></i> Triggered</span>
                </div>
                <div class="kpi-card-body">
                    <div class="kpi-number"><?= number_format($stats['automations'] ?? 0) ?></div>
                    <div class="kpi-label">Active Automations</div>
                </div>
                <div class="kpi-card-footer">
                    <span>Event Sequences</span>
                    <i class="fas fa-arrow-right kpi-arrow"></i>
                </div>
            </div>
        </div>

        <!-- Analytics & Integration Row -->
        <div class="suite-analytics-row">
            <!-- Left Side: Analytics Chart -->
            <div class="suite-card-box chart-main-card">
                <div class="chart-header-flex">
                    <div>
                        <h3 class="chart-title">
                            <i class="fas fa-chart-area icon-primary"></i> Subscribers & Dispatch Trajectory
                        </h3>
                        <p class="chart-subtitle">7-day live email delivery and failure volume from <code>email_queue</code> telemetry.</p>
                    </div>
                    <div class="chart-legend-box">
                        <span class="legend-badge badge-primary"><span class="legend-dot dot-primary"></span> Sent Emails</span>
                        <span class="legend-badge badge-accent"><span class="legend-dot dot-accent"></span> Failed / Undelivered</span>
                    </div>
                </div>
                <div class="chart-canvas-container">
                    <canvas id="growthChart"></canvas>
                </div>
            </div>

            <!-- Right Side: Integrations and Quick Links -->
            <div class="suite-side-stack">
                <!-- FluentSMTP Driver Status Card -->
                <?php $smtpReady = Mailer::isSmtpConfigured(); ?>
                <div class="suite-card-box smtp-driver-card">
                    <div class="smtp-header-row">
                        <div class="smtp-icon-box">
                            <i class="fas fa-server"></i>
                        </div>
                        <div>
                            <?php if ($smtpReady): ?>
                                <div class="smtp-status-badge"><i class="fas fa-shield-alt"></i> SMTP Driver Active</div>
                            <?php else: ?>
                                <div class="smtp-status-badge" style="background:rgba(217,119,6,0.12); color:#b45309; border-color:rgba(217,119,6,0.3);"><i class="fas fa-exclamation-triangle"></i> SMTP Not Configured</div>
                            <?php endif; ?>
                            <h4 class="smtp-title">SMTP Routing Engine</h4>
                        </div>
                    </div>
                    <p class="smtp-desc">
                        High-deliverability SMTP gateway with automatic bounce suppression, SPF/DKIM verification, and TLS authentication. Configure your Hostinger or Gmail SMTP relay below.
                    </p>
                    <a href="<?= url('/admin/customization?tab=gateways') ?>" class="btn-smtp-action">
                        <i class="fas fa-cog"></i> <span>Configure SMTP Gateway</span> <i class="fas fa-arrow-right"></i>
                    </a>
                </div>

                <!-- Quick Workflow Shortcuts -->
                <div class="suite-card-box quick-shortcuts-card">
                    <h4 class="shortcuts-heading">
                        <i class="fas fa-bolt icon-accent"></i> Quick Workflow Shortcuts
                    </h4>
                    <div class="shortcuts-list">
                        <a href="?tab=campaigns" class="shortcut-item">
                            <div class="shortcut-icon-circle icon-blue">
                                <i class="fas fa-envelope-open-text"></i>
                            </div>
                            <div class="shortcut-text-wrap">
                                <span class="shortcut-title">Broadcast Campaigns</span>
                                <span class="shortcut-desc">Manage scheduled newsletters</span>
                            </div>
                            <i class="fas fa-chevron-right shortcut-chevron"></i>
                        </a>
                        <a href="?tab=automations" class="shortcut-item">
                            <div class="shortcut-icon-circle icon-purple">
                                <i class="fas fa-clock"></i>
                            </div>
                            <div class="shortcut-text-wrap">
                                <span class="shortcut-title">Recurring Sequences</span>
                                <span class="shortcut-desc">Drip campaigns & onboarding</span>
                            </div>
                            <i class="fas fa-chevron-right shortcut-chevron"></i>
                        </a>
                        <a href="?tab=templates" class="shortcut-item">
                            <div class="shortcut-icon-circle icon-teal">
                                <i class="fas fa-file-code"></i>
                            </div>
                            <div class="shortcut-text-wrap">
                                <span class="shortcut-title">Layout Templates</span>
                                <span class="shortcut-desc">Dynamic responsive email designs</span>
                            </div>
                            <i class="fas fa-chevron-right shortcut-chevron"></i>
                        </a>
                        <a href="?tab=queue" class="shortcut-item">
                            <div class="shortcut-icon-circle icon-amber">
                                <i class="fas fa-history"></i>
                            </div>
                            <div class="shortcut-text-wrap">
                                <span class="shortcut-title">Delivery Telemetry</span>
                                <span class="shortcut-desc">Inspect real-time queue logs</span>
                            </div>
                            <i class="fas fa-chevron-right shortcut-chevron"></i>
                        </a>
                    </div>
                </div>
            </div>
        </div>

    <!-- ============================================
         2. CAMPAIGNS TAB
         ============================================ -->
    <?php elseif ($activeTab === 'campaigns'): ?>
        <div class="suite-card-box" style="padding: 24px; margin-bottom: 30px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 22px; flex-wrap: wrap; gap: 15px;">
                <div>
                    <h3 style="font-family: var(--font-heading); font-size: 1.25rem; font-weight: 700; color: var(--text-primary); display: flex; align-items: center; gap: 10px;">
                        <i class="fas fa-bullhorn nh-c-primary"></i> Broadcast Campaigns
                    </h3>
                    <p class="nh-fs-13 nh-c-sec nh-mt-3">Launch announcements, candidate digests, and subscriber newsletters.</p>
                </div>
                <button type="button" class="btn btn-primary" data-csp-click="openModal" data-csp-arg0="campaignModal" style="border-radius: 10px; font-weight: 600; display: inline-flex; align-items: center; gap: 8px; box-shadow: 0 4px 14px rgba(108, 99, 255, 0.3);">
                    <i class="fas fa-plus"></i> Create New Campaign
                </button>
            </div>

            <!-- Table -->
            <div class="nh-ovx-auto nh-br-12 nh-b-border">
                <table class="premium-table">
                    <thead>
                        <tr>
                            <th scope="col">Campaign Title</th>
                            <th scope="col">Target Segment</th>
                            <th scope="col">Status</th>
                            <th scope="col">Created At</th>
                            <th scope="col">Broadcast Metrics</th>
                            <th scope="col">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($campaigns as $c): ?>
                            <tr>
                                <td>
                                    <div class="nh-fw-700 nh-c-text nh-fs-14"><?= e($c['title']) ?></div>
                                    <div class="nh-fs-12 nh-c-muted nh-mt-2">Subject: <?= e($c['subject']) ?></div>
                                </td>
                                <td>
                                    <span class="badge-tag"><?= e(strtoupper(e($c['target_role']))) ?></span>
                                </td>
                                <td>
                                    <?php if ($c['status'] === 'sent'): ?>
                                        <span class="badge-status success"><i class="fas fa-check-circle"></i> Sent</span>
                                    <?php elseif ($c['status'] === 'scheduled'): ?>
                                        <span class="badge-status warning"><i class="fas fa-clock"></i> Scheduled (<?= e($c['scheduled_at']) ?>)</span>
                                    <?php else: ?>
                                        <span class="badge-status info"><i class="fas fa-file-alt"></i> Draft</span>
                                    <?php endif; ?>
                                </td>
                                <td class="nh-c-sec nh-fs-13">
                                    <?= e(formatDateTime((string)$c['created_at'])) ?>
                                </td>
                                <td>
                                    <?php if ($c['status'] === 'sent'): ?>
                                        <div class="nh-fs-12 nh-c-sec">Recipients: <strong><?= (int)$c['recipients_count'] ?></strong></div>
                                        <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mt-4">
                                            <div style="flex:1; height: 6px; background: rgba(0,0,0,0.05); border-radius: 3px; overflow:hidden">
                                                <div style="width:<?= (float)$c['open_rate'] ?>%; height: 100%; background: var(--accent); border-radius: 3px;"></div>
                                            </div>
                                            <span style="font-size: 11px; font-weight: 700; color: #065f46"><?= (float)$c['open_rate'] ?>% Open</span>
                                        </div>
                                    <?php else: ?>
                                        <span class="nh-c-muted nh-fs-12">Pending dispatch</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="nh-d-flex nh-gap-6">
                                        <?php if ($c['status'] !== 'sent'): ?>
                                            <form method="POST" action="<?= e(url('/admin/email-campaigns/toggle-status/' . $c['id'])) ?>" class="nh-d-inline">
                                                <?= csrf_field() ?>
                                                <button type="submit" class="btn btn-ghost btn-sm" title="Toggle Scheduled / Draft" aria-label="Toggle Scheduled / Draft">
                                                    <i class="fas fa-sync-alt"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <form method="POST" action="<?= e(url('/admin/email-campaigns/delete/' . $c['id'])) ?>" class="nh-d-inline" data-confirm="Delete this campaign?">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-ghost btn-sm text-danger" title="Delete" aria-label="Delete">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($campaigns)): ?>
                            <tr><td colspan="6" style="text-align:center; padding: 40px; color: var(--text-muted);"><i class="fas fa-mail-bulk" style="font-size: 28px; margin-bottom: 12px; display: block; opacity: 0.4;"></i> No campaigns configured yet. Click "Create New Campaign" to broadcast.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    <!-- ============================================
         3. TEMPLATES TAB (PRO EMAIL DESIGNER)
         ============================================ -->
    <?php elseif ($activeTab === 'templates'): ?>
        <div class="templates-workspace">
            <!-- Left Templates Sidebar -->
            <div class="suite-card-box tpl-sidebar-box">
                <div class="tpl-sidebar-header">
                    <div>
                        <h4 class="tpl-sidebar-title"><i class="fas fa-layer-group nh-c-primary nh-mr-6"></i> Layouts Library</h4>
                        <span class="tpl-count-tag" id="templateCountBadge"><?= count($templates) ?> templates active</span>
                    </div>
                    <button type="button" class="btn btn-primary btn-sm nh-p-5-12 nh-br-8 nh-fs-11 nh-fw-700" data-csp-click="openModal" data-csp-arg0="templateModal">
                        <i class="fas fa-plus"></i> New
                    </button>
                </div>

                <!-- Template Search Bar -->
                <div class="tpl-search-wrap">
                    <i class="fas fa-search tpl-search-icon"></i>
                    <label for="tplSearchInput" class="sr-only">Search email templates</label>
                    <input type="text" id="tplSearchInput" class="tpl-search-field" placeholder="Search templates..." data-csp-input="filterTemplates">
                </div>

                <!-- Template Category Pills -->
                <div class="tpl-filter-pills">
                    <button type="button" class="tpl-filter-pill active" data-csp-click="setCategoryFilter" data-csp-arg0="all" data-csp-arg1-type="this">All</button>
                    <button type="button" class="tpl-filter-pill" data-csp-click="setCategoryFilter" data-csp-arg0="auth" data-csp-arg1-type="this">Auth</button>
                    <button type="button" class="tpl-filter-pill" data-csp-click="setCategoryFilter" data-csp-arg0="apply" data-csp-arg1-type="this">Applications</button>
                    <button type="button" class="tpl-filter-pill" data-csp-click="setCategoryFilter" data-csp-arg0="alert" data-csp-arg1-type="this">Alerts</button>
                </div>

                <!-- Scrollable Templates List -->
                <div class="template-list-scrollable" id="templatesListContainer" tabindex="0">
                    <?php foreach ($templates as $idx => $t): 
                        $key = $t['template_key'] ?? $t['slug'];
                        $category = 'system';
                        $badgeClass = 'cat-system';
                        $catLabel = 'SYSTEM';
                        $iconClass = 'fa-envelope';

                        if (stripos($key, 'otp') !== false || stripos($key, 'password') !== false || stripos($key, 'welcome') !== false) {
                            $category = 'auth';
                            $badgeClass = 'cat-auth';
                            $catLabel = 'AUTH';
                            $iconClass = 'fa-shield-alt';
                        } elseif (stripos($key, 'application') !== false) {
                            $category = 'apply';
                            $badgeClass = 'cat-apply';
                            $catLabel = 'APPLY';
                            $iconClass = 'fa-file-invoice';
                        } elseif (stripos($key, 'interview') !== false) {
                            $category = 'apply';
                            $badgeClass = 'cat-interview';
                            $catLabel = 'INTERVIEW';
                            $iconClass = 'fa-calendar-check';
                        } elseif (stripos($key, 'alert') !== false) {
                            $category = 'alert';
                            $badgeClass = 'cat-alert';
                            $catLabel = 'ALERT';
                            $iconClass = 'fa-bell';
                        }
                    ?>
                        <div class="template-sidebar-item" id="sidebar-item-<?= (int)$t['id'] ?>" 
                             data-id="<?= (int)$t['id'] ?>"
                             data-name="<?= e(strtolower(e($t['name']))) ?>"
                             data-key="<?= e(strtolower(e($key))) ?>"
                             data-category="<?= e($category) ?>"
                             data-csp-click="selectTemplateById" data-csp-arg0="<?= (int)$t['id'] ?>" data-csp-arg0-type="number">
                            <div class="tpl-item-top">
                                <span class="tpl-cat-badge <?= e($badgeClass) ?>"><?= e($catLabel) ?></span>
                                <span class="tpl-active-indicator <?= ($t['is_active'] ?? 1) ? 'status-live' : 'status-draft' ?>">
                                    <?= ($t['is_active'] ?? 1) ? '● Live' : 'Draft' ?>
                                </span>
                            </div>
                            <div class="tpl-item-name">
                                <i class="fas <?= e($iconClass) ?> tpl-name-icon"></i> <?= e($t['name']) ?>
                            </div>
                            <div class="tpl-item-key"><code>{{<?= e($key) ?>}}</code></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Right Workspace: Full Editor & Live Preview -->
            <div class="suite-card-box tpl-main-workspace" id="editorContainer">
                <!-- Empty Placeholder State -->
                <div id="noSelectionState" class="tpl-empty-placeholder">
                    <div class="empty-icon-circle">
                        <i class="fas fa-wand-magic-sparkles"></i>
                    </div>
                    <h3 class="nh-fw-800 nh-mb-6 nh-c-text">Email Template Studio</h3>
                    <p class="nh-maxw-420" style="font-size: 13.5px; color: var(--text-secondary); text-align: center; line-height: 1.6">
                        Select an email layout from the left library to visually customize its body, edit subject headers, test placeholder tags, or simulate client rendering.
                    </p>
                </div>

                <!-- Template Edit Workspace Form -->
                <form id="templateEditForm" method="POST" style="display: none; flex: 1; flex-direction: column;" action="">
                    <?= csrf_field() ?>
                    
                    <!-- Workspace Header Bar -->
                    <div class="workspace-top-bar">
                        <div class="workspace-title-info">
                            <div class="nh-d-flex nh-ai-center nh-gap-10">
                                <h3 id="workspaceTemplateName" class="workspace-main-title"></h3>
                                <span id="workspaceTemplateKey" class="workspace-key-pill"></span>
                            </div>
                            <p style="font-size: 12px; color: var(--text-muted); margin: 3px 0 0 0;">Production layout dispatcher template</p>
                        </div>
                        <div class="workspace-actions">
                            <button type="button" class="btn btn-ghost btn-sm nh-br-8 nh-fw-600 nh-d-iflex nh-ai-center nh-gap-6 nh-c-primary" data-csp-click="openTestEmailModal">
                                <i class="fas fa-paper-plane"></i> Send Test
                            </button>
                            <button type="submit" class="btn btn-primary btn-sm" style="border-radius: 8px; font-weight: 700; display: inline-flex; align-items: center; gap: 6px; box-shadow: 0 4px 12px rgba(108, 99, 255, 0.25);">
                                <i class="fas fa-check"></i> Save Changes
                            </button>
                            <button type="button" id="deleteTemplateBtn" class="btn btn-ghost btn-sm text-danger nh-br-8 nh-fs-12" aria-label="Delete">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Split View Canvas -->
                    <div class="workspace-split-canvas">
                        <!-- Left Pane: Code & Form Fields -->
                        <div class="workspace-editor-pane">
                            <!-- Metadata Form Fields Row -->
                            <div class="editor-fields-grid">
                                <div class="form-group nh-mb-0">
                                    <label class="field-label" for="editTplName">Template Title</label>
                                    <input type="text" name="name" id="editTplName" class="form-control field-input" required data-bind-text="workspaceTemplateName">
                                </div>
                                <div class="form-group nh-mb-0">
                                    <label for="editTplKey" class="field-label">Template Key (Slug)</label>
                                    <input type="text" name="template_key" id="editTplKey" class="form-control field-input field-mono" required placeholder="e.g. welcome_email">
                                </div>
                                <div class="form-group nh-mb-0">
                                    <label for="editTplActive" class="field-label">Production Status</label>
                                    <select name="is_active" id="editTplActive" class="form-control field-input">
                                        <option value="1">Active (Production Ready)</option>
                                        <option value="0">Inactive (Draft)</option>
                                    </select>
                                </div>
                            </div>

                            <!-- Subject Line Input with Live Inbox Preview -->
                            <div class="form-group nh-mb-0">
                                <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-4">
                                    <label for="editTplSubject" class="field-label nh-m-0">Email Subject Line</label>
                                    <span class="nh-fs-11 nh-c-muted"><i class="fas fa-info-circle"></i> Placeholders supported</span>
                                </div>
                                <input type="text" name="subject" id="editTplSubject" class="form-control field-input" required placeholder="e.g. Your verification code is {{otp}}" data-csp-input="updateLivePreview">
                                
                                <!-- Live Inbox Sneak Peek -->
                                <div class="inbox-sneak-peek">
                                    <div class="sneak-peek-header">
                                        <span class="sneak-peek-sender"><i class="fas fa-envelope nh-c-primary nh-mr-4"></i> <?= e(getSetting('site_name', APP_NAME)) ?> Platform</span>
                                        <span class="sneak-peek-time">Just now</span>
                                    </div>
                                    <div class="sneak-peek-subject" id="liveSubjectPreview">Your <?= e(getSetting('site_name', APP_NAME)) ?> Verification Code: 749204</div>
                                </div>
                            </div>

                            <!-- Dynamic Placeholder Tokens Helper Toolbar -->
                            <div class="tokens-toolbar-wrap">
                                <div class="tokens-toolbar-label">
                                    <span><i class="fas fa-tags nh-c-primary nh-mr-4"></i> Click to Insert Placeholder:</span>
                                    <span id="tokenInsertedToast" class="token-toast">Copied & Inserted!</span>
                                </div>
                                <div class="tokens-chips-list">
                                    <button type="button" class="token-chip" data-csp-click="insertToken" data-csp-arg0="{{user_name}}">{{user_name}}</button>
                                    <button type="button" class="token-chip" data-csp-click="insertToken" data-csp-arg0="{{name}}">{{name}}</button>
                                    <button type="button" class="token-chip" data-csp-click="insertToken" data-csp-arg0="{{otp}}">{{otp}}</button>
                                    <button type="button" class="token-chip" data-csp-click="insertToken" data-csp-arg0="{{expiry}}">{{expiry}}</button>
                                    <button type="button" class="token-chip" data-csp-click="insertToken" data-csp-arg0="{{job_title}}">{{job_title}}</button>
                                    <button type="button" class="token-chip" data-csp-click="insertToken" data-csp-arg0="{{company}}">{{company}}</button>
                                    <button type="button" class="token-chip" data-csp-click="insertToken" data-csp-arg0="{{status}}">{{status}}</button>
                                    <button type="button" class="token-chip" data-csp-click="insertToken" data-csp-arg0="{{date}}">{{date}}</button>
                                    <button type="button" class="token-chip" data-csp-click="insertToken" data-csp-arg0="{{time}}">{{time}}</button>
                                    <button type="button" class="token-chip" data-csp-click="insertToken" data-csp-arg0="{{site_name}}">{{site_name}}</button>
                                    <button type="button" class="token-chip" data-csp-click="insertToken" data-csp-arg0="{{site_url}}">{{site_url}}</button>
                                </div>
                            </div>

                            <!-- Editor Body Form Section -->
                            <div class="editor-main-container">
                                <div class="editor-header-bar">
                                    <span class="nh-fs-12 nh-fw-700 nh-c-text"><i class="fas fa-code"></i> Email Content Body</span>
                                    <div class="mode-toggle-group">
                                        <button type="button" class="btn-mode-pill active" id="btnModeVisual" data-csp-click="setEditorMode" data-csp-arg0="visual">
                                            <i class="fas fa-palette"></i> Visual Designer
                                        </button>
                                        <button type="button" class="btn-mode-pill" id="btnModeCode" data-csp-click="setEditorMode" data-csp-arg0="code">
                                            <i class="fas fa-code"></i> HTML Source
                                        </button>
                                    </div>
                                </div>
                                
                                <!-- Native WYSIWYG Visual Designer -->
                                <div id="visualEditorWrapper" class="visual-editor-wrapper">
                                    <!-- Formatting Toolbar -->
                                    <div class="visual-toolbar" id="visualToolbar">
                                        <div class="vtoolbar-group">
                                            <button type="button" class="vtool-btn" data-csp-click="execFormat" data-csp-arg0="bold" title="Bold (Ctrl+B)" aria-label="Bold (Ctrl+B)"><i class="fas fa-bold"></i></button>
                                            <button type="button" class="vtool-btn" data-csp-click="execFormat" data-csp-arg0="italic" title="Italic (Ctrl+I)" aria-label="Italic (Ctrl+I)"><i class="fas fa-italic"></i></button>
                                            <button type="button" class="vtool-btn" data-csp-click="execFormat" data-csp-arg0="underline" title="Underline (Ctrl+U)" aria-label="Underline (Ctrl+U)"><i class="fas fa-underline"></i></button>
                                            <button type="button" class="vtool-btn" data-csp-click="execFormat" data-csp-arg0="strikeThrough" title="Strikethrough" aria-label="Strikethrough"><i class="fas fa-strikethrough"></i></button>
                                        </div>
                                        <div class="vtoolbar-sep"></div>
                                        <div class="vtoolbar-group">
                                            <button type="button" class="vtool-btn" data-csp-click="execFormat" data-csp-arg0="justifyLeft" title="Align Left" aria-label="Align Left"><i class="fas fa-align-left"></i></button>
                                            <button type="button" class="vtool-btn" data-csp-click="execFormat" data-csp-arg0="justifyCenter" title="Align Center" aria-label="Align Center"><i class="fas fa-align-center"></i></button>
                                            <button type="button" class="vtool-btn" data-csp-click="execFormat" data-csp-arg0="justifyRight" title="Align Right" aria-label="Align Right"><i class="fas fa-align-right"></i></button>
                                        </div>
                                        <div class="vtoolbar-sep"></div>
                                        <div class="vtoolbar-group">
                                            <button type="button" class="vtool-btn" data-csp-click="execFormat" data-csp-arg0="insertUnorderedList" title="Bullet List" aria-label="Bullet List"><i class="fas fa-list-ul"></i></button>
                                            <button type="button" class="vtool-btn" data-csp-click="execFormat" data-csp-arg0="insertOrderedList" title="Numbered List" aria-label="Numbered List"><i class="fas fa-list-ol"></i></button>
                                        </div>
                                        <div class="vtoolbar-sep"></div>
                                        <div class="vtoolbar-group">
                                            <select class="vtool-select" aria-label="Heading Style" data-csp-change="execFormatAndReset" data-csp-arg0="formatBlock" data-csp-arg1-type="this" title="Heading Style">
                                                <option value="" disabled selected>Heading Style</option>
                                                <option value="h1">Heading 1</option>
                                                <option value="h2">Heading 2</option>
                                                <option value="h3">Heading 3</option>
                                                <option value="p">Paragraph</option>
                                            </select>
                                        </div>
                                        <div class="vtoolbar-sep"></div>
                                        <div class="vtoolbar-group">
                                            <label class="vtool-btn vtool-color-picker" title="Text Color">
                                                <i class="fas fa-font"></i>
                                                <input type="color" aria-label="Choose text foreground color" data-csp-change="execFormat" data-csp-arg0="foreColor" data-csp-arg1-type="value" style="opacity:0; position:absolute; width:1px; height:1px;">
                                            </label>
                                            <label class="vtool-btn vtool-color-picker" title="Highlight Color">
                                                <i class="fas fa-highlighter"></i>
                                                <input type="color" aria-label="Choose highlight background color" data-csp-change="execFormat" data-csp-arg0="hiliteColor" data-csp-arg1-type="value" style="opacity:0; position:absolute; width:1px; height:1px;">
                                            </label>
                                        </div>
                                        <div class="vtoolbar-sep"></div>
                                        <div class="vtoolbar-group">
                                            <button type="button" class="vtool-btn" data-csp-click="promptInsertLink" title="Insert Link / Button URL" aria-label="Insert Link / Button URL"><i class="fas fa-link"></i></button>
                                            <button type="button" class="vtool-btn text-danger" data-csp-click="execFormat" data-csp-arg0="removeFormat" title="Clear Formatting" aria-label="Clear Formatting"><i class="fas fa-eraser"></i></button>
                                        </div>
                                    </div>
                                    
                                    <!-- Editable HTML Email Canvas -->
                                    <div id="visualEmailCanvas" class="visual-email-canvas" contenteditable="true" spellcheck="false"></div>
                                </div>
                                
                                <!-- Code Editor Wrapper -->
                                <div id="codeEditorWrapper" class="code-editor-wrapper" style="display: none;">
                                    <div class="code-editor-hint">
                                        <i class="fas fa-code"></i> Direct HTML Source mode. Changes sync in real-time to Visual Designer and Live Client Preview.
                                    </div>
                                    <textarea name="body" id="editTplBody" class="raw-html-textarea" required data-csp-input="syncFromCode"></textarea>
                                </div>
                            </div>
                        </div>

                        <!-- Right Pane: Live Rendering Sandbox -->
                        <div class="workspace-preview-pane">
                            <!-- Viewport Sandbox Header -->
                            <div class="sandbox-header-bar">
                                <div class="sandbox-client-title">
                                    <i class="fas fa-desktop nh-c-primary"></i>
                                    <span>Client Live Preview</span>
                                </div>
                                
                                <!-- Device Switcher -->
                                <div class="sandbox-device-controls">
                                    <button type="button" class="device-switch-btn active" id="deviceDesktopBtn" data-csp-click="setDeviceMode" data-csp-arg0="desktop" title="Desktop (Full Width)">
                                        <i class="fas fa-desktop"></i> <span>Desktop</span>
                                    </button>
                                    <button type="button" class="device-switch-btn" id="deviceTabletBtn" data-csp-click="setDeviceMode" data-csp-arg0="tablet" title="Tablet View">
                                        <i class="fas fa-tablet-alt"></i> <span>Tablet</span>
                                    </button>
                                    <button type="button" class="device-switch-btn" id="deviceMobileBtn" data-csp-click="setDeviceMode" data-csp-arg0="mobile" title="Mobile View">
                                        <i class="fas fa-mobile-alt"></i> <span>Mobile</span>
                                    </button>
                                </div>
                            </div>

                            <!-- Mock Email Client Chrome Info -->
                            <div class="mock-client-bar">
                                <div class="mock-field-row">
                                    <span class="mock-lbl">From:</span>
                                    <span class="mock-val"><?= e(getSetting('site_name', APP_NAME)) ?> Dispatch &lt;<?= e(getSetting('mail_from_address', function_exists('siteNoreplyEmail') ? siteNoreplyEmail() : 'noreply@localhost')) ?>&gt;</span>
                                    <span class="mock-secure-tag"><i class="fas fa-lock"></i> TLS Verified</span>
                                </div>
                                <div class="mock-field-row">
                                    <span class="mock-lbl">To:</span>
                                    <span class="mock-val">Alex Rivera &lt;<?= e('alex.rivera@' . (function_exists('siteDomainHost') ? siteDomainHost() : 'example.com')) ?>&gt;</span>
                                </div>
                            </div>

                            <!-- Viewport Canvas -->
                            <div class="sandbox-canvas-viewport" id="sandboxViewportContainer">
                                <div class="device-bezel-frame" id="deviceBezelWrapper">
                                    <div class="mobile-notch-bar" id="mobileNotchBar">
                                        <span class="nh-fs-9 nh-fw-700">9:41</span>
                                        <div class="notch-speaker"></div>
                                        <div style="display:flex; gap: 3px; font-size: 9px;"><i class="fas fa-wifi"></i><i class="fas fa-battery-full"></i></div>
                                    </div>
                                    <iframe id="previewIframe" title="Email template preview" class="sandbox-iframe"></iframe>
                                    <div class="mobile-home-indicator" id="mobileHomeIndicator"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>

    <!-- ============================================
         4. AUTOMATIONS TAB
         ============================================ -->
    <?php elseif ($activeTab === 'automations'): ?>
        <div class="suite-card-box" style="padding: 24px; margin-bottom: 30px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 22px; flex-wrap: wrap; gap: 15px;">
                <div>
                    <h3 style="font-family: var(--font-heading); font-size: 1.25rem; font-weight: 700; color: var(--text-primary); display: flex; align-items: center; gap: 10px;">
                        <i class="fas fa-project-diagram nh-c-primary"></i> Automation Funnels & Triggers
                    </h3>
                    <p class="nh-fs-13 nh-c-sec nh-mt-3">Autonomous event-driven sequences for candidate notifications, onboarding, and interview updates.</p>
                </div>
                <button type="button" class="btn btn-primary" data-csp-click="openModal" data-csp-arg0="automationModal" style="border-radius: 10px; font-weight: 600; display: inline-flex; align-items: center; gap: 8px; box-shadow: 0 4px 14px rgba(108, 99, 255, 0.3);">
                    <i class="fas fa-plus"></i> Create New Funnel
                </button>
            </div>

            <div class="nh-ovx-auto nh-br-12 nh-b-border">
                <table class="premium-table">
                    <thead>
                        <tr>
                            <th scope="col">Funnel ID</th>
                            <th scope="col">Workflow Sequence</th>
                            <th scope="col">Trigger Event</th>
                            <th scope="col">Status</th>
                            <th scope="col">Publish / Pause Switch</th>
                            <th scope="col">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($automations as $a): ?>
                            <tr>
                                <td class="nh-ff-mono nh-fw-700 nh-c-sec nh-fs-13">
                                    #<?= (int)$a['id'] ?>
                                </td>
                                <td>
                                    <div class="nh-fw-700 nh-c-text nh-fs-14"><?= e($a['title']) ?></div>
                                    <div class="nh-fs-12 nh-c-muted nh-mt-2">Event sequence dispatch pipeline</div>
                                </td>
                                <td>
                                    <span class="badge-status info" style="background: rgba(108, 99, 255, 0.08); color: var(--primary); border: 1px solid rgba(108, 99, 255, 0.2);">
                                        <i class="fas fa-bolt"></i> <?= e($a['trigger_event']) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($a['is_active'] == 1): ?>
                                        <span class="badge-status success"><i class="fas fa-check-circle"></i> Published</span>
                                    <?php else: ?>
                                        <span class="badge-status info"><i class="fas fa-file-alt"></i> Draft</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <!-- iOS Toggle Switch -->
                                    <form method="POST" action="<?= e(url('/admin/email-automations/toggle-status/' . $a['id'])) ?>" class="nh-d-iblock">
                                        <?= csrf_field() ?>
                                        <label class="ios-switch">
                                            <input type="checkbox" aria-label="Toggle automation rule <?= e($a['name'] ?? '') ?>" <?= $a['is_active'] == 1 ? 'checked' : '' ?> data-auto-submit="1">
                                            <span class="slider round"></span>
                                        </label>
                                    </form>
                                </td>
                                <td>
                                    <div class="nh-d-flex nh-gap-8">
                                        <form method="POST" action="<?= e(url('/admin/email-automations/delete/' . $a['id'])) ?>" class="nh-d-inline" data-confirm="Delete this automation funnel?">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-ghost btn-sm text-danger" title="Delete" aria-label="Delete">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($automations)): ?>
                            <tr><td colspan="6" style="text-align:center; padding: 40px; color: var(--text-muted);"><i class="fas fa-project-diagram" style="font-size: 28px; margin-bottom: 12px; display: block; opacity: 0.4;"></i> No automation funnels created yet. Click "Create New Funnel" to automate workflows.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    <!-- ============================================
         5. QUEUE TAB
         ============================================ -->
    <?php elseif ($activeTab === 'queue'): ?>
        <div class="suite-card-box" style="padding: 24px; margin-bottom: 30px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 22px; flex-wrap: wrap; gap: 15px;">
                <div>
                    <h3 style="font-family: var(--font-heading); font-size: 1.25rem; font-weight: 700; color: var(--text-primary); display: flex; align-items: center; gap: 10px;">
                        <i class="fas fa-history nh-c-primary"></i> Email Queue & Delivery Telemetry
                    </h3>
                    <p class="nh-fs-13 nh-c-sec nh-mt-3">Real-time logs of system notifications, recruiter alerts, and transactional messages.</p>
                </div>
                <div class="nh-d-flex nh-ai-center nh-gap-10 nh-flex-wrap">
                    <span style="font-size:12.5px; color: var(--text-secondary); font-weight: 600; padding: 6px 12px; background: rgba(0,0,0,0.03); border-radius: 8px; border: 1px solid var(--border-color);"><i class="fas fa-database nh-c-primary nh-mr-6"></i> <?= count($recent) ?> entries loaded</span>
                    <form method="POST" action="<?= url('/admin/email-queue/process') ?>" class="nh-m-0">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-primary btn-sm" style="border-radius:8px; font-weight:600; padding:7px 14px;">
                            <i class="fas fa-sync-alt"></i> Process Pending Queue
                        </button>
                    </form>
                    <form method="POST" action="<?= url('/admin/email-queue/retry-failed') ?>" class="nh-m-0">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-outline-warning btn-sm" style="border-radius:8px; font-weight:600; padding:7px 14px;">
                            <i class="fas fa-redo"></i> Retry All Failed
                        </button>
                    </form>
                </div>
            </div>

            <!-- Table -->
            <div class="nh-ovx-auto nh-br-12 nh-b-border">
                <table class="premium-table">
                    <thead>
                        <tr>
                            <th scope="col">Recipient</th>
                            <th scope="col">Subject Line</th>
                            <th scope="col">Delivery Status</th>
                            <th scope="col">Attempts</th>
                            <th scope="col">Timestamp</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent as $e): ?>
                            <tr>
                                <td>
                                    <div class="nh-fw-700 nh-c-text nh-fs-135"><?= e($e['to_name'] ?: 'Recipient') ?></div>
                                    <div class="nh-fs-12 nh-c-muted nh-ff-mono"><?= e($e['to_email']) ?></div>
                                </td>
                                <td class="nh-maxw-320" style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 13px">
                                    <?= e($e['subject']) ?>
                                </td>
                                <td>
                                    <?php if ($e['status'] === 'sent'): ?>
                                        <span class="badge-status success"><i class="fas fa-check-circle"></i> Sent</span>
                                    <?php elseif ($e['status'] === 'failed'): ?>
                                        <span class="badge-status danger" title="<?= e($e['error_message'] ?? '') ?>"><i class="fas fa-times-circle"></i> Failed</span>
                                        <?php if (!empty($e['error_message'])): ?>
                                            <div class="nh-maxw-260" style="font-size:11px; color:#b91c1c; margin-top:4px; line-height:1.35"><?= e($e['error_message']) ?></div>
                                        <?php endif; ?>
                                        <form method="POST" action="<?= url('/admin/email-queue/retry-failed') ?>" class="nh-mt-4">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="email_id" value="<?= (int)$e['id'] ?>">
                                            <button type="submit" class="btn btn-outline-primary btn-sm" style="font-size:11px; padding:2px 8px;">Retry</button>
                                        </form>
                                    <?php elseif ($e['status'] === 'sending'): ?>
                                        <span class="badge-status warning"><i class="fas fa-spinner fa-spin"></i> Sending</span>
                                    <?php else: ?>
                                        <span class="badge-status info"><i class="fas fa-hourglass-half"></i> Pending</span>
                                    <?php endif; ?>
                                </td>
                                <td class="nh-fw-700 nh-c-sec nh-fs-13">
                                    <?= (int)$e['attempts'] ?>/<?= (int)($e['max_attempts'] ?? 3) ?>
                                </td>
                                <td class="nh-c-muted nh-fs-125">
                                    <?= timeAgo($e['created_at']) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($recent)): ?>
                            <tr><td colspan="5" style="text-align:center; padding: 40px; color: var(--text-muted);"><i class="fas fa-mail-bulk" style="font-size: 28px; margin-bottom: 12px; display: block; opacity: 0.4;"></i> No emails currently logged in dispatch queue.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
