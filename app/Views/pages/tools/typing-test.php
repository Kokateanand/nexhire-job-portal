<div style="padding-top:calc(var(--header-height) + 25px); padding-bottom:60px">
<div class="container container-medium">
    
    <!-- Top Bar: Back & Badge -->
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-20 nh-flex-wrap nh-gap-10">
        <a href="<?= url('/tools') ?>" class="auth-back nh-d-iflex nh-ai-center nh-gap-8 nh-td-none nh-c-sec nh-fs-14 nh-fw-600">
            <i class="fas fa-arrow-left"></i> Back to Tools
        </a>
        <div style="display:inline-flex; align-items:center; gap:8px; background:rgba(155,89,182,0.1); border:1px solid rgba(155,89,182,0.25); color:#6d28d9; padding:6px 14px; border-radius:30px; font-size:12px; font-weight:600">
            <i class="fas fa-keyboard"></i> Govt Exam & Data Entry Practice · Live Error Tracking
        </div>
    </div>

    <!-- Main Container Card -->
    <div class="glass-card fade-in-up" style="padding:32px; border:1px solid var(--border-color); border-radius:22px; box-shadow:var(--shadow-xl)">
        
        <!-- Header & Description -->
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px; margin-bottom:24px; border-bottom:1px solid var(--border-color); padding-bottom:20px">
            <div>
                <h1 style="font-family:var(--font-heading); font-size:1.9rem; font-weight:800; color:var(--text-primary); margin-bottom:4px; display:flex; align-items:center; gap:10px">
                    <span>⌨️ Typing Speed Test & Accuracy Analyzer</span>
                </h1>
                <p class="nh-c-sec nh-fs-14 nh-m-0">
                    Practice real-time keyboard speed (WPM) and accuracy for SSC, MPSC, Banking, and Corporate data entry examinations.
                </p>
            </div>

            <!-- Duration & Category Controls -->
            <div class="nh-d-flex nh-gap-12 nh-ai-center nh-flex-wrap">
                <div>
                    <label for="durationSelect" class="nh-fs-11 nh-fw-700 nh-c-muted nh-tt-upper nh-d-block nh-mb-4">Duration</label>
                    <select id="durationSelect" aria-label="Test duration" class="form-control nh-minw-100 nh-w-auto" data-csp-change="resetTest" style="font-size:13px; font-weight:600; padding:6px 12px">
                        <option value="30">30 Sec</option>
                        <option value="60" selected>1 Min</option>
                        <option value="120">2 Min</option>
                        <option value="300">5 Min</option>
                    </select>
                </div>
                <div>
                    <label for="categorySelect" class="nh-fs-11 nh-fw-700 nh-c-muted nh-tt-upper nh-d-block nh-mb-4">Passage Category</label>
                    <select id="categorySelect" aria-label="Passage category" class="form-control nh-minw-150 nh-w-auto" data-csp-change="generateNewPassage" style="font-size:13px; font-weight:600; padding:6px 12px">
                        <option value="en_standard" selected>English Standard</option>
                        <option value="en_exam">Govt Exam & Constitution</option>
                        <option value="en_tech">Technology & Business</option>
                        <option value="hi">Hindi (हिंदी)</option>
                        <option value="mr">Marathi (मराठी)</option>
                    </select>
                </div>
                <div>
                    <span aria-hidden="true" style="font-size:11px; font-weight:700; color:transparent; display:block; margin-bottom:4px">Action</span>
                    <button type="button" class="btn btn-outline nh-fs-13 nh-fw-600 nh-p-6-14" data-csp-click="generateNewPassage" title="Load another random passage">
                        <i class="fas fa-random"></i> New Text
                    </button>
                </div>
            </div>
        </div>

        <!-- TOP STATS & INDICATOR BAR: Speed/Time on Left, Right & Wrong Highlighted on Right -->
        <div style="display:grid; grid-template-columns: 1fr auto; gap:16px; margin-bottom:24px; align-items:stretch" class="typing-top-stats-container">
            
            <!-- Left Group: Time, Speed, Accuracy, Keystrokes -->
            <div class="nh-grid-fit-120 nh-gap-12">
                <!-- Timer Countdown -->
                <div class="stat-box nh-bg-sec nh-b-border nh-br-14 nh-p-12-16 nh-ta-center">
                    <div class="nh-d-flex nh-ai-center nh-jc-center nh-gap-6 nh-fs-11 nh-fw-700 nh-c-amber-d">
                        <i class="fas fa-stopwatch"></i> TIME LEFT
                    </div>
                    <div id="statTimer" style="font-size:28px; font-weight:900; color:#92400e; line-height:1.2; margin-top:2px">60s</div>
                    <div class="nh-fs-11 nh-c-muted">Countdown</div>
                </div>

                <!-- WPM -->
                <div class="stat-box nh-bg-sec nh-b-border nh-br-14 nh-p-12-16 nh-ta-center">
                    <div style="display:flex; align-items:center; justify-content:center; gap:6px; font-size:11px; font-weight:700; color:var(--badge-primary-text, #4338CA)">
                        <i class="fas fa-tachometer-alt"></i> SPEED
                    </div>
                    <div id="statWpm" style="font-size:28px; font-weight:900; color:var(--badge-primary-text, #4338CA); line-height:1.2; margin-top:2px">0</div>
                    <div class="nh-fs-11 nh-c-muted">Net WPM</div>
                </div>

                <!-- Accuracy -->
                <div class="stat-box nh-bg-sec nh-b-border nh-br-14 nh-p-12-16 nh-ta-center">
                    <div style="display:flex; align-items:center; justify-content:center; gap:6px; font-size:11px; font-weight:700; color:var(--badge-success-text, #065F46)">
                        <i class="fas fa-bullseye"></i> ACCURACY
                    </div>
                    <div id="statAcc" style="font-size:28px; font-weight:900; color:var(--badge-success-text, #065F46); line-height:1.2; margin-top:2px">100%</div>
                    <div class="nh-fs-11 nh-c-muted">Precision Rate</div>
                </div>

                <!-- Total Keystrokes -->
                <div class="stat-box nh-bg-sec nh-b-border nh-br-14 nh-p-12-16 nh-ta-center">
                    <div style="display:flex; align-items:center; justify-content:center; gap:6px; font-size:11px; font-weight:700; color:#1d4ed8">
                        <i class="fas fa-keyboard"></i> KEYSTROKES
                    </div>
                    <div id="statChars" style="font-size:28px; font-weight:900; color:#1d4ed8; line-height:1.2; margin-top:2px">0</div>
                    <div class="nh-fs-11 nh-c-muted">Total Typed</div>
                </div>
            </div>

            <!-- Right Group: Highlighted RIGHT vs WRONG Indicators -->
            <div class="typing-right-wrong-cluster nh-d-flex nh-gap-12 nh-ai-stretch">
                <!-- RIGHT / CORRECT INDICATOR (Prominently Highlighted Emerald) -->
                <div class="stat-box nh-minw-130" style="background:linear-gradient(135deg, rgba(16,185,129,0.12), rgba(16,185,129,0.04)); border:2px solid #10b981; border-radius:14px; padding:12px 20px; text-align:center; box-shadow:0 4px 20px rgba(16,185,129,0.15)">
                    <div class="nh-d-flex nh-ai-center nh-jc-center nh-gap-6 nh-fs-12 nh-fw-800 nh-c-green nh-tt-upper nh-ls-05">
                        <i class="fas fa-check-circle nh-fs-14"></i> CORRECT
                    </div>
                    <div id="statRight" style="font-size:32px; font-weight:900; color:#10b981; line-height:1.2; margin-top:2px">0</div>
                    <div class="nh-fs-11 nh-c-green nh-fw-700">Right Chars</div>
                </div>

                <!-- WRONG / ERRORS INDICATOR (Prominently Highlighted Red) -->
                <div class="stat-box nh-minw-130" style="background:linear-gradient(135deg, rgba(239,68,68,0.12), rgba(239,68,68,0.04)); border:2px solid #ef4444; border-radius:14px; padding:12px 20px; text-align:center; box-shadow:0 4px 20px rgba(239,68,68,0.15)">
                    <div class="nh-d-flex nh-ai-center nh-jc-center nh-gap-6 nh-fs-12 nh-fw-800 nh-c-red nh-tt-upper nh-ls-05">
                        <i class="fas fa-times-circle nh-fs-14"></i> ERRORS
                    </div>
                    <div id="statWrong" style="font-size:32px; font-weight:900; color:#ef4444; line-height:1.2; margin-top:2px">0</div>
                    <div class="nh-fs-11 nh-c-red nh-fw-700">Mistakes</div>
                </div>
            </div>

        </div>

        <!-- SPLIT 2-COLUMN LAYOUT: LEFT = CONTENT PASSAGE | RIGHT = ACTIVE TYPING AREA -->
        <div class="typing-workspace-grid">
            
            <!-- LEFT COLUMN: Content Passage (Read & Track) -->
            <div class="workspace-panel">
                <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-10">
                    <span class="nh-fs-13 nh-fw-700 nh-c-text nh-d-flex nh-ai-center nh-gap-8">
                        <i class="fas fa-file-alt nh-c-primary"></i> 1. Reference Passage (Read)
                    </span>
                    <span class="nh-fs-11 nh-c-muted">
                        <span class="nh-c-green nh-fw-700"><i class="fas fa-check"></i> Green</span> = Right &bull; 
                        <span class="nh-c-red nh-fw-700"><i class="fas fa-times"></i> Red</span> = Wrong
                    </span>
                </div>
                
                <div id="passageDisplay" class="passage-box" tabindex="0">
                    <!-- Dynamic spans injected here -->
                </div>
            </div>

            <!-- RIGHT COLUMN: User Typing Area (Type Here) -->
            <div class="workspace-panel">
                <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-10 nh-flex-wrap nh-gap-6">
                    <span class="nh-fs-13 nh-fw-700 nh-c-text nh-d-flex nh-ai-center nh-gap-8">
                        <i class="fas fa-pencil-alt nh-c-accent"></i> 2. Typing Area (Type Here)
                    </span>
                    
                    <!-- Right-top mini live counters -->
                    <div class="nh-d-iflex nh-ai-center nh-gap-8">
                        <span style="display:inline-flex; align-items:center; gap:4px; padding:3px 8px; border-radius:12px; background:rgba(16,185,129,0.15); color:#047857; font-size:11px; font-weight:700; border:1px solid rgba(16,185,129,0.3)">
                            <i class="fas fa-check"></i> <span id="colRight">0</span>
                        </span>
                        <span style="display:inline-flex; align-items:center; gap:4px; padding:3px 8px; border-radius:12px; background:rgba(239,68,68,0.15); color:#b91c1c; font-size:11px; font-weight:700; border:1px solid rgba(239,68,68,0.3)">
                            <i class="fas fa-times"></i> <span id="colWrong">0</span>
                        </span>
                        <span id="typingStatusBadge" class="nh-fs-11 nh-fw-700 nh-c-accent nh-ml-4">
                            <i class="fas fa-bolt"></i> Ready
                        </span>
                    </div>
                </div>

                <div style="position:relative; height:calc(100% - 32px)">
                    <label for="typingTextarea" class="sr-only">Typing test input area</label>
                    <textarea id="typingTextarea" class="typing-textarea" 
                              placeholder="Click here and start typing... Timer starts automatically on your first keystroke!" 
                              data-csp-input="onTypingInput" 
                              data-csp-keydown="onTypingKeyDown"
                              data-csp-args='["__EVENT__"]'
                              spellcheck="false" autocomplete="off" autocorrect="off" autocapitalize="off"></textarea>
                    
                    <div style="position:absolute; bottom:14px; right:16px; display:flex; gap:10px">
                        <button type="button" class="btn btn-ghost btn-sm" data-csp-click="resetTest" title="Restart current test (or press Esc)">
                            <i class="fas fa-redo nh-mr-4"></i> Reset <span class="nh-fs-11 nh-c-sec">(Esc)</span>
                        </button>
                    </div>
                </div>
            </div>

        </div>

        <!-- Live Progress Bar -->
        <div style="margin-top:16px; background:var(--bg-secondary); border-radius:10px; height:8px; overflow:hidden; border:1px solid var(--border-color)">
            <div id="typingProgressBar" style="height:100%; width:0%; background:linear-gradient(90deg, #10b981, var(--primary)); transition:width 0.15s ease"></div>
        </div>

        <!-- End of Test Performance Report Card (Shown upon completion) -->
        <div id="testResultCard" style="display:none; margin-top:28px; background:linear-gradient(135deg,rgba(108,99,255,0.08),rgba(0,217,165,0.08)); border:1.5px solid var(--primary); border-radius:18px; padding:30px; text-align:center">
            
            <div style="display:inline-flex; align-items:center; justify-content:center; width:64px; height:64px; border-radius:50%; background:linear-gradient(135deg,var(--primary),var(--accent)); color:#fff; font-size:28px; margin-bottom:16px; box-shadow:0 8px 25px rgba(108,99,255,0.3)">
                <i class="fas fa-trophy"></i>
            </div>
            
            <h2 style="font-size:1.8rem; font-weight:800; color:var(--text-primary); margin-bottom:6px">Test Completed!</h2>
            <div id="performanceBadge" style="display:inline-block; padding:6px 18px; border-radius:30px; font-weight:800; font-size:14px; margin-bottom:24px; background:var(--primary); color:#fff">
                Professional Typist
            </div>

            <!-- Results Summary Grid -->
            <div class="nh-grid-fit-130 nh-gap-16 nh-mw-850" style="margin:0 auto 26px">
                <div class="nh-bg-card nh-b-border nh-br-14 nh-p-16">
                    <div class="nh-fs-11 nh-tt-upper nh-c-muted nh-fw-700">Net Speed</div>
                    <div id="resNetWpm" style="font-size:28px; font-weight:900; color:var(--primary); margin-top:4px">0 WPM</div>
                </div>
                <div class="nh-bg-card nh-b-border nh-br-14 nh-p-16">
                    <div class="nh-fs-11 nh-tt-upper nh-c-muted nh-fw-700">Accuracy</div>
                    <div id="resAccuracy" style="font-size:28px; font-weight:900; color:var(--accent); margin-top:4px">0%</div>
                </div>
                <div style="background:var(--bg-card); border:1.5px solid rgba(16,185,129,0.4); border-radius:14px; padding:16px">
                    <div class="nh-fs-11 nh-tt-upper nh-c-green nh-fw-700">Right Characters</div>
                    <div id="resRight" style="font-size:28px; font-weight:900; color:#10b981; margin-top:4px">0</div>
                </div>
                <div style="background:var(--bg-card); border:1.5px solid rgba(239,68,68,0.4); border-radius:14px; padding:16px">
                    <div class="nh-fs-11 nh-tt-upper nh-c-red nh-fw-700">Errors Made</div>
                    <div id="resWrong" style="font-size:28px; font-weight:900; color:#ef4444; margin-top:4px">0</div>
                </div>
                <div class="nh-bg-card nh-b-border nh-br-14 nh-p-16">
                    <div class="nh-fs-11 nh-tt-upper nh-c-muted nh-fw-700">Total Typed</div>
                    <div id="resTotalChars" style="font-size:28px; font-weight:900; color:var(--text-primary); margin-top:4px">0</div>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="nh-d-flex nh-jc-center nh-gap-14 nh-flex-wrap">
                <button type="button" class="btn btn-primary btn-lg" data-csp-click="resetTest" style="font-weight:700; padding:12px 28px">
                    <i class="fas fa-play nh-mr-8"></i> Try Again
                </button>
                <button type="button" class="btn btn-outline btn-lg nh-fs-15" data-csp-click="generateNewPassage">
                    <i class="fas fa-random nh-mr-6"></i> Try Next Passage
                </button>
            </div>

        </div>

    </div>

    <!-- Instructions / Govt Exam Guidance -->
    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(min(100%, 280px), 1fr)); gap:20px; margin-top:40px">
        <div class="glass-card" style="padding:22px; border:1px solid var(--border-color); border-radius:14px">
            <div class="nh-c-primary nh-fs-24 nh-mb-10"><i class="fas fa-graduation-cap"></i></div>
            <h3 class="nh-fs-16 nh-fw-700 nh-mb-6 nh-c-text">Exam Criteria Alignment</h3>
            <p class="nh-fs-13 nh-c-muted nh-m-0">Standard government job exams (SSC CGL / CHSL, High Court Clerks) require 30 to 35 WPM English or 30 WPM Hindi/Marathi with minimum 95% accuracy.</p>
        </div>
        <div class="glass-card" style="padding:22px; border:1px solid var(--border-color); border-radius:14px">
            <div class="nh-c-green nh-fs-24 nh-mb-10"><i class="fas fa-chart-line"></i></div>
            <h3 class="nh-fs-16 nh-fw-700 nh-mb-6 nh-c-text">Net WPM vs Gross WPM</h3>
            <p class="nh-fs-13 nh-c-muted nh-m-0">Our engine computes strict Net WPM: subtracting mistake penalties from gross speed so you know your exact competitive standing.</p>
        </div>
        <div class="glass-card" style="padding:22px; border:1px solid var(--border-color); border-radius:14px">
            <div class="nh-c-blue nh-fs-24 nh-mb-10"><i class="fas fa-brain"></i></div>
            <h3 class="nh-fs-16 nh-fw-700 nh-mb-6 nh-c-text">Muscle Memory Training</h3>
            <p class="nh-fs-13 nh-c-muted nh-m-0">Instant red underline feedback trains you to catch incorrect finger placements immediately without looking down at the keyboard.</p>
        </div>
    </div>

