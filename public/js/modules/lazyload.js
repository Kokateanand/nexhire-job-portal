/**
 * NexHire - Universal Image & Media Lazy Loading Module
 * High-performance, progressive IntersectionObserver and native lazy loading engine.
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
     * Universal Image & Media Lazy Loading Engine
     * Automatically enforces native lazy loading on all images and iframes,
     * provides IntersectionObserver progressive loading for data-src / data-bg,
     * and monitors dynamic content insertions with MutationObserver.
     */
    function initLazyLoading(container) {
        const root = container || document;

        // 1. Ensure all standard images have native loading="lazy" and decoding="async"
        // Exclude images explicitly marked with data-no-lazy="true" or fetchpriority="high" (e.g. above-the-fold hero images)
        const images = root.querySelectorAll('img:not([loading]):not([data-no-lazy="true"]):not([fetchpriority="high"])');
        images.forEach(img => {
            const src = img.getAttribute('src') || '';
            if (src.startsWith('data:image/svg+xml') || (src.length < 60 && src.startsWith('data:'))) {
                return;
            }
            img.setAttribute('loading', 'lazy');
            if (!img.hasAttribute('decoding')) {
                img.setAttribute('decoding', 'async');
            }
        });

        // 2. Ensure all iframes have loading="lazy"
        const iframes = root.querySelectorAll('iframe:not([loading]):not([data-no-lazy="true"])');
        iframes.forEach(iframe => {
            iframe.setAttribute('loading', 'lazy');
        });

        // 3. Progressive IntersectionObserver for data-src, data-srcset and data-bg
        const lazyTargets = root.querySelectorAll('img[data-src], iframe[data-src], [data-bg], [data-background]');
        if (lazyTargets.length > 0 && typeof IntersectionObserver !== 'undefined') {
            if (!window._nexhireLazyObserver) {
                window._nexhireLazyObserver = new IntersectionObserver((entries, observer) => {
                    entries.forEach(entry => {
                        if (entry.isIntersecting || entry.intersectionRatio > 0) {
                            const el = entry.target;
                            observer.unobserve(el);
                            loadLazyMedia(el);
                        }
                    });
                }, {
                    root: null,
                    rootMargin: '250px 0px',
                    threshold: 0.01
                });
            }

            lazyTargets.forEach(el => {
                if (!el.dataset.lazyObserved) {
                    el.dataset.lazyObserved = 'true';
                    el.classList.add('lazy-loading');
                    window._nexhireLazyObserver.observe(el);
                }
            });
        } else {
            lazyTargets.forEach(el => loadLazyMedia(el));
        }

        // 4. MutationObserver to catch dynamically injected images (AJAX/PJAX/modals/infinite scroll)
        if (!window._nexhireLazyMutationInit && typeof MutationObserver !== 'undefined' && document.body) {
            window._nexhireLazyMutationInit = true;
            const domObserver = new MutationObserver((mutations) => {
                let hasNewImages = false;
                for (const mutation of mutations) {
                    if (mutation.addedNodes.length > 0) {
                        for (const node of mutation.addedNodes) {
                            if (node.nodeType === 1) { // ELEMENT_NODE
                                if (node.tagName === 'IMG' || (node.querySelector && (node.querySelector('img') || node.querySelector('[data-bg]')))) {
                                    hasNewImages = true;
                                    break;
                                }
                            }
                        }
                    }
                    if (hasNewImages) break;
                }
                if (hasNewImages) {
                    initLazyLoading();
                }
            });

            domObserver.observe(document.body, { childList: true, subtree: true });
        }
    }

    function loadLazyMedia(el) {
        if (el.tagName === 'IMG') {
            if (el.dataset.src) {
                el.src = el.dataset.src;
                el.removeAttribute('data-src');
            }
            if (el.dataset.srcset) {
                el.srcset = el.dataset.srcset;
                el.removeAttribute('data-srcset');
            }
            el.setAttribute('loading', 'lazy');
            if (!el.hasAttribute('decoding')) el.setAttribute('decoding', 'async');

            if (el.complete) {
                el.classList.remove('lazy-loading');
                el.classList.add('lazy-loaded');
            } else {
                el.addEventListener('load', function onImgLoad() {
                    el.classList.remove('lazy-loading');
                    el.classList.add('lazy-loaded');
                    el.removeEventListener('load', onImgLoad);
                });
                el.addEventListener('error', function onImgError() {
                    el.classList.remove('lazy-loading');
                    el.removeEventListener('error', onImgError);
                });
            }
        } else if (el.tagName === 'IFRAME') {
            if (el.dataset.src) {
                el.src = el.dataset.src;
                el.removeAttribute('data-src');
            }
            el.setAttribute('loading', 'lazy');
        } else {
            const bgUrl = el.dataset.bg || el.dataset.background;
            if (bgUrl) {
                el.style.backgroundImage = `url('${bgUrl}')`;
                el.removeAttribute('data-bg');
                el.removeAttribute('data-background');
                el.classList.remove('lazy-loading');
                el.classList.add('lazy-loaded');
            }
        }
    }

    // Export to global scope
    window.initLazyLoading = initLazyLoading;
    window.refreshLazyLoading = () => initLazyLoading();

    // Auto-initialize when loaded
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => initLazyLoading());
    } else {
        initLazyLoading();
    }

    document.addEventListener('tab:loaded', () => initLazyLoading());

    return {
        initLazyLoading,
        loadLazyMedia
    };
}));
