<div class="dashboard-header nh-mb-24">
    <a href="<?= url('/recruiter/ads') ?>" class="nh-d-iflex nh-ai-center nh-gap-6 nh-c-muted nh-fs-14 nh-td-none nh-mb-8">
        <i class="fas fa-arrow-left"></i> Back to Ads &amp; Campaigns
    </a>
    <h1 class="page-title" style="margin:0; font-size:24px; font-weight:700; color:var(--text-main);">
        <i class="fas fa-rocket nh-c-primary nh-mr-8"></i> Launch an Advertising Campaign
    </h1>
    <p class="text-muted" style="margin:4px 0 0 0; font-size:14px;">
        Reach 10x more high-intent candidates across high-visibility homepage strips, search top pins, and responsive banner placements.
    </p>
</div>

<form id="promoteForm" method="POST" action="<?= url('/recruiter/ads/hold') ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>

    <div class="ads-promote-layout">
        
        <!-- Left Column: Steps -->
        <div class="nh-d-flex nh-flex-col nh-gap-20 nh-min-w-0">
            
            <!-- Step 1: Choose Ad Format -->
            <div class="card nh-p-24 nh-br-12 nh-bg-card nh-b-border">
                <div class="nh-d-flex nh-ai-center nh-gap-10 nh-mb-16">
                    <div style="width:28px; height:28px; border-radius:50%; background:var(--primary); color:#fff; display:flex; align-items:center; justify-content:center; font-weight:700; font-size:14px;">1</div>
                    <h2 style="margin:0; font-size:18px; font-weight:600; color:var(--text-main);">Select Campaign Format</h2>
                </div>

                <!-- Format Selection Grid -->
                <div class="nh-grid-fit-180 nh-gap-12 nh-mb-20">
                    <label class="format-card" id="format_card_sponsored_job" style="border:2px solid var(--primary); border-radius:10px; padding:14px; cursor:pointer; background:rgba(var(--primary-rgb, 99, 102, 241), 0.05); transition:all 0.2s ease;">
                        <input type="radio" name="ad_type" value="sponsored_job" checked style="display:none;" data-csp-change="switchAdType" data-csp-arg0="sponsored_job">
                        <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-6">
                            <i class="fas fa-briefcase nh-c-primary nh-fs-18"></i>
                            <strong style="color:var(--text-main); font-size:14px;">Sponsored Job</strong>
                        </div>
                        <div class="nh-fs-12 nh-c-muted nh-lh-14">
                            Boost an active job listing into homepage strip &amp; top of search.
                        </div>
                    </label>

                    <label class="format-card" id="format_card_banner_image" style="border:2px solid var(--border-color); border-radius:10px; padding:14px; cursor:pointer; background:var(--bg-secondary); transition:all 0.2s ease;">
                        <input type="radio" name="ad_type" value="banner_image" style="display:none;" data-csp-change="switchAdType" data-csp-arg0="banner_image">
                        <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-6">
                            <i class="fas fa-image nh-c-primary nh-fs-18"></i>
                            <strong style="color:var(--text-main); font-size:14px;">Banner Graphic</strong>
                        </div>
                        <div class="nh-fs-12 nh-c-muted nh-lh-14">
                            Upload custom branded creative with headline and link.
                        </div>
                    </label>

                    <label class="format-card" id="format_card_company_spotlight" style="border:2px solid var(--border-color); border-radius:10px; padding:14px; cursor:pointer; background:var(--bg-secondary); transition:all 0.2s ease;">
                        <input type="radio" name="ad_type" value="company_spotlight" style="display:none;" data-csp-change="switchAdType" data-csp-arg0="company_spotlight">
                        <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-6">
                            <i class="fas fa-building nh-c-primary nh-fs-18"></i>
                            <strong style="color:var(--text-main); font-size:14px;">Company Spotlight</strong>
                        </div>
                        <div class="nh-fs-12 nh-c-muted nh-lh-14">
                            Feature your employer profile and hiring culture.
                        </div>
                    </label>
                </div>

                <!-- Conditional Format Fields -->
                <!-- 1. Sponsored Job Option -->
                <div id="section_sponsored_job">
                    <?php if (empty($activeJobs)): ?>
                        <div class="nh-p-16 nh-br-10" style="background:rgba(180,83,9,0.08); border:1px solid rgba(180,83,9,0.28); color:var(--text-primary); font-size:13.5px;">
                            <div class="nh-fw-700 nh-mb-4" style="color:#b45309;"><i class="fas fa-exclamation-triangle nh-mr-4"></i> No Active Jobs Available to Sponsor</div>
                            <p class="nh-m-0 nh-mb-10 nh-c-sec">You need at least one active, published job listing before launching a Sponsored Job campaign (or choose Banner Graphic / Company Spotlight above).</p>
                            <a href="<?= e(url('/recruiter/jobs/post')) ?>" class="btn btn-primary btn-sm"><i class="fas fa-plus"></i> Post a Job</a>
                        </div>
                    <?php else: ?>
                        <label for="job_id" class="nh-d-block nh-fs-13 nh-fw-600 nh-c-muted nh-mb-8">
                            Select Active Job Listing <span class="nh-c-danger">*</span>
                        </label>
                        <select name="job_id" id="job_id" class="form-control" style="width:100%; padding:10px 14px; border-radius:8px; border:1px solid var(--border-color); background:var(--bg-main); color:var(--text-main); font-size:14px;">
                            <?php foreach ($activeJobs as $j): ?>
                                <option value="<?= (int)$j['id'] ?>" data-title="<?= e($j['title']) ?>" data-location="<?= e($j['location_text'] ?: 'Remote') ?>" <?= ($j['id'] == $selectedJobId) ? 'selected' : '' ?>>
                                    <?= e($j['title']) ?> (ID: #<?= (int)$j['id'] ?> — <?= e($j['location_text'] ?: 'Remote/Flexible') ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>

                <!-- 2. Banner Image Option -->
                <div id="section_banner_image" style="display:none; flex-direction:column; gap:14px;">
                    <div>
                        <label for="creative_image" class="nh-d-block nh-fs-13 nh-fw-600 nh-c-muted nh-mb-8">
                            Upload Creative Banner Image <span class="nh-c-danger">*</span>
                        </label>
                        <input type="file" name="creative_image" id="creative_image" accept="image/jpeg,image/png,image/webp" class="form-control" style="width:100%; padding:8px 12px; border-radius:8px; border:1px solid var(--border-color); background:var(--bg-main); color:var(--text-main); font-size:13px;" data-csp-change="previewSelectedImage" data-csp-arg0-type="this">
                        <div class="nh-fs-11 nh-c-muted nh-mt-4">
                            Accepted formats: JPEG, PNG, WebP (Max 2MB). Recommended dimensions: 728x90 or 300x250.
                        </div>
                        <div id="imagePreviewContainer" style="display:none; margin-top:10px;">
                            <img id="imagePreview" alt="Banner Preview" width="300" height="100" style="display:none; width:auto; height:auto; max-width:100%; max-height:100px; border-radius:6px; border:1px solid var(--border-color);" loading="lazy" decoding="async">
                        </div>
                    </div>

                    <div>
                        <label for="headline" class="nh-d-block nh-fs-13 nh-fw-600 nh-c-muted nh-mb-8">
                            Banner Headline <span class="nh-c-danger">*</span>
                        </label>
                        <input type="text" name="headline" id="headline" placeholder="e.g. Join the Engineering Team at TechNova" class="form-control" style="width:100%; padding:10px 14px; border-radius:8px; border:1px solid var(--border-color); background:var(--bg-main); color:var(--text-main); font-size:14px;">
                    </div>

                    <div>
                        <label for="destination_url" class="nh-d-block nh-fs-13 nh-fw-600 nh-c-muted nh-mb-8">
                            Destination / Landing Page URL <span class="nh-c-danger">*</span>
                        </label>
                        <input type="url" name="destination_url" id="destination_url" placeholder="https://yourcompany.com/careers" class="form-control" style="width:100%; padding:10px 14px; border-radius:8px; border:1px solid var(--border-color); background:var(--bg-main); color:var(--text-main); font-size:14px;">
                    </div>
                </div>

                <!-- 3. Company Spotlight Option -->
                <div id="section_company_spotlight" style="display:none;">
                    <div style="padding:14px; border-radius:8px; background:rgba(var(--primary-rgb, 99, 102, 241), 0.08); border:1px solid rgba(var(--primary-rgb, 99, 102, 241), 0.2); display:flex; align-items:center; gap:14px;">
                        <?php if (!empty($company['logo_path'])): ?>
                            <img loading="lazy" decoding="async" src="<?= e($company['logo_path']) ?>" alt="Company Logo" width="48" height="48" style="width:48px; height:48px; border-radius:8px; object-fit:contain; background:#fff; padding:4px;">
                        <?php else: ?>
                            <div style="width:48px; height:48px; border-radius:8px; background:var(--primary); color:#fff; display:flex; align-items:center; justify-content:center; font-weight:700; font-size:18px;">
                                <?= e(mb_substr((string)$company['name'] ?? 'C', 0, 1)) ?>
                            </div>
                        <?php endif; ?>
                        <div>
                            <div style="font-weight:700; font-size:15px; color:var(--text-main);"><?= e($company['name'] ?? 'Your Verified Company') ?></div>
                            <div class="nh-fs-12 nh-c-muted">Verified KYC Employer &bull; Promotes your public employer brand &amp; all active job listings</div>
                        </div>
                    </div>
                </div>

            </div>

            <!-- Step 2: Pick Placement Slot -->
            <div class="card nh-p-24 nh-br-12 nh-bg-card nh-b-border">
                <div class="nh-d-flex nh-ai-center nh-gap-10 nh-mb-16">
                    <div style="width:28px; height:28px; border-radius:50%; background:var(--primary); color:#fff; display:flex; align-items:center; justify-content:center; font-weight:700; font-size:14px;">2</div>
                    <h2 style="margin:0; font-size:18px; font-weight:600; color:var(--text-main);">Choose Promotion Placement</h2>
                </div>

                <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(min(100%, 240px), 1fr)); gap:14px;">
                    <?php foreach ($placements as $idx => $p): ?>
                        <label class="placement-card" style="border:2px solid <?= ($idx === 0) ? 'var(--primary)' : 'var(--border-color)' ?>; border-radius:10px; padding:16px; cursor:pointer; background:<?= ($idx === 0) ? 'rgba(var(--primary-rgb, 99, 102, 241), 0.05)' : 'var(--bg-secondary)' ?>; position:relative; transition:all 0.2s ease;">
                            <input type="radio" name="placement_id" value="<?= (int)$p['id'] ?>" data-name="<?= e($p['name']) ?>" data-desktop="<?= e($p['desktop_dimensions'] ?? '728x90') ?>" data-mobile="<?= e($p['mobile_dimensions'] ?? '320x50') ?>" <?= ($idx === 0) ? 'checked' : '' ?> style="position:absolute; top:16px; right:16px;" data-csp-change="updateSelection">
                            <div style="font-weight:700; font-size:15px; color:var(--text-main); margin-bottom:4px; padding-right:24px;">
                                <?= e($p['name']) ?>
                            </div>
                            <div class="nh-fs-12 nh-c-muted nh-mb-12 nh-lh-14">
                                <?= e($p['description']) ?>
                            </div>
                            <div class="nh-d-flex nh-flex-wrap nh-gap-8 nh-fs-11">
                                <span style="background:rgba(99,102,241,0.1); color:#4338ca; padding:2px 8px; border-radius:4px; font-weight:600;">
                                    <i class="fas fa-desktop"></i> <?= e($p['desktop_dimensions'] ?? '728x90') ?>
                                </span>
                                <span style="background:rgba(16,185,129,0.1); color:#047857; padding:2px 8px; border-radius:4px; font-weight:600;">
                                    <i class="fas fa-layer-group"></i> Max: <?= (int)$p['max_concurrent'] ?> Spots
                                </span>
                            </div>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Step 3: Pick Start Date & Duration Package -->
            <div class="card nh-p-24 nh-br-12 nh-bg-card nh-b-border">
                <div class="nh-d-flex nh-ai-center nh-gap-10 nh-mb-16">
                    <div style="width:28px; height:28px; border-radius:50%; background:var(--primary); color:#fff; display:flex; align-items:center; justify-content:center; font-weight:700; font-size:14px;">3</div>
                    <h2 style="margin:0; font-size:18px; font-weight:600; color:var(--text-main);">Select Dates &amp; Duration Package</h2>
                </div>

                <div class="ads-promote-two-col">
                    <div class="form-group nh-m-0">
                        <label for="start_date" class="nh-d-block nh-fs-13 nh-fw-600 nh-c-muted nh-mb-8">
                            Start Date <span class="nh-c-danger">*</span>
                        </label>
                        <input type="date" name="start_date" id="start_date" class="form-control" 
                               value="<?= date('Y-m-d') ?>" min="<?= date('Y-m-d') ?>" 
                               style="width:100%; padding:10px 14px; border-radius:8px; border:1px solid var(--border-color); background:var(--bg-main); color:var(--text-main); font-size:14px;" 
                               required data-csp-change="checkAvailability">
                    </div>

                    <div class="form-group nh-m-0">
                        <label for="package_id" class="nh-d-block nh-fs-13 nh-fw-600 nh-c-muted nh-mb-8">
                            Duration Package <span class="nh-c-danger">*</span>
                        </label>
                        <select name="package_id" id="package_id" class="form-control" style="width:100%; padding:10px 14px; border-radius:8px; border:1px solid var(--border-color); background:var(--bg-main); color:var(--text-main); font-size:14px;" required data-csp-change="checkAvailability">
                            <?php $promoteCurSym = function_exists('currencySymbol') ? currencySymbol() : '₹'; ?>
                            <?php foreach ($packages as $pkg): ?>
                                <option value="<?= (int)$pkg['id'] ?>" data-price="<?= (float)$pkg['price'] ?>" data-days="<?= (int)$pkg['duration_days'] ?>">
                                    <?= e($pkg['name']) ?> (<?= (int)$pkg['duration_days'] ?> Days — <?= e(formatCurrency((float)$pkg['price'])) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- Live Availability Feedback Banner -->
                <div id="availabilityNotice" style="padding:14px 16px; border-radius:8px; background:rgba(16, 185, 129, 0.1); border:1px solid rgba(16, 185, 129, 0.25); color:#047857; font-size:13px; display:flex; align-items:center; gap:10px;">
                    <i class="fas fa-check-circle nh-fs-16"></i>
                    <span id="availabilityText">Checking live slot capacity...</span>
                </div>
            </div>

            <!-- Step 4: Audience & Targeting Options (Optional) -->
            <div class="card nh-p-24 nh-br-12 nh-bg-card nh-b-border">
                <div class="nh-d-flex nh-ai-center nh-gap-10 nh-mb-16">
                    <div style="width:28px; height:28px; border-radius:50%; background:var(--primary); color:#fff; display:flex; align-items:center; justify-content:center; font-weight:700; font-size:14px;">4</div>
                    <h2 style="margin:0; font-size:18px; font-weight:600; color:var(--text-main);">Targeting &amp; Delivery (Optional)</h2>
                </div>

                <div class="ads-promote-two-col nh-mb-0">
                    <div>
                        <label for="target_devices" class="nh-d-block nh-fs-13 nh-fw-600 nh-c-muted nh-mb-8">
                            Device Targeting
                        </label>
                        <select name="target_devices" id="target_devices" class="form-control" style="width:100%; padding:10px 14px; border-radius:8px; border:1px solid var(--border-color); background:var(--bg-main); color:var(--text-main); font-size:14px;">
                            <option value="all">All Devices (Desktop &amp; Mobile)</option>
                            <option value="desktop">Desktop Only</option>
                            <option value="mobile">Mobile Devices Only</option>
                        </select>
                    </div>

                    <div>
                        <label for="target_categories" class="nh-d-block nh-fs-13 nh-fw-600 nh-c-muted nh-mb-8">
                            Category Matching
                        </label>
                        <select name="target_categories" id="target_categories" class="form-control" style="width:100%; padding:10px 14px; border-radius:8px; border:1px solid var(--border-color); background:var(--bg-main); color:var(--text-main); font-size:14px;">
                            <option value="">All Categories (General Run of Site)</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= e($cat['slug']) ?>"><?= e($cat['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>

        </div>

        <!-- Right Column: Order & Pricing Breakdown Card -->
        <div class="nh-min-w-0">
            <div class="card" style="padding:24px; border-radius:12px; background:var(--bg-card); border:1px solid var(--border-color); position:sticky; top:24px; box-shadow:0 8px 24px rgba(0,0,0,0.06);">
                <h3 style="margin:0 0 16px 0; font-size:17px; font-weight:700; color:var(--text-main); display:flex; align-items:center; gap:8px;">
                    <i class="fas fa-file-invoice-dollar nh-c-primary"></i> Price Summary
                </h3>

                <div class="nh-d-flex nh-flex-col nh-gap-12 nh-fs-14 nh-bb-border nh-pb-16 nh-mb-16">
                    <div class="nh-d-flex nh-jc-between nh-c-muted">
                        <span>Duration:</span>
                        <strong id="summaryDays" style="color:var(--text-main);">...</strong>
                    </div>
                    <div class="nh-d-flex nh-jc-between nh-c-muted">
                        <span>Date Range:</span>
                        <strong id="summaryDates" style="color:var(--text-main); font-size:13px;">...</strong>
                    </div>
                    <?php
                        $promoteTaxPct = class_exists('PaymentService') ? PaymentService::getTaxPercentage() : (float)(function_exists('getSetting') ? getSetting('tax_percentage', '18.00') : 18.0);
                        $promoteTaxLabel = rtrim(rtrim(number_format($promoteTaxPct, 2, '.', ''), '0'), '.');
                    ?>
                    <div class="nh-d-flex nh-jc-between nh-c-muted">
                        <span>Taxable Value:</span>
                        <strong id="summaryBasePrice" style="color:var(--text-main);"><?= e(formatCurrency(0)) ?></strong>
                    </div>
                    <div class="nh-d-flex nh-jc-between nh-c-muted">
                        <span>GST (<?= e($promoteTaxLabel) ?>%):</span>
                        <strong id="summaryGst" style="color:var(--text-main);"><?= e(formatCurrency(0)) ?></strong>
                    </div>
                </div>

                <div style="display:flex; justify-content:space-between; align-items:baseline; margin-bottom:20px;">
                    <span style="font-size:16px; font-weight:700; color:var(--text-main);">Total Payable:</span>
                    <span id="summaryTotal" class="nh-fs-24 nh-fw-800 nh-c-primary"><?= e(formatCurrency(0)) ?></span>
                </div>

                <div class="nh-mb-16">
                    <label class="nh-d-flex nh-ai-start nh-gap-8 nh-fs-12 nh-c-muted nh-cur-pointer nh-lh-14">
                        <input type="checkbox" name="accept_terms" value="1" required checked class="nh-mt-2">
                        <span>I accept the <a href="<?= url('/terms') ?>" target="_blank" class="nh-c-primary nh-td-under">Advertising Terms</a> and understand that live ad placements are strictly non-refundable once approved and activated.</span>
                    </label>
                </div>

                <button type="submit" id="submitBtn" class="btn btn-primary btn-block btn-lg" style="width:100%; padding:12px; font-size:15px; font-weight:700; border-radius:8px; box-shadow:0 4px 14px rgba(var(--primary-rgb, 99, 102, 241), 0.3);">
                    <i class="fas fa-lock"></i> Reserve Slot (15-min Hold)
                </button>

                <div class="nh-mt-14 nh-fs-11 nh-c-muted nh-ta-center nh-lh-14">
                    <i class="fas fa-shield-alt"></i> Slot is held exclusively for you during payment. Zero risk of double-booking. Tax invoice issued instantly.
                </div>
            </div>
        </div>

    </div>
</form>

<script nonce="<?= cspNonce() ?>">
function switchAdType(type) {
    document.querySelectorAll('.format-card').forEach(card => {
        card.style.borderColor = 'var(--border-color)';
        card.style.background = 'var(--bg-secondary)';
    });

    const activeCard = document.getElementById('format_card_' + type);
    if (activeCard) {
        activeCard.style.borderColor = 'var(--primary)';
        activeCard.style.background = 'rgba(var(--primary-rgb, 99, 102, 241), 0.05)';
    }

    document.getElementById('section_sponsored_job').style.display = (type === 'sponsored_job') ? 'block' : 'none';
    document.getElementById('section_banner_image').style.display = (type === 'banner_image') ? 'flex' : 'none';
    document.getElementById('section_company_spotlight').style.display = (type === 'company_spotlight') ? 'block' : 'none';
}

function previewSelectedImage(input) {
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            const img = document.getElementById('imagePreview');
            img.src = e.target.result;
            img.style.display = 'block';
            document.getElementById('imagePreviewContainer').style.display = 'block';
        };
        reader.readAsDataURL(input.files[0]);
    }
}