</div>
</div>

<link rel="stylesheet" href="<?= asset('css/tools/typing-test.css') ?>">

<script nonce="<?= cspNonce() ?>">
const passageData = {
    en_standard: [
        "The quick brown fox jumps over the lazy dog near the quiet riverbank where the old willow tree stands tall against the warm evening sun. Children played games along the green meadow while the gentle breeze carried the sweet scent of wildflowers across the open valley.",
        "Success in modern software engineering requires continuous dedication to learning new architectures and solving challenging problems with clarity. Writing clean maintainable code is an essential foundation that empowers development teams to scale reliable systems.",
        "Effective communication and empathy are vital skills for every modern workplace. When colleagues listen actively and support each other through technical challenges, innovative solutions emerge that elevate both team morale and organizational productivity."
    ],
    en_exam: [
        "The Constitution of India is the supreme legal framework of the republic, laying down fundamental rights, directive principles, and the duties of every citizen. It establishes a sovereign, socialist, secular, and democratic republic ensuring justice, liberty, and equality for all.",
        "Public administration demands high integrity, meticulous attention to detail, and objective evaluation of legal records. Aspirants preparing for civil service examinations must cultivate disciplined typing speed, strong analytical comprehension, and flawless linguistic accuracy.",
        "Economic development across developing nations hinges upon equitable infrastructure investment, transparent taxation policies, and robust digital governance frameworks that streamline public service delivery to every rural and urban household."
    ],
    en_tech: [
        "Artificial intelligence and distributed cloud computing are transforming global industries at unprecedented speed. Modern algorithms optimize logistic supply chains, analyze complex medical datasets, and automate repetitive administrative workflows with high precision.",
        "Cybersecurity protocols demand strict authentication mechanisms, zero trust access principles, and cryptographic data validation to defend enterprise applications against emerging ransomware attacks and unauthorized database breaches."
    ],
    hi: [
        "भारत एक महान और विविधतापूर्ण देश है जहाँ विभिन्न धर्मों और संस्कृतियों के लोग एकता के सूत्र में बंधकर रहते हैं। इस देश का प्राचीन इतिहास और सांस्कृतिक विरासत पूरी दुनिया को शांति और सद्भाव का संदेश देती है।",
        "तकनीकी प्रगति ने हमारे दैनिक जीवन में क्रांतिकारी बदलाव किए हैं। आज कंप्यूटर और डिजिटल माध्यमों की सहायता से शिक्षा, व्यापार और शासन में अभूतपूर्व गति और पारदर्शिता संभव हो सकी है।"
    ],
    mr: [
        "महाराष्ट्र हे भारताच्या पश्चिम भागातील एक पुरोगामी आणि सांस्कृतिकदृष्ट्या संपन्न राज्य आहे. छत्रपती शिवाजी महाराजांचा महान इतिहास आणि संतांची समृद्ध परंपरा महाराष्ट्राच्या अस्मितेचा पाया आहे.",
        "डिजिटल क्रांतीमुळे शासकीय योजना आणि प्रशासकीय कामकाज गतिमान झाले असून, स्पर्धा परीक्षांची तयारी करणाऱ्या विद्यार्थ्यांनी आपल्या संगणकीय कौशल्य आणि अचूकतेवर विशेष लक्ष केंद्रित केले पाहिजे."
    ]
};

