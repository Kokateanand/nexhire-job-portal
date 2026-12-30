<div class="notification-container nh-pos-rel nh-d-iblock">
    <button type="button" class="notification-bell" id="notificationBellBtn" aria-label="View notifications" aria-haspopup="true" aria-expanded="false">
        <i class="fas fa-bell"></i>
    </button>
    <span class="notification-badge" id="headerNotifBadge" aria-hidden="true" style="display: none;">0</span>

    <!-- Notification Dropdown Panel -->
    <div class="notification-dropdown-panel" id="notificationDropdownPanel" style="display: none; flex-direction: column;">
        <!-- Header -->
        <div class="notif-panel-header nh-p-14-16 nh-bb-border nh-d-flex nh-jc-between nh-ai-center">
            <span class="nh-ff-heading nh-fw-700 nh-fs-145 nh-c-text nh-d-flex nh-ai-center nh-gap-8">
                <i class="fas fa-bell nh-c-primary"></i> Notifications
            </span>
            <div class="nh-d-flex nh-ai-center nh-gap-8">
                <!-- Audio Mute/Unmute Control -->
                <button type="button" id="toggleNotifMuteBtn" class="notif-header-icon-btn" title="Toggle Sound" aria-label="Toggle notification sounds">
                    <i class="fas fa-volume-up" id="muteIcon"></i>
                </button>
                <button type="button" id="markAllReadBtn" class="notif-mark-read-btn">
                    Mark all read
                </button>
                <!-- Close Panel Cross Button -->
                <button type="button" id="closeNotifPanelBtn" class="notif-close-btn" aria-label="Close notification panel" title="Close notification panel">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        </div>

        <!-- Notification List -->
        <div id="dropdownNotifList" class="notif-panel-list">
            <!-- Loading state -->
            <div id="dropdownNotifLoading" class="notif-panel-state">
                <i class="fas fa-spinner fa-spin nh-fs-18 nh-mb-8 nh-c-primary"></i>
                <div class="nh-fs-125">Loading notifications...</div>
            </div>
            <!-- Empty state -->
            <div id="dropdownNotifEmpty" class="notif-panel-state" style="display: none;">
                <i class="far fa-bell-slash notif-empty-icon"></i>
                <div class="notif-empty-title">All caught up!</div>
                <div class="nh-fs-12">You have no unread notifications.</div>
            </div>
            <!-- Items Container -->
            <div id="dropdownNotifItemsContainer"></div>
        </div>

        <!-- Footer -->
        <div class="notif-panel-footer nh-p-10-14 nh-bt-border nh-d-flex nh-ai-center nh-jc-between nh-gap-8 nh-flex-wrap">
            <div class="nh-d-flex nh-ai-center nh-gap-6 nh-flex-wrap">
                <button type="button" id="enablePushAlertsBtn" class="notif-push-pill" style="display:none;">
                    <i class="far fa-bell"></i> Enable Push
                </button>
                <button type="button" id="pwaInstallBannerBtn" class="notif-pwa-pill" style="display:none;">
                    <i class="fas fa-download"></i> Install App
                </button>
            </div>
            <a href="<?= url('/notifications') ?>" class="notif-view-all-link">
                View all notifications <i class="fas fa-arrow-right nh-fs-10"></i>
            </a>
        </div>
    </div>
</div>


