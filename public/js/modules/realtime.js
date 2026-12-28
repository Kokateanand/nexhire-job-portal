/**
 * NexHire - Unified Real-Time Synchronization Engine
 * Shared-hosting-safe (Hostinger PHP/Apache/LiteSpeed compatible):
 * - Cross-tab leader election via BroadcastChannel + localStorage lock (1 poller for N tabs)
 * - Adaptive polling: 3s on live chat/approval/admin queues, 5s active tab, 25s backgrounded
 * - Instant zero-delay burst sync on tab focus, network reconnect, or local mutations
 * - Real-time UI updates for notification bell, unread chat badges, KYC banners, dashboards & events
 */
(function () {
    'use strict';

    if (window.__nexhireRealtimeBooted) {
        return;
    }
    window.__nexhireRealtimeBooted = true;

    const TAB_ID = 'tab_' + Math.random().toString(36).slice(2, 10) + '_' + Date.now();
    const LEADER_KEY = 'nexhire_rt_leader_v1';
    const PAYLOAD_KEY = 'nexhire_rt_payload_v1';
    const TOAST_DEDUP_PREFIX = 'nexhire_rt_toast_';
    const MUTE_KEY = 'notif_mute';

    const state = {
        config: null,
        isSyncing: false,
        unloading: false,
        timer: null,
        initialTimer: null,
        activeController: null,
        channel: null,
        highestNotifId: 0,
        highestMsgId: 0,
        lastUnreadNotifs: null,
        lastUnreadMsgs: null,
        lastSyncTime: '',
        lastKnownKyc: '',
        hasCompletedInitialSync: false,
        consecutiveErrors: 0,
        seenEventKeys: new Set()
    };

    function isDuplicateEvent(key) {
        if (!key) return false;
        if (state.seenEventKeys.has(key)) return true;
        state.seenEventKeys.add(key);
        if (state.seenEventKeys.size > 300) {
            const firstKey = state.seenEventKeys.values().next().value;
            if (firstKey !== undefined) state.seenEventKeys.delete(firstKey);
        }
        return false;
    }

    function escapeHtml(text) {
        if (text === null || text === undefined) return '';
        return String(text).replace(/[&<>"']/g, function (m) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m];
        });
    }

    function readConfig() {
        const cfgEl = document.getElementById('nexhire-realtime-config');
        if (!cfgEl) return null;
        try {
            return JSON.parse(cfgEl.textContent || '{}');
        } catch (e) {
            return null;
        }
    }

    function isPriorityLiveRoute() {
        const p = window.location.pathname || '';
        return (
            p.includes('/messages') ||
            p.includes('/recruiter/approval') ||
            p.startsWith('/admin')
        );
    }

    function isDashboardRoute() {
        const p = (window.location.pathname || '').replace(/\/$/, '') || '/';
        return [
            '/admin',
            '/admin/dashboard',
            '/recruiter/dashboard',
            '/seeker/dashboard',
            '/dashboard'
        ].some(prefix => p.endsWith(prefix));
    }

    function getContextJobId() {
        const p = window.location.pathname || '';
        const match = p.match(/\/recruiter\/(?:applicants|jobs)\/(\d+)/);
        return match ? parseInt(match[1], 10) : '';
    }

    function getAdaptiveDelay() {
        const cfg = state.config || {};
        if (document.hidden) {
            const idle = parseInt(cfg.idleIntervalMs, 10);
            return Number.isFinite(idle) && idle >= 15000 ? Math.min(idle, 30000) : 25000;
        }
        if (isPriorityLiveRoute()) {
            return 3000;
        }
        const active = parseInt(cfg.activeIntervalMs, 10);
        const base = Number.isFinite(active) && active >= 3000 ? Math.min(active, 8000) : 5000;
        if (state.consecutiveErrors > 0) {
            return Math.min(30000, base * Math.pow(2, Math.min(state.consecutiveErrors, 3)));
        }
        return base;
    }

    function claimOrRenewLeadership(forceTakeover) {
        try {
            const now = Date.now();
            const staleMs = Math.max(12000, getAdaptiveDelay() * 2.5);
            const raw = localStorage.getItem(LEADER_KEY);
            if (raw && !(forceTakeover && !document.hidden)) {
                const parsed = JSON.parse(raw);
                if (parsed && parsed.tabId !== TAB_ID && (now - (parsed.ts || 0)) < staleMs) {
                    return false;
                }
            }
            localStorage.setItem(LEADER_KEY, JSON.stringify({ tabId: TAB_ID, ts: now }));
            return true;
        } catch (e) {
            return true;
        }
    }

    function releaseLeadership() {
        try {
            const raw = localStorage.getItem(LEADER_KEY);
            if (!raw) return;
            const parsed = JSON.parse(raw);
            if (parsed && parsed.tabId === TAB_ID) {
                localStorage.removeItem(LEADER_KEY);
            }
        } catch (e) {}
    }

    function shouldShowDedupedToast(key) {
        if (!key) return true;
        try {
            const fullKey = TOAST_DEDUP_PREFIX + key;
            const prev = parseInt(localStorage.getItem(fullKey) || '0', 10);
            const now = Date.now();
            if (prev && (now - prev) < 15000) {
                return false;
            }
            localStorage.setItem(fullKey, String(now));
            return true;
        } catch (e) {
            return true;
        }
    }

    function playSound(bypassMute) {
        if (!state.config || !state.config.soundEnabled) return;
        if (!bypassMute && localStorage.getItem(MUTE_KEY) === 'true') return;
        try {
            const AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (!AudioCtx) return;
            const ctx = new AudioCtx();
            const osc1 = ctx.createOscillator();
            const osc2 = ctx.createOscillator();
            const gain = ctx.createGain();
            osc1.type = 'sine';
            osc1.frequency.setValueAtTime(523.25, ctx.currentTime);
            osc1.frequency.exponentialRampToValueAtTime(880.0, ctx.currentTime + 0.14);
            osc2.type = 'sine';
            osc2.frequency.setValueAtTime(659.25, ctx.currentTime);
            osc2.frequency.exponentialRampToValueAtTime(1046.5, ctx.currentTime + 0.14);
            gain.gain.setValueAtTime(0.12, ctx.currentTime);
            gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.32);
            osc1.connect(gain);
            osc2.connect(gain);
            gain.connect(ctx.destination);
            osc1.start();
            osc2.start();
            osc1.stop(ctx.currentTime + 0.32);
            osc2.stop(ctx.currentTime + 0.32);
            setTimeout(() => {
                try { ctx.close(); } catch (e) {}
            }, 500);
        } catch (e) {}
    }

    function updateNotificationBadges(count) {
        const unread = Math.max(0, parseInt(count, 10) || 0);
        const prevUnread = state.lastUnreadNotifs;
        state.lastUnreadNotifs = unread;

        const badges = document.querySelectorAll('.notification-badge, #headerNotifBadge, #notifCount');
        badges.forEach(function (b) {
            b.textContent = unread > 99 ? '99+' : String(unread);
            if (b.id === 'headerNotifBadge') {
                b.style.display = unread > 0 ? 'flex' : 'none';
            } else {
                b.style.display = unread > 0 ? 'inline-flex' : 'none';
            }
            if (prevUnread !== null && unread > prevUnread) {
                b.classList.remove('metric-pulse');
                void b.offsetWidth;
                b.classList.add('metric-pulse');
            }
        });

        if (window.AppState && typeof window.AppState.setNotificationCount === 'function') {
            try {
                window.AppState.setNotificationCount(unread);
            } catch (e) {}
        }
    }

    function updateMessageBadges(count) {
        const unread = Math.max(0, parseInt(count, 10) || 0);
        const prevUnread = state.lastUnreadMsgs;
        state.lastUnreadMsgs = unread;

        const badges = document.querySelectorAll('.messages-unread-badge, #sidebarMsgBadge, #headerMsgBadge, [data-realtime-badge="messages"]');
        badges.forEach(function (b) {
            b.textContent = unread > 99 ? '99+' : String(unread);
            b.style.display = unread > 0 ? 'inline-flex' : 'none';
            if (prevUnread !== null && unread > prevUnread) {
                b.classList.remove('metric-pulse');
                void b.offsetWidth;
                b.classList.add('metric-pulse');
            }
        });
    }

    function updateGlobalKycBanner(kycEvent) {
        const banner = document.getElementById('globalKycBanner');
        if (!banner || !kycEvent) return;
        if (kycEvent.overall_status === 'approved' || kycEvent.is_verified === true) {
            banner.style.transition = 'opacity 0.35s ease, transform 0.35s ease';
            banner.style.opacity = '0';
            banner.style.transform = 'translateY(-8px)';
            setTimeout(() => banner.remove(), 360);
        }
    }

    function handleToastAndSound(data, isInitial) {
        if (isInitial) return;

        let playedSound = false;
        const activeChatMatch = (window.location.pathname || '').match(/\/messages\/(\d+)/);
        const activeConvId = activeChatMatch ? parseInt(activeChatMatch[1], 10) : 0;

        if (Array.isArray(data.new_notifications) && data.new_notifications.length > 0) {
            data.new_notifications.forEach(function (n) {
                const nType = String(n.type || '');
                // Suppress redundant bell toast for messages while user is inside that exact active chat window
                if (nType === 'message' && activeConvId > 0 && String(n.link || '').endsWith('/' + activeConvId)) {
                    return;
                }
                if (shouldShowDedupedToast('n_' + n.id)) {
                    if (!playedSound) {
                        playSound(false);
                        playedSound = true;
                    }
                    if (typeof window.showToast === 'function') {
                        window.showToast(n.message || '', 'primary', n.title || 'Notification');
                    }
                }
            });
        }

        if (Array.isArray(data.events) && data.events.length > 0) {
            data.events.forEach(function (ev) {
                if (!ev || !ev.type) return;
                if (ev.type === 'profile_viewed' && shouldShowDedupedToast('pv_' + (ev.viewed_at || '') + '_' + (ev.viewer_name || ''))) {
                    if (!playedSound) { playSound(false); playedSound = true; }
                    if (typeof window.showToast === 'function') {
                        window.showToast('A recruiter from ' + (ev.company_name || 'an employer') + ' just viewed your profile!', 'info', 'Profile Viewed');
                    }
                } else if (ev.type === 'company_verified' && shouldShowDedupedToast('cv_' + (state.config?.userId || ''))) {
                    if (!playedSound) { playSound(false); playedSound = true; }
                    if (typeof window.showToast === 'function') {
                        window.showToast(ev.message || 'Your company account has been verified and approved!', 'success', 'Account Approved');
                    }
                } else if (ev.type === 'kyc_updated' && ev.overall_status && ev.overall_status !== 'approved' && shouldShowDedupedToast('kyc_' + ev.overall_status)) {
                    if (!playedSound) { playSound(false); playedSound = true; }
                    if (typeof window.showToast === 'function') {
                        const tone = ev.overall_status === 'rejected' ? 'danger' : 'warning';
                        const title = ev.overall_status === 'rejected' ? 'KYC Update: Rejected' : 'KYC Status Updated';
                        window.showToast('Your verification status is now: ' + String(ev.overall_status).replace(/_/g, ' '), tone, title);
                    }
                } else if (ev.type === 'new_message') {
                    // Only toast incoming message if user isn't currently inside that chat conversation
                    if (activeConvId > 0 && parseInt(ev.conversation_id, 10) === activeConvId) {
                        return;
                    }
                    if (shouldShowDedupedToast('msg_' + ev.message_id)) {
                        if (!playedSound) { playSound(false); playedSound = true; }
                    }
                }
            });
        }
    }

    function applySyncPayload(data, options) {
        options = options || {};
        const isInitial = Boolean(options.isInitial);

        if (!data) return;

        if (data.highest_notif_id !== undefined && parseInt(data.highest_notif_id, 10) > state.highestNotifId) {
            state.highestNotifId = parseInt(data.highest_notif_id, 10);
        }
        if (data.highest_msg_id !== undefined && parseInt(data.highest_msg_id, 10) > state.highestMsgId) {
            state.highestMsgId = parseInt(data.highest_msg_id, 10);
        }

        if (data.account_suspended) {
            if (typeof window.showToast === 'function') {
                window.showToast('Your account access has been suspended or deactivated.', 'danger', 'Account Suspended');
            }
            if (state.config && state.config.logoutUrl) {
                setTimeout(() => { window.location.href = state.config.logoutUrl; }, 1400);
            }
            return;
        }

        if (data.role_changed) {
            if (typeof window.showToast === 'function') {
                window.showToast('Your account permissions have been updated. Switching workspace...', 'warning', 'Workspace Changed');
            }
            setTimeout(() => window.location.reload(), 1200);
            return;
        }

        if (!data.success) return;

        if (data.server_time) {
            state.lastSyncTime = data.server_time;
        }
        if (data.kyc_status) {
            state.lastKnownKyc = data.kyc_status;
        }

        if (data.unread_count !== undefined) {
            updateNotificationBadges(data.unread_count);
        }
        if (data.unread_messages_count !== undefined) {
            updateMessageBadges(data.unread_messages_count);
        }

        window.dispatchEvent(new CustomEvent('nexhire:unread_counts', {
            detail: {
                unread_count: data.unread_count !== undefined ? data.unread_count : state.lastUnreadNotifs,
                unread_messages_count: data.unread_messages_count !== undefined ? data.unread_messages_count : state.lastUnreadMsgs
            }
        }));

        if (data.changed === false) {
            return;
        }

        if (data.metrics && !Array.isArray(data.metrics) && Object.keys(data.metrics).length > 0) {
            if (data.metrics.kyc_status) {
                state.lastKnownKyc = data.metrics.kyc_status;
            }
            window.dispatchEvent(new CustomEvent('nexhire:metrics_updated', { detail: data.metrics }));
        }

        if (Array.isArray(data.new_notifications) && data.new_notifications.length > 0) {
            data.new_notifications.forEach(function (n) {
                const nId = parseInt(n.id, 10);
                if (nId > state.highestNotifId) {
                    state.highestNotifId = nId;
                }
                if (nId > 0 && isDuplicateEvent('notif:' + nId)) {
                    return;
                }
                window.dispatchEvent(new CustomEvent('nexhire:new_notification', { detail: n }));
                if (n.type === 'support_reply') {
                    window.dispatchEvent(new CustomEvent('nexhire:support_reply', { detail: n }));
                }
            });
        }

        if (Array.isArray(data.events) && data.events.length > 0) {
            data.events.forEach(function (ev) {
                if (!ev || !ev.type) return;
                const dedupId = ev.application_id || ev.message_id || ev.interview_id || ev.user_id || ev.log_id || ev.job_id || ev.id || ev.viewed_at || '';
                if (dedupId && !['kyc_updated', 'company_verified'].includes(ev.type)) {
                    if (isDuplicateEvent(ev.type + ':' + String(dedupId) + ':' + String(ev.status || ''))) {
                        return;
                    }
                }
                if (ev.type === 'kyc_updated' || ev.type === 'company_verified') {
                    updateGlobalKycBanner(ev);
                    if (ev.overall_status) {
                        state.lastKnownKyc = ev.overall_status;
                    }
                }
                window.dispatchEvent(new CustomEvent('nexhire:' + ev.type, { detail: ev }));
            });
        }

        handleToastAndSound(data, isInitial);
    }

    function broadcastPayload(payload) {
        if (state.channel) {
            try {
                state.channel.postMessage({ type: 'sync_payload', payload: payload, ts: Date.now() });
            } catch (e) {}
        }
        try {
            localStorage.setItem(PAYLOAD_KEY, JSON.stringify({ ts: Date.now(), from: TAB_ID, payload: payload }));
        } catch (e) {}
    }

    function pauseForNavigation() {
        state.unloading = true;
        if (state.initialTimer) {
            clearTimeout(state.initialTimer);
            state.initialTimer = null;
        }
        if (state.timer) {
            clearTimeout(state.timer);
            state.timer = null;
        }
        if (state.activeController) {
            try { state.activeController.abort(); } catch (e) {}
            state.activeController = null;
        }
        releaseLeadership();
    }

    async function syncNow(opts) {
        opts = opts || {};
        if (state.unloading || !state.config || !state.config.enabled) return null;
        if (state.isSyncing) return null;

        const isInitial = Boolean(opts.isInitial);
        const forceNetwork = Boolean(opts.force);

        // Unless forced (initial mount or local user focus/action), non-leader background tabs let leader poll
        if (!forceNetwork && !isInitial && !claimOrRenewLeadership(false)) {
            return null;
        }
        if (isInitial || forceNetwork) {
            claimOrRenewLeadership(true);
        }

        state.isSyncing = true;
        const controller = window.AbortController ? new AbortController() : null;
        state.activeController = controller;
        const abortTimer = controller ? setTimeout(() => controller.abort(), 8000) : null;

        try {
            const csrfMeta = document.querySelector('meta[name="csrf-token"]');
            const csrfToken = (csrfMeta && csrfMeta.getAttribute('content')) || state.config.csrfToken || '';

            const bodyParams = new URLSearchParams({
                since_notif_id: String(state.highestNotifId),
                since_msg_id: String(state.highestMsgId),
                since_time: state.lastSyncTime || '',
                page: window.location.pathname || '/',
                include_metrics: (isDashboardRoute() || isInitial) ? '1' : '0'
            });
            if (state.lastUnreadNotifs !== null) {
                bodyParams.set('last_unread_notifs', String(state.lastUnreadNotifs));
            }
            if (state.lastUnreadMsgs !== null) {
                bodyParams.set('last_unread_msgs', String(state.lastUnreadMsgs));
            }
            if (state.lastKnownKyc) {
                bodyParams.set('last_known_kyc', state.lastKnownKyc);
            }
            const jobId = getContextJobId();
            if (jobId) {
                bodyParams.set('job_id', String(jobId));
            }

            const res = await fetch(state.config.syncUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: bodyParams,
                credentials: 'same-origin',
                signal: controller ? controller.signal : undefined
            });

            if (res.status === 401) {
                pauseForNavigation();
                return null;
            }
            if (res.status === 429) {
                state.consecutiveErrors = Math.min(state.consecutiveErrors + 1, 3);
                return null;
            }
            if (!res.ok) {
                throw new Error('HTTP ' + res.status);
            }

            const data = await res.json();
            state.consecutiveErrors = 0;
            state.hasCompletedInitialSync = true;

            applySyncPayload(data, { isInitial: isInitial });
            broadcastPayload(data);
            return data;
        } catch (err) {
            if (err && err.name !== 'AbortError') {
                state.consecutiveErrors = Math.min(state.consecutiveErrors + 1, 3);
            }
            return null;
        } finally {
            if (abortTimer) clearTimeout(abortTimer);
            if (state.activeController === controller) {
                state.activeController = null;
            }
            state.isSyncing = false;
        }
    }

    function scheduleNextPoll() {
        if (state.unloading || !state.config || !state.config.enabled) return;
        if (state.timer) clearTimeout(state.timer);
        state.timer = setTimeout(async function () {
            await syncNow({ isInitial: false, force: false });
            scheduleNextPoll();
        }, getAdaptiveDelay());
    }

    function setupCrossTabSync() {
        if ('BroadcastChannel' in window) {
            try {
                state.channel = new BroadcastChannel('nexhire_realtime');
                state.channel.onmessage = function (ev) {
                    const msg = ev && ev.data;
                    if (!msg) return;
                    if (msg.type === 'sync_payload' && msg.payload) {
                        applySyncPayload(msg.payload, { isInitial: false });
                    } else if (msg.type === 'force_sync') {
                        syncNow({ force: true, isInitial: false });
                    }
                };
            } catch (e) {}
        }

        window.addEventListener('storage', function (ev) {
            if (ev.key === PAYLOAD_KEY && ev.newValue) {
                try {
                    const msg = JSON.parse(ev.newValue);
                    if (msg && msg.from !== TAB_ID && msg.payload) {
                        applySyncPayload(msg.payload, { isInitial: false });
                    }
                } catch (e) {}
            }
        });
    }

    function boot() {
        state.config = readConfig();
        if (!state.config || !state.config.enabled) return;

        state.lastSyncTime = state.config.serverTime || '';
        state.lastKnownKyc = state.config.initialKyc || '';
        if (state.config.initialUnreadMsgs !== undefined && state.config.initialUnreadMsgs !== null) {
            updateMessageBadges(state.config.initialUnreadMsgs);
        }

        setupCrossTabSync();

        // Fast non-blocking initial sync (150ms after DOM interactive) + recurring adaptive timer
        state.initialTimer = setTimeout(async function () {
            state.initialTimer = null;
            if (state.unloading) return;
            await syncNow({ isInitial: true, force: true });
            scheduleNextPoll();
        }, 150);

        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) {
                syncNow({ isInitial: false, force: true }).then(scheduleNextPoll);
            } else {
                releaseLeadership();
                scheduleNextPoll();
            }
        });

        window.addEventListener('focus', function () {
            syncNow({ isInitial: false, force: false });
        });

        window.addEventListener('online', function () {
            state.consecutiveErrors = 0;
            syncNow({ isInitial: false, force: true }).then(scheduleNextPoll);
        });

        window.addEventListener('tab:loaded', function () {
            scheduleNextPoll();
            if (state.lastUnreadNotifs !== null) updateNotificationBadges(state.lastUnreadNotifs);
            if (state.lastUnreadMsgs !== null) updateMessageBadges(state.lastUnreadMsgs);
        });

        window.addEventListener('beforeunload', pauseForNavigation);
        window.addEventListener('pagehide', pauseForNavigation);
        window.addEventListener('nexhire:navigating', pauseForNavigation);
        window.addEventListener('pageshow', function (ev) {
            if (ev && ev.persisted) {
                state.unloading = false;
                scheduleNextPoll();
            }
        });
        document.addEventListener('submit', function (e) {
            const f = e && e.target;
            if (f && !e.defaultPrevented && f.getAttribute && !f.hasAttribute('data-ajax') && f.target !== '_blank') {
                pauseForNavigation();
            }
        });
        document.addEventListener('click', function (e) {
            const a = e && e.target && e.target.closest ? e.target.closest('a[href*="/logout"]') : null;
            if (a && !e.defaultPrevented) {
                pauseForNavigation();
            }
        });
        document.addEventListener('nexhire:request_sync', function () {
            syncNow({ isInitial: false, force: true });
        });
    }

    window.NexHireRealtime = {
        syncNow: syncNow,
        pause: pauseForNavigation,
        updateNotificationBadges: updateNotificationBadges,
        updateMessageBadges: updateMessageBadges,
        playSound: playSound,
        escapeHtml: escapeHtml,
        getState: function () {
            return {
                highestNotifId: state.highestNotifId,
                highestMsgId: state.highestMsgId,
                unreadNotifs: state.lastUnreadNotifs,
                unreadMsgs: state.lastUnreadMsgs,
                lastKnownKyc: state.lastKnownKyc
            };
        },
        notifyTabsSync: function () {
            if (state.channel) {
                try { state.channel.postMessage({ type: 'force_sync', ts: Date.now() }); } catch (e) {}
            }
            return syncNow({ force: true, isInitial: false });
        }
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
