<div class="dashboard-header nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16 nh-mb-24">
    <div>
        <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-6">
            <a href="<?= url('/admin/dashboard') ?>" class="nh-c-muted nh-td-none nh-fs-13 nh-fw-500">
                <i class="fas fa-arrow-left"></i> Main Dashboard
            </a>
            <span class="nh-c-muted nh-fs-12">/</span>
            <span class="nh-fs-13 nh-fw-600 nh-c-primary">AI &amp; LLM Manager</span>
        </div>
        <h1 class="dashboard-title" style="font-size:1.85rem; font-weight:800; margin:0 0 6px 0; color:var(--text-primary); display:flex; align-items:center; gap:12px;">
            <i class="fas fa-brain nh-c-primary"></i> LLM &amp; Multi-AI Orchestration Engine
        </h1>
        <p class="dashboard-subtitle nh-maxw-880" style="margin:0; font-size:14px; color:var(--text-secondary)">
            Central control hub connecting <?= e(function_exists('siteBrandName') ? siteBrandName() : 'the portal') ?> to leading foundation models: <strong>Google Gemini Cloud</strong>, <strong>OpenAI ChatGPT</strong>, <strong>Anthropic Claude</strong>, <strong>DeepSeek AI</strong>, <strong>Groq Cloud</strong>, <strong>Mistral AI</strong>, and <strong>Custom OpenAI-compatible endpoints</strong>. Includes automated failover routing, live connection telemetry, and an interactive AI sandbox.
        </p>
    </div>

    <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap">
        <a href="#playground-section" class="btn btn-outline" style="border-radius:10px; font-weight:600; padding:9px 16px; text-decoration:none;">
            <i class="fas fa-terminal"></i> AI Playground
        </a>
        <form action="<?= url('/admin/llm/clear-logs') ?>" method="POST" class="nh-m-0" data-confirm="Are you sure you want to clear LLM invocation logs?">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-outline" style="border-radius:10px; font-weight:600; padding:9px 16px; color:#b91c1c; border-color:#b91c1c;">
                <i class="fas fa-trash-alt"></i> Clear Logs
            </button>
        </form>
    </div>
</div>

<!-- ========================================================================= -->
<!-- SECTION 1: MASTER KPI OVERVIEW                                            -->
<!-- ========================================================================= -->
<div class="grid grid-4 gap-3 mb-4" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(min(100%, 240px), 1fr)); gap:16px; margin-bottom:24px;">
    <!-- KPI 1: Active Primary Model -->
    <div class="dashboard-card nh-p-20 nh-br-14 nh-b-border nh-bg-card nh-pos-rel nh-ov-hidden">
        <div class="nh-d-flex nh-jc-between nh-ai-start">
            <div>
                <span class="nh-fs-11 nh-fw-700 nh-c-muted nh-tt-upper nh-ls-05">Active Primary LLM</span>
                <div style="font-size:1.6rem; font-weight:800; margin:6px 0 2px 0; color:var(--primary); text-transform:capitalize;">
                    <?= htmlspecialchars($kpis['active_provider'] ?? 'Gemini') ?>
                </div>
                <div style="font-size:12px; color:var(--text-secondary); font-family:monospace; background:rgba(99,102,241,0.08); padding:2px 8px; border-radius:6px; display:inline-block;">
                    <?= htmlspecialchars($kpis['active_model'] ?? 'gemini-2.0-flash') ?>
                </div>
            </div>
            <div style="width:44px; height:44px; border-radius:12px; background:rgba(99,102,241,0.12); color:var(--primary); display:flex; align-items:center; justify-content:center; font-size:20px;">
                <i class="fas fa-microchip"></i>
            </div>
        </div>
    </div>

    <!-- KPI 2: Connected Providers -->
    <div class="dashboard-card nh-p-20 nh-br-14 nh-b-border nh-bg-card">
        <div class="nh-d-flex nh-jc-between nh-ai-start">
            <div>
                <span class="nh-fs-11 nh-fw-700 nh-c-muted nh-tt-upper nh-ls-05">Connected Providers</span>
                <div style="font-size:1.6rem; font-weight:800; margin:6px 0 2px 0; color:#047857;">
                    <?= (int)($kpis['connected_providers'] ?? 0) ?> <span class="nh-fs-13 nh-fw-500 nh-c-muted">/ <?= (int)($kpis['total_providers'] ?? 7) ?> Active</span>
                </div>
                <span style="font-size:12px; color:<?= !empty($settings['ai_fallback_enabled']) ? '#047857' : '#92400e' ?>; font-weight:600;">
                    <i class="fas <?= !empty($settings['ai_fallback_enabled']) ? 'fa-check-circle' : 'fa-exclamation-triangle' ?>"></i>
                    <?= !empty($settings['ai_fallback_enabled']) ? 'Failover Routing Active' : 'Failover Disabled' ?>
                </span>
            </div>
            <div style="width:44px; height:44px; border-radius:12px; background:rgba(16,185,129,0.12); color:#10b981; display:flex; align-items:center; justify-content:center; font-size:20px;">
                <i class="fas fa-network-wired"></i>
            </div>
        </div>
    </div>

    <!-- KPI 3: Invocations & Success Rate -->
    <div class="dashboard-card nh-p-20 nh-br-14 nh-b-border nh-bg-card">
        <div class="nh-d-flex nh-jc-between nh-ai-start">
            <div>
                <span class="nh-fs-11 nh-fw-700 nh-c-muted nh-tt-upper nh-ls-05">Total Invocations</span>
                <div style="font-size:1.6rem; font-weight:800; margin:6px 0 2px 0; color:var(--text-primary);">
                    <?= number_format((int)($kpis['total_requests'] ?? 0)) ?>
                </div>
                <span style="font-size:12px; color:<?= ($kpis['success_rate'] ?? 100) >= 95 ? '#047857' : '#92400e' ?>; font-weight:600;">
                    <?= number_format((float)($kpis['success_rate'] ?? 100), 1) ?>% Success Rate
                </span>
            </div>
            <div style="width:44px; height:44px; border-radius:12px; background:rgba(59,130,246,0.12); color:#3b82f6; display:flex; align-items:center; justify-content:center; font-size:20px;">
                <i class="fas fa-chart-line"></i>
            </div>
        </div>
    </div>

    <!-- KPI 4: Average Latency -->
    <div class="dashboard-card nh-p-20 nh-br-14 nh-b-border nh-bg-card">
        <div class="nh-d-flex nh-jc-between nh-ai-start">
            <div>
                <span class="nh-fs-11 nh-fw-700 nh-c-muted nh-tt-upper nh-ls-05">Average Response Latency</span>
                <div style="font-size:1.6rem; font-weight:800; margin:6px 0 2px 0; color:var(--text-primary);">
                    <?= (int)($kpis['avg_latency_ms'] ?? 0) ?> <span class="nh-fs-14 nh-fw-500 nh-c-muted">ms</span>
                </div>
                <span class="nh-fs-12 nh-c-sec">
                    Round-trip inference speed
                </span>
            </div>
            <div style="width:44px; height:44px; border-radius:12px; background:rgba(245,158,11,0.12); color:#f59e0b; display:flex; align-items:center; justify-content:center; font-size:20px;">
                <i class="fas fa-bolt"></i>
            </div>
        </div>
    </div>
