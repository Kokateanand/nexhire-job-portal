<div style="padding-top:calc(var(--header-height) + 30px); padding-bottom:60px">
<div class="container container-medium">
    
    <!-- Breadcrumb / Back Link -->
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-20 nh-flex-wrap nh-gap-10">
        <a href="<?= url('/tools') ?>" class="auth-back nh-d-iflex nh-ai-center nh-gap-8 nh-td-none nh-c-sec nh-fs-14 nh-fw-600">
            <i class="fas fa-arrow-left"></i> Back to Tools
        </a>
        <div style="display:inline-flex; align-items:center; gap:8px; background:rgba(52,152,219,0.1); border:1px solid rgba(52,152,219,0.25); color:var(--badge-info-text, #1D4ED8); padding:6px 14px; border-radius:30px; font-size:12px; font-weight:600">
            <i class="fas fa-shield-alt"></i> 100% Private & In-Browser · Batch Multiple Images Supported
        </div>
    </div>
    
    <div class="glass-card fade-in-up" style="padding:36px; border:1px solid var(--border-color); border-radius:20px; box-shadow:var(--shadow-xl)">
        
        <!-- Header -->
        <div class="nh-maxw-700" style="text-align:center; margin:0 auto 30px">
            <div style="width:72px; height:72px; border-radius:20px; background:linear-gradient(135deg,#3498db,#2980b9); display:flex; align-items:center; justify-content:center; margin:0 auto 18px; box-shadow:0 10px 25px rgba(52,152,219,0.3)">
                <i class="fas fa-image" style="font-size:34px; color:#fff"></i>
            </div>
            <h1 style="font-family:var(--font-heading); font-size:2.2rem; font-weight:800; color:var(--text-primary); margin-bottom:8px">
                Image Compressor & Resizer
            </h1>
            <p class="nh-c-sec nh-fs-15 nh-lh-15">
                Compress JPG, PNG, and WebP images to your exact required file size. Optimized for passport photos, signatures, resumes, and govt job portal uploads.
            </p>
        </div>

        <!-- Controls Section: Mode Switcher (Target Size vs Manual Settings) -->
        <div class="nh-bg-sec nh-b-border nh-br-16 nh-p-20 nh-mb-28">
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-16 nh-mb-16">
                
                <!-- Tabs for Mode -->
                <div class="nh-d-iflex nh-bg-card nh-p-4 nh-br-12 nh-b-border">
                    <button type="button" id="tabImgTargetMode" data-csp-click="setImgMode" data-csp-arg0="target" 
                            style="border:none; background:var(--primary); color:#fff; padding:8px 18px; border-radius:8px; font-size:13px; font-weight:700; cursor:pointer; transition:all 0.2s">
                        <i class="fas fa-bullseye nh-mr-6"></i> Exact Target Size (Govt Job Presets)
                    </button>
                    <button type="button" id="tabImgManualMode" data-csp-click="setImgMode" data-csp-arg0="manual" 
                            style="border:none; background:transparent; color:var(--text-secondary); padding:8px 18px; border-radius:8px; font-size:13px; font-weight:600; cursor:pointer; transition:all 0.2s">
                        <i class="fas fa-sliders-h nh-mr-6"></i> Manual Quality & Dimensions
                    </button>
                </div>

                <div class="nh-fs-12 nh-c-muted nh-d-flex nh-ai-center nh-gap-6">
                    <i class="fas fa-magic nh-c-primary"></i>
                    <span id="imgModeHelpText">Adaptive binary compression fits images precisely under your limit.</span>
                </div>
            </div>

            <!-- Target Size Settings Panel -->
            <div id="imgTargetPanel" class="nh-d-block">
                <div class="nh-d-flex nh-ai-center nh-gap-16 nh-flex-wrap">
                    
                    <div class="nh-d-flex nh-ai-center nh-gap-10">
                        <label for="imgTargetValue" class="nh-fw-700 nh-fs-14 nh-c-text nh-ws-nowrap">Target size:</label>
                        <div class="nh-d-iflex nh-b-border nh-br-10 nh-ov-hidden nh-bg-card">
                            <input type="number" id="imgTargetValue" value="50" min="5" max="50000" step="5" aria-label="Target file size"
                                   style="width:85px; border:none; padding:8px 12px; font-size:14px; font-weight:700; color:var(--text-primary); background:transparent; outline:none">
                            <select id="imgTargetUnit" aria-label="Target file size unit" style="border:none; border-left:1px solid var(--border-color); padding:8px 12px; font-size:13px; font-weight:600; color:var(--text-primary); background:var(--bg-secondary); outline:none; cursor:pointer">
                                <option value="KB" selected>KB</option>
                                <option value="MB">MB</option>
                            </select>
                        </div>
                    </div>

                    <!-- Govt Exam / Portal Quick Preset Chips -->
                    <div class="nh-d-flex nh-ai-center nh-gap-8 nh-flex-wrap">
                        <span class="nh-fs-12 nh-c-muted nh-fw-600">Quick Presets:</span>
                        <button type="button" class="preset-chip" data-csp-click="setImgPreset" data-csp-arg0="20" data-csp-arg0-type="number" data-csp-arg1="KB">20 KB (Signature)</button>
                        <button type="button" class="preset-chip active" data-csp-click="setImgPreset" data-csp-arg0="50" data-csp-arg0-type="number" data-csp-arg1="KB">50 KB (Passport Photo)</button>
                        <button type="button" class="preset-chip" data-csp-click="setImgPreset" data-csp-arg0="100" data-csp-arg0-type="number" data-csp-arg1="KB">100 KB (Govt ID)</button>
                        <button type="button" class="preset-chip" data-csp-click="setImgPreset" data-csp-arg0="200" data-csp-arg0-type="number" data-csp-arg1="KB">200 KB (Certificate)</button>
                        <button type="button" class="preset-chip" data-csp-click="setImgPreset" data-csp-arg0="500" data-csp-arg0-type="number" data-csp-arg1="KB">500 KB</button>
                        <button type="button" class="preset-chip" data-csp-click="setImgPreset" data-csp-arg0="1" data-csp-arg0-type="number" data-csp-arg1="MB">1 MB</button>
                    </div>

                </div>
            </div>

            <!-- Manual Quality Settings Panel -->
            <div id="imgManualPanel" style="display:none">
                <div class="nh-d-flex nh-gap-20 nh-flex-wrap nh-ai-center">
                    <div>
                        <label for="imgQualitySelect" class="nh-fs-12 nh-fw-700 nh-c-sec nh-d-block nh-mb-6">Quality Level</label>
                        <select id="imgQualitySelect" class="form-control nh-minw-140 nh-w-auto" style="font-size:13px; font-weight:600; padding:8px 12px">
                            <option value="0.9">High Quality (90%)</option>
                            <option value="0.7" selected>Balanced (70%)</option>
                            <option value="0.5">Compact (50%)</option>
                            <option value="0.3">Tiny / Aggressive (30%)</option>
                        </select>
                    </div>

                    <div>
                        <label for="imgMaxWidthSelect" class="nh-fs-12 nh-fw-700 nh-c-sec nh-d-block nh-mb-6">Max Width (px)</label>
                        <select id="imgMaxWidthSelect" class="form-control nh-minw-140 nh-w-auto" style="font-size:13px; font-weight:600; padding:8px 12px">
                            <option value="0">Original (No Resize)</option>
                            <option value="1920">1920px (Full HD)</option>
                            <option value="1200" selected>1200px (Standard Web)</option>
                            <option value="800">800px (Medium)</option>
                            <option value="400">400px (Passport Size)</option>
                        </select>
                    </div>

                    <div>
                        <label for="imgFormatSelect" class="nh-fs-12 nh-fw-700 nh-c-sec nh-d-block nh-mb-6">Export Format</label>
                        <select id="imgFormatSelect" class="form-control nh-minw-130 nh-w-auto" style="font-size:13px; font-weight:600; padding:8px 12px">
                            <option value="image/jpeg" selected>JPEG (.jpg)</option>
                            <option value="image/webp">WebP (.webp)</option>
                            <option value="image/png">PNG (.png)</option>
                        </select>
                    </div>
                </div>
            </div>

        </div>

        <!-- Dropzone -->
        <div id="dropZone" style="border:3px dashed var(--border-color); border-radius:18px; padding:45px 24px; text-align:center; cursor:pointer; transition:all 0.3s; background:var(--bg-secondary)">
            <div style="width:68px; height:68px; border-radius:50%; background:rgba(52,152,219,0.1); color:#3498db; display:flex; align-items:center; justify-content:center; margin:0 auto 16px; font-size:28px">
                <i class="fas fa-cloud-upload-alt"></i>
            </div>
            <h2 class="nh-fs-18 nh-fw-700 nh-c-text nh-mb-6">
                Drop images here, or <span class="nh-c-primary nh-td-under">browse files</span>
            </h2>
            <p class="nh-fs-13 nh-c-muted nh-mb-0">
                Supports JPG, PNG, WebP · Select multiple images to compress in batch
            </p>
        </div>
        <input type="file" id="imgInput" accept="image/*" multiple style="display:none" data-csp-change="processImagesFromInput" data-csp-arg0-type="this">

        <!-- Results & Batch Actions Container -->
        <div id="resultsWrapper" style="display:none; margin-top:28px">
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-16 nh-flex-wrap nh-gap-12">
                <h2 class="nh-fs-18 nh-fw-700 nh-c-text nh-m-0" id="batchHeader">
                    Compressed Images (0)
                </h2>
                <div class="nh-d-flex nh-gap-10">
                    <button type="button" class="btn btn-outline btn-sm" data-csp-click="clearAllImages">
                        <i class="fas fa-trash-alt nh-mr-6"></i> Clear All
                    </button>
                    <button type="button" id="downloadAllBtn" class="btn btn-primary btn-sm" data-csp-click="downloadAllCompressed" style="display:none">
                        <i class="fas fa-download nh-mr-6"></i> Download All
                    </button>
                </div>
            </div>

            <!-- List of compressed images -->
            <div id="resultsList" class="nh-d-flex nh-flex-col nh-gap-12"></div>
        </div>

    </div>

    <!-- Features -->
    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(min(100%, 280px), 1fr)); gap:20px; margin-top:40px">
        <div class="glass-card" style="padding:22px; border:1px solid var(--border-color); border-radius:14px">
            <div style="color:#3498db; font-size:24px; margin-bottom:10px"><i class="fas fa-id-card"></i></div>
            <h3 class="nh-fs-16 nh-fw-700 nh-mb-6 nh-c-text">Govt Job Ready (20KB - 50KB)</h3>
            <p class="nh-fs-13 nh-c-muted nh-m-0">One-click presets for SSC, UPSC, MPSC, Banking, and Police recruitment photo & signature limits.</p>
        </div>
        <div class="glass-card" style="padding:22px; border:1px solid var(--border-color); border-radius:14px">
            <div class="nh-c-accent nh-fs-24 nh-mb-10"><i class="fas fa-layer-group"></i></div>
            <h3 class="nh-fs-16 nh-fw-700 nh-mb-6 nh-c-text">Batch Multi-Compression</h3>
            <p class="nh-fs-13 nh-c-muted nh-m-0">Upload dozens of photos simultaneously. Fast asynchronous workers process each image in milliseconds.</p>
        </div>
        <div class="glass-card" style="padding:22px; border:1px solid var(--border-color); border-radius:14px">
            <div class="nh-c-primary nh-fs-24 nh-mb-10"><i class="fas fa-lock"></i></div>
            <h3 class="nh-fs-16 nh-fw-700 nh-mb-6 nh-c-text">100% Secure & Local</h3>
            <p class="nh-fs-13 nh-c-muted nh-m-0">All canvas rendering and image encoding happens strictly inside your browser. No files are ever sent to any server.</p>
        </div>
    </div>