let currentText = "";
let isTestActive = false;
let testStartTime = null;
let timerInterval = null;
let durationSeconds = 60;
let remainingSeconds = 60;

function generateNewPassage() {
    const category = document.getElementById('categorySelect').value || 'en_standard';
    const list = passageData[category] || passageData.en_standard;
    currentText = list[Math.floor(Math.random() * list.length)];
    resetTest();
}

function renderPassage(typedText) {
    const display = document.getElementById('passageDisplay');
    let html = "";
    const typedLen = typedText.length;

    for (let i = 0; i < currentText.length; i++) {
        const char = currentText[i];
        if (i < typedLen) {
            if (typedText[i] === char) {
                html += `<span class="char-correct">${escapeChar(char)}</span>`;
            } else {
                html += `<span class="char-wrong">${escapeChar(char)}</span>`;
            }
        } else if (i === typedLen) {
            html += `<span class="char-active" id="activeCharMarker">${escapeChar(char)}</span>`;
        } else {
            html += `<span>${escapeChar(char)}</span>`;
        }
    }
    display.innerHTML = html;

    // Auto-scroll passage strictly within the passageDisplay container
    const marker = document.getElementById('activeCharMarker');
    if (marker && display) {
        const markerOffset = marker.offsetTop - display.offsetTop;
        const targetScroll = markerOffset - (display.clientHeight / 2) + 24;
        display.scrollTo({ top: Math.max(0, targetScroll), behavior: 'smooth' });
    }
}

