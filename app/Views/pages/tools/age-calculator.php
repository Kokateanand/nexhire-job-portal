<div style="padding-top:calc(var(--header-height) + 30px); padding-bottom:60px">
<div class="container container-narrow">
    
    <!-- Breadcrumb / Back Link -->
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-20 nh-flex-wrap nh-gap-10">
        <a href="<?= url('/tools') ?>" class="auth-back nh-d-iflex nh-ai-center nh-gap-8 nh-td-none nh-c-sec nh-fs-14 nh-fw-600">
            <i class="fas fa-arrow-left"></i> Back to Tools
        </a>
        <div style="display:inline-flex; align-items:center; gap:8px; background:rgba(243,156,18,0.1); border:1px solid rgba(243,156,18,0.25); color:#9a3412; padding:6px 14px; border-radius:30px; font-size:12px; font-weight:600">
            <i class="fas fa-landmark"></i> MPSC · UPSC · SSC · Banking · Defense Age Criteria
        </div>
    </div>
    
    <div class="glass-card fade-in-up" style="padding:36px; border:1px solid var(--border-color); border-radius:20px; box-shadow:var(--shadow-xl)">
        
        <!-- Header -->
        <div class="nh-maxw-680" style="text-align:center; margin:0 auto 30px">
            <div style="width:72px; height:72px; border-radius:20px; background:linear-gradient(135deg,#f39c12,#e67e22); display:flex; align-items:center; justify-content:center; margin:0 auto 18px; box-shadow:0 10px 25px rgba(243,156,18,0.3)">
                <i class="fas fa-calculator" style="font-size:34px; color:#fff"></i>
            </div>
            <h1 style="font-family:var(--font-heading); font-size:2.2rem; font-weight:800; color:var(--text-primary); margin-bottom:8px">
                Government Job Age Calculator
            </h1>
            <p class="nh-c-sec nh-fs-15 nh-lh-15">
                Calculate your exact age down to the day as on any recruitment cutoff date. Includes automatic reservation category age relaxations (OBC, SC, ST, EWS).
            </p>
        </div>

        <!-- Inputs Card -->
        <div class="nh-bg-sec nh-b-border nh-br-16 nh-p-24 nh-mb-28">
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(min(100%, 200px), 1fr)); gap:18px; align-items:end">
                
                <div>
                    <label for="dob" class="nh-fs-13 nh-fw-700 nh-c-text nh-d-block nh-mb-6">
                        <i class="fas fa-birthday-cake" style="color:#e67e22; margin-right:6px"></i> Date of Birth (DOB)
                    </label>
                    <input type="date" id="dob" class="form-control nh-fs-14 nh-fw-600 nh-p-10-14" data-csp-change="calculateAge">
                </div>

                <div>
                    <label for="asOn" class="nh-fs-13 nh-fw-700 nh-c-text nh-d-block nh-mb-6">
                        <i class="fas fa-calendar-check nh-c-primary nh-mr-6"></i> Age as on Cutoff Date
                    </label>
                    <input type="date" id="asOn" class="form-control nh-fs-14 nh-fw-600 nh-p-10-14" data-csp-change="calculateAge">
                </div>

                <div>
                    <label for="userCategory" class="nh-fs-13 nh-fw-700 nh-c-text nh-d-block nh-mb-6">
                        <i class="fas fa-user-tag nh-c-accent nh-mr-6"></i> Reservation Category
                    </label>
                    <select id="userCategory" class="form-control nh-fs-14 nh-fw-600 nh-p-10-14" data-csp-change="calculateAge">
                        <option value="gen" selected>General / Open / EWS</option>
                        <option value="obc">OBC (+3 Years Relaxation)</option>
                        <option value="sc_st">SC / ST (+5 Years Relaxation)</option>
                    </select>
                </div>

            </div>
        </div>

        <!-- Error Message -->
        <div id="ageError" style="display:none; padding:14px 18px; background:rgba(231,76,60,0.08); border:1.5px solid var(--danger); border-radius:12px; color:var(--danger); font-size:14px; margin-bottom:24px"></div>

        <!-- Results Area -->
        <div id="ageResult" style="display:none" class="fade-in">
            
            <!-- Age Breakdown Grid -->
            <div style="background:linear-gradient(135deg,rgba(108,99,255,0.08),rgba(0,217,165,0.08)); border:1.5px solid var(--primary); border-radius:18px; padding:28px; text-align:center; margin-bottom:28px">
                <div class="nh-fs-12 nh-fw-800 nh-tt-upper nh-ls-1 nh-c-muted nh-mb-12">Your Exact Age</div>
                
                <div class="nh-grid-fit-110 nh-gap-14 nh-mw-600" style="margin:0 auto 16px">
                    <div class="nh-bg-card nh-b-border nh-br-14 nh-p-16">
                        <div id="ageYears" style="font-size:36px; font-weight:900; color:var(--primary); line-height:1.1">0</div>
                        <div class="nh-fs-12 nh-fw-700 nh-c-muted nh-mt-4">Years</div>
                    </div>
                    <div class="nh-bg-card nh-b-border nh-br-14 nh-p-16">
                        <div id="ageMonths" style="font-size:36px; font-weight:900; color:var(--accent); line-height:1.1">0</div>
                        <div class="nh-fs-12 nh-fw-700 nh-c-muted nh-mt-4">Months</div>
                    </div>
                    <div class="nh-bg-card nh-b-border nh-br-14 nh-p-16">
                        <div id="ageDays" style="font-size:36px; font-weight:900; color:#92400e; line-height:1.1">0</div>
                        <div class="nh-fs-12 nh-fw-700 nh-c-muted nh-mt-4">Days</div>
                    </div>
                </div>

                <div id="totalDays" class="nh-fs-14 nh-fw-600 nh-c-sec"></div>
                <div id="nextBirthdayText" class="nh-fs-13 nh-c-muted nh-mt-4"></div>
            </div>

            <!-- Govt Job Eligibility Matrix -->
            <div>
                <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-16 nh-flex-wrap nh-gap-10">
                    <h2 style="font-family:var(--font-heading); font-size:1.35rem; font-weight:800; color:var(--text-primary); margin:0; display:flex; align-items:center; gap:8px">
                        <span>🏛️ Government Exam Eligibility Status</span>
                    </h2>
                    <div id="categoryRelaxationBadge" style="font-size:12px; font-weight:700; background:rgba(0,217,165,0.1); color:var(--accent); padding:4px 12px; border-radius:20px">
                        Category: General
                    </div>
                </div>

                <div id="eligibilityGrid" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(min(100%, 280px), 1fr)); gap:12px"></div>
            </div>

        </div>

    </div>