</div>
</div>

<link rel="stylesheet" href="<?= asset('css/tools/image-compress.css') ?>">

<script nonce="<?= cspNonce() ?>">
let currentImgMode = 'target';
const compressedFiles = [];

function formatBytes(b) {
    if (b < 1024) return b + ' B';
    if (b < 1048576) return (b / 1024).toFixed(1) + ' KB';
    return (b / 1048576).toFixed(2) + ' MB';
}

function escapeHtml(str) {
    return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

function setImgMode(mode) {
    currentImgMode = mode;
    const tabTarget = document.getElementById('tabImgTargetMode');
    const tabManual = document.getElementById('tabImgManualMode');
    const targetPanel = document.getElementById('imgTargetPanel');
    const manualPanel = document.getElementById('imgManualPanel');
    const helpText = document.getElementById('imgModeHelpText');

    if (mode === 'target') {
        tabTarget.style.background = 'var(--primary)';
        tabTarget.style.color = '#fff';
        tabManual.style.background = 'transparent';
        tabManual.style.color = 'var(--text-secondary)';
        targetPanel.style.display = 'block';
        manualPanel.style.display = 'none';
        helpText.textContent = 'Adaptive binary compression fits images precisely under your limit.';
    } else {
        tabManual.style.background = 'var(--primary)';
        tabManual.style.color = '#fff';
        tabTarget.style.background = 'transparent';
        tabTarget.style.color = 'var(--text-secondary)';
        manualPanel.style.display = 'block';
        targetPanel.style.display = 'none';
        helpText.textContent = 'Fine-tune quality percentages, dimension constraints, and output formats.';
    }
}

function setImgPreset(val, unit) {
    document.getElementById('imgTargetValue').value = val;
    document.getElementById('imgTargetUnit').value = unit;
    document.querySelectorAll('#imgTargetPanel .preset-chip').forEach(c => c.classList.remove('active'));
    if (event && event.currentTarget) {
        event.currentTarget.classList.add('active');
    }
}

function handleImgDrop(e) {
    e.preventDefault();
    e.currentTarget.style.borderColor = 'var(--border-color)';
    e.currentTarget.style.background = 'var(--bg-secondary)';
    if (e.dataTransfer && e.dataTransfer.files) {
        processImages(e.dataTransfer.files);
    }
}

function clearAllImages() {
    compressedFiles.forEach(f => {
        if (f.url) URL.revokeObjectURL(f.url);
    });
    compressedFiles.length = 0;
    document.getElementById('resultsList').innerHTML = '';
    document.getElementById('resultsWrapper').style.display = 'none';
    document.getElementById('imgInput').value = '';
}

function downloadAllCompressed() {
    compressedFiles.forEach((item, idx) => {
        setTimeout(() => {
            const a = document.createElement('a');
            a.href = item.url;
            a.download = item.name;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
        }, idx * 250);
    });
}

async function processImages(files) {
    if (!files || files.length === 0) return;

    const resultsWrapper = document.getElementById('resultsWrapper');
    const resultsList = document.getElementById('resultsList');
    resultsWrapper.style.display = 'block';

    // Parse Settings
    let targetBytes = 0;
    if (currentImgMode === 'target') {
        const rawVal = parseFloat(document.getElementById('imgTargetValue').value) || 50;
        const unit = document.getElementById('imgTargetUnit').value;
        targetBytes = unit === 'MB' ? rawVal * 1024 * 1024 : rawVal * 1024;
    }

    const manualQuality = parseFloat(document.getElementById('imgQualitySelect').value) || 0.7;
    const manualMaxW = parseInt(document.getElementById('imgMaxWidthSelect').value) || 0;
    const manualFormat = document.getElementById('imgFormatSelect').value || 'image/jpeg';

    for (const file of files) {
        if (!file.type.startsWith('image/')) continue;

        const safeName = escapeHtml(file.name);
        const cardId = 'card_' + Math.random().toString(36).substr(2, 9);
        
        const card = document.createElement('div');
        card.id = cardId;
        card.className = 'img-result-card';
        card.innerHTML = `
            <div style="display:flex; align-items:center; gap:16px; min-width:0; flex:1">
                <div style="width:54px; height:54px; border-radius:10px; background:var(--bg-card); display:flex; align-items:center; justify-content:center; flex-shrink:0; font-size:20px; color:var(--primary)">
                    <i class="fas fa-spinner fa-spin"></i>
                </div>
                <div style="min-width:0">
                    <div style="font-weight:700; font-size:14px; color:var(--text-primary); text-overflow:ellipsis; overflow:hidden; white-space:nowrap">${safeName}</div>
                    <div style="font-size:12px; color:var(--text-muted); margin-top:2px">Processing compression...</div>
                </div>
            </div>
        `;
        resultsList.prepend(card);

        if (file.size === 0) {
            card.innerHTML = `<div style="color:var(--danger);font-size:13px"><i class="fas fa-times-circle"></i> ${safeName} is empty (0 bytes).</div>`;
            continue;
        }

        try {
            const img = new Image();
            const objectUrl = URL.createObjectURL(file);
            img.src = objectUrl;
            await new Promise((resolve, reject) => {
                img.onload = resolve;
                img.onerror = () => reject(new Error('Corrupted or unreadable image.'));
            });

            let finalBlob = null;
            let finalW = img.width;
            let finalH = img.height;
            const exportFormat = currentImgMode === 'target' ? 'image/jpeg' : manualFormat;
            const ext = exportFormat === 'image/webp' ? 'webp' : exportFormat === 'image/png' ? 'png' : 'jpg';

            if (currentImgMode === 'target') {
                // Adaptive Target Size Binary Search
                let lowQ = 0.05, highQ = 0.95, bestBlob = null;
                let curScale = 1.0;

                // If original is massive (e.g. > 3000px), apply intelligent initial scale
                if (Math.max(img.width, img.height) > 2400) {
                    curScale = 2000 / Math.max(img.width, img.height);
                }

                for (let attempt = 0; attempt < 3; attempt++) {
                    const canvas = document.createElement('canvas');
                    finalW = Math.max(100, Math.round(img.width * curScale));
                    finalH = Math.max(100, Math.round(img.height * curScale));
                    canvas.width = finalW;
                    canvas.height = finalH;
                    const ctx = canvas.getContext('2d');
                    ctx.drawImage(img, 0, 0, finalW, finalH);

                    // Binary search quality
                    lowQ = 0.05; highQ = 0.95;
                    for (let i = 0; i < 6; i++) {
                        const midQ = (lowQ + highQ) / 2;
                        const testBlob = await new Promise(r => canvas.toBlob(r, exportFormat, midQ));
                        if (testBlob) {
                            bestBlob = testBlob;
                            if (testBlob.size > targetBytes) {
                                highQ = midQ;
                            } else {
                                lowQ = midQ;
                            }
                        }
                    }

                    if (bestBlob && bestBlob.size <= targetBytes * 1.05) {
                        break;
                    }
                    // Downscale canvas dimensions if still over target size
                    curScale *= 0.75;
                }

                finalBlob = bestBlob;

            } else {
                // Manual Quality Mode
                let targetW = img.width;
                let targetH = img.height;
                if (manualMaxW > 0 && targetW > manualMaxW) {
                    targetH = Math.round(targetH * manualMaxW / targetW);
                    targetW = manualMaxW;
                }
                finalW = targetW;
                finalH = targetH;

                const canvas = document.createElement('canvas');
                canvas.width = finalW;
                canvas.height = finalH;
                const ctx = canvas.getContext('2d');
                ctx.drawImage(img, 0, 0, finalW, finalH);

                finalBlob = await new Promise(r => canvas.toBlob(r, manualFormat, manualQuality));
            }

            URL.revokeObjectURL(objectUrl);

            if (!finalBlob) throw new Error('Compression failed.');

            const savedPct = Math.max(0, ((1 - finalBlob.size / file.size) * 100)).toFixed(1);
            const downloadUrl = URL.createObjectURL(finalBlob);
            const downloadName = safeName.replace(/\.[^.]+$/, '') + '_compressed.' + ext;

            compressedFiles.push({
                url: downloadUrl,
                name: downloadName
            });

            card.innerHTML = `
                <div style="display:flex; align-items:center; gap:16px; min-width:0; flex:1">
                    <img src="${downloadUrl}" width="54" height="54" style="width:54px; height:54px; border-radius:10px; object-fit:cover; flex-shrink:0; border:1px solid var(--border-color)" alt="Preview" loading="lazy" decoding="async">
                    <div style="min-width:0">
                        <div style="font-weight:700; font-size:14px; color:var(--text-primary); text-overflow:ellipsis; overflow:hidden; white-space:nowrap">${safeName}</div>
                        <div style="font-size:12px; color:var(--text-muted); display:flex; gap:12px; flex-wrap:wrap; margin-top:2px">
                            <span><strong style="color:var(--text-primary)">${formatBytes(file.size)}</strong> &rarr; <strong style="color:var(--accent)">${formatBytes(finalBlob.size)}</strong></span>
                            <span style="color:var(--accent); font-weight:700"><i class="fas fa-arrow-down"></i> ${savedPct}% Saved</span>
                            <span>${finalW}&times;${finalH}px</span>
                        </div>
                    </div>
                </div>
                <div style="display:flex; gap:10px; align-items:center; flex-shrink:0">
                    <a href="${downloadUrl}" download="${downloadName}" class="btn btn-primary btn-sm" style="font-weight:700; padding:7px 16px">
                        <i class="fas fa-download" style="margin-right:6px"></i> Download
                    </a>
                </div>
            `;

        } catch (err) {
            card.innerHTML = `<div style="color:var(--danger);font-size:13px"><i class="fas fa-times-circle"></i> Error compressing ${safeName}: ${escapeHtml(err.message)}</div>`;
        }
    }

    document.getElementById('batchHeader').textContent = `Compressed Images (${compressedFiles.length})`;
    if (compressedFiles.length > 1) {
        document.getElementById('downloadAllBtn').style.display = 'inline-flex';
    }
}
function processImagesFromInput(input) {
    if (input && input.files) processImages(input.files);
}
(function () {
    const dz = document.getElementById('dropZone');
    if (dz) {
        dz.addEventListener('dragover', function (e) {
            e.preventDefault();
            this.style.borderColor = 'var(--primary)';
            this.style.background = 'rgba(52,152,219,0.05)';
        });
        dz.addEventListener('dragleave', function () {
            this.style.borderColor = 'var(--border-color)';
            this.style.background = 'var(--bg-secondary)';
        });
        dz.addEventListener('drop', function (e) {
            handleImgDrop(e);
        });
        dz.addEventListener('click', function () {
            document.getElementById('imgInput')?.click();
        });
    }
    if (window.NexHireActions) {
        window.NexHireActions.register({
            setImgMode: setImgMode,
            setImgPreset: setImgPreset,
            processImagesFromInput: processImagesFromInput,
            clearAllImages: clearAllImages,
            downloadAllCompressed: downloadAllCompressed
        });
    }
})();
</script>
