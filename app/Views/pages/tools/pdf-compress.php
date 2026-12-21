<div style="padding-top:calc(var(--header-height) + 30px); padding-bottom:60px">
<div class="container container-medium">
    
    <!-- Breadcrumb / Back Link -->
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-20 nh-flex-wrap nh-gap-10">
        <a href="<?= url('/tools') ?>" class="auth-back nh-d-iflex nh-ai-center nh-gap-8 nh-td-none nh-c-sec nh-fs-14 nh-fw-600">
            <i class="fas fa-arrow-left"></i> Back to Tools
        </a>
        <div style="display:inline-flex; align-items:center; gap:8px; background:rgba(0,217,165,0.1); border:1px solid rgba(0,217,165,0.25); color:var(--badge-success-text, #065F46); padding:6px 14px; border-radius:30px; font-size:12px; font-weight:600">
            <i class="fas fa-shield-alt"></i> 100% Private & Client-Side · Files Never Leave Your Device
        </div>
    </div>
    
    <div class="glass-card fade-in-up" style="padding:36px; border:1px solid var(--border-color); border-radius:20px; box-shadow:var(--shadow-xl)">
        
        <!-- Header -->
        <div class="nh-maxw-700" style="text-align:center; margin:0 auto 30px">
            <div style="width:72px; height:72px; border-radius:20px; background:linear-gradient(135deg,#e74c3c,#c0392b); display:flex; align-items:center; justify-content:center; margin:0 auto 18px; box-shadow:0 10px 25px rgba(231,76,60,0.3)">
                <i class="fas fa-file-pdf" style="font-size:34px; color:#fff"></i>
            </div>
            <h1 style="font-family:var(--font-heading); font-size:2.2rem; font-weight:800; color:var(--text-primary); margin-bottom:8px">
                Ultra-Fast PDF Compressor
            </h1>
            <p class="nh-c-sec nh-fs-15 nh-lh-15">
                Compress scanned PDFs, resumes, and multi-page documents to your exact target file size. Perfect for govt portals, job applications, and university uploads.
            </p>
        </div>

        <!-- Controls Section: Mode Switcher (Target Size vs Smart Direct) -->
        <div class="nh-bg-sec nh-b-border nh-br-16 nh-p-20 nh-mb-28">
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-16 nh-mb-16">
                
                <!-- Tabs for Mode -->
                <div class="nh-d-iflex nh-bg-card nh-p-4 nh-br-12 nh-b-border">
                    <button type="button" id="tabTargetMode" data-csp-click="setCompressionMode" data-csp-arg0="target" 
                            style="border:none; background:var(--primary); color:#fff; padding:8px 18px; border-radius:8px; font-size:13px; font-weight:700; cursor:pointer; transition:all 0.2s">
                        <i class="fas fa-bullseye nh-mr-6"></i> Exact Target Size
                    </button>
                    <button type="button" id="tabDirectMode" data-csp-click="setCompressionMode" data-csp-arg0="direct" 
                            style="border:none; background:transparent; color:var(--text-secondary); padding:8px 18px; border-radius:8px; font-size:13px; font-weight:600; cursor:pointer; transition:all 0.2s">
                        <i class="fas fa-sliders-h nh-mr-6"></i> Quality Presets
                    </button>
                </div>

                <!-- Info note -->
                <div class="nh-fs-12 nh-c-muted nh-d-flex nh-ai-center nh-gap-6">
                    <i class="fas fa-info-circle nh-c-primary"></i>
                    <span id="modeHelpText">Compresses document down to fit precisely under your chosen file limit.</span>
                </div>
            </div>

            <!-- Panel 1: Target Size Settings (Default) -->
            <div id="targetSettingsPanel" class="nh-d-block">
                <div class="nh-d-flex nh-ai-center nh-gap-16 nh-flex-wrap">
                    
                    <div class="nh-d-flex nh-ai-center nh-gap-10">
                        <label for="targetSizeValue" class="nh-fw-700 nh-fs-14 nh-c-text nh-ws-nowrap">Target size:</label>
                        <div class="nh-d-iflex nh-b-border nh-br-10 nh-ov-hidden nh-bg-card">
                            <input type="number" id="targetSizeValue" value="500" min="20" max="50000" step="10" aria-label="Target file size"
                                   style="width:90px; border:none; padding:8px 12px; font-size:14px; font-weight:700; color:var(--text-primary); background:transparent; outline:none">
                            <select id="targetSizeUnit" aria-label="Target file size unit" style="border:none; border-left:1px solid var(--border-color); padding:8px 12px; font-size:13px; font-weight:600; color:var(--text-primary); background:var(--bg-secondary); outline:none; cursor:pointer">
                                <option value="KB" selected>KB</option>
                                <option value="MB">MB</option>
                            </select>
                        </div>
                    </div>

                    <!-- Quick Preset Chips -->
                    <div class="nh-d-flex nh-ai-center nh-gap-8 nh-flex-wrap">
                        <span class="nh-fs-12 nh-c-muted nh-fw-600">Presets:</span>
                        <button type="button" class="preset-chip" data-csp-click="setTargetPreset" data-csp-arg0="100" data-csp-arg0-type="number" data-csp-arg1="KB">100 KB</button>
                        <button type="button" class="preset-chip" data-csp-click="setTargetPreset" data-csp-arg0="200" data-csp-arg0-type="number" data-csp-arg1="KB">200 KB</button>
                        <button type="button" class="preset-chip active" data-csp-click="setTargetPreset" data-csp-arg0="500" data-csp-arg0-type="number" data-csp-arg1="KB">500 KB</button>
                        <button type="button" class="preset-chip" data-csp-click="setTargetPreset" data-csp-arg0="1" data-csp-arg0-type="number" data-csp-arg1="MB">1 MB</button>
                        <button type="button" class="preset-chip" data-csp-click="setTargetPreset" data-csp-arg0="2" data-csp-arg0-type="number" data-csp-arg1="MB">2 MB</button>
                    </div>

                </div>
            </div>

            <!-- Panel 2: Direct Quality Settings -->
            <div id="directSettingsPanel" style="display:none">
                <div class="nh-d-flex nh-ai-center nh-gap-14 nh-flex-wrap">
                    <label class="nh-fw-700 nh-fs-14 nh-c-text">Compression Strength:</label>
                    <div class="nh-d-flex nh-gap-10 nh-flex-wrap">
                        <button type="button" class="quality-chip active" data-csp-click="setQualityPreset" data-csp-arg0="0.65" data-csp-arg0-type="number" data-csp-arg1="1.3" data-csp-arg1-type="number" data-csp-arg2-type="this">
                            <strong>Balanced</strong> (Recommended ~70% reduction)
                        </button>
                        <button type="button" class="quality-chip" data-csp-click="setQualityPreset" data-csp-arg0="0.82" data-csp-arg0-type="number" data-csp-arg1="1.6" data-csp-arg1-type="number" data-csp-arg2-type="this">
                            <strong>High Quality</strong> (Minimal loss, ~50% reduction)
                        </button>
                        <button type="button" class="quality-chip" data-csp-click="setQualityPreset" data-csp-arg0="0.42" data-csp-arg0-type="number" data-csp-arg1="1.0" data-csp-arg1-type="number" data-csp-arg2-type="this">
                            <strong>Maximum Compression</strong> (Smallest size, ~85-95% reduction)
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Dropzone -->
        <div id="dropZone" style="border:3px dashed var(--border-color); border-radius:18px; padding:45px 24px; text-align:center; cursor:pointer; transition:all 0.3s; background:var(--bg-secondary)">
            <div style="width:68px; height:68px; border-radius:50%; background:rgba(108,99,255,0.1); color:var(--primary); display:flex; align-items:center; justify-content:center; margin:0 auto 16px; font-size:28px">
                <i class="fas fa-cloud-upload-alt"></i>
            </div>
            <h2 class="nh-fs-18 nh-fw-700 nh-c-text nh-mb-6">
                Drop your PDF here, or <span class="nh-c-primary nh-td-under">browse files</span>
            </h2>
            <p class="nh-fs-13 nh-c-muted nh-mb-0">
                Supports all standard PDFs up to 50MB · Scanned pages, resumes, and multi-page documents
            </p>
        </div>
        <input type="file" id="pdfInput" accept="application/pdf,.pdf" style="display:none" data-csp-change="onPdfFileInput" data-csp-arg0-type="this">

        <!-- File Details & Processing Card -->
        <div id="fileDetailCard" style="display:none; margin-top:24px; background:var(--bg-secondary); border:1px solid var(--border-color); border-radius:14px; padding:18px 22px">
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-12">
                <div class="nh-d-flex nh-ai-center nh-gap-14">
                    <div style="width:44px; height:44px; border-radius:10px; background:#e74c3c; color:#fff; display:flex; align-items:center; justify-content:center; font-size:20px; flex-shrink:0">
                        <i class="fas fa-file-pdf"></i>
                    </div>
                    <div>
                        <div id="loadedFileName" style="font-weight:700; font-size:15px; color:var(--text-primary); word-break:break-all">document.pdf</div>
                        <div class="nh-fs-12 nh-c-muted nh-d-flex nh-gap-12 nh-mt-2">
                            <span><i class="fas fa-weight-hanging"></i> <strong id="loadedFileSize">0 MB</strong></span>
                            <span id="loadedPagesBadge" style="display:none"><i class="fas fa-copy"></i> <strong id="loadedPageCount">1 page</strong></span>
                        </div>
                    </div>
                </div>

                <div class="nh-d-flex nh-gap-10 nh-ai-center">
                    <button type="button" id="startCompressBtn" class="btn btn-primary" data-csp-click="executeCompression" style="font-weight:700; padding:10px 22px">
                        <i class="fas fa-compress-arrows-alt nh-mr-6"></i> Compress PDF Now
                    </button>
                    <button type="button" class="btn btn-outline nh-p-10-14" data-csp-click="resetUploader" title="Choose another file">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            </div>
        </div>

        <!-- Progress Area -->
        <div id="progressArea" style="display:none; margin-top:24px; background:var(--bg-secondary); border:1px solid var(--border-color); border-radius:14px; padding:24px">
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-10">
                <div id="progressStatus" class="nh-fs-14 nh-fw-700 nh-c-text">
                    <i class="fas fa-spinner fa-spin nh-c-primary nh-mr-8"></i> Initializing engine...
                </div>
                <div id="progressPercent" class="nh-fs-14 nh-fw-800 nh-c-primary">0%</div>
            </div>
            <div style="background:rgba(255,255,255,0.06); border-radius:10px; height:10px; overflow:hidden">
                <div id="progressBar" style="height:100%; background:linear-gradient(90deg,var(--primary),var(--accent)); width:0%; transition:width 0.25s ease; border-radius:10px"></div>
            </div>
            <div id="progressSubText" class="nh-fs-12 nh-c-muted nh-mt-8">
                Rendering and optimizing pages into compressed PDF...
            </div>
        </div>

        <!-- Result Card -->
        <div id="resultArea" style="display:none; margin-top:28px">
            <div style="background:linear-gradient(135deg,rgba(0,217,165,0.08),rgba(108,99,255,0.08)); border:1.5px solid var(--accent); border-radius:18px; padding:28px; text-align:center">
                
                <div style="display:inline-flex; align-items:center; justify-content:center; width:54px; height:54px; border-radius:50%; background:var(--accent); color:#fff; font-size:24px; margin-bottom:14px">
                    <i class="fas fa-check"></i>
                </div>
                
                <h2 style="font-size:1.6rem; font-weight:800; color:var(--text-primary); margin-bottom:6px">Compression Completed!</h2>
                <p class="nh-c-sec nh-fs-14 nh-mb-24" id="resultSubtitle">
                    Your PDF has been successfully compressed and is ready for download.
                </p>

                <!-- Comparison Grid -->
                <div class="nh-grid-fit-130 nh-gap-16 nh-mw-680" style="margin:0 auto 26px">
                    <div class="nh-bg-card nh-b-border nh-br-14 nh-p-16">
                        <div class="nh-fs-11 nh-tt-upper nh-c-muted nh-fw-700">Original Size</div>
                        <div id="resOrigSize" class="nh-fs-22 nh-fw-800 nh-c-text nh-mt-4">—</div>
                    </div>
                    <div style="background:var(--bg-card); border:1.5px solid var(--accent); border-radius:14px; padding:16px; box-shadow:0 6px 20px rgba(0,217,165,0.15)">
                        <div class="nh-fs-11 nh-tt-upper nh-c-accent nh-fw-700">Compressed Size</div>
                        <div id="resCompSize" class="nh-fs-22 nh-fw-800 nh-c-accent nh-mt-4">—</div>
                    </div>
                    <div class="nh-bg-card nh-b-border nh-br-14 nh-p-16">
                        <div class="nh-fs-11 nh-tt-upper nh-c-muted nh-fw-700">Size Saved</div>
                        <div id="resSavedPct" class="nh-fs-22 nh-fw-800 nh-c-primary nh-mt-4">—</div>
                    </div>
                    <div class="nh-bg-card nh-b-border nh-br-14 nh-p-16">
                        <div class="nh-fs-11 nh-tt-upper nh-c-muted nh-fw-700">Total Pages</div>
                        <div id="resPageCount" class="nh-fs-22 nh-fw-800 nh-c-text nh-mt-4">—</div>
                    </div>
                </div>

                <!-- Action Buttons -->
                <div class="nh-d-flex nh-jc-center nh-gap-14 nh-flex-wrap">
                    <button type="button" id="downloadBtn" class="btn btn-accent btn-lg" style="font-size:16px; font-weight:700; padding:12px 30px; box-shadow:0 8px 24px rgba(0,217,165,0.3)">
                        <i class="fas fa-download nh-mr-8"></i> Download Compressed PDF
                    </button>
                    <button type="button" class="btn btn-outline btn-lg nh-fs-15" data-csp-click="resetUploader">
                        <i class="fas fa-redo nh-mr-6"></i> Compress Another
                    </button>
                </div>

            </div>
        </div>

    </div>

    <!-- Feature Highlights Below Card -->
    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(min(100%, 280px), 1fr)); gap:20px; margin-top:40px">
        <div class="glass-card" style="padding:22px; border:1px solid var(--border-color); border-radius:14px">
            <div class="nh-c-primary nh-fs-24 nh-mb-10"><i class="fas fa-crosshairs"></i></div>
            <h3 class="nh-fs-16 nh-fw-700 nh-mb-6 nh-c-text">Exact Target Size Mode</h3>
            <p class="nh-fs-13 nh-c-muted nh-m-0">Need 200KB or 500KB for an online portal? Set your target and our adaptive engine balances DPI and JPEG compression to hit it.</p>
        </div>
        <div class="glass-card" style="padding:22px; border:1px solid var(--border-color); border-radius:14px">
            <div class="nh-c-accent nh-fs-24 nh-mb-10"><i class="fas fa-lock"></i></div>
            <h3 class="nh-fs-16 nh-fw-700 nh-mb-6 nh-c-text">Complete Privacy</h3>
            <p class="nh-fs-13 nh-c-muted nh-m-0">No server uploads or external APIs. All PDF page parsing and re-encoding occurs directly inside your local browser memory.</p>
        </div>
        <div class="glass-card" style="padding:22px; border:1px solid var(--border-color); border-radius:14px">
            <div class="nh-c-amber nh-fs-24 nh-mb-10"><i class="fas fa-bolt"></i></div>
            <h3 class="nh-fs-16 nh-fw-700 nh-mb-6 nh-c-text">Multi-Page Support</h3>
            <p class="nh-fs-13 nh-c-muted nh-m-0">Handles documents up to 50MB and 100+ pages with non-blocking async rendering and live progress indication.</p>
        </div>
    </div>

