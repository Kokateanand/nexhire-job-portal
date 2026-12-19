/**
 * NexHire - Modern Custom Select Component
 * High-performance, accessible (WCAG 2.1 AA), search-enabled dropdown replacement for native <select> elements.
 */
(function (root, factory) {
    if (typeof define === 'function' && define.amd) {
        define([], factory);
    } else if (typeof module === 'object' && module.exports) {
        module.exports = factory();
    } else {
        factory();
    }
}(typeof self !== 'undefined' ? self : this, function () {
    'use strict';

    /**
     * Modern UI Custom Select Engine
     * Converts native <select> elements into accessible, search-enabled, rounded UI dropdowns
     */
    function shouldSkipSelect(selectEl) {
        if (!selectEl || selectEl.dataset.modernSelectInit === 'true') return true;
        if (selectEl.dataset.nativeSelect === 'true' ||
            selectEl.dataset.noModern === 'true' ||
            selectEl.dataset.noModernSelect === 'true' ||
            selectEl.multiple ||
            selectEl.hidden ||
            selectEl.style.display === 'none' ||
            selectEl.style.visibility === 'hidden' ||
            selectEl.classList.contains('modern-select-hidden') ||
            selectEl.classList.contains('vtool-select') ||
            selectEl.classList.contains('swal2-select') ||
            selectEl.classList.contains('select2-hidden-accessible') ||
            selectEl.classList.contains('flatpickr-monthDropdown-months') ||
            selectEl.classList.contains('location-select') ||
            selectEl.hasAttribute('data-level') ||
            selectEl.closest('.location-selector') ||
            selectEl.closest('.dataTables_wrapper') ||
            selectEl.closest('.dataTables_length') ||
            selectEl.closest('template') ||
            selectEl.closest('.template-row')) return true;
        if (selectEl.nextElementSibling && selectEl.nextElementSibling.classList && (selectEl.nextElementSibling.classList.contains('custom-dropdown-wrap') || selectEl.nextElementSibling.classList.contains('searchable-select-wrapper'))) {
            return true;
        }
        return false;
    }

    function initModernSelect(selectEl) {
        if (shouldSkipSelect(selectEl)) return;

        selectEl.dataset.modernSelectInit = 'true';
        selectEl.classList.add('modern-select-hidden');
        selectEl.style.position = 'absolute';
        selectEl.style.opacity = '0';
        selectEl.style.width = '0';
        selectEl.style.height = '0';
        selectEl.style.padding = '0';
        selectEl.style.margin = '0';
        selectEl.style.border = 'none';
        selectEl.style.pointerEvents = 'none';
        selectEl.style.zIndex = '-1';

        const wrap = document.createElement('div');
        wrap.className = 'custom-dropdown-wrap';
        if (selectEl.id) wrap.id = selectEl.id + '_custom_wrap';
        if (selectEl.classList.contains('form-control') || selectEl.style.width === '100%') {
            wrap.classList.add('w-100');
        }
        if (selectEl.disabled) {
            wrap.classList.add('disabled');
        }

        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'custom-dropdown-btn';
        btn.setAttribute('aria-haspopup', 'listbox');
        btn.setAttribute('aria-expanded', 'false');
        if (selectEl.disabled) btn.disabled = true;

        const labelSpan = document.createElement('span');
        labelSpan.className = 'custom-dropdown-label';

        const chevron = document.createElement('i');
        chevron.className = 'fas fa-chevron-down dropdown-chevron';

        btn.appendChild(labelSpan);
        btn.appendChild(chevron);

        const menu = document.createElement('div');
        menu.className = 'custom-dropdown-menu';
        menu.setAttribute('role', 'listbox');

        wrap.appendChild(btn);
        wrap.appendChild(menu);

        selectEl.parentNode.insertBefore(wrap, selectEl.nextSibling);

        let menuBuilt = false;

        function syncTriggerState() {
            const options = Array.from(selectEl.options);
            const selectedOpt = selectEl.options[selectEl.selectedIndex] || options[0];
            labelSpan.textContent = selectedOpt ? selectedOpt.text : 'Select...';

            const isHidden = (selectEl.style.display === 'none' || selectEl.hidden);
            wrap.classList.toggle('is-hidden-wrap', isHidden);
            if (isHidden) {
                wrap.style.setProperty('display', 'none', 'important');
            } else {
                wrap.style.removeProperty('display');
            }
            if (selectEl.disabled) {
                wrap.classList.add('disabled');
                btn.disabled = true;
            } else {
                wrap.classList.remove('disabled');
                btn.disabled = false;
            }
        }

        function rebuildOptions(forceMenu) {
            syncTriggerState();
            if (!menuBuilt && !forceMenu) {
                menu.innerHTML = '';
                return;
            }
            menuBuilt = true;
            menu.innerHTML = '';
            const options = Array.from(selectEl.options);

            // Add search input if options count > 7
            if (options.length > 7) {
                const searchWrap = document.createElement('div');
                searchWrap.className = 'custom-dropdown-search-wrap';
                const searchInput = document.createElement('input');
                searchInput.type = 'text';
                searchInput.className = 'custom-dropdown-search-input';
                searchInput.placeholder = 'Search options...';
                searchInput.autocomplete = 'off';
                searchInput.setAttribute('aria-label', 'Filter dropdown options');
                searchInput.onclick = (e) => e.stopPropagation();
                let customSearchTimer = null;
                let lastCustomTerm = '';
                searchInput.oninput = function () {
                    const term = this.value.toLowerCase().trim();
                    if (term === lastCustomTerm) return;
                    clearTimeout(customSearchTimer);
                    if (!term) {
                        lastCustomTerm = '';
                        menu.querySelectorAll('.custom-dropdown-item').forEach(it => {
                            if (it.style.display !== 'flex') it.style.display = 'flex';
                        });
                        return;
                    }
                    customSearchTimer = setTimeout(() => {
                        lastCustomTerm = term;
                        menu.querySelectorAll('.custom-dropdown-item').forEach(it => {
                            const txt = it.textContent.toLowerCase();
                            const targetDisplay = txt.includes(term) ? 'flex' : 'none';
                            if (it.style.display !== targetDisplay) {
                                it.style.display = targetDisplay;
                            }
                        });
                    }, 150);
                };
                searchWrap.appendChild(searchInput);
                menu.appendChild(searchWrap);
            }

            const itemsContainer = document.createElement('div');
            itemsContainer.className = 'custom-dropdown-items-container';

            const fragment = document.createDocumentFragment();

            options.forEach(opt => {
                const item = document.createElement('div');
                item.className = 'custom-dropdown-item' + (opt.selected ? ' active' : '') + (opt.disabled ? ' disabled' : '');
                item.dataset.value = opt.value;
                item.setAttribute('role', 'option');
                item.setAttribute('aria-selected', opt.selected ? 'true' : 'false');
                if (opt.disabled) {
                    item.style.opacity = '0.5';
                    item.style.cursor = 'not-allowed';
                    item.style.pointerEvents = 'none';
                }

                const textSpan = document.createElement('span');
                textSpan.textContent = opt.text;
                item.appendChild(textSpan);

                if (opt.selected) {
                    const chk = document.createElement('i');
                    chk.className = 'fas fa-check check-icon';
                    item.appendChild(chk);
                }

                fragment.appendChild(item);
            });

            // Event delegation for all dropdown item selections (zero per-item listeners)
            itemsContainer.addEventListener('click', function (e) {
                const item = e.target.closest('.custom-dropdown-item');
                if (!item || item.classList.contains('disabled')) return;
                e.stopPropagation();

                const val = item.dataset.value;
                selectEl.value = val;
                labelSpan.textContent = item.querySelector('span')?.textContent || '';
                wrap.classList.remove('has-error');

                const prevActive = itemsContainer.querySelector('.custom-dropdown-item.active');
                if (prevActive && prevActive !== item) {
                    prevActive.classList.remove('active');
                    prevActive.setAttribute('aria-selected', 'false');
                    const c = prevActive.querySelector('.check-icon');
                    if (c) c.remove();
                }

                item.classList.add('active');
                item.setAttribute('aria-selected', 'true');
                if (!item.querySelector('.check-icon')) {
                    const c = document.createElement('i');
                    c.className = 'fas fa-check check-icon';
                    item.appendChild(c);
                }

                wrap.classList.remove('open');
                menu.style.display = 'none';
                btn.setAttribute('aria-expanded', 'false');

                selectEl.dispatchEvent(new Event('change', { bubbles: true }));
            });

            itemsContainer.appendChild(fragment);
            menu.appendChild(itemsContainer);
        }

        // Sync trigger button immediately; populate menu items lazily on first open to avoid initial TBT DOM churn
        syncTriggerState();

        // Toggle menu
        btn.onclick = function (e) {
            e.stopPropagation();
            if (selectEl.disabled) return;

            if (!menuBuilt) {
                rebuildOptions(true);
            }

            // Close any other open dropdowns first
            document.querySelectorAll('.custom-dropdown-wrap.open').forEach(other => {
                if (other !== wrap) {
                    other.classList.remove('open');
                    const m = other.querySelector('.custom-dropdown-menu');
                    if (m) m.style.display = 'none';
                    const b = other.querySelector('.custom-dropdown-btn');
                    if (b) b.setAttribute('aria-expanded', 'false');
                }
            });

            const isOpen = wrap.classList.contains('open');
            if (isOpen) {
                wrap.classList.remove('open');
                menu.style.display = 'none';
                btn.setAttribute('aria-expanded', 'false');
            } else {
                wrap.classList.add('open');
                menu.style.display = 'block';
                btn.setAttribute('aria-expanded', 'true');
                // Auto focus search input if present
                const sInp = menu.querySelector('.custom-dropdown-search-input');
                if (sInp) {
                    sInp.value = '';
                    menu.querySelectorAll('.custom-dropdown-item').forEach(it => it.style.display = 'flex');
                    setTimeout(() => sInp.focus(), 60);
                }
            }
        };

        // Ensure single global document listeners for all custom dropdowns
        initModernSelectGlobalListeners();

        // HTML5 validation handling
        selectEl.addEventListener('invalid', function () {
            wrap.classList.add('has-error');
            btn.focus();
        });

        // External change listener (e.g. form reset or programmatic update)
        selectEl.addEventListener('change', function () {
            wrap.classList.remove('has-error');
            const curOpt = selectEl.options[selectEl.selectedIndex];
            if (curOpt) {
                labelSpan.textContent = curOpt.text;
                menu.querySelectorAll('.custom-dropdown-item').forEach(el => {
                    const isMatch = el.dataset.value === selectEl.value;
                    el.classList.toggle('active', isMatch);
                    el.setAttribute('aria-selected', isMatch ? 'true' : 'false');
                    const c = el.querySelector('.check-icon');
                    if (isMatch && !c) {
                        const icon = document.createElement('i');
                        icon.className = 'fas fa-check check-icon';
                        el.appendChild(icon);
                    } else if (!isMatch && c) {
                        c.remove();
                    }
                });
            }
        });

        // Handle form reset event
        const parentForm = selectEl.closest('form');
        if (parentForm && !parentForm._hasModernSelectReset) {
            parentForm._hasModernSelectReset = true;
            parentForm.addEventListener('reset', () => {
                setTimeout(() => {
                    parentForm.querySelectorAll('select').forEach(s => {
                        if (s._rebuildModernSelect) s._rebuildModernSelect();
                        else s.dispatchEvent(new Event('change'));
                    });
                }, 50);
            });
        }

        // MutationObserver to detect dynamically added/removed options or visibility/disabled state
        if (typeof MutationObserver !== 'undefined') {
            const observer = new MutationObserver(() => {
                if (!wrap.classList.contains('open')) {
                    menuBuilt = false;
                }
                rebuildOptions();
            });
            observer.observe(selectEl, { childList: true, subtree: true, attributes: true, attributeFilter: ['disabled', 'style', 'hidden'] });
        }

        selectEl._rebuildModernSelect = rebuildOptions;
    }

    /**
     * Global event delegation for all custom select dropdowns (avoids duplicate document listeners)
     */
    function initModernSelectGlobalListeners() {
        if (window._modernSelectGlobalListenersInitialized) return;
        window._modernSelectGlobalListenersInitialized = true;

        document.addEventListener('click', function (e) {
            const openDropdowns = document.querySelectorAll('.custom-dropdown-wrap.open');
            if (!openDropdowns.length) return;
            openDropdowns.forEach(wrap => {
                if (!wrap.contains(e.target)) {
                    wrap.classList.remove('open');
                    const menu = wrap.querySelector('.custom-dropdown-menu');
                    if (menu) menu.style.display = 'none';
                    const btn = wrap.querySelector('.custom-dropdown-btn');
                    if (btn) btn.setAttribute('aria-expanded', 'false');
                }
            });
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                const openWrap = document.querySelector('.custom-dropdown-wrap.open');
                if (openWrap) {
                    openWrap.classList.remove('open');
                    const menu = openWrap.querySelector('.custom-dropdown-menu');
                    if (menu) menu.style.display = 'none';
                    const btn = openWrap.querySelector('.custom-dropdown-btn');
                    if (btn) {
                        btn.setAttribute('aria-expanded', 'false');
                        btn.focus();
                    }
                }
            }
        });
    }

    function upgradeAllSelects(container) {
        const root = container || document;
        const selector = 'select:not([multiple]):not([hidden]):not([data-native-select="true"]):not([data-no-modern="true"]):not([data-no-modern-select="true"]):not(.modern-select-hidden):not(.vtool-select):not(.swal2-select):not(.select2-hidden-accessible):not(.flatpickr-monthDropdown-months)';
        const pending = Array.from(root.querySelectorAll(selector)).filter(sel => !shouldSkipSelect(sel));
        if (!pending.length) return;
        // If called during explicit user tab switch or small batch (<= 2), initialize immediately; otherwise chunk in pairs to prevent TBT spikes
        if (container || pending.length <= 2) {
            pending.forEach(initModernSelect);
            return;
        }
        let idx = 0;
        function processBatch() {
            const limit = Math.min(idx + 2, pending.length);
            for (; idx < limit; idx++) {
                if (!shouldSkipSelect(pending[idx])) {
                    initModernSelect(pending[idx]);
                }
            }
            if (idx < pending.length) {
                setTimeout(processBatch, 0);
            }
        }
        processBatch();
    }

    // Export to global scope
    window.initModernSelect = initModernSelect;
    window.upgradeAllSelects = upgradeAllSelects;

    // Auto-initialize after first paint to avoid blocking FCP/LCP with synchronous DOM upgrades
    function scheduleInitialSelectUpgrade() {
        const run = () => {
            if (!window._modernSelectAutoInit) {
                window._modernSelectAutoInit = true;
                upgradeAllSelects();
            }
        };
        if (typeof requestAnimationFrame === 'function') {
            requestAnimationFrame(() => setTimeout(run, 0));
        } else {
            setTimeout(run, 0);
        }
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', scheduleInitialSelectUpgrade);
    } else {
        scheduleInitialSelectUpgrade();
    }

    // Dynamic event listeners for modal/tab select upgrades
    document.addEventListener('shown.bs.modal', (e) => upgradeAllSelects(e.target));
    document.addEventListener('tab:loaded', () => upgradeAllSelects());

    return {
        initModernSelect,
        upgradeAllSelects
    };
}));
