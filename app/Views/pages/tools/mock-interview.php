<div style="padding-top: calc(var(--header-height) + 30px); min-height: 100vh; background: var(--bg-primary)">
    <div class="container container-narrow">
        
        <!-- ========================================== -->
        <!-- VIEW STATE 1: SETUP PANEL                  -->
        <!-- ========================================== -->
        <div id="setup-panel" style="display: <?= $session === null ? 'block' : 'none' ?>" class="fade-in-up">
            <!-- Hero Header -->
            <div style="text-align: center; margin-bottom: 40px">
                <span style="background: rgba(108,99,255,0.1); color: var(--badge-primary-text, #4338CA); padding: 6px 14px; border-radius: 30px; font-size: 12.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; display: inline-block; margin-bottom: 15px">
                    ⚡ AI Interview Prep Workspace
                </span>
                <h1 style="font-family: var(--font-heading); font-size: 2.8rem; font-weight: 800; line-height: 1.2; margin-bottom: 12px">
                    Practice Your Interview<br>Before It Costs You the Job
                </h1>
                <p class="nh-maxw-600" style="color: var(--text-muted); font-size: 16px; margin: 0 auto">
                    Steel your nerves with role-specific questions. Technical, behavioral, HR — analyze structural red flags in real-time.
                </p>
            </div>

            <!-- Configuration Form -->
            <div class="glass-card" style="padding: 35px; border-radius: 16px; border: 1px solid var(--border-color); background: var(--bg-secondary); box-shadow: var(--shadow-lg)">
                <h2 style="font-size: 20px; font-family: var(--font-heading); margin-bottom: 25px; display: flex; align-items: center; gap: 10px; color: var(--text-primary)">
                    <i class="fas fa-sliders-h nh-c-primary"></i> Configure Practice Session
                </h2>

                <div class="form-group">
                    <label class="form-label" for="setup-role"><i class="fas fa-briefcase"></i> Target Role</label>
                    <input type="text" id="setup-role" class="form-control" placeholder="e.g. Software Engineer, Product Manager, Data Analyst" value="Software Engineer">
                </div>

                <div class="grid grid-2 gap-3">
                    <div class="form-group">
                        <label class="form-label" for="setup-company"><i class="fas fa-building"></i> Target Company (Optional)</label>
                        <select id="setup-company" class="form-control">
                            <option value="0">General / None</option>
                            <?php foreach ($companies as $c): ?>
                            <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?> (<?= e($c['industry']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="setup-type"><i class="fas fa-list-ul"></i> Question Focus</label>
                        <select id="setup-type" class="form-control">
                            <option value="technical">Technical Questions</option>
                            <option value="behavioral">Behavioral Questions</option>
                            <option value="hr">HR & Soft Skills</option>
                            <option value="aptitude">Problem Solving / Aptitude</option>
                            <option value="mixed">Mixed Assessment</option>
                        </select>
                    </div>
                </div>

                <!-- Resume-Aware Option -->
                <div style="background: var(--bg-glass); border: 1px solid var(--border-color); border-radius: 12px; padding: 20px; margin: 15px 0 25px 0">
                    <div class="nh-d-flex nh-ai-center nh-gap-12">
                        <div style="width: 40px; height: 40px; border-radius: 50%; background: rgba(0, 217, 165, 0.1); display: flex; align-items: center; justify-content: center; color: var(--accent)">
                            <i class="fas fa-file-invoice"></i>
                        </div>
                        <div class="nh-flex-1">
                            <div class="nh-fw-700 nh-fs-14 nh-c-text">Resume-Aware Assessment</div>
                            <div class="nh-fs-12 nh-c-sec">
                                <?php if (!empty($resumeKey)): ?>
                                    <span class="nh-c-success nh-fw-600"><i class="fas fa-check-circle"></i> Profile loaded.</span> Systems will dynamically align questions to your background.
                                <?php elseif (canViewSeekerCta()): ?>
                                    <a href="<?= url('/seeker/profile') ?>" class="nh-c-primary-l nh-fw-600">Complete your profile</a> to enable personalized resume question mapping.
                                <?php else: ?>
                                    Use a job seeker account to enable personalized resume question mapping.
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="toggle-switch">
                            <input type="checkbox" id="setup-resume-aware" aria-label="Enable resume-aware assessment" <?= !empty($resumeKey) ? 'checked' : 'disabled' ?>>
                            <span class="toggle-slider"></span>
                        </div>
                    </div>
                </div>

                <!-- Limits & Details CTA -->
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px; margin-bottom: 25px">
                    <div class="nh-d-flex nh-gap-8">
                        <span style="background: rgba(108,99,255,0.08); color: var(--badge-primary-text, #4338CA); padding: 4px 10px; border-radius: 30px; font-size: 11px; font-weight: 700">3 Questions</span>
                        <span style="background: rgba(0,217,165,0.1); color: var(--badge-success-text, #065F46); padding: 4px 10px; border-radius: 30px; font-size: 11px; font-weight: 700">AI Grading</span>
                        <span style="background: rgba(245,158,11,0.12); color: var(--badge-warning-text, #92400E); padding: 4px 10px; border-radius: 30px; font-size: 11px; font-weight: 700">Voice Dictation Optional</span>
                    </div>
                </div>

                <button type="button" id="start-btn" data-csp-click="startSession" class="btn btn-primary btn-block btn-lg nh-fs-16 nh-fw-700 nh-br-12">
                    Start Mock Interview <i class="fas fa-play nh-ml-8"></i>
                </button>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- VIEW STATE 2: ACTIVE SESSION PANEL         -->
        <!-- ========================================== -->
        <div id="active-panel" style="display: none" class="fade-in-up">
            <div class="glass-card" style="padding: 30px; border-radius: 16px; border: 1px solid var(--border-color); background: var(--bg-secondary); box-shadow: var(--shadow-lg)">
                
                <!-- Progress Header -->
                <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-20">
                    <span id="active-meta" class="nh-fw-700 nh-c-sec nh-fs-135"></span>
                    <span id="active-progress-text" class="nh-fs-125 nh-c-muted nh-fw-600">Question 1 of 3</span>
                </div>
                
                <div style="height: 6px; background: var(--bg-glass-hover); border-radius: 3px; overflow: hidden; margin-bottom: 30px">
                    <div id="active-progress-bar" style="height: 100%; width: 33.3%; background: linear-gradient(90deg, var(--primary), var(--accent)); transition: width 0.3s ease; border-radius: 3px"></div>
                </div>

                <!-- Active Question Box -->
                <div style="background: var(--bg-glass); border: 1px solid var(--border-color); border-radius: 12px; padding: 25px; margin-bottom: 25px; position: relative">
                    <span style="position: absolute; left: 20px; top: -12px; background: var(--primary); color: #fff; font-size: 10.5px; font-weight: 700; padding: 2px 10px; border-radius: 30px; text-transform: uppercase">Question</span>
                    <h3 id="active-question" class="nh-ff-heading nh-fs-18 nh-lh-15 nh-c-text nh-fw-600">Practice Interview Prompt</h3>
                </div>

                <!-- Answer Entry Form -->
                <div class="form-group nh-pos-rel">
                    <label for="active-answer" class="form-label nh-d-flex nh-jc-between nh-ai-center">
                        <span>Your Answer</span>
                        <span class="nh-fs-11 nh-c-muted" id="word-counter">0 words</span>
                    </label>
                    <textarea id="active-answer" class="form-control" style="min-height: 180px; padding: 16px; border-radius: 12px; line-height: 1.6; font-size: 14.5px" placeholder="Draft your answer here. Try to use structure (Situation, Action, Result) and concrete metrics..." data-csp-input="updateWordCount"></textarea>
                    
                    <!-- Voice / Microphone Controls -->
                    <div class="nh-d-flex nh-gap-8 nh-mt-12 nh-jc-end">
                        <button type="button" id="mic-btn" data-csp-click="toggleSpeech" class="btn btn-secondary btn-sm" style="border-radius: 30px; padding: 8px 18px; font-weight: 600">
                            <i id="mic-icon" class="fas fa-microphone nh-c-danger"></i> <span id="mic-text">Use Voice Dictation</span>
                        </button>
                    </div>
                </div>

                <!-- Action Row -->
                <div style="display: flex; justify-content: space-between; margin-top: 30px; gap: 15px">
                    <button type="button" data-csp-click="resetSession" class="btn btn-ghost nh-fw-600">Quit Practice</button>
                    <button type="button" id="submit-answer-btn" data-csp-click="submitAnswer" class="btn btn-primary" style="padding: 12px 30px; font-weight: 700; border-radius: 8px">
                        Submit Answer <i class="fas fa-paper-plane nh-ml-8"></i>
                    </button>
                </div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- VIEW STATE 3: LIVE REVIEW PANEL            -->
        <!-- ========================================== -->
        <div id="review-panel" style="display: none" class="fade-in-up">
            <div class="glass-card" style="padding: 30px; border-radius: 16px; border: 1px solid var(--border-color); background: var(--bg-secondary); box-shadow: var(--shadow-lg)">
                <div style="text-align: center; margin-bottom: 25px">
                    <span style="background: rgba(0, 217, 165, 0.1); color: var(--accent); padding: 4px 12px; border-radius: 30px; font-size: 11.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px">Answer Review</span>
                    <h3 class="nh-ff-heading nh-fs-22 nh-mt-10 nh-fw-700">AI Feedback Summary</h3>
                </div>

                <!-- Visual Score Circle -->
                <div style="display: flex; justify-content: center; align-items: center; flex-direction: column; margin-bottom: 30px">
                    <div style="width: 90px; height: 90px; border-radius: 50%; border: 4px solid var(--accent); display: flex; align-items: center; justify-content: center; flex-direction: column; box-shadow: 0 0 20px rgba(0, 217, 165, 0.2)">
                        <span id="review-score" style="font-size: 26px; font-weight: 800; color: var(--text-primary)">85</span>
                        <span class="nh-fs-9 nh-c-muted nh-tt-upper">Score</span>
                    </div>
                </div>

                <!-- Strengths & Improvements Layout -->
                <div class="grid grid-2 gap-3" style="margin-bottom: 30px">
                    <div style="background: rgba(16,185,129,0.03); border: 1px solid rgba(16,185,129,0.12); border-radius: 10px; padding: 20px">
                        <h4 class="nh-fs-135 nh-fw-700 nh-c-success nh-d-flex nh-ai-center nh-gap-8 nh-mb-12">
                            <i class="fas fa-check-circle"></i> Key Strengths
                        </h4>
                        <ul id="review-strengths" style="padding-left: 14px; margin: 0; font-size: 12.5px; line-height: 1.6; list-style-type: disc; color: var(--text-secondary)">
                        </ul>
                    </div>

                    <div style="background: rgba(108,99,255,0.03); border: 1px solid rgba(108,99,255,0.12); border-radius: 10px; padding: 20px">
                        <h4 class="nh-fs-135 nh-fw-700 nh-c-primary nh-d-flex nh-ai-center nh-gap-8 nh-mb-12">
                            <i class="fas fa-lightbulb"></i> Recommended Improvements
                        </h4>
                        <ul id="review-improvements" style="padding-left: 14px; margin: 0; font-size: 12.5px; line-height: 1.6; list-style-type: disc; color: var(--text-secondary)">
                        </ul>
                    </div>
                </div>

                <!-- Red Flags Warning (Conditional) -->
                <div id="review-warning-box" style="display: none; background: rgba(239,68,68,0.04); border: 1px solid rgba(239,68,68,0.12); border-radius: 10px; padding: 15px 20px; margin-bottom: 30px">
                    <div class="nh-fs-13 nh-fw-700 nh-c-danger nh-d-flex nh-ai-center nh-gap-8 nh-mb-6">
                        <i class="fas fa-exclamation-triangle"></i> Weakness Alert (Red Flag)
                    </div>
                    <p id="review-warning" class="nh-fs-125 nh-lh-16 nh-c-sec nh-m-0"></p>
                </div>

                <div class="nh-d-flex nh-jc-end">
                    <button type="button" id="next-question-btn" data-csp-click="nextQuestion" class="btn btn-primary" style="padding: 12px 30px; font-weight: 700; border-radius: 8px">
                        Proceed <i class="fas fa-chevron-right nh-ml-8"></i>
                    </button>
                </div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- VIEW STATE 4: FINAL READINESS REPORT PANEL -->
        <!-- ========================================== -->
        <div id="report-panel" style="display: none" class="fade-in-up">
            <div class="glass-card" style="padding: 35px; border-radius: 16px; border: 1px solid var(--border-color); background: var(--bg-secondary); box-shadow: var(--shadow-lg)">
                <div style="text-align: center; margin-bottom: 35px">
                    <span style="background: rgba(108,99,255,0.1); color: var(--primary); padding: 6px 14px; border-radius: 30px; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px">Practice Completed</span>
                    <h2 style="font-family: var(--font-heading); font-size: 28px; font-weight: 800; margin-top: 10px">Your Interview Readiness Report</h2>
                </div>

                <!-- Big Assessment Meter Row -->
                <div style="display: flex; flex-direction: column; align-items: center; margin-bottom: 40px">
                    <div id="report-score-circle" class="nh-square-120 nh-br-50 nh-d-flex nh-ai-center nh-jc-center nh-flex-col" style="box-shadow: 0 8px 25px rgba(108,99,255,0.15)">
                        <span id="report-score" style="font-size: 38px; font-weight: 800; color: var(--text-primary)">78%</span>
                        <span class="nh-fs-9 nh-c-muted nh-tt-upper nh-fw-700">Overall Readiness</span>
                    </div>
                </div>

                <!-- Strengths & Unseen Red Flags Box -->
                <div class="grid grid-2 gap-3" style="margin-bottom: 35px">
                    <div class="nh-bg-glass nh-b-border nh-br-12 nh-p-20">
                        <h3 class="nh-fs-14 nh-fw-700 nh-c-success nh-d-flex nh-ai-center nh-gap-8 nh-mb-12">
                            <i class="fas fa-medal"></i> Core Competencies
                        </h3>
                        <ul id="report-strengths" style="padding-left: 14px; margin: 0; font-size: 12.5px; line-height: 1.6; list-style-type: circle; color: var(--text-secondary)">
                        </ul>
                    </div>

                    <div class="nh-bg-glass nh-b-border nh-br-12 nh-p-20">
                        <h3 class="nh-fs-14 nh-fw-700 nh-c-danger nh-d-flex nh-ai-center nh-gap-8 nh-mb-12">
                            <i class="fas fa-user-shield"></i> Unseen Red Flags
                        </h3>
                        <ul id="report-red-flags" style="padding-left: 14px; margin: 0; font-size: 12.5px; line-height: 1.6; list-style-type: circle; color: var(--text-secondary)">
                        </ul>
                    </div>
                </div>

                <!-- Detailed QA breakdown -->
                <div style="margin-bottom: 35px">
                    <h3 style="font-family: var(--font-heading); font-size: 16px; margin-bottom: 20px; color: var(--text-primary); border-bottom: 1px solid var(--border-color); padding-bottom: 8px">
                        Performance Breakdown
                    </h3>
                    <div id="report-qa-list" class="nh-d-flex nh-flex-col nh-gap-20">
                    </div>
                </div>

                <!-- Bottom CTA row -->
                <div style="display: flex; justify-content: space-between; align-items: center; border-top: 1px solid var(--border-color); padding-top: 25px; flex-wrap: wrap; gap: 15px">
                    <button type="button" data-csp-click="resetSession" class="btn btn-secondary nh-fw-600">Start Another Session</button>
                    <?php if (canViewSeekerCta()): ?>
                    <a href="<?= url('/seeker/resume-builder') ?>" class="btn btn-primary nh-fw-700">Improve Resume Alignment</a>
                    <?php endif; ?>
                </div>

            </div>
        </div>

    </div>
</div>

<!-- ========================================== -->
<!-- JAVASCRIPT LOGIC WORKSPACE                 -->
<!-- ========================================== -->
<script nonce="<?= cspNonce() ?>">
let totalQuestionsCount = 3;
let currentQuestionIndex = 0;
let isVoiceListening = false;
let speechRecognizer = null;

// Initialize Speech Recognition if supported by client browser
if ('webkitSpeechRecognition' in window || 'SpeechRecognition' in window) {
    const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
    speechRecognizer = new SpeechRecognition();
    speechRecognizer.continuous = true;
    speechRecognizer.interimResults = true;
    speechRecognizer.lang = 'en-US';

    speechRecognizer.onresult = function(event) {
        let interimTranscript = '';
        let finalTranscript = '';
        for (let i = event.resultIndex; i < event.results.length; ++i) {
            if (event.results[i].isFinal) {
                finalTranscript += event.results[i][0].transcript;
            } else {
                interimTranscript += event.results[i][0].transcript;
            }
        }
        if (finalTranscript) {
            const textarea = document.getElementById('active-answer');
            textarea.value = (textarea.value + ' ' + finalTranscript).trim();
            updateWordCount();
        }
    };

    speechRecognizer.onerror = function(event) {
        console.error("Speech Recognition Error: ", event.error);
        stopSpeechUI();
    };

    speechRecognizer.onend = function() {
        stopSpeechUI();
    };
}

function updateWordCount() {
    const text = document.getElementById('active-answer').value.trim();
    const count = text ? text.split(/\s+/).length : 0;
    document.getElementById('word-counter').innerText = `${count} words`;
}

function toggleSpeech() {
    if (!speechRecognizer) {
        const micText = document.getElementById('mic-text');
        const micBtn = document.getElementById('mic-btn');
        if (micText) micText.innerText = "Voice dictation unsupported — please type";
        if (micBtn) micBtn.disabled = true;
        return;
    }

    if (isVoiceListening) {
        speechRecognizer.stop();
        stopSpeechUI();
    } else {
        isVoiceListening = true;
        document.getElementById('mic-icon').className = "fas fa-spinner fa-spin";
        document.getElementById('mic-btn').style.background = "rgba(239, 68, 68, 0.15)";
        document.getElementById('mic-btn').style.color = "var(--danger)";
        document.getElementById('mic-text').innerText = "Listening... Speak now";
        speechRecognizer.start();
    }
}

function stopSpeechUI() {
    isVoiceListening = false;
    document.getElementById('mic-icon').className = "fas fa-microphone";
    document.getElementById('mic-btn').style.background = "";
    document.getElementById('mic-btn').style.color = "";
    document.getElementById('mic-text').innerText = "Use Voice Dictation";
}

function makeAjaxCall(data, successCallback, errorCallback) {
    const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    
    const formData = new FormData();
    for (const key in data) {
        formData.append(key, data[key]);
    }
    
    fetch('<?= url("/api/v1/tools/mock-interview/start") ?>', {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-Token': csrfToken
        },
        body: formData
    })
    .then(response => {
        if (!response.ok) {
            return response.json().then(err => { throw err; });
        }
        return response.json();
    })
    .then(res => successCallback(res))
    .catch(err => {
        if (errorCallback) errorCallback(err);
        else alert(err.error || 'Something went wrong. Please try again.');
    });
}

function startSession() {
    const role = document.getElementById('setup-role').value;
    const companyId = document.getElementById('setup-company').value;
    const type = document.getElementById('setup-type').value;
    const startBtn = document.getElementById('start-btn');
    
    startBtn.disabled = true;
    startBtn.innerText = 'Creating practice workspace...';
    
    makeAjaxCall({
        action: 'start',
        role: role,
        company_id: companyId,
        type: type
    }, function(res) {
        startBtn.disabled = false;
        startBtn.innerHTML = 'Start Mock Practice <i class="fas fa-play" style="margin-left: 8px"></i>';
        
        if (res.success) {
            document.getElementById('setup-panel').style.display = 'none';
            document.getElementById('active-panel').style.display = 'block';
            
            document.getElementById('active-meta').innerText = `${res.role} Prep${res.company ? ' • ' + res.company : ''}`;
            document.getElementById('active-question').innerText = res.first_question;
            document.getElementById('active-progress-text').innerText = `Question 1 of ${res.total_questions}`;
            document.getElementById('active-progress-bar').style.width = `${(1 / res.total_questions) * 100}%`;
            
            totalQuestionsCount = res.total_questions;
            currentQuestionIndex = 0;
            
            document.getElementById('active-answer').value = '';
            updateWordCount();
        }
    }, function(err) {
        startBtn.disabled = false;
        startBtn.innerHTML = 'Start Mock Practice <i class="fas fa-play" style="margin-left: 8px"></i>';
        alert(err.error || 'Failed to start interview.');
    });
}

function submitAnswer() {
    const answer = document.getElementById('active-answer').value.trim();
    if (!answer) {
        alert("Please draft or speak an answer before submitting.");
        return;
    }
    
    const submitBtn = document.getElementById('submit-answer-btn');
    submitBtn.disabled = true;
    submitBtn.innerText = 'Analyzing with AI recruiter...';
    
    if (isVoiceListening && speechRecognizer) {
        speechRecognizer.stop();
    }
    
    makeAjaxCall({
        action: 'submit_answer',
        answer: answer
    }, function(res) {
        submitBtn.disabled = false;
        submitBtn.innerHTML = 'Submit Answer <i class="fas fa-paper-plane" style="margin-left: 8px"></i>';
        
        if (res.success) {
            document.getElementById('active-panel').style.display = 'none';
            document.getElementById('review-panel').style.display = 'block';
            
            // Populate score circle
            document.getElementById('review-score').innerText = res.evaluation.score;
            
            // Populate lists
            const strengthsList = document.getElementById('review-strengths');
            strengthsList.innerHTML = '';
            res.evaluation.strengths.forEach(s => {
                const li = document.createElement('li');
                li.innerText = s;
                strengthsList.appendChild(li);
            });
            
            const improvementsList = document.getElementById('review-improvements');
            improvementsList.innerHTML = '';
            res.evaluation.improvements.forEach(imp => {
                const li = document.createElement('li');
                li.innerText = imp;
                improvementsList.appendChild(li);
            });
            
            // Red warning box
            const warningBox = document.getElementById('review-warning-box');
            if (res.evaluation.red_flags && res.evaluation.red_flags.length > 0) {
                warningBox.style.display = 'block';
                document.getElementById('review-warning').innerText = res.evaluation.red_flags.join(', ');
            } else {
                warningBox.style.display = 'none';
            }
            
            // Change button if last question
            const proceedBtn = document.getElementById('next-question-btn');
            if (res.is_last) {
                proceedBtn.innerHTML = 'Finish Practice & View Report <i class="fas fa-award" style="margin-left:8px"></i>';
                proceedBtn.setAttribute('data-csp-click', 'finishInterview');
            } else {
                proceedBtn.innerHTML = 'Proceed to Next Question <i class="fas fa-chevron-right" style="margin-left:8px"></i>';
                proceedBtn.setAttribute('data-csp-click', 'nextQuestion');
            }
        }
    }, function(err) {
        submitBtn.disabled = false;
        submitBtn.innerHTML = 'Submit Answer <i class="fas fa-paper-plane" style="margin-left: 8px"></i>';
        alert(err.error || 'Failed to submit answer.');
    });
}

function nextQuestion() {
    makeAjaxCall({
        action: 'next'
    }, function(res) {
        if (res.success) {
            document.getElementById('review-panel').style.display = 'none';
            document.getElementById('active-panel').style.display = 'block';
            
            document.getElementById('active-question').innerText = res.question;
            
            currentQuestionIndex = res.current_index;
            document.getElementById('active-progress-text').innerText = `Question ${currentQuestionIndex + 1} of ${totalQuestionsCount}`;
            document.getElementById('active-progress-bar').style.width = `${((currentQuestionIndex + 1) / totalQuestionsCount) * 100}%`;
            
            document.getElementById('active-answer').value = '';
            updateWordCount();
        }
    });
}

function finishInterview() {
    const proceedBtn = document.getElementById('next-question-btn');
    proceedBtn.disabled = true;
    proceedBtn.innerText = 'Calculating global score...';
    
    makeAjaxCall({
        action: 'finish'
    }, function(res) {
        proceedBtn.disabled = false;
        proceedBtn.innerHTML = 'Proceed <i class="fas fa-chevron-right" style="margin-left: 8px"></i>';
        
        if (res.success) {
            document.getElementById('review-panel').style.display = 'none';
            document.getElementById('report-panel').style.display = 'block';
            
            // Populate stats
            document.getElementById('report-score').innerText = `${res.overall_score}%`;
            
            const scoreCircle = document.getElementById('report-score-circle');
            if (res.overall_score >= 80) {
                scoreCircle.style.border = "4px solid var(--success)";
                scoreCircle.style.boxShadow = "0 8px 25px rgba(16,185,129,0.15)";
            } else if (res.overall_score >= 50) {
                scoreCircle.style.border = "4px solid var(--warning)";
                scoreCircle.style.boxShadow = "0 8px 25px rgba(245,158,11,0.15)";
            } else {
                scoreCircle.style.border = "4px solid var(--danger)";
                scoreCircle.style.boxShadow = "0 8px 25px rgba(239,68,68,0.15)";
            }
            
            // Core lists
            const strengthsList = document.getElementById('report-strengths');
            strengthsList.innerHTML = '';
            res.strengths.forEach(s => {
                const li = document.createElement('li');
                li.innerText = s;
                strengthsList.appendChild(li);
            });
            
            const redList = document.getElementById('report-red-flags');
            redList.innerHTML = '';
            res.red_flags.forEach(f => {
                const li = document.createElement('li');
                li.innerText = f;
                redList.appendChild(li);
            });
            
            // Detailed breakdown
            const qaList = document.getElementById('report-qa-list');
            qaList.innerHTML = '';
            
            res.questions.forEach((q, idx) => {
                const answer = res.answers[idx] || '';
                const review = res.reviews[idx] || { score: 0, strengths: [], improvements: [] };
                
                const box = document.createElement('div');
                box.style.border = "1px solid var(--border-color)";
                box.style.borderRadius = "8px";
                box.style.padding = "20px";
                box.style.background = "var(--bg-card)";
                
                box.innerHTML = `
                    <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:12px; flex-wrap:wrap; gap:10px">
                        <strong style="color:var(--text-primary); font-size:14.5px">Q${idx+1}: ${escapeHtml(q.question)}</strong>
                        <span style="font-size:12px; font-weight:700; color:${review.score >= 80 ? 'var(--success)' : (review.score >= 50 ? 'var(--warning)' : 'var(--danger)')}">Score: ${review.score}/100</span>
                    </div>
                    <div style="background:var(--bg-glass); border-radius:6px; padding:12px; font-size:13.5px; line-height:1.5; color:var(--text-secondary); margin-bottom:15px; font-style:italic">
                        "${escapeHtml(answer)}"
                    </div>
                    <div class="grid grid-2 gap-2" style="font-size:12.5px">
                        <div>
                            <strong style="color:var(--success)"><i class="fas fa-check"></i> Strengths:</strong>
                            <p style="margin:4px 0 0 0; color:var(--text-secondary)">${review.strengths.join(', ')}</p>
                        </div>
                        <div>
                            <strong style="color:var(--primary)"><i class="fas fa-lightbulb"></i> Refinement recommendations:</strong>
                            <p style="margin:4px 0 0 0; color:var(--text-secondary)">${review.improvements.join(', ')}</p>
                        </div>
                    </div>
                `;
                qaList.appendChild(box);
            });
        }
    });
}

function escapeHtml(str) {
    return String(str || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

function resetSession() {
    makeAjaxCall({
        action: 'reset'
    }, function(res) {
        if (res.success) {
            document.getElementById('active-panel').style.display = 'none';
            document.getElementById('review-panel').style.display = 'none';
            document.getElementById('report-panel').style.display = 'none';
            document.getElementById('setup-panel').style.display = 'block';
        }
    });
}

<?php if ($session && !empty($session['questions'])): ?>
// Rehydrate practice session state upon browser reload
window.addEventListener('DOMContentLoaded', () => {
    try {
        const sessionData = <?= safeJson($session) ?>;
        totalQuestionsCount = sessionData.questions.length;
        currentQuestionIndex = parseInt(sessionData.current_index || 0);
        
        if (sessionData.status === 'finished') {
            finishInterview();
        } else {
            document.getElementById('setup-panel').style.display = 'none';
            document.getElementById('active-panel').style.display = 'block';
            document.getElementById('active-meta').innerText = `${sessionData.role} Prep${sessionData.company ? ' • ' + sessionData.company : ''}`;
            const activeQ = sessionData.questions[currentQuestionIndex] ? sessionData.questions[currentQuestionIndex].question : '';
            document.getElementById('active-question').innerText = activeQ;
            document.getElementById('active-progress-text').innerText = `Question ${currentQuestionIndex + 1} of ${totalQuestionsCount}`;
            document.getElementById('active-progress-bar').style.width = `${((currentQuestionIndex + 1) / totalQuestionsCount) * 100}%`;
            document.getElementById('active-answer').value = (sessionData.answers && sessionData.answers[currentQuestionIndex]) ? sessionData.answers[currentQuestionIndex] : '';
            updateWordCount();
        }
    } catch(e) {
        console.error('Session rehydration failed:', e);
    }
});
<?php endif; ?>
if (window.NexHireActions) {
    window.NexHireActions.register({
        startSession: startSession,
        updateWordCount: updateWordCount,
        toggleSpeech: toggleSpeech,
        resetSession: resetSession,
        submitAnswer: submitAnswer,
        nextQuestion: nextQuestion,
        finishInterview: finishInterview
    });
}
</script>