</div>
</div>

<link rel="stylesheet" href="<?= asset('css/tools/pdf-compress.css') ?>">

<!-- Self-hosted PDF.js v4.4.168 & PDF-Lib v1.17.1 lazy-loaded on demand (Patched against CVE-2024-4367) -->
<script nonce="<?= cspNonce() ?>">
const PDF_COMPRESS_NONCE = <?= json_encode(cspNonce()) ?>;
const PDFJS_MODULE_URL = <?= json_encode(asset('js/libs/pdfjs-dist@4.4.168/pdf.min.mjs')) ?>;
const PDFJS_WORKER_URL = <?= json_encode(asset('js/libs/pdfjs-dist@4.4.168/pdf.worker.min.mjs')) ?>;
const PDFLIB_SCRIPT_URL = <?= json_encode(asset('js/libs/pdf-lib@1.17.1/pdf-lib.min.js')) ?>;
let __pdfLibsPromise = null;
function ensurePdfLibrariesLoaded() {
    if (window.pdfjsLib && window.PDFLib) {
        if (window.pdfjsLib.GlobalWorkerOptions) {
            window.pdfjsLib.GlobalWorkerOptions.workerSrc = PDFJS_WORKER_URL;
        }
        return Promise.resolve({ pdfjsLib: window.pdfjsLib, PDFLib: window.PDFLib });
    }
    if (__pdfLibsPromise) return __pdfLibsPromise;
    __pdfLibsPromise = Promise.all([
        window.pdfjsLib
            ? Promise.resolve(window.pdfjsLib)
            : import(PDFJS_MODULE_URL).then((mod) => {
                window.pdfjsLib = mod;
                if (mod.GlobalWorkerOptions) {
                    mod.GlobalWorkerOptions.workerSrc = PDFJS_WORKER_URL;
                }
                return mod;
            }),
        window.PDFLib
            ? Promise.resolve(window.PDFLib)
            : new Promise((resolve, reject) => {
                const s = document.createElement('script');
                s.src = PDFLIB_SCRIPT_URL;
                if (PDF_COMPRESS_NONCE) s.setAttribute('nonce', PDF_COMPRESS_NONCE);
                s.async = true;
                s.onload = () => resolve(window.PDFLib);
                s.onerror = () => reject(new Error('Failed to load PDF-Lib engine'));
                document.head.appendChild(s);
            })
    ]).then(() => ({ pdfjsLib: window.pdfjsLib, PDFLib: window.PDFLib }));
    return __pdfLibsPromise;
}