function escapeChar(c) {
    if (c === ' ') return '&nbsp;';
    if (c === '<') return '&lt;';
    if (c === '>') return '&gt;';
    if (c === '&') return '&amp;';
    return c;
}

function resetTest() {
    clearInterval(timerInterval);
    timerInterval = null;
    isTestActive = false;
    testStartTime = null;

    durationSeconds = parseInt(document.getElementById('durationSelect').value) || 60;
    remainingSeconds = durationSeconds;

    const textarea = document.getElementById('typingTextarea');
    textarea.value = "";
    textarea.disabled = false;

    document.getElementById('statTimer').textContent = remainingSeconds + 's';
    document.getElementById('statTimer').style.color = '#92400e';
    document.getElementById('statWpm').textContent = '0';
    document.getElementById('statAcc').textContent = '100%';
    document.getElementById('statRight').textContent = '0';
    document.getElementById('statWrong').textContent = '0';
    document.getElementById('statChars').textContent = '0';
    
    if (document.getElementById('colRight')) document.getElementById('colRight').textContent = '0';
    if (document.getElementById('colWrong')) document.getElementById('colWrong').textContent = '0';
    const pBar = document.getElementById('typingProgressBar');
    if (pBar) pBar.style.width = '0%';

    document.getElementById('typingStatusBadge').innerHTML = '<i class="fas fa-bolt"></i> Ready';
    document.getElementById('typingStatusBadge').style.color = 'var(--badge-success-text, #065F46)';
    document.getElementById('testResultCard').style.display = 'none';

    renderPassage("");
    textarea.focus();
}