</div>

<!-- ========================================================================= -->
<!-- SECTION 2: FAILOVER ROUTING & GLOBAL AI ENGINE CONFIGURATION              -->
<!-- ========================================================================= -->
<div class="dashboard-card nh-p-24 nh-br-14 nh-b-border nh-bg-card nh-mb-28">
    <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px; margin-bottom:20px; border-bottom:1px solid var(--border-color); padding-bottom:14px;">
        <div class="nh-d-flex nh-ai-center nh-gap-12">
            <div style="width:36px; height:36px; border-radius:10px; background:rgba(99,102,241,0.12); color:var(--primary); display:flex; align-items:center; justify-content:center; font-size:18px;">
                <i class="fas fa-random"></i>
            </div>
            <div>
                <h2 style="font-size:1.15rem; font-weight:700; margin:0; color:var(--text-primary);">Intelligent Model Routing &amp; Failover Architecture</h2>
                <span class="nh-fs-12 nh-c-sec">Automatically routes all website AI requests (Resume Tailor, Cover Letter, Job Description, Mock Interview, Chatbot) to your preferred primary model with transparent fallback.</span>
            </div>
        </div>
    </div>

    <form action="<?= url('/admin/llm/settings') ?>" method="POST">
        <?= csrf_field() ?>
        <div class="grid grid-3 gap-3" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(min(100%, 280px), 1fr)); gap:20px; margin-bottom:20px;">
            <!-- Primary Provider -->
            <div>
                <label class="nh-d-block nh-fs-13 nh-fw-600 nh-mb-8 nh-c-text">
                    <i class="fas fa-star nh-c-amber"></i> Primary AI Provider
                </label>
                <select name="ai_provider" aria-label="Primary AI provider" class="form-control nh-w-100 nh-br-10 nh-p-10-14 nh-b-border nh-bg-main nh-fs-14">
                    <?php foreach ($providers as $p): ?>
                        <option value="<?= htmlspecialchars($p['provider_key']) ?>" <?= ($settings['ai_provider'] === $p['provider_key']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($p['name']) ?> (<?= htmlspecialchars($p['model']) ?>)
                        </option>
                    <?php endforeach; ?>
                    <option value="disabled" <?= ($settings['ai_provider'] === 'disabled') ? 'selected' : '' ?>>-- Disable AI Features --</option>
                </select>
                <span class="nh-fs-11 nh-c-muted nh-d-block nh-mt-4">Main model used for all standard user-facing AI generation.</span>
            </div>

            <!-- Fallback Provider -->
            <div>
                <label class="nh-d-block nh-fs-13 nh-fw-600 nh-mb-8 nh-c-text">
                    <i class="fas fa-shield-alt nh-c-green"></i> Automatic Fallback Provider
                </label>
                <select name="ai_fallback_provider" aria-label="Fallback AI provider" class="form-control nh-w-100 nh-br-10 nh-p-10-14 nh-b-border nh-bg-main nh-fs-14">
                    <?php foreach ($providers as $p): ?>
                        <option value="<?= htmlspecialchars($p['provider_key']) ?>" <?= ($settings['ai_fallback_provider'] === $p['provider_key']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($p['name']) ?> (<?= htmlspecialchars($p['model']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <span class="nh-fs-11 nh-c-muted nh-d-block nh-mt-4">Instantly invoked if primary model encounters rate limits, timeouts, or quota errors.</span>
            </div>

            <!-- Failover Enable Toggle & Timeouts -->
            <div>
                <label class="nh-d-block nh-fs-13 nh-fw-600 nh-mb-8 nh-c-text">
                    <i class="fas fa-sync-alt nh-c-primary"></i> Failover Activation
                </label>
                <div class="nh-d-flex nh-ai-center nh-gap-10 nh-p-10 nh-bg-main nh-b-border nh-br-10">
                    <input type="checkbox" id="ai_fallback_enabled" name="ai_fallback_enabled" value="1" <?= !empty($settings['ai_fallback_enabled']) ? 'checked' : '' ?> style="width:18px; height:18px; cursor:pointer;">
                    <label for="ai_fallback_enabled" class="nh-m-0 nh-fs-13 nh-fw-600 nh-cur-pointer nh-c-text">
                        Enable Instant Fallback Failover
                    </label>
                </div>
                <span class="nh-fs-11 nh-c-muted nh-d-block nh-mt-4">Seamless failover guarantees 99.99% AI uptime for job seekers and recruiters.</span>
            </div>
        </div>

        <!-- Hyperparameters -->
        <div class="grid grid-3 gap-3" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(min(100%, 240px), 1fr)); gap:20px; margin-bottom:20px; background:var(--bg-main); padding:16px; border-radius:12px; border:1px solid var(--border-color);">
            <div>
                <label for="aiTemperatureRange" class="nh-d-block nh-fs-12 nh-fw-600 nh-mb-6 nh-c-text">
                    Default Temperature: <span id="temp-display" class="nh-fw-700 nh-c-primary"><?= htmlspecialchars((string)$settings['ai_temperature']) ?></span>
                </label>
                <input type="range" id="aiTemperatureRange" name="ai_temperature" min="0" max="1" step="0.05" value="<?= htmlspecialchars((string)$settings['ai_temperature']) ?>" data-bind-text="temp-display" class="nh-w-100">
                <span class="nh-fs-10 nh-c-muted nh-d-block">0.0 = Deterministic / factual &bull; 1.0 = Highly creative</span>
            </div>
            <div>
                <label for="aiMaxTokensInput" class="nh-d-block nh-fs-12 nh-fw-600 nh-mb-6 nh-c-text">
                    Default Max Output Tokens
                </label>
                <input type="number" id="aiMaxTokensInput" name="ai_max_tokens" min="100" max="8192" step="50" value="<?= (int)$settings['ai_max_tokens'] ?>" class="form-control nh-w-100 nh-br-8 nh-p-6-12 nh-b-border nh-bg-card nh-fs-13">
                <span class="nh-fs-10 nh-c-muted nh-d-block nh-mt-2">Safe threshold per request (e.g., 1000 tokens ≈ 750 words).</span>
            </div>
            <div>
                <label for="aiTimeoutInput" class="nh-d-block nh-fs-12 nh-fw-600 nh-mb-6 nh-c-text">
                    HTTP Request Timeout (Seconds)
                </label>
                <input type="number" id="aiTimeoutInput" name="ai_timeout_seconds" min="5" max="120" value="<?= (int)$settings['ai_timeout_seconds'] ?>" class="form-control nh-w-100 nh-br-8 nh-p-6-12 nh-b-border nh-bg-card nh-fs-13">
                <span class="nh-fs-10 nh-c-muted nh-d-block nh-mt-2">Abort &amp; trigger fallback if primary exceeds this limit.</span>
            </div>
            <div>
                <label for="aiDailyLimitInput" class="nh-d-block nh-fs-12 nh-fw-600 nh-mb-6 nh-c-text">
                    Global Daily AI Call Limit
                </label>
                <input type="number" id="aiDailyLimitInput" name="ai_daily_call_limit" min="0" max="1000000" value="<?= (int)($settings['ai_daily_call_limit'] ?? 2000) ?>" class="form-control nh-w-100 nh-br-8 nh-p-6-12 nh-b-border nh-bg-card nh-fs-13">
                <span class="nh-fs-10 nh-c-muted nh-d-block nh-mt-2">Global calls/day across platform (0 = unlimited).</span>
            </div>
            <div>
                <label for="aiPerUserDailyLimitInput" class="nh-d-block nh-fs-12 nh-fw-600 nh-mb-6 nh-c-text">
                    Per-User Daily AI Call Limit
                </label>
                <input type="number" id="aiPerUserDailyLimitInput" name="ai_per_user_daily_limit" min="0" max="50000" value="<?= (int)($settings['ai_per_user_daily_limit'] ?? 100) ?>" class="form-control nh-w-100 nh-br-8 nh-p-6-12 nh-b-border nh-bg-card nh-fs-13">
                <span class="nh-fs-10 nh-c-muted nh-d-block nh-mt-2">Per-account/day cap before graceful fallback.</span>
            </div>
        </div>

        <button type="submit" class="btn btn-primary" style="border-radius:10px; font-weight:700; padding:10px 24px;">
            <i class="fas fa-save"></i> Save Global Routing Parameters
        </button>
    </form>
</div>

<!-- ========================================================================= -->
<!-- SECTION 3: CONNECTED LLM PROVIDERS GRID                                   -->
<!-- ========================================================================= -->
<div class="nh-mb-16 nh-fs-13 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05 nh-d-flex nh-ai-center nh-gap-8">
    <i class="fas fa-layer-group nh-c-primary"></i> Connected Foundation Models &amp; Providers (<?= count($providers) ?>)
</div>

<div class="grid grid-3 gap-3" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(min(100%, 300px), 1fr)); gap:20px; margin-bottom:32px;">
    <?php foreach ($providers as $p): ?>
        <?php 
            $isPrimary = ($settings['ai_provider'] === $p['provider_key']);
            $isFallback = ($settings['ai_fallback_provider'] === $p['provider_key']);
            $models = !empty($p['available_models']) ? json_decode($p['available_models'], true) : [];
            if (!is_array($models)) $models = [$p['model']];
        ?>
        <div class="dashboard-card" style="padding:22px; border-radius:14px; border:1px solid <?= $isPrimary ? 'var(--primary)' : 'var(--border-color)' ?>; background:var(--bg-card); box-shadow: <?= $isPrimary ? '0 0 0 1px var(--primary)' : 'none' ?>; display:flex; flex-direction:column; justify-content:space-between;">
            <div>
                <!-- Provider Header -->
                <div class="nh-d-flex nh-jc-between nh-ai-start nh-mb-14">
                    <div class="nh-d-flex nh-ai-center nh-gap-12">
                        <div style="width:42px; height:42px; border-radius:12px; background:rgba(99,102,241,0.08); display:flex; align-items:center; justify-content:center; font-size:20px; color:var(--primary);">
                            <i class="<?= htmlspecialchars($p['logo_icon']) ?>"></i>
                        </div>
                        <div>
                            <h3 style="margin:0; font-size:1.05rem; font-weight:700; color:var(--text-primary); display:flex; align-items:center; gap:8px;">
                                <?= htmlspecialchars($p['name']) ?>
                            </h3>
                            <span class="nh-fs-11 nh-c-muted nh-ff-mono"><?= htmlspecialchars($p['provider_key']) ?></span>
                        </div>
                    </div>

                    <div class="nh-d-flex nh-flex-col nh-ai-end nh-gap-4">
                        <?php if ($isPrimary): ?>
                            <span style="font-size:11px; font-weight:700; background:rgba(99,102,241,0.12); color:#4338ca; padding:3px 8px; border-radius:6px; border:1px solid #4338ca;">
                                <i class="fas fa-crown"></i> PRIMARY
                            </span>
                        <?php elseif ($isFallback): ?>
                            <span style="font-size:11px; font-weight:700; background:rgba(245,158,11,0.12); color:#92400e; padding:3px 8px; border-radius:6px; border:1px solid #92400e;">
                                <i class="fas fa-shield-alt"></i> FALLBACK
                            </span>
                        <?php endif; ?>

                        <?php if ($p['is_connected']): ?>
                            <span style="font-size:11px; font-weight:600; background:rgba(16,185,129,0.12); color:#047857; padding:2px 8px; border-radius:6px;">
                                <i class="fas fa-circle" style="font-size:8px;"></i> Connected
                            </span>
                        <?php else: ?>
                            <span style="font-size:11px; font-weight:600; background:rgba(156,163,175,0.15); color:var(--text-muted); padding:2px 8px; border-radius:6px;">
                                <i class="fas fa-circle" style="font-size:8px;"></i> Not Verified
                            </span>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Provider Form -->
                <form action="<?= url('/admin/llm/save') ?>" method="POST" id="form-<?= htmlspecialchars($p['provider_key']) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="provider_key" value="<?= htmlspecialchars($p['provider_key']) ?>">

                    <!-- Model Selection -->
                    <div class="nh-mb-12">
                        <label for="model-<?= htmlspecialchars((string)($p['provider_key'] ?? '')) ?>" style="display:block; font-size:12px; font-weight:600; margin-bottom:5px; color:var(--text-secondary);">
                            Selected Model
                        </label>
                        <select id="model-<?= htmlspecialchars((string)($p['provider_key'] ?? '')) ?>" name="model" class="form-control nh-w-100 nh-br-8 nh-p-8-12 nh-b-border nh-bg-main nh-fs-13 nh-ff-mono">
                            <?php foreach ($models as $m): ?>
                                <option value="<?= htmlspecialchars($m) ?>" <?= ($p['model'] === $m) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($m) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- API Key Input -->
                    <div class="nh-mb-12">
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:5px;">
                            <label for="key-<?= htmlspecialchars((string)($p['provider_key'] ?? '')) ?>" class="nh-fs-12 nh-fw-600 nh-c-sec nh-m-0">
                                API Key
                            </label>
                            <?php if (!empty($p['has_key'])): ?>
                                <span class="nh-fs-10 nh-c-green nh-fw-600"><i class="fas fa-check"></i> Stored Encrypted</span>
                            <?php else: ?>
                                <span class="nh-fs-10 nh-c-red nh-fw-600"><i class="fas fa-exclamation-triangle"></i> Key Missing</span>
                            <?php endif; ?>
                        </div>
                        <div class="nh-pos-rel nh-d-flex nh-ai-center">
                            <input type="password" name="api_key" id="key-<?= htmlspecialchars((string)($p['provider_key'] ?? '')) ?>" value="" autocomplete="new-password" placeholder="<?= !empty($p['api_key_masked']) ? htmlspecialchars((string)$p['api_key_masked'] . ' (Configured - leave blank to keep)') : 'Enter API Key...' ?>" class="form-control" style="width:100%; border-radius:8px; padding:8px 36px 8px 12px; border:1px solid var(--border-color); background:var(--bg-main); font-size:13px; font-family:monospace;">
                            <button type="button" aria-label="Toggle API key visibility" data-csp-click="toggleKeyVisibility" data-csp-arg0="key-<?= htmlspecialchars((string)($p['provider_key'] ?? '')) ?>" data-csp-arg1-type="this" style="position:absolute; right:8px; background:none; border:none; color:var(--text-muted); cursor:pointer; padding:4px;">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Endpoint (for Custom or Override) -->
                    <?php if ($p['provider_key'] === 'custom' || !empty($p['api_endpoint'])): ?>
                        <div class="nh-mb-14">
                            <label for="endpoint-<?= htmlspecialchars((string)($p['provider_key'] ?? '')) ?>" style="display:block; font-size:12px; font-weight:600; margin-bottom:5px; color:var(--text-secondary);">
                                API Endpoint URL
                            </label>
                            <input id="endpoint-<?= htmlspecialchars((string)($p['provider_key'] ?? '')) ?>" type="text" name="api_endpoint" value="<?= htmlspecialchars($p['api_endpoint'] ?? '') ?>" placeholder="https://..." class="form-control nh-w-100 nh-br-8 nh-p-8-12 nh-b-border nh-bg-main nh-fs-13 nh-ff-mono">
                            <span class="nh-fs-10 nh-c-muted nh-d-block nh-mt-2">Custom Ollama, vLLM, or reverse proxy address.</span>
                        </div>
                    <?php endif; ?>

                    <!-- Telemetry Stats -->
                    <div class="nh-bg-main nh-br-8 nh-p-10-12 nh-mb-14 nh-fs-11 nh-c-muted nh-d-flex nh-jc-between nh-flex-wrap nh-gap-8">
                        <span><i class="fas fa-stopwatch"></i> Latency: <strong><?= $p['latency_ms'] ? (int)$p['latency_ms'] . ' ms' : 'N/A' ?></strong></span>
                        <span><i class="fas fa-sync"></i> Tested: <strong><?= $p['last_tested_at'] ? e(formatDateTime((string)$p['last_tested_at'])) : 'Never' ?></strong></span>
                        <span><i class="fas fa-fire"></i> Total Calls: <strong><?= (int)$p['total_requests'] ?></strong></span>
                    </div>

                    <!-- Test Result Container -->
                    <div id="test-result-<?= htmlspecialchars($p['provider_key']) ?>" style="display:none; margin-bottom:12px; padding:10px; border-radius:8px; font-size:12px;"></div>

                    <!-- Action Buttons -->
                    <div class="nh-d-flex nh-gap-8">
                        <button type="submit" class="btn btn-primary btn-sm nh-flex-1 nh-br-8 nh-fw-600">
                            <i class="fas fa-save"></i> Save
                        </button>
                        <button type="button" class="btn btn-outline btn-sm nh-flex-1 nh-br-8 nh-fw-600" data-csp-click="testLlmConnection" data-csp-arg0="<?= htmlspecialchars($p['provider_key']) ?>" data-csp-arg1-type="this">
                            <i class="fas fa-plug"></i> Test Ping
                        </button>
                    </div>
                </form>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<!-- ========================================================================= -->
<!-- SECTION 4: INTERACTIVE AI PLAYGROUND (LIVE PROMPT SANDBOX)               -->
<!-- ========================================================================= -->
<div id="playground-section" class="dashboard-card nh-p-24 nh-br-14 nh-b-border nh-bg-card nh-mb-28">
    <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px; margin-bottom:20px; border-bottom:1px solid var(--border-color); padding-bottom:14px;">
        <div class="nh-d-flex nh-ai-center nh-gap-12">
            <div style="width:36px; height:36px; border-radius:10px; background:rgba(16,185,129,0.12); color:#10b981; display:flex; align-items:center; justify-content:center; font-size:18px;">
                <i class="fas fa-terminal"></i>
            </div>
            <div>
                <h2 style="font-size:1.15rem; font-weight:700; margin:0; color:var(--text-primary);">Live AI Execution Playground</h2>
                <span class="nh-fs-12 nh-c-sec">Directly test prompts and model outputs across any connected LLM without affecting production workflows.</span>
            </div>
        </div>
        <div id="playground-status" class="nh-fs-12 nh-fw-600 nh-c-muted">
            Ready
        </div>
    </div>

    <div class="grid grid-2 gap-3" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(min(100%, 300px), 1fr)); gap:20px;">
        <!-- Left Column: Input Form -->
        <div>
            <div class="nh-mb-14">
                <label class="nh-d-block nh-fs-12 nh-fw-600 nh-mb-6 nh-c-text">
                    Select Provider to Test
                </label>
                <select id="playground-provider" aria-label="Playground AI provider" class="form-control nh-w-100 nh-br-8 nh-p-8-12 nh-b-border nh-bg-main nh-fs-13">
                    <?php foreach ($providers as $p): ?>
                        <option value="<?= htmlspecialchars($p['provider_key']) ?>" <?= ($settings['ai_provider'] === $p['provider_key']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($p['name']) ?> (<?= htmlspecialchars($p['model']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="nh-mb-14">
                <label for="playground-system" class="nh-d-block nh-fs-12 nh-fw-600 nh-mb-6 nh-c-text">
                    System Persona / Instruction
                </label>
                <input type="text" id="playground-system" value="You are an intelligent, helpful AI assistant for <?= e(function_exists('siteBrandName') ? siteBrandName() : 'Job Portal') ?> Job Portal. Provide concise, high-impact responses." class="form-control nh-w-100 nh-br-8 nh-p-8-12 nh-b-border nh-bg-main nh-fs-13">
            </div>

            <div class="nh-mb-14">
                <label for="playground-prompt" class="nh-d-block nh-fs-12 nh-fw-600 nh-mb-6 nh-c-text">
                    User Prompt
                </label>
                <textarea id="playground-prompt" rows="5" class="form-control" placeholder="Enter your prompt here (e.g., Write a 3-bullet summary of key requirements for a Senior Full Stack PHP Developer)..." style="width:100%; border-radius:8px; padding:10px 12px; border:1px solid var(--border-color); background:var(--bg-main); font-size:13px; resize:vertical;"></textarea>
            </div>

            <div class="nh-d-flex nh-gap-12 nh-mb-16">
                <div class="nh-flex-1">
                    <label for="playground-temp" class="nh-d-block nh-fs-11 nh-fw-600 nh-mb-4 nh-c-sec">Temperature</label>
                    <input type="number" id="playground-temp" min="0" max="1" step="0.1" value="0.4" class="form-control" style="width:100%; border-radius:8px; padding:6px 10px; border:1px solid var(--border-color); background:var(--bg-main); font-size:12px;">
                </div>
                <div class="nh-flex-1">
                    <label for="playground-tokens" class="nh-d-block nh-fs-11 nh-fw-600 nh-mb-4 nh-c-sec">Max Tokens</label>
                    <input type="number" id="playground-tokens" min="50" max="2000" step="50" value="400" class="form-control" style="width:100%; border-radius:8px; padding:6px 10px; border:1px solid var(--border-color); background:var(--bg-main); font-size:12px;">
                </div>
            </div>

            <button type="button" id="playground-btn" data-csp-click="executePlaygroundPrompt" class="btn btn-primary nh-w-100 nh-br-10 nh-fw-700 nh-p-10-20">
                <i class="fas fa-play"></i> Execute Live Prompt
            </button>
        </div>

        <!-- Right Column: Output Console -->
        <div class="nh-d-flex nh-flex-col">
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-6">
                <label class="nh-fs-12 nh-fw-600 nh-c-text nh-m-0">
                    Model Output
                </label>
                <div id="playground-meta" class="nh-fs-11 nh-c-muted nh-ff-mono">
                    Latency: -- ms
                </div>
            </div>
            <div id="playground-output" style="flex:1; min-height:220px; background:var(--bg-main); border:1px solid var(--border-color); border-radius:10px; padding:14px; font-size:13px; font-family:monospace; white-space:pre-wrap; overflow-y:auto; color:var(--text-primary);">
// Model output will appear here after execution...
            </div>
            <div class="nh-mt-8 nh-d-flex nh-jc-end">
                <button type="button" data-csp-click="copyPlaygroundOutput" class="btn btn-outline btn-sm nh-br-8 nh-fs-12">
                    <i class="fas fa-copy"></i> Copy Output
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ========================================================================= -->
<!-- SECTION 5: INVOCATION TELEMETRY & AUDIT LOGS TABLE                        -->
<!-- ========================================================================= -->
<div class="dashboard-card nh-p-24 nh-br-14 nh-b-border nh-bg-card">
    <div class="nh-d-flex nh-ai-center nh-jc-between nh-flex-wrap nh-gap-12 nh-mb-16">
        <div class="nh-d-flex nh-ai-center nh-gap-12">
            <div style="width:36px; height:36px; border-radius:10px; background:rgba(59,130,246,0.12); color:#3b82f6; display:flex; align-items:center; justify-content:center; font-size:18px;">
                <i class="fas fa-history"></i>
            </div>
            <div>
                <h2 style="font-size:1.15rem; font-weight:700; margin:0; color:var(--text-primary);">Recent AI Invocations &amp; Telemetry Logs</h2>
                <span class="nh-fs-12 nh-c-sec">Real-time audit trail of all AI operations executed across the application.</span>
            </div>
        </div>
    </div>

    <div class="nh-ovx-auto" tabindex="0">
        <table class="table nh-w-100 nh-b-collapse nh-fs-13">
            <thead>
                <tr style="border-bottom:2px solid var(--border-color); text-align:left;">
                    <th class="nh-p-10-12 nh-fs-11 nh-tt-upper nh-c-muted">Status</th>
                    <th class="nh-p-10-12 nh-fs-11 nh-tt-upper nh-c-muted">Provider &amp; Model</th>
                    <th class="nh-p-10-12 nh-fs-11 nh-tt-upper nh-c-muted">Feature / Source</th>
                    <th class="nh-p-10-12 nh-fs-11 nh-tt-upper nh-c-muted">Latency</th>
                    <th class="nh-p-10-12 nh-fs-11 nh-tt-upper nh-c-muted">Prompt Preview</th>
                    <th class="nh-p-10-12 nh-fs-11 nh-tt-upper nh-c-muted">Timestamp</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                    <tr>
                        <td colspan="6" class="nh-p-24 nh-ta-center nh-c-muted">
                            <i class="fas fa-inbox nh-fs-24 nh-mb-8 nh-d-block"></i>
                            No AI invocations recorded yet. Run a prompt in the playground or test a connection above.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($logs as $log): ?>
                        <tr class="nh-bb-border">
                            <td style="padding:10px 12px; vertical-align:top;">
                                <?php if ($log['status'] === 'success'): ?>
                                    <span style="display:inline-block; font-size:11px; font-weight:700; background:rgba(16,185,129,0.12); color:#047857; padding:2px 8px; border-radius:6px;">
                                        <i class="fas fa-check"></i> Success
                                    </span>
                                <?php elseif ($log['status'] === 'fallback'): ?>
                                    <span style="display:inline-block; font-size:11px; font-weight:700; background:rgba(245,158,11,0.12); color:#92400e; padding:2px 8px; border-radius:6px;">
                                        <i class="fas fa-random"></i> Fallback
                                    </span>
                                <?php else: ?>
                                    <span style="display:inline-block; font-size:11px; font-weight:700; background:rgba(239,68,68,0.12); color:#b91c1c; padding:2px 8px; border-radius:6px;">
                                        <i class="fas fa-times"></i> Failed
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td style="padding:10px 12px; vertical-align:top;">
                                <strong style="color:var(--text-primary); text-transform:capitalize;"><?= htmlspecialchars($log['provider_key']) ?></strong>
                                <span class="nh-d-block nh-fs-11 nh-c-muted nh-ff-mono"><?= htmlspecialchars($log['model'] ?? 'default') ?></span>
                            </td>
                            <td style="padding:10px 12px; vertical-align:top;">
                                <span class="nh-fs-12 nh-fw-600 nh-c-sec"><?= htmlspecialchars($log['feature']) ?></span>
                            </td>
                            <td style="padding:10px 12px; vertical-align:top; font-family:monospace; font-size:12px;">
                                <?= (int)$log['latency_ms'] ?> ms
                            </td>
                            <td class="nh-maxw-320" style="padding:10px 12px; vertical-align:top">
                                <div class="nh-fs-12 nh-c-text nh-text-ellipsis nh-ov-hidden nh-ws-nowrap" title="<?= htmlspecialchars($log['prompt_preview'] ?? '') ?>">
                                    <?= htmlspecialchars($log['prompt_preview'] ?? '') ?>
                                </div>
                                <?php if (!empty($log['error_message'])): ?>
                                    <span class="nh-fs-11 nh-c-red nh-d-block nh-mt-2"><?= htmlspecialchars($log['error_message']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td style="padding:10px 12px; vertical-align:top; font-size:11px; color:var(--text-muted); white-space:nowrap;">
                                <?= e(formatDateTime((string)$log['created_at'])) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
(function () {
'use strict';
function escHtml(v) {
    return String(v == null ? '' : v)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}
// Get CSRF Token
function getCsrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    if (meta && meta.content) return meta.content;
    const input = document.querySelector('input[name="_csrf_token"]');
    return input ? input.value : '';
}

// Toggle API Key visibility
function toggleKeyVisibility(inputId, btn) {
    const input = document.getElementById(inputId);
    if (!input) return;
    if (input.type === 'password') {
        input.type = 'text';
        btn.innerHTML = '<i class="fas fa-eye-slash"></i>';
    } else {
        input.type = 'password';
        btn.innerHTML = '<i class="fas fa-eye"></i>';
    }
}

// Test Connection via AJAX
function testLlmConnection(providerKey, btn) {
    const origHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Testing...';
    
    const resultBox = document.getElementById('test-result-' + providerKey);
    if (resultBox) {
        resultBox.style.display = 'none';
        resultBox.className = '';
    }

    const csrf = getCsrfToken();
    const formData = new FormData();
    formData.append('provider_key', providerKey);
    formData.append('_csrf_token', csrf);

    fetch('<?= url('/admin/llm/test') ?>', {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': csrf
        },
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        btn.disabled = false;
        btn.innerHTML = origHtml;
        if (resultBox) {
            resultBox.style.display = 'block';
            if (data.success) {
                resultBox.style.background = 'rgba(16,185,129,0.12)';
                resultBox.style.border = '1px solid #10b981';
                resultBox.style.color = '#10b981';
                resultBox.innerHTML = '<strong><i class="fas fa-check-circle"></i> Connected!</strong> ' + escHtml(data.message || 'Ping successful.') + ' (' + escHtml(data.latency_ms || 0) + ' ms)<br><small style="color:var(--text-secondary);">' + escHtml(data.sample_response || '') + '</small>';
            } else {
                resultBox.style.background = 'rgba(239,68,68,0.12)';
                resultBox.style.border = '1px solid #ef4444';
                resultBox.style.color = '#ef4444';
                resultBox.innerHTML = '<strong><i class="fas fa-times-circle"></i> Failed:</strong> ' + escHtml(data.message || 'Connection error');
            }
        }
    })
    .catch(err => {
        btn.disabled = false;
        btn.innerHTML = origHtml;
        if (resultBox) {
            resultBox.style.display = 'block';
            resultBox.style.background = 'rgba(239,68,68,0.12)';
            resultBox.style.border = '1px solid #ef4444';
            resultBox.style.color = '#ef4444';
            resultBox.innerHTML = '<strong><i class="fas fa-times-circle"></i> Error:</strong> Request failed. Please check network/server logs.';
        }
    });
}

// Execute Playground Prompt
function executePlaygroundPrompt() {
    const btn = document.getElementById('playground-btn');
    const promptInput = document.getElementById('playground-prompt');
    const systemInput = document.getElementById('playground-system');
    const providerSelect = document.getElementById('playground-provider');
    const tempInput = document.getElementById('playground-temp');
    const tokensInput = document.getElementById('playground-tokens');
    const outputBox = document.getElementById('playground-output');
    const metaBox = document.getElementById('playground-meta');
    const statusBox = document.getElementById('playground-status');

    const promptText = promptInput.value.trim();
    if (!promptText) {
        if (statusBox) {
            statusBox.textContent = 'Please enter a prompt to test.';
            statusBox.style.color = '#ef4444';
        }
        if (typeof window.showToast === 'function') {
            window.showToast('Please enter a prompt to test.', 'warning');
        }
        promptInput.focus();
        return;
    }

    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Generating Response...';
    statusBox.innerText = 'Querying ' + providerSelect.value + '...';
    outputBox.innerText = 'Executing prompt across ' + providerSelect.value + ' model...';

    const csrf = getCsrfToken();
    const formData = new FormData();
    formData.append('provider', providerSelect.value);
    formData.append('prompt', promptText);
    formData.append('system_prompt', systemInput.value);
    formData.append('temperature', tempInput.value);
    formData.append('max_tokens', tokensInput.value);
    formData.append('_csrf_token', csrf);

    const startTime = performance.now();

    fetch('<?= url('/admin/llm/prompt') ?>', {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': csrf
        },
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-play"></i> Execute Live Prompt';
        const clientLatency = Math.round(performance.now() - startTime);

        if (data.success) {
            outputBox.innerText = data.output;
            metaBox.innerText = 'Latency: ' + (data.latency_ms || clientLatency) + ' ms | Provider: ' + (data.provider || providerSelect.value);
            statusBox.innerText = 'Success (200 OK)';
            statusBox.style.color = '#10b981';
        } else {
            outputBox.innerText = 'Error: ' + (data.message || 'Execution failed');
            metaBox.innerText = 'Latency: ' + clientLatency + ' ms';
            statusBox.innerText = 'Execution Failed';
            statusBox.style.color = '#ef4444';
        }
    })
    .catch(err => {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-play"></i> Execute Live Prompt';
        outputBox.innerText = 'Network error or server exception during execution.';
        statusBox.innerText = 'Network Error';
        statusBox.style.color = '#ef4444';
    });
}

// Copy Playground Output
function copyPlaygroundOutput() {
    const outEl = document.getElementById('playground-output');
    const statusBox = document.getElementById('playground-status');
    const text = outEl ? outEl.innerText : '';
    if (!text) return;
    navigator.clipboard.writeText(text).then(() => {
        if (statusBox) {
            statusBox.textContent = 'Copied to clipboard';
            statusBox.style.color = '#10b981';
        }
        if (typeof window.showToast === 'function') {
            window.showToast('Model output copied to clipboard!', 'success');
        }
    }).catch(() => {
        if (statusBox) {
            statusBox.textContent = 'Clipboard permission denied; please copy manually.';
            statusBox.style.color = '#f59e0b';
        }
        if (typeof window.showToast === 'function') {
            window.showToast('Could not copy automatically. Please select and copy manually.', 'warning');
        }
    });
}
if (window.NexHireActions) {
    window.NexHireActions.register({
        toggleKeyVisibility: toggleKeyVisibility,
        testLlmConnection: testLlmConnection,
        executePlaygroundPrompt: executePlaygroundPrompt,
        copyPlaygroundOutput: copyPlaygroundOutput
    });
}
})();
</script>