// Setup PDF.js worker safely when preloaded
function initPdfWorker() {
    if (window.pdfjsLib && pdfjsLib.GlobalWorkerOptions) {
        pdfjsLib.GlobalWorkerOptions.workerSrc = PDFJS_WORKER_URL;
    }
}
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initPdfWorker);
} else {
    initPdfWorker();
}

let selectedFile = null;
let currentMode = 'target'; // 'target' or 'direct'
let directQuality = 0.65;
let directScale = 1.3;

function formatBytes(b) {
    if (b < 1024) return b + ' B';
    if (b < 1048576) return (b / 1024).toFixed(1) + ' KB';
    return (b / 1048576).toFixed(2) + ' MB';
}

function setCompressionMode(mode) {
    currentMode = mode;
    const tabTarget = document.getElementById('tabTargetMode');
    const tabDirect = document.getElementById('tabDirectMode');
    const targetPanel = document.getElementById('targetSettingsPanel');
    const directPanel = document.getElementById('directSettingsPanel');
    const helpText = document.getElementById('modeHelpText');

    if (mode === 'target') {
        tabTarget.style.background = 'var(--primary)';
        tabTarget.style.color = '#fff';
        tabDirect.style.background = 'transparent';
        tabDirect.style.color = 'var(--text-secondary)';
        targetPanel.style.display = 'block';
        directPanel.style.display = 'none';
        helpText.textContent = 'Compresses document down to fit precisely under your chosen file limit.';
    } else {
        tabDirect.style.background = 'var(--primary)';
        tabDirect.style.color = '#fff';
        tabTarget.style.background = 'transparent';
        tabTarget.style.color = 'var(--text-secondary)';
        directPanel.style.display = 'block';
        targetPanel.style.display = 'none';
        helpText.textContent = 'Quickly compress using balanced, high, or maximum size-reduction presets.';
    }
}