function startTimer() {
    isTestActive = true;
    testStartTime = Date.now();
    document.getElementById('typingStatusBadge').innerHTML = '<i class="fas fa-running"></i> In progress...';
    document.getElementById('typingStatusBadge').style.color = 'var(--badge-primary-text, #4338CA)';

    timerInterval = setInterval(() => {
        remainingSeconds--;
        const timerEl = document.getElementById('statTimer');
        timerEl.textContent = remainingSeconds + 's';

        if (remainingSeconds <= 10) {
            timerEl.style.color = '#b91c1c';
        }

        updateLiveStats();

        if (remainingSeconds <= 0) {
            finishTest();
        }
    }, 1000);
}

function onTypingInput() {
    const textarea = document.getElementById('typingTextarea');
    const typed = textarea.value;

    if (!isTestActive && typed.length > 0) {
        startTimer();
    }

    renderPassage(typed);
    updateLiveStats();

    if (typed.length >= currentText.length) {
        finishTest();
    }
}

function onTypingKeyDown(e) {
    // If Escape is pressed, reset test immediately
    if (e.key === 'Escape') {
        e.preventDefault();
        resetTest();
        return;
    }
    // If tab key is pressed, prevent loss of focus
    if (e.key === 'Tab') {
        e.preventDefault();
    }
}

