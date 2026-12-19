<div class="dashboard-header nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16 nh-mb-24">
    <div>
        <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-6">
            <a href="<?= url('/admin/seo/dashboard') ?>" class="nh-c-muted nh-td-none nh-fs-13 nh-fw-500">
                <i class="fas fa-arrow-left"></i> SEO Dashboard
            </a>
            <span class="nh-c-muted nh-fs-12">/</span>
            <span class="nh-fs-13 nh-fw-600 nh-c-primary">Local SEO</span>
        </div>
        <h1 class="dashboard-title" style="font-size:1.85rem; font-weight:800; margin:0 0 6px 0; color:var(--text-primary); display:flex; align-items:center; gap:12px;">
            <i class="fas fa-map-marker-alt nh-c-primary"></i> Local SEO &amp; Google Business Profile Center
        </h1>
        <p class="dashboard-subtitle nh-maxw-850" style="margin:0; font-size:14px; color:var(--text-secondary)">
            Maintain authoritative NAP (Name, Address, Phone) consistency, generate Schema.org EmploymentAgency structured data, and optimize local search rankings.
        </p>
    </div>
</div>

<div class="grid grid-2 gap-4">
    <!-- NAP SETTINGS FORM -->
    <div class="dashboard-card nh-p-24 nh-br-14">
        <h3 style="margin:0 0 16px 0; font-size:16px; font-weight:700; color:var(--text-primary); display:flex; align-items:center; gap:8px;">
            <i class="fas fa-building nh-c-primary"></i> Business Profile (NAP Consistency)
        </h3>

        <form action="<?= url('/admin/seo/local/save') ?>" method="POST" class="nh-m-0">
            <?= csrf_field() ?>

            <div class="mb-3">
                <label for="localBizName" class="nh-d-block nh-fs-125 nh-fw-600 nh-mb-6">Official Business Name *</label>
                <?php $localDefaultBiz = function_exists('siteBrandName') ? (siteBrandName() . ' Talent Corp') : 'Talent Corp'; ?>
                <input type="text" id="localBizName" name="business_name" required value="<?= e($biz['business_name'] ?? $localDefaultBiz) ?>" class="form-control nh-w-100 nh-br-8">
            </div>

            <div class="mb-3">
                <label for="localBizStreet" class="nh-d-block nh-fs-125 nh-fw-600 nh-mb-6">Street Address</label>
                <input type="text" id="localBizStreet" name="address_street" value="<?= e($biz['address_street'] ?? '') ?>" placeholder="e.g. 102 Cyber Towers, Outer Ring Road" class="form-control nh-w-100 nh-br-8">
            </div>

            <div class="grid grid-3 gap-3 mb-3">
                <div>
                    <label for="localBizCity" class="nh-d-block nh-fs-125 nh-fw-600 nh-mb-6">City</label>
                    <input type="text" id="localBizCity" name="city" value="<?= e($biz['city'] ?? 'Bengaluru') ?>" class="form-control nh-w-100 nh-br-8">
                </div>
                <div>
                    <label for="localBizState" class="nh-d-block nh-fs-125 nh-fw-600 nh-mb-6">State</label>
                    <input type="text" id="localBizState" name="state" value="<?= e($biz['state'] ?? 'Karnataka') ?>" class="form-control nh-w-100 nh-br-8">
                </div>
                <div>
                    <label for="localBizPostal" class="nh-d-block nh-fs-125 nh-fw-600 nh-mb-6">Postal / PIN Code</label>
                    <input type="text" id="localBizPostal" name="postal_code" value="<?= e($biz['postal_code'] ?? '560066') ?>" class="form-control nh-w-100 nh-br-8">
                </div>
            </div>

            <div class="grid grid-2 gap-3 mb-3">
                <div>
                    <label for="localBizPhone" class="nh-d-block nh-fs-125 nh-fw-600 nh-mb-6">Direct Contact Phone</label>
                    <input type="text" id="localBizPhone" name="phone" value="<?= e($biz['phone'] ?? '') ?>" placeholder="e.g. +91 98765 43210" class="form-control nh-w-100 nh-br-8">
                </div>
                <div>
                    <label for="localBizEmail" class="nh-d-block nh-fs-125 nh-fw-600 nh-mb-6">Official Email</label>
                    <input type="email" id="localBizEmail" name="email" value="<?= e($biz['email'] ?? (function_exists('siteSupportEmail') ? siteSupportEmail() : 'support@example.com')) ?>" class="form-control nh-w-100 nh-br-8">
                </div>
            </div>

            <div class="mb-4">
                <label for="localOpeningHours" class="nh-d-block nh-fs-125 nh-fw-600 nh-mb-6">Opening Hours</label>
                <input id="localOpeningHours" type="text" name="opening_hours" value="<?= e($biz['opening_hours'] ?? 'Mo-Fr 09:00-18:00') ?>" placeholder="Mo-Fr 09:00-18:00" class="form-control nh-w-100 nh-br-8">
            </div>

            <button type="submit" class="btn btn-primary" style="padding:10px 22px; font-weight:700; border-radius:8px;">
                <i class="fas fa-save"></i> Save Local Business Details
            </button>
        </form>
    </div>

    <!-- JSON-LD LOCAL BUSINESS PREVIEW & GUIDANCE -->
    <div>
        <div class="dashboard-card mb-4 nh-p-24 nh-br-14 nh-mb-20">
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-12">
                <h3 class="nh-m-0 nh-fs-16 nh-fw-700 nh-c-text nh-d-flex nh-ai-center nh-gap-8">
                    <i class="fas fa-code nh-c-primary"></i> Generated LocalBusiness JSON-LD
                </h3>
                <span class="badge badge-success nh-fs-11">Schema.org Valid</span>
            </div>
            <p style="margin:0 0 12px 0; font-size:12.5px; color:var(--text-secondary);">
                This structured schema data enables rich regional results, Google Map knowledge cards, and business reviews in SERPs.
            </p>
            <pre tabindex="0" style="background:var(--bg-main); border:1px solid var(--border-color); border-radius:8px; padding:14px; font-size:11.5px; overflow-x:auto; color:var(--text-primary); max-height:220px; font-family:monospace;"><?= htmlspecialchars($schemaJson) ?></pre>
        </div>

        <div class="dashboard-card" style="padding:22px; border-radius:14px; border:1px solid var(--border-color); background:var(--bg-card);">
            <h4 style="margin:0 0 10px 0; font-size:14px; font-weight:700; color:var(--text-primary); display:flex; align-items:center; gap:8px;">
                <i class="fas fa-check-circle nh-c-green"></i> Google Business Profile Optimization Checklist
            </h4>
            <ul style="margin:0; padding-left:18px; font-size:12.5px; line-height:1.7; color:var(--text-secondary);">
                <li>Ensure phone and street address match your exact Google Business Profile listing character-for-character.</li>
                <li>Verify your primary category is selected as <strong>Employment Agency</strong> or <strong>Recruiter</strong>.</li>
                <li>Add verified local candidate reviews with rich snippet schema attributes.</li>
            </ul>
        </div>
    </div>
</div>