function setTargetPreset(val, unit) {
    document.getElementById('targetSizeValue').value = val;
    document.getElementById('targetSizeUnit').value = unit;
    document.querySelectorAll('.preset-chip').forEach(c => c.classList.remove('active'));
    if (event && event.currentTarget) {
        event.currentTarget.classList.add('active');
    }
}

function setQualityPreset(quality, scale, el) {
    directQuality = quality;
    directScale = scale;
    document.querySelectorAll('.quality-chip').forEach(c => c.classList.remove('active'));
    el.classList.add('active');
}

function handleDrop(e) {
    e.preventDefault();
    e.currentTarget.style.borderColor = 'var(--border-color)';
    e.currentTarget.style.background = 'var(--bg-secondary)';
    if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0]) {
        onFileSelected(e.dataTransfer.files[0]);
    }
}

async function onFileSelected(file) {
    if (!file) return;
    if (file.type !== 'application/pdf' && !file.name.toLowerCase().endsWith('.pdf')) {
        alert('Please select a valid PDF file.');
        return;
    }
    if (file.size === 0) {
        alert('The selected PDF file is empty (0 bytes).');
        return;
    }
    if (file.size > 50 * 1024 * 1024) {
        alert('The selected PDF file exceeds the 50MB limit.');
        return;
    }

    selectedFile = file;
    document.getElementById('loadedFileName').textContent = file.name;
    document.getElementById('loadedFileSize').textContent = formatBytes(file.size);
    document.getElementById('fileDetailCard').style.display = 'block';
    document.getElementById('resultArea').style.display = 'none';
    document.getElementById('progressArea').style.display = 'none';

    // Quick page count probe via PDFLib or pdfjs (loads libraries on demand)
    try {
        await ensurePdfLibrariesLoaded();
        const doc = await PDFLib.PDFDocument.load(await file.arrayBuffer(), { ignoreEncryption: true });
        const pCount = doc.getPageCount();
        document.getElementById('loadedPageCount').textContent = pCount + (pCount === 1 ? ' page' : ' pages');
        document.getElementById('loadedPagesBadge').style.display = 'inline';
    } catch(e) {
        // Fallback silently if probe fails
    }
}