</div>
</div>

<script nonce="<?= cspNonce() ?>">
document.getElementById('asOn').value = new Date().toISOString().split('T')[0];

const govtJobs = [
    { name: 'MPSC (State Services / Rajyaseva)', min: 19, max: 38, relaxation: { obc: 3, sc_st: 5 } },
    { name: 'UPSC Civil Services (IAS/IPS)', min: 21, max: 32, relaxation: { obc: 3, sc_st: 5 } },
    { name: 'SSC CGL (Combined Graduate Level)', min: 18, max: 32, relaxation: { obc: 3, sc_st: 5 } },
    { name: 'SSC CHSL (10+2 Level)', min: 18, max: 27, relaxation: { obc: 3, sc_st: 5 } },
    { name: 'IBPS PO (Probationary Officer)', min: 20, max: 30, relaxation: { obc: 3, sc_st: 5 } },
    { name: 'IBPS Clerk (Public Sector Banks)', min: 20, max: 28, relaxation: { obc: 3, sc_st: 5 } },
    { name: 'Railway RRB NTPC', min: 18, max: 33, relaxation: { obc: 3, sc_st: 5 } },
    { name: 'Maharashtra Talathi & Saral Seva', min: 18, max: 38, relaxation: { obc: 3, sc_st: 5 } },
    { name: 'Police Constable / Sub-Inspector', min: 18, max: 28, relaxation: { obc: 3, sc_st: 5 } },
    { name: 'Indian Army / Agniveer GD', min: 17.5, max: 21, relaxation: {} },
];

