/**
 * NexHire - Recruiter Job Posting & Editing Module
 * Handles form validation, character counter, pill selectors,
 * experience/salary bounds, and screening questions repeater.
 */
function initPostJob() {
    const jobForm = document.getElementById('jobPostForm') || 
                    document.getElementById('adminPostJobForm') || 
                    document.getElementById('jobForm') || 
                    document.querySelector('form[action*="jobs/create"], form[action*="jobs/edit"], form[action*="jobs/store"], form[action*="post-job"], form[action*="edit-job"]');
    if (!jobForm || jobForm.dataset.initialized === '1') return;
    jobForm.dataset.initialized = '1';

    const isEdit = jobForm.dataset.isEdit === '1';
    const expMinVal = parseFloat(jobForm.dataset.expMin || '0') || 0;
    const expMaxVal = parseFloat(jobForm.dataset.expMax || '0') || 0;
    let qIndex = parseInt(jobForm.dataset.sqCount || '0', 10);

    // 1. Character Counter for Job Description (A11-BUG-09: match server 10,000 limit)
    const descTextarea = document.getElementById('jobDesc');
    const charCountLabel = document.getElementById('charCountLabel');
    if (descTextarea && charCountLabel) {
        function updateCounter() {
            const count = descTextarea.value.length;
            charCountLabel.textContent = `${count} / 10,000 characters`;
            if (count > 10000) {
                charCountLabel.style.color = 'var(--danger)';
            } else {
                charCountLabel.style.color = 'var(--text-muted)';
            }
        }
        descTextarea.addEventListener('input', updateCounter);
        updateCounter();
    }

    // 2. Pill Selector Toggles
    document.querySelectorAll('.pill-option').forEach(option => {
        const input = option.querySelector('input');
        option.addEventListener('click', function() {
            document.querySelectorAll('.pill-option').forEach(opt => {
                opt.style.borderColor = 'var(--border-color)';
                opt.style.background = 'transparent';
                opt.style.color = 'var(--text-secondary)';
            });
            input.checked = true;
            option.style.borderColor = 'var(--primary)';
            option.style.background = 'rgba(108, 99, 255, 0.06)';
            option.style.color = 'var(--primary)';
        });
    });

    // 3. Experience Pill Selector
    const expPills = document.querySelectorAll('.exp-pill-option');
    const expMin = document.getElementById('expMin');
    const expMax = document.getElementById('expMax');
    const expRangeRow = document.getElementById('expRangeRow');

    function updateExpPillsStyle(selectedValue) {
        expPills.forEach(pill => {
            const val = pill.querySelector('input').value;
            if (val === selectedValue) {
                pill.style.borderColor = 'var(--primary)';
                pill.style.background = 'rgba(108, 99, 255, 0.06)';
                pill.style.color = 'var(--primary)';
            } else {
                pill.style.borderColor = 'var(--border-color)';
                pill.style.background = 'transparent';
                pill.style.color = 'var(--text-secondary)';
            }
        });
        
        if (expRangeRow && expMin && expMax) {
            if (selectedValue === 'fresher') {
                expRangeRow.style.display = 'none';
                expMin.value = '0';
                expMax.value = '0';
            } else {
                expRangeRow.style.display = 'flex';
                if (selectedValue === 'experienced') {
                    if (expMin.value === '0') expMin.value = '';
                    if (expMax.value === '0') expMax.value = '';
                }
            }
        }
    }

    expPills.forEach(pill => {
        const input = pill.querySelector('input');
        pill.addEventListener('click', function() {
            input.checked = true;
            updateExpPillsStyle(input.value);
        });
    });

    // Initial check for experience values on edit mode
    if (isEdit) {
        if (expMinVal === 0 && expMaxVal === 0) {
            const fPill = document.querySelector('input[name="exp_type"][value="fresher"]');
            if (fPill) fPill.checked = true;
            updateExpPillsStyle('fresher');
        } else {
            const ePill = document.querySelector('input[name="exp_type"][value="experienced"]');
            if (ePill) ePill.checked = true;
            updateExpPillsStyle('experienced');
        }
    } else {
        updateExpPillsStyle('any');
    }

    // 4. Experience Range Validation
    const expErrorEl = document.getElementById('expError');
    const expErrorText = document.getElementById('expErrorText');

    function validateExpRange() {
        if (!expMin || !expMax) return true;
        const minV = parseFloat(expMin.value);
        const maxV = parseFloat(expMax.value);
        let err = '';

        if (expMin.value !== '' && minV < 0) { expMin.value = 0; }
        if (expMax.value !== '' && maxV < 0) { expMax.value = 0; }
        if (expMin.value !== '' && minV > 70) { expMin.value = 70; }
        if (expMax.value !== '' && maxV > 70) { expMax.value = 70; }

        const minFinal = parseFloat(expMin.value);
        const maxFinal = parseFloat(expMax.value);

        if (expMin.value !== '' && expMax.value !== '' && maxFinal < minFinal) {
            err = 'Max experience must be greater than or equal to min experience.';
        }

        if (err) {
            if (expErrorEl) expErrorEl.style.display = 'block';
            if (expErrorText) expErrorText.textContent = err;
            expMax.style.borderColor = '#e74c3c';
        } else {
            if (expErrorEl) expErrorEl.style.display = 'none';
            if (expErrorText) expErrorText.textContent = '';
            expMax.style.borderColor = 'var(--border-color)';
        }

        if (expMin.value !== '') {
            expMax.min = expMin.value;
        } else {
            expMax.min = '0';
        }
        return !err;
    }

    if (expMin && expMax) {
        expMin.addEventListener('input', validateExpRange);
        expMax.addEventListener('input', validateExpRange);
        expMin.addEventListener('change', validateExpRange);
        expMax.addEventListener('change', validateExpRange);
    }

    // 5. Salary Range Validation (Dynamic Admin salary floor & max >= min)
    const salMin = document.getElementById('recruiterSalaryMin');
    const salMax = document.getElementById('recruiterSalaryMax');
    const salErrorEl = document.getElementById('salaryError');
    const salErrorText = document.getElementById('salaryErrorText');

    function getSalaryFloor() {
        if (typeof window.APP_MIN_JOB_SALARY === 'number' && !isNaN(window.APP_MIN_JOB_SALARY)) {
            return Math.max(0, window.APP_MIN_JOB_SALARY);
        }
        if (salMin && salMin.min !== '' && !isNaN(parseFloat(salMin.min))) {
            return Math.max(0, parseFloat(salMin.min));
        }
        return 10000;
    }

    function validateSalaryRange() {
        if (!salMin || !salMax) return true;
        const minSalFloor = getSalaryFloor();
        const curSym = (typeof window.APP_CURRENCY_SYMBOL === 'string' && window.APP_CURRENCY_SYMBOL) ? window.APP_CURRENCY_SYMBOL : '₹';
        const curLoc = (typeof window.APP_CURRENCY_LOCALE === 'string' && window.APP_CURRENCY_LOCALE) ? window.APP_CURRENCY_LOCALE : 'en-IN';
        const fmtFloor = curSym + minSalFloor.toLocaleString(curLoc);

        let err = '';
        const minV = salMin.value !== '' ? parseFloat(salMin.value) : null;
        const maxV = salMax.value !== '' ? parseFloat(salMax.value) : null;

        if (minSalFloor > 0 && minV !== null && minV < minSalFloor) {
            err = `Minimum annual salary must be at least ${fmtFloor}.`;
        } else if (minSalFloor > 0 && maxV !== null && maxV < minSalFloor) {
            err = `Maximum annual salary must be at least ${fmtFloor}.`;
        } else if (minV !== null && maxV !== null && maxV < minV) {
            err = 'Maximum salary must be greater than or equal to minimum salary.';
        }

        if (err) {
            if (salErrorEl) salErrorEl.style.display = 'block';
            if (salErrorText) salErrorText.textContent = err;
            if (minSalFloor > 0 && minV !== null && minV < minSalFloor) salMin.style.borderColor = '#e74c3c';
            if ((minSalFloor > 0 && maxV !== null && maxV < minSalFloor) || (minV !== null && maxV !== null && maxV < minV)) salMax.style.borderColor = '#e74c3c';
        } else {
            if (salErrorEl) salErrorEl.style.display = 'none';
            if (salErrorText) salErrorText.textContent = '';
            salMin.style.borderColor = 'var(--border-color)';
            salMax.style.borderColor = 'var(--border-color)';
        }

        if (minV !== null && minV >= minSalFloor) {
            salMax.min = minV;
        } else {
            salMax.min = String(minSalFloor);
        }
        return !err;
    }

    if (salMin && salMax) {
        salMin.addEventListener('input', validateSalaryRange);
        salMax.addEventListener('input', validateSalaryRange);
        salMin.addEventListener('change', validateSalaryRange);
        salMax.addEventListener('change', validateSalaryRange);
    }

    // Submit Guard
    jobForm.addEventListener('submit', function(e) {
        if (!validateExpRange()) {
            e.preventDefault();
            if (expMax) expMax.focus();
            return;
        }
        if (!validateSalaryRange()) {
            e.preventDefault();
            const minSalFloor = getSalaryFloor();
            if (salMin && salMin.value !== '' && minSalFloor > 0 && parseFloat(salMin.value) < minSalFloor) {
                salMin.focus();
            } else if (salMax) {
                salMax.focus();
            }
            return;
        }
    });

    // 6. Screening Questions Repeater
    const questionsContainer = document.getElementById('questionsContainer');
    const btnAddQuestion = document.getElementById('btnAddQuestion');

    if (btnAddQuestion && questionsContainer) {
        btnAddQuestion.addEventListener('click', function() {
            const row = document.createElement('div');
            row.className = 'question-row';
            row.style.background = 'rgba(255,255,255,0.02)';
            row.style.border = '1px solid var(--border-color)';
            row.style.borderRadius = '12px';
            row.style.padding = '16px';
            row.style.position = 'relative';
            row.style.marginTop = '12px';
            row.setAttribute('data-index', qIndex);

            row.innerHTML = `
                <button type="button" class="btn-remove-question" style="position:absolute; top:12px; right:12px; background:none; border:none; color:var(--danger); cursor:pointer; font-size:16px" title="Remove question" aria-label="Remove question"><i class="fas fa-times"></i></button>
                <div class="grid grid-2 gap-2" style="margin-right:24px">
                    <div class="form-group" style="margin-bottom:0">
                        <label for="dyn_q_text_${qIndex}" style="font-size:12px; font-weight:600; margin-bottom:4px; display:block">Question Text</label>
                        <input type="text" id="dyn_q_text_${qIndex}" name="questions[${qIndex}][text]" required placeholder="e.g. Do you have experience with PHP and MVC?" style="width:100%">
                    </div>
                    <div class="grid grid-2 gap-2" style="margin-bottom:0">
                        <div class="form-group" style="margin-bottom:0">
                            <label for="dyn_q_type_${qIndex}" style="font-size:12px; font-weight:600; margin-bottom:4px; display:block">Question Type</label>
                            <select id="dyn_q_type_${qIndex}" name="questions[${qIndex}][type]" class="dyn-q-type-select" style="width:100%">
                                <option value="text">Text Answer</option>
                                <option value="yesno">Yes / No</option>
                                <option value="choice">Multiple Choice</option>
                            </select>
                        </div>
                        <div class="form-group" style="margin-bottom:0; display:flex; align-items:center; height:100%; padding-top:20px">
                            <label style="font-size:13px; display:flex; align-items:center; gap:8px; cursor:pointer">
                                <input type="checkbox" name="questions[${qIndex}][required]" value="1" checked> Required
                            </label>
                        </div>
                    </div>
                </div>
                <div class="options-container form-group" style="margin-top:12px; margin-bottom:0; display:none">
                    <label for="dyn_q_opts_${qIndex}" style="font-size:12px; font-weight:600; margin-bottom:4px; display:block">Options (comma-separated)</label>
                    <input type="text" id="dyn_q_opts_${qIndex}" name="questions[${qIndex}][options]" placeholder="e.g. 1-2 years, 3-5 years, 5+ years" style="width:100%">
                </div>
            `;
            const rmBtn = row.querySelector('.btn-remove-question');
            if (rmBtn) rmBtn.addEventListener('click', function () { window.removeQuestion(this); });
            const typeSel = row.querySelector('.dyn-q-type-select');
            if (typeSel) typeSel.addEventListener('change', function () { window.toggleOptionsField(this); });
            questionsContainer.appendChild(row);
            qIndex++;
        });
    }

    window.removeQuestion = function(btn) {
        const row = btn.closest('.question-row');
        if (row) row.remove();
    };

    window.toggleOptionsField = function(select) {
        const row = select.closest('.question-row');
        if (!row) return;
        const optCont = row.querySelector('.options-container');
        if (!optCont) return;
        if (select.value === 'choice') {
            optCont.style.display = 'block';
            optCont.querySelector('input').setAttribute('required', 'required');
        } else {
            optCont.style.display = 'none';
            optCont.querySelector('input').removeAttribute('required');
        }
    };
    if (window.NexHireActions) {
        window.NexHireActions.register({
            removeQuestion: window.removeQuestion,
            toggleOptionsField: window.toggleOptionsField
        });
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initPostJob);
} else {
    initPostJob();
}
document.addEventListener('tab:loaded', initPostJob);
document.addEventListener('page:updated', initPostJob);
window.addEventListener('tab:loaded', initPostJob);
window.addEventListener('page:updated', initPostJob);
document.addEventListener('pjax:success', initPostJob);