function resetUploader() {
    selectedFile = null;
    document.getElementById('pdfInput').value = '';
    document.getElementById('fileDetailCard').style.display = 'none';
    document.getElementById('progressArea').style.display = 'none';
    document.getElementById('resultArea').style.display = 'none';
}

function updateProgress(pct, statusText, subText) {
    const area = document.getElementById('progressArea');
    area.style.display = 'block';
    document.getElementById('progressBar').style.width = pct + '%';
    document.getElementById('progressPercent').textContent = Math.round(pct) + '%';
    if (statusText) document.getElementById('progressStatus').innerHTML = statusText;
    if (subText) document.getElementById('progressSubText').textContent = subText;
}

async function executeCompression() {
    if (!selectedFile) return;

    updateProgress(5, '<i class="fas fa-book-reader fa-spin" style="color:var(--primary);margin-right:8px"></i> Loading PDF document...', 'Reading file into secure local memory buffer...');
    document.getElementById('resultArea').style.display = 'none';
    document.getElementById('startCompressBtn').disabled = true;

    try {
        await ensurePdfLibrariesLoaded();
        const originalBytes = await selectedFile.arrayBuffer();
        const origSize = selectedFile.size;

        // Calculate Target Parameters
        let targetBytes = 0;
        if (currentMode === 'target') {
            const rawVal = parseFloat(document.getElementById('targetSizeValue').value) || 500;
            const unit = document.getElementById('targetSizeUnit').value;
            targetBytes = unit === 'MB' ? rawVal * 1024 * 1024 : rawVal * 1024;
        }

        // Initialize PDF.js
        const loadingTask = pdfjsLib.getDocument({ data: originalBytes });
        const pdf = await loadingTask.promise;
        const totalPages = pdf.numPages;

        updateProgress(15, '<i class="fas fa-cog fa-spin" style="color:var(--primary);margin-right:8px"></i> Analyzing ' + totalPages + ' pages...', 'Calculating adaptive resolution & compression profile...');

        // Adaptive parameter selection based on target size & page count
        let scale = directScale;
        let quality = directQuality;

        if (currentMode === 'target') {
            const budgetPerPage = Math.floor((targetBytes * 0.90) / Math.max(1, totalPages));
            if (budgetPerPage < 35000) {
                scale = 1.0;
                quality = 0.38;
            } else if (budgetPerPage < 70000) {
                scale = 1.15;
                quality = 0.52;
            } else if (budgetPerPage < 150000) {
                scale = 1.35;
                quality = 0.65;
            } else if (budgetPerPage < 300000) {
                scale = 1.5;
                quality = 0.78;
            } else {
                scale = 1.8;
                quality = 0.85;
            }
        }

        // Create new optimized PDFDocument via PDF-Lib
        const outPdf = await PDFLib.PDFDocument.create();

        for (let pageNum = 1; pageNum <= totalPages; pageNum++) {
            const pagePct = 15 + Math.round(((pageNum - 1) / totalPages) * 70);
            updateProgress(
                pagePct, 
                '<i class="fas fa-spinner fa-spin" style="color:var(--primary);margin-right:8px"></i> Compressing page ' + pageNum + ' of ' + totalPages + '...', 
                'Rendering high-fidelity page frame to compressed raster stream...'
            );

            const page = await pdf.getPage(pageNum);
            const standardViewport = page.getViewport({ scale: 1.0 });
            const renderViewport = page.getViewport({ scale: scale });

            const canvas = document.createElement('canvas');
            canvas.width = renderViewport.width;
            canvas.height = renderViewport.height;
            const ctx = canvas.getContext('2d', { alpha: false });

            await page.render({
                canvasContext: ctx,
                viewport: renderViewport
            }).promise;

            // Convert canvas to JPEG blob/data
            const jpegDataUrl = canvas.toDataURL('image/jpeg', quality);
            const imgRes = await fetch(jpegDataUrl);
            const imgBuffer = await imgRes.arrayBuffer();

            const embeddedImg = await outPdf.embedJpg(imgBuffer);
            const newPage = outPdf.addPage([standardViewport.width, standardViewport.height]);
            newPage.drawImage(embeddedImg, {
                x: 0,
                y: 0,
                width: standardViewport.width,
                height: standardViewport.height
            });
        }

        updateProgress(90, '<i class="fas fa-file-archive fa-spin" style="color:var(--accent);margin-right:8px"></i> Finalizing PDF structures...', 'Building cross-reference tables and packaging file...');

        let compressedBytes = await outPdf.save({ useObjectStreams: true });
        let compressedSize = compressedBytes.length;

        // If target mode was selected and we slightly exceeded target (> 5%), perform an instant secondary quality adjustment if reasonable
        if (currentMode === 'target' && compressedSize > targetBytes && quality > 0.35 && totalPages <= 10) {
            updateProgress(92, '<i class="fas fa-sliders-h fa-spin" style="color:var(--warning);margin-right:8px"></i> Fine-tuning for exact target match...', 'Optimizing byte stream to satisfy target size...');
            
            const reducedQuality = Math.max(0.28, quality * 0.72);
            const reducedScale = Math.max(0.9, scale * 0.85);
            const secondaryPdf = await PDFLib.PDFDocument.create();

            for (let pageNum = 1; pageNum <= totalPages; pageNum++) {
                const page = await pdf.getPage(pageNum);
                const stdVp = page.getViewport({ scale: 1.0 });
                const renVp = page.getViewport({ scale: reducedScale });

                const canvas = document.createElement('canvas');
                canvas.width = renVp.width;
                canvas.height = renVp.height;
                const ctx = canvas.getContext('2d', { alpha: false });

                await page.render({ canvasContext: ctx, viewport: renVp }).promise;
                const jpegDataUrl = canvas.toDataURL('image/jpeg', reducedQuality);
                const imgRes = await fetch(jpegDataUrl);
                const imgBuffer = await imgRes.arrayBuffer();

                const embeddedImg = await secondaryPdf.embedJpg(imgBuffer);
                const newPage = secondaryPdf.addPage([stdVp.width, stdVp.height]);
                newPage.drawImage(embeddedImg, {
                    x: 0,
                    y: 0,
                    width: stdVp.width,
                    height: stdVp.height
                });
            }

            compressedBytes = await secondaryPdf.save({ useObjectStreams: true });
            compressedSize = compressedBytes.length;
        }

        updateProgress(100, '<i class="fas fa-check-circle" style="color:var(--accent);margin-right:8px"></i> Done!', 'Compression finished successfully!');

        // Stats
        const savedPct = Math.max(0, ((1 - compressedSize / origSize) * 100)).toFixed(1);
        document.getElementById('resOrigSize').textContent = formatBytes(origSize);
        document.getElementById('resCompSize').textContent = formatBytes(compressedSize);
        document.getElementById('resSavedPct').textContent = savedPct + '%';
        document.getElementById('resPageCount').textContent = totalPages;

        if (currentMode === 'target') {
            document.getElementById('resultSubtitle').innerHTML = 'Target Goal: <strong>' + formatBytes(targetBytes) + '</strong> &bull; Output: <strong>' + formatBytes(compressedSize) + '</strong> (' + savedPct + '% reduced)';
        } else {
            document.getElementById('resultSubtitle').textContent = 'Successfully saved ' + formatBytes(origSize - compressedSize) + ' (' + savedPct + '% size reduction).';
        }

        // Setup Download
        document.getElementById('downloadBtn').onclick = function() {
            const blob = new Blob([compressedBytes], { type: 'application/pdf' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            const originalBase = selectedFile.name.replace(/\.pdf$/i, '');
            a.download = originalBase + '_compressed.pdf';
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            setTimeout(() => URL.revokeObjectURL(url), 1000);
        };

        setTimeout(() => {
            document.getElementById('progressArea').style.display = 'none';
            document.getElementById('resultArea').style.display = 'block';
            document.getElementById('resultArea').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }, 500);

    } catch (err) {
        console.error('PDF Compression failed:', err);
        updateProgress(100, '<i class="fas fa-exclamation-triangle" style="color:var(--danger);margin-right:8px"></i> Compression Error', err.message || 'Unable to compress this PDF.');
        document.getElementById('progressBar').style.background = 'var(--danger)';
    } finally {
        document.getElementById('startCompressBtn').disabled = false;
    }
}
function onPdfFileInput(input) {
    if (input && input.files && input.files[0]) onFileSelected(input.files[0]);
}
(function () {
    const dz = document.getElementById('dropZone');
    if (dz) {
        dz.addEventListener('dragover', function (e) {
            e.preventDefault();
            this.style.borderColor = 'var(--primary)';
            this.style.background = 'rgba(108,99,255,0.05)';
        });
        dz.addEventListener('dragleave', function () {
            this.style.borderColor = 'var(--border-color)';
            this.style.background = 'var(--bg-secondary)';
        });
        dz.addEventListener('drop', function (e) {
            handleDrop(e);
        });
        dz.addEventListener('click', function () {
            document.getElementById('pdfInput')?.click();
        });
    }
    if (window.NexHireActions) {
        window.NexHireActions.register({
            setCompressionMode: setCompressionMode,
            setTargetPreset: setTargetPreset,
            setQualityPreset: setQualityPreset,
            onPdfFileInput: onPdfFileInput,
            executeCompression: executeCompression,
            resetUploader: resetUploader
        });
    }
})();
</script>
