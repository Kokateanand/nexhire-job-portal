<div class="notification-container nh-pos-rel nh-d-iblock">
    <button type="button" class="notification-bell" id="notificationBellBtn" aria-label="View notifications" aria-haspopup="true" aria-expanded="false" style="position: relative; cursor: pointer; display: flex; align-items: center; justify-content: center; width: 40px; height: 40px; border-radius: 50%; background:var(--bg-secondary); border: 1px solid var(--border-color); color: var(--text-primary); transition: all 0.3s ease;">
        <i class="fas fa-bell"></i>
        <span class="notification-badge" id="headerNotifBadge" style="position: absolute; top: 4px; right: 4px; background: #047857; color: #fff; font-size: 10px; font-weight: 700; min-width: 16px; height: 16px; border-radius: 50%; display: none; align-items: center; justify-content: center; border: 2px solid var(--bg-card); padding: 0 2px;">0</span>
    </button>

    <!-- Notification Dropdown Panel -->
    <div class="notification-dropdown-panel nh-mw-370" id="notificationDropdownPanel" style="display: none; position: absolute; top: 50px; right: 0; max-height: 490px; background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 16px; box-shadow: var(--shadow-lg), 0 0 25px rgba(108, 99, 255, 0.15); z-index: 9999; backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px); flex-direction: column; overflow: hidden;">
        <!-- Header -->
        <div class="nh-p-14-16 nh-bb-border nh-d-flex nh-jc-between nh-ai-center nh-bg-sec">
            <span class="nh-ff-heading nh-fw-700 nh-fs-145 nh-c-text nh-d-flex nh-ai-center nh-gap-8">
                <i class="fas fa-bell nh-c-primary"></i> Notifications
            </span>
            <div class="nh-d-flex nh-ai-center nh-gap-8">
                <!-- Audio Mute/Unmute Control -->
                <button type="button" id="toggleNotifMuteBtn" style="background: none; border: none; color: var(--primary); font-size: 13.5px; cursor: pointer; padding: 4px; display: inline-flex; align-items: center; justify-content: center; transition: opacity 0.2s; opacity: 0.8;" title="Toggle Sound" aria-label="Toggle notification sounds">
                    <i class="fas fa-volume-up" id="muteIcon"></i>
                </button>
                <button type="button" id="markAllReadBtn" style="background: none; border: none; color: var(--primary); font-size: 11.5px; font-weight: 600; cursor: pointer; padding: 4px 6px; border-radius: 6px; transition: background 0.2s;">
                    Mark all read
                </button>
                <!-- Close Panel Cross Button -->
                <button type="button" id="closeNotifPanelBtn" aria-label="Close notification panel" style="background: none; border: none; color: var(--text-muted); font-size: 15px; cursor: pointer; padding: 3px 7px; border-radius: 6px; display: inline-flex; align-items: center; justify-content: center; transition: all 0.2s;" title="Close notification panel">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        </div>

        <!-- Notification List -->
        <div id="dropdownNotifList" style="flex: 1; overflow-y: auto; max-height: 360px; padding: 6px 0;">
            <!-- Loading state -->
            <div id="dropdownNotifLoading" style="padding: 35px 20px; text-align: center; color: var(--text-muted);">
                <i class="fas fa-spinner fa-spin nh-fs-18 nh-mb-8 nh-c-primary"></i>
                <div class="nh-fs-125">Loading notifications...</div>
            </div>
            <!-- Empty state -->
            <div id="dropdownNotifEmpty" style="display: none; padding: 35px 20px; text-align: center; color: var(--text-muted);">
                <i class="far fa-bell-slash" style="font-size: 24px; margin-bottom: 10px; opacity: 0.5;"></i>
                <div style="font-size: 13.5px; font-weight: 600; color: var(--text-primary); margin-bottom: 3px;">All caught up!</div>
                <div class="nh-fs-12">You have no unread notifications.</div>
            </div>
            <!-- Items Container -->
            <div id="dropdownNotifItemsContainer"></div>
        </div>

        <!-- Footer -->
        <div class="nh-p-10-14 nh-bt-border nh-d-flex nh-ai-center nh-jc-between nh-gap-8 nh-flex-wrap nh-bg-sec">
            <div class="nh-d-flex nh-ai-center nh-gap-6 nh-flex-wrap">
                <button type="button" id="enablePushAlertsBtn" style="display:none; align-items:center; gap:5px; background:rgba(108,99,255,0.1); border:1px solid rgba(108,99,255,0.22); color:var(--primary); font-size:11px; font-weight:700; padding:4px 9px; border-radius:8px; cursor:pointer;">
                    <i class="far fa-bell"></i> Enable Push
                </button>
                <button type="button" id="pwaInstallBannerBtn" style="display:none; align-items:center; gap:5px; background:rgba(16,185,129,0.1); border:1px solid rgba(16,185,129,0.24); color:#059669; font-size:11px; font-weight:700; padding:4px 9px; border-radius:8px; cursor:pointer;">
                    <i class="fas fa-download"></i> Install App
                </button>
            </div>
            <a href="<?= url('/notifications') ?>" style="font-size: 12px; font-weight: 600; color: var(--primary); text-decoration: none; display: inline-flex; align-items: center; gap: 6px; margin-left: auto; transition: color 0.2s;">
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

    function fetchRecentNotifications(silent) {
        if (!silent) {
            loadingState.style.display = 'block';
            emptyState.style.display = 'none';
            listContainer.innerHTML = '';
        }

        fetch('<?= url('/api/notifications') ?>', {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        })
        .then(r => r.json())
        .then(data => {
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
            loadingState.style.display = 'none';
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

    // Preload recent list silently in background so bell opens instantaneously
    setTimeout(() => fetchRecentNotifications(true), 900);
});
</script>