<script id="nexhire-realtime-config" type="application/json" nonce="<?= cspNonce() ?>"><?= json_encode([
    'enabled' => getSetting('realtime_sync_enabled', '1') === '1',
    'userId' => (int) (Session::userId() ?: 0),
    'soundEnabled' => getSetting('realtime_sound_enabled', '1') === '1',
    'activeIntervalMs' => max(3000, min(15000, (int) getSetting('realtime_poll_interval_active', '5000'))),
    'idleIntervalMs' => max(15000, min(60000, (int) getSetting('realtime_poll_interval_idle', '25000'))),
    'syncUrl' => url('/api/realtime/sync'),
    'logoutUrl' => url('/logout'),
    'csrfToken' => csrf_token(),
    'serverTime' => date('Y-m-d H:i:s'),
    'initialKyc' => isset($kycStatus) ? (string) $kycStatus : ''
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?></script>

<script nonce="<?= cspNonce() ?>">
document.addEventListener('DOMContentLoaded', function() {
    // A02-BUG-04 / A10-BUG-02 / A15-BUG-02: Prevent listener stacking when PJAX re-dispatches DOMContentLoaded
    if (window.__nexhireNotifDropdownInit) return;
    const bellBtn = document.getElementById('notificationBellBtn');
    const panel = document.getElementById('notificationDropdownPanel');
    const closePanelBtn = document.getElementById('closeNotifPanelBtn');
    const badge = document.getElementById('headerNotifBadge');
    const listContainer = document.getElementById('dropdownNotifItemsContainer');
    const loadingState = document.getElementById('dropdownNotifLoading');
    const emptyState = document.getElementById('dropdownNotifEmpty');
    const markAllBtn = document.getElementById('markAllReadBtn');
    const toggleMuteBtn = document.getElementById('toggleNotifMuteBtn');
    const muteIcon = document.getElementById('muteIcon');
    if (!bellBtn || !panel || !listContainer) return;
    window.__nexhireNotifDropdownInit = true;

    const getCsrf = () => {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return (meta && meta.getAttribute('content')) || <?= safeJson(csrf_token()) ?>;
    };

    if (muteIcon && localStorage.getItem('notif_mute') === 'true') {
        muteIcon.className = 'fas fa-volume-mute';
        toggleMuteBtn.title = 'Unmute Notification Sound';
    }

    function escapeHtml(text) {
        if (!text) return '';
        const map = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' };
        return String(text).replace(/[&<>"']/g, m => map[m]);
    }

    function sanitizeLink(link) {
        if (!link || typeof link !== 'string') return '#';
        const trimmed = link.trim();
        if (/^(javascript|data|vbscript):/i.test(trimmed)) return '#';
        return escapeHtml(trimmed);
    }

    toggleMuteBtn.addEventListener('click', function(e) {
        e.preventDefault();
        e.stopPropagation();
        const isMuted = localStorage.getItem('notif_mute') === 'true';
        if (isMuted) {
            localStorage.setItem('notif_mute', 'false');
            muteIcon.className = 'fas fa-volume-up';
            toggleMuteBtn.title = 'Mute Notification Sound';
            if (window.NexHireRealtime) window.NexHireRealtime.playSound(true);
        } else {
            localStorage.setItem('notif_mute', 'true');
            muteIcon.className = 'fas fa-volume-mute';
            toggleMuteBtn.title = 'Unmute Notification Sound';
        }
    });

    function appendNotificationItem(notif, prepend = false) {
        emptyState.style.display = 'none';
        loadingState.style.display = 'none';

        const existing = document.getElementById('notif-item-' + notif.id);
        if (existing) return;

        const isRead = parseInt(notif.is_read, 10) === 1 || notif.is_read === true;
        const icon = escapeHtml(notif.icon || 'fa-bell');

        const item = document.createElement('div');
        item.className = 'dropdown-notif-item ' + (!isRead ? 'unread' : '');
        item.id = 'notif-item-' + notif.id;
        item.innerHTML = `
            <div style="width: 32px; height: 32px; border-radius: 50%; background: var(--bg-input); display: flex; align-items: center; justify-content: center; flex-shrink: 0; color: ${!isRead ? 'var(--primary-light)' : 'var(--text-muted)'};">
                <i class="fas ${icon}"></i>
            </div>
            <a href="${sanitizeLink(notif.link)}" class="notif-body-link" id="notif-link-${notif.id}">
                <div style="font-size: 13px; font-weight: ${!isRead ? '700' : '500'}; color: var(--text-primary); margin-bottom: 2px;">${escapeHtml(notif.title)}</div>
                <div style="font-size: 11.5px; color: var(--text-secondary); margin-bottom: 3px; line-height: 1.4; word-break: break-word;">${escapeHtml(notif.message)}</div>
                <div style="font-size: 10px; color: var(--text-muted);">${escapeHtml(notif.time_ago || 'just now')}</div>
            </a>
            <button type="button" class="notif-item-close-btn" data-id="${notif.id}" title="Dismiss notification" aria-label="Dismiss">
                <i class="fas fa-times"></i>
            </button>
        `;

        if (prepend && listContainer.firstChild) {
            listContainer.insertBefore(item, listContainer.firstChild);
        } else {
            listContainer.appendChild(item);
        }
    }

    let notifNavigating = false;
    let notifController = null;
    let preloadTimer = null;

    function stopNotifActivity() {
        notifNavigating = true;
        if (preloadTimer) {
            clearTimeout(preloadTimer);
            preloadTimer = null;
        }
        if (notifController) {
            try { notifController.abort(); } catch (e) {}
            notifController = null;
        }
    }

    function fetchRecentNotifications(silent) {
        if (notifNavigating) return;
        if (!silent) {
            loadingState.style.display = 'block';
            emptyState.style.display = 'none';
            listContainer.innerHTML = '';
        }

        notifController = window.AbortController ? new AbortController() : null;
        const activeCtrl = notifController;
        fetch('<?= url('/api/notifications') ?>', {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            signal: activeCtrl ? activeCtrl.signal : undefined
        })
        .then(r => {
            if (!r.ok) return null;
            return r.json();
        })
        .then(data => {
            if (!data || notifNavigating) return;
            loadingState.style.display = 'none';
            const notifications = data.notifications || [];
            if (silent) listContainer.innerHTML = '';

            if (notifications.length === 0) {
                emptyState.style.display = 'block';
                return;
            }
            emptyState.style.display = 'none';
            notifications.forEach(notif => appendNotificationItem(notif, false));
        })
        .catch(() => {
            if (loadingState) loadingState.style.display = 'none';
        })
        .finally(() => {
            if (notifController === activeCtrl) {
                notifController = null;
            }
        });
    }

    listContainer.addEventListener('click', function(e) {
        const closeBtn = e.target.closest('.notif-item-close-btn');
        if (closeBtn) {
            e.preventDefault();
            e.stopPropagation();
            const notifId = closeBtn.dataset.id;
            const item = closeBtn.closest('.dropdown-notif-item');
            if (item) dismissNotification(notifId, item);
            return;
        }

        const bodyLink = e.target.closest('.notif-body-link');
        if (bodyLink) {
            const item = bodyLink.closest('.dropdown-notif-item');
            if (item && item.classList.contains('unread')) {
                e.preventDefault();
                const notifId = bodyLink.id.replace('notif-link-', '');
                markAsRead(notifId, bodyLink.getAttribute('href'));
            }
        }
    });

    function markAsRead(id, link) {
        fetch('<?= url('/notifications/read/') ?>' + id, {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': getCsrf()
            },
            credentials: 'same-origin'
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const row = document.getElementById('notif-item-' + id);
                if (row) row.classList.remove('unread');
                if (window.NexHireRealtime) {
                    window.NexHireRealtime.notifyTabsSync();
                }
                if (link && link !== '#') {
                    window.location.href = link;
                }
            }
        })
        .catch(err => console.error('Error marking read:', err));
    }

    function dismissNotification(id, itemEl) {
        itemEl.style.transition = 'all 0.25s ease';
        itemEl.style.opacity = '0';
        itemEl.style.transform = 'translateX(25px)';

        fetch('<?= url('/notifications/dismiss/') ?>' + id, {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': getCsrf()
            },
            credentials: 'same-origin'
        })
        .then(r => r.json())
        .then(data => {
            setTimeout(() => {
                itemEl.remove();
                if (listContainer.children.length === 0) {
                    emptyState.style.display = 'block';
                }
            }, 250);

            if (data.success && data.unread_count !== undefined && window.NexHireRealtime) {
                window.NexHireRealtime.updateNotificationBadges(data.unread_count);
                window.NexHireRealtime.notifyTabsSync();
            }
        })
        .catch(err => console.error('Error dismissing notification:', err));
    }

    markAllBtn.addEventListener('click', function(e) {
        e.preventDefault();
        e.stopPropagation();

        fetch('<?= url('/notifications/read-all') ?>', {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': getCsrf()
            },
            credentials: 'same-origin'
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                listContainer.querySelectorAll('.dropdown-notif-item.unread').forEach(el => el.classList.remove('unread'));
                if (window.NexHireRealtime) {
                    window.NexHireRealtime.updateNotificationBadges(0);
                    window.NexHireRealtime.notifyTabsSync();
                }
            }
        })
        .catch(err => console.error('Error marking all read:', err));
    });

    bellBtn.addEventListener('click', function(e) {
        e.preventDefault();
        e.stopPropagation();
        const isOpen = panel.style.display === 'flex';
        const userDropdown = document.getElementById('userDropdown');
        if (userDropdown) userDropdown.classList.remove('active');

        if (!isOpen) {
            panel.style.display = 'flex';
            bellBtn.setAttribute('aria-expanded', 'true');
            fetchRecentNotifications(listContainer.children.length > 0);
        } else {
            panel.style.display = 'none';
            bellBtn.setAttribute('aria-expanded', 'false');
        }
    });

    closePanelBtn.addEventListener('click', function(e) {
        e.preventDefault();
        e.stopPropagation();
        panel.style.display = 'none';
        bellBtn.setAttribute('aria-expanded', 'false');
    });

    document.addEventListener('click', function(e) {
        if (!panel.contains(e.target) && !bellBtn.contains(e.target)) {
            panel.style.display = 'none';
            bellBtn.setAttribute('aria-expanded', 'false');
        }
    });

    // Listen to unified realtime notifications & badge sync
    window.addEventListener('nexhire:new_notification', function(e) {
        if (e.detail) {
            appendNotificationItem(e.detail, true);
        }
    });

    window.addEventListener('beforeunload', stopNotifActivity);
    window.addEventListener('pagehide', stopNotifActivity);
    window.addEventListener('nexhire:navigating', stopNotifActivity);
    window.addEventListener('pageshow', function(ev) {
        if (ev && ev.persisted) notifNavigating = false;
    });
    document.addEventListener('submit', function(e) {
        const f = e && e.target;
        if (f && !e.defaultPrevented && f.getAttribute && !f.hasAttribute('data-ajax') && f.target !== '_blank') {
            stopNotifActivity();
        }
    });
    document.addEventListener('click', function(e) {
        const a = e && e.target && e.target.closest ? e.target.closest('a[href*="/logout"]') : null;
        if (a && !e.defaultPrevented) {
            stopNotifActivity();
        }
    });

    // Preload recent list silently in background so bell opens instantaneously
    preloadTimer = setTimeout(() => {
        preloadTimer = null;
        if (!notifNavigating) fetchRecentNotifications(true);
    }, 900);
});
</script>