function calculateAge() {
    const errorEl = document.getElementById('ageError');
    const resultEl = document.getElementById('ageResult');
    errorEl.style.display = 'none';

    const dobVal = document.getElementById('dob').value;
    const asOnVal = document.getElementById('asOn').value;
    const category = document.getElementById('userCategory').value;

    if (!dobVal || !asOnVal) {
        resultEl.style.display = 'none';
        return;
    }

    const dob = new Date(dobVal + 'T00:00:00');
    const asOn = new Date(asOnVal + 'T00:00:00');

    if (isNaN(dob.getTime()) || isNaN(asOn.getTime())) {
        errorEl.textContent = 'Invalid date selected. Please pick a valid date from the calendar.';
        errorEl.style.display = 'block';
        resultEl.style.display = 'none';
        return;
    }

    if (dob >= asOn) {
        errorEl.textContent = 'Date of birth cannot be on or after the As-On calculation date.';
        errorEl.style.display = 'block';
        resultEl.style.display = 'none';
        return;
    }

    let years = asOn.getFullYear() - dob.getFullYear();
    let months = asOn.getMonth() - dob.getMonth();
    let days = asOn.getDate() - dob.getDate();

    if (days < 0) {
        months--;
        days += new Date(asOn.getFullYear(), asOn.getMonth(), 0).getDate();
    }
    if (months < 0) {
        years--;
        months += 12;
    }

    document.getElementById('ageYears').textContent = Math.max(0, years);
    document.getElementById('ageMonths').textContent = Math.max(0, months);
    document.getElementById('ageDays').textContent = Math.max(0, days);

    const totalDays = Math.floor((asOn - dob) / (1000 * 60 * 60 * 24));
    const totalWeeks = Math.floor(totalDays / 7);
    document.getElementById('totalDays').textContent = `Total Days: ${totalDays.toLocaleString()} days (${totalWeeks.toLocaleString()} weeks)`;

    // Next Birthday
    const today = new Date();
    let nextBday = new Date(today.getFullYear(), dob.getMonth(), dob.getDate());
    if (nextBday < today) {
        nextBday.setFullYear(today.getFullYear() + 1);
    }
    const daysToBday = Math.ceil((nextBday - today) / (1000 * 60 * 60 * 24));
    const bdayLocale = (typeof window.APP_CURRENCY_LOCALE === 'string' && window.APP_CURRENCY_LOCALE) ? window.APP_CURRENCY_LOCALE : 'en-US';
    document.getElementById('nextBirthdayText').textContent = `🎂 Next birthday in ${daysToBday} days (${nextBday.toLocaleDateString(bdayLocale, { month: 'short', day: 'numeric', year: 'numeric' })})`;

    // Category Badge
    const catLabel = category === 'sc_st' ? 'SC / ST (+5 Yrs Relaxation Applied)' : category === 'obc' ? 'OBC (+3 Yrs Relaxation Applied)' : 'General / Open / EWS';
    document.getElementById('categoryRelaxationBadge').textContent = catLabel;

    // Check Eligibility Matrix
    const decimalAge = years + (months / 12) + (days / 365.25);
    let html = '';

    govtJobs.forEach(job => {
        let maxAge = job.max;
        if (category === 'obc' && job.relaxation.obc) maxAge += job.relaxation.obc;
        if (category === 'sc_st' && job.relaxation.sc_st) maxAge += job.relaxation.sc_st;

        const isEligible = decimalAge >= job.min && decimalAge <= maxAge;
        const icon = isEligible ? '<i class="fas fa-check-circle" style="color:#10b981;font-size:18px"></i>' : '<i class="fas fa-times-circle" style="color:#ef4444;font-size:18px"></i>';
        const statusBadge = isEligible 
            ? '<span style="background:rgba(16,185,129,0.1);color:#10b981;padding:4px 10px;border-radius:12px;font-size:11px;font-weight:700">Eligible</span>'
            : '<span style="background:rgba(239,68,68,0.1);color:#ef4444;padding:4px 10px;border-radius:12px;font-size:11px;font-weight:700">Over/Under Age</span>';

        html += `
            <div style="background:var(--bg-card);border:1px solid var(--border-color);border-radius:12px;padding:14px;display:flex;align-items:center;justify-content:space-between;gap:12px">
                <div style="display:flex;align-items:center;gap:12px;min-width:0">
                    ${icon}
                    <div style="min-width:0">
                        <div style="font-weight:700;font-size:13px;color:var(--text-primary);text-overflow:ellipsis;overflow:hidden;white-space:nowrap">${job.name}</div>
                        <div style="font-size:11px;color:var(--text-muted)">Age Limit: ${job.min} &ndash; ${maxAge} yrs</div>
                    </div>
                </div>
                ${statusBadge}
            </div>
        `;
    });

    document.getElementById('eligibilityGrid').innerHTML = html;
    resultEl.style.display = 'block';
}
if (window.NexHireActions) {
    window.NexHireActions.register({ calculateAge: calculateAge });
}
</script>