function updateLiveStats() {
    const textarea = document.getElementById('typingTextarea');
    const typed = textarea.value;
    const totalTyped = typed.length;

    let rightCount = 0;
    let wrongCount = 0;

    for (let i = 0; i < totalTyped; i++) {
        if (i < currentText.length && typed[i] === currentText[i]) {
            rightCount++;
        } else {
            wrongCount++;
        }
    }

    // Accuracy Calculation
    const accuracy = totalTyped > 0 ? Math.max(0, Math.round((rightCount / totalTyped) * 100)) : 100;

    // Elapsed Minutes
    const elapsedMinutes = testStartTime ? Math.max(0.01, (Date.now() - testStartTime) / 60000) : 0.01;
    
    // Net WPM: (Right Characters / 5) / elapsed minutes
    const netWords = rightCount / 5;
    const wpm = Math.max(0, Math.round(netWords / elapsedMinutes));

    document.getElementById('statRight').textContent = rightCount;
    document.getElementById('statWrong').textContent = wrongCount;
    document.getElementById('statChars').textContent = totalTyped;
    document.getElementById('statWpm').textContent = wpm;
    document.getElementById('statAcc').textContent = accuracy + '%';

    if (document.getElementById('colRight')) document.getElementById('colRight').textContent = rightCount;
    if (document.getElementById('colWrong')) document.getElementById('colWrong').textContent = wrongCount;

    const progress = currentText.length > 0 ? Math.min(100, Math.round((totalTyped / currentText.length) * 100)) : 0;
    const pBar = document.getElementById('typingProgressBar');
    if (pBar) pBar.style.width = progress + '%';
}

