/**
 * NexHire - Dashboard JavaScript
 * High-performance, modular core for candidate, employer, and admin dashboards.
 */

document.addEventListener('DOMContentLoaded', function () {
    // Animate profile completion ring
    initProfileRing();

    // Load notification count
    loadNotificationCount();

    // Mini chart animation
    initMiniCharts();

    // Mobile sidebar drawer
    initDashboardSidebar();

    // Enforce Image & Media Lazy Loading
    if (!window.NEXHIRE_DISABLE_LAZYLOAD) {
        if (window.initLazyLoading) {
            window.initLazyLoading();
        } else if (window.NexHire && typeof window.NexHire.loadChunk === 'function') {
            window.NexHire.loadChunk('lazyload');
        }
    }

    // Ensure Modern Select component is initialized for dashboard dropdowns
    if (!window.NEXHIRE_DISABLE_MODERN_SELECT) {
        if (window.upgradeAllSelects) {
            window.upgradeAllSelects();
        } else if (window.NexHire && typeof window.NexHire.loadChunk === 'function') {
            window.NexHire.loadChunk('modern-select').then(() => {
                if (window.upgradeAllSelects) window.upgradeAllSelects();
            });
        }
    }
});

function initProfileRing() {
    const ring = document.querySelector('.ring-fill');
    if (!ring) return;

    const percentage = parseInt(ring.dataset.percentage || 0);
    const circumference = 283; // 2 * PI * 45
    const offset = circumference - (percentage / 100) * circumference;

    setTimeout(() => {
        ring.style.strokeDashoffset = offset;
    }, 300);
}

function loadNotificationCount() {
    const badge = document.getElementById('notifCount');
    if (!badge || window.NexHireRealtime) return;

    let basePath = '';
    const brandLink = document.querySelector('.nav-brand');
    if (brandLink) {
        try {
            const u = new URL(brandLink.getAttribute('href'), window.location.origin);
            basePath = u.pathname.replace(/\/$/, '');
        } catch (e) {}
    }

    const url = window.location.origin + basePath + '/notifications/count';
    fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
        .then(r => r.json())
        .then(data => {
            if (data && data.count > 0) {
                badge.textContent = data.count > 99 ? '99+' : data.count;
                badge.style.display = 'inline-flex';
            } else if (data && data.count === 0) {
                badge.style.display = 'none';
            }
        })
        .catch(() => {});
}

function initMiniCharts() {
    document.querySelectorAll('.mini-chart').forEach(chart => {
        const bars = chart.querySelectorAll('.mini-chart-bar');
        bars.forEach(bar => {
            const rawVal = parseFloat(bar.dataset.value || bar.dataset.height || '0');
            const clamped = Number.isFinite(rawVal) && rawVal > 0 ? Math.max(8, Math.min(44, rawVal)) : 12;
            bar.style.height = clamped + 'px';
        });
    });
}

/**
 * Mobile Dashboard Sidebar Drawer, Backdrop, & Keyboard Accessibility
 */
function initDashboardSidebar() {
    const sidebar = document.getElementById('sidebar') || document.querySelector('.sidebar');
    const toggle = document.getElementById('sidebarNavToggle') || document.querySelector('.navbar .nav-toggle');
    if (!sidebar || !toggle) return;

    let backdrop = document.getElementById('sidebarBackdrop');
    if (!backdrop) {
        backdrop = document.createElement('div');
        backdrop.id = 'sidebarBackdrop';
        backdrop.className = 'sidebar-backdrop';
        document.body.appendChild(backdrop);
    }

    function openSidebar() {
        sidebar.classList.add('active');
        toggle.classList.add('active');
        toggle.setAttribute('aria-expanded', 'true');
        backdrop.classList.add('active');
        document.body.classList.add('mobile-menu-open');
        const btmBtn = document.getElementById('mobileBottomNavMenuBtn');
        if (btmBtn) btmBtn.setAttribute('aria-expanded', 'true');
    }

    function closeSidebar() {
        sidebar.classList.remove('active');
        toggle.classList.remove('active');
        toggle.setAttribute('aria-expanded', 'false');
        backdrop.classList.remove('active');
        document.body.classList.remove('mobile-menu-open');
        const btmBtn = document.getElementById('mobileBottomNavMenuBtn');
        if (btmBtn) btmBtn.setAttribute('aria-expanded', 'false');
    }

    window.toggleDashboardSidebar = function () {
        if (sidebar.classList.contains('active')) {
            closeSidebar();
        } else {
            openSidebar();
        }
    };
    if (window.NexHireActions) {
        window.NexHireActions.register('toggleDashboardSidebar', window.toggleDashboardSidebar);
    }

    toggle.addEventListener('click', function (e) {
        e.stopPropagation();
        if (sidebar.classList.contains('active')) {
            closeSidebar();
        } else {
            openSidebar();
        }
    });

    backdrop.addEventListener('click', function (e) {
        e.stopPropagation();
        closeSidebar();
    });

    const closeBtn = document.getElementById('sidebarCloseBtn') || sidebar.querySelector('.sidebar-close-btn');
    if (closeBtn) {
        closeBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            closeSidebar();
        });
    }

    // Auto-close on link click inside sidebar on mobile
    sidebar.querySelectorAll('a:not(.sidebar-link-with-sub)').forEach(link => {
        link.addEventListener('click', function () {
            if (window.innerWidth <= 1024) {
                closeSidebar();
            }
        });
    });

    // Close on Escape key
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && sidebar.classList.contains('active')) {
            closeSidebar();
            toggle.focus();
        }
    });
}

// Re-initialize dynamic widgets on PJAX/Turbo tab transitions
document.addEventListener('tab:loaded', () => {
    initProfileRing();
    initMiniCharts();
    initDashboardSidebar();
    if (window.upgradeAllSelects) {
        window.upgradeAllSelects();
    }
    if (window.initLazyLoading) {
        window.initLazyLoading();
    }
});

/**
 * Safely bind event listeners that automatically detach on dynamic tab transitions
 */
window.registerTabListener = function (target, eventType, handler, options) {
    if (!target) return;
    const cleanup = () => {
        target.removeEventListener(eventType, handler, options);
        document.removeEventListener('tab:unload', cleanup);
    };
    target.addEventListener(eventType, handler, options);
    document.addEventListener('tab:unload', cleanup, { once: true });
};