function updateSelection() {
    document.querySelectorAll('.placement-card').forEach(card => {
        const radio = card.querySelector('input[type="radio"]');
        if (radio && radio.checked) {
            card.style.borderColor = 'var(--primary)';
            card.style.background = 'rgba(var(--primary-rgb, 99, 102, 241), 0.05)';
        } else {
            card.style.borderColor = 'var(--border-color)';
            card.style.background = 'var(--bg-secondary)';
        }
    });
    checkAvailability();
}

async function checkAvailability() {
    const placementRadio = document.querySelector('input[name="placement_id"]:checked');
    const placementId = placementRadio ? placementRadio.value : '';
    const packageSelect = document.getElementById('package_id');
    const packageId = packageSelect ? packageSelect.value : '';
    const startDate = document.getElementById('start_date').value;

    const noticeBox = document.getElementById('availabilityNotice');
    const noticeText = document.getElementById('availabilityText');
    const submitBtn = document.getElementById('submitBtn');

    if (!placementId || !packageId || !startDate) return;

    try {
        const liveCsrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '<?= csrf_token() ?>';
        const formData = new FormData();
        formData.append('placement_id', placementId);
        formData.append('package_id', packageId);
        formData.append('start_date', startDate);
        formData.append('<?= CSRF_TOKEN_NAME ?>', liveCsrf);

        const response = await fetch('<?= url("/api/recruiter/ads/check-availability") ?>', {
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });

        const data = await response.json();

        if (data.success) {
            document.getElementById('summaryDays').innerText = data.duration_days + ' Days';
            document.getElementById('summaryDates').innerText = data.start_date + ' to ' + data.end_date;
            document.getElementById('summaryBasePrice').innerText = data.formatted_base;
            document.getElementById('summaryGst').innerText = data.formatted_gst;
            document.getElementById('summaryTotal').innerText = data.formatted_total;

            if (data.available) {
                noticeBox.style.background = 'rgba(16, 185, 129, 0.1)';
                noticeBox.style.borderColor = 'rgba(16, 185, 129, 0.25)';
                noticeBox.style.color = '#065f46';
                noticeBox.querySelector('i').className = 'fas fa-check-circle';
                noticeText.innerHTML = 'Slots available! ' + (data.max_concurrent - data.max_overlapping) + ' of ' + data.max_concurrent + ' spots open.';
                submitBtn.disabled = false;
                submitBtn.style.opacity = '1';
            } else {
                noticeBox.style.background = 'rgba(239, 68, 68, 0.1)';
                noticeBox.style.borderColor = 'rgba(239, 68, 68, 0.25)';
                noticeBox.style.color = '#b91c1c';
                noticeBox.querySelector('i').className = 'fas fa-exclamation-triangle';
                let msg = '<div>' + (data.reason || 'Requested slot is unavailable for these dates.') + '</div>';
                if (data.next_available_date) {
                    msg += '<div style="margin-top:8px;"><button type="button" class="btn btn-secondary btn-sm btn-apply-next-date" style="font-size:12px; padding:4px 10px; cursor:pointer;"><i class="fas fa-calendar-check"></i> Select Next Available Date (' + data.next_available_date + ')</button></div>';
                }
                noticeText.innerHTML = msg;
                if (data.next_available_date) {
                    noticeText.querySelector('.btn-apply-next-date')?.addEventListener('click', () => applyNextDate(data.next_available_date));
                }
                submitBtn.disabled = true;
                submitBtn.style.opacity = '0.5';
            }
        }
    } catch (e) {
        console.error('Availability check failed', e);
    }
}

function applyNextDate(dateStr) {
    const startInput = document.getElementById('start_date');
    if (startInput) {
        startInput.value = dateStr;
        checkAvailability();
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        updateSelection();
    });
} else {
    updateSelection();
}
if (window.NexHireActions) {
    window.NexHireActions.register({
        switchAdType: switchAdType,
        previewSelectedImage: previewSelectedImage,
        updateSelection: updateSelection,
        checkAvailability: checkAvailability,
        applyNextDate: applyNextDate
    });
}
</script>