function finishTest() {
    clearInterval(timerInterval);
    timerInterval = null;
    isTestActive = false;

    const textarea = document.getElementById('typingTextarea');
    textarea.disabled = true;

    const typed = textarea.value;
    const totalTyped = typed.length;
    let rightCount = 0;
    let wrongCount = 0;

    for (let i = 0; i < totalTyped; i++) {
        if (i < currentText.length && typed[i] === currentText[i]) {
            rightCount++;
        } else {
            wrongCount++;
        }
    }

    const accuracy = totalTyped > 0 ? Math.max(0, Math.round((rightCount / totalTyped) * 100)) : 100;
    const timeSpentMinutes = testStartTime ? Math.max(0.1, (Date.now() - testStartTime) / 60000) : (durationSeconds / 60);
    const netWpm = Math.max(0, Math.round((rightCount / 5) / timeSpentMinutes));

    // Performance Rank
    let rankText = "Beginner (< 25 WPM)";
    let rankBg = "var(--text-muted)";
    if (netWpm >= 65) {
        rankText = "🏆 Master Typist (> 65 WPM)";
        rankBg = "linear-gradient(135deg, #10b981, #00d9a5)";
    } else if (netWpm >= 45) {
        rankText = "⚡ Professional Typist (45–65 WPM)";
        rankBg = "linear-gradient(135deg, var(--primary), var(--accent))";
    } else if (netWpm >= 30) {
        rankText = "🎯 Intermediate Qualified (30–45 WPM)";
        rankBg = "linear-gradient(135deg, #3b82f6, #6366f1)";
    }

    document.getElementById('performanceBadge').textContent = rankText;
    document.getElementById('performanceBadge').style.background = rankBg;

    document.getElementById('resNetWpm').textContent = netWpm + " WPM";
    document.getElementById('resAccuracy').textContent = accuracy + "%";
    document.getElementById('resRight').textContent = rightCount;
    document.getElementById('resWrong').textContent = wrongCount;
    document.getElementById('resTotalChars').textContent = totalTyped;

    document.getElementById('typingStatusBadge').innerHTML = '<i class="fas fa-check-double"></i> Test Completed';
    document.getElementById('typingStatusBadge').style.color = '#10b981';

    document.getElementById('testResultCard').style.display = 'block';
    document.getElementById('testResultCard').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

// Initialize on page load
document.addEventListener('DOMContentLoaded', () => {
    generateNewPassage();
});
if (document.readyState === 'complete' || document.readyState === 'interactive') {
    generateNewPassage();
}
if (window.NexHireActions) {
    window.NexHireActions.register({
        resetTest: resetTest,
        generateNewPassage: generateNewPassage,
        onTypingInput: onTypingInput,
        onTypingKeyDown: onTypingKeyDown
    });
}
</script>
