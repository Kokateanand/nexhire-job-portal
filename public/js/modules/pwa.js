/* Progressive Web App Install & Pure-PHP Web Push Manager */
(function () {
    const baseUrl = (document.querySelector('meta[name="base-url"]')?.content || '').replace(/\/$/, '');
    const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

    let swReg = null;
    let deferredInstallPrompt = null;

    function urlBase64ToUint8Array(base64String) {
        const padding = '='.repeat((4 - (base64String.length % 4)) % 4);
        const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
        const raw = window.atob(base64);
        const output = new Uint8Array(raw.length);
        for (let i = 0; i < raw.length; i++) {
            output[i] = raw.charCodeAt(i);
        }
        return output;
    }

    async function purgeLegacyWorkerCaches() {
        if ('caches' in window) {
            try {
                const keys = await window.caches.keys();
                await Promise.all(
                    keys.filter((k) => k !== 'portal-pwa-v12').map((k) => window.caches.delete(k))
                );
            } catch (e) {}
        }
    }

    async function registerWorker() {
        await purgeLegacyWorkerCaches();
        if (window.NEXHIRE_PWA_ENABLED === false) return null;
        if (!('serviceWorker' in navigator)) return null;
        try {
            const offlineFlag = window.NEXHIRE_PWA_OFFLINE_CACHE === false ? '0' : '1';
            const siteParam = window.APP_SITE_NAME ? '&site=' + encodeURIComponent(window.APP_SITE_NAME) : '';
            const themeParam = window.APP_PWA_THEME_COLOR ? '&theme=' + encodeURIComponent(window.APP_PWA_THEME_COLOR) : '';
            const iconParam = window.APP_PWA_ICON ? '&icon=' + encodeURIComponent(window.APP_PWA_ICON) : '';
            swReg = await navigator.serviceWorker.register(baseUrl + '/sw.js?v=2.2.4&offline=' + offlineFlag + siteParam + themeParam + iconParam, { scope: (baseUrl || '') + '/' });
            if (swReg && typeof swReg.update === 'function') {
                swReg.update().catch(() => {});
            }
            return swReg;
        } catch (err) {
            return null;
        }
    }

    async function syncPushButtonUi() {
        const btn = document.getElementById('enablePushAlertsBtn');
        if (!btn) return;
        if (!('PushManager' in window) || !('Notification' in window) || window.NEXHIRE_PUSH_ENABLED === false) {
            btn.style.display = 'none';
            return;
        }
        btn.style.display = 'inline-flex';
        const perm = window.Notification.permission;
        const sub = swReg ? await swReg.pushManager.getSubscription().catch(() => null) : null;
        if (perm === 'granted' && sub) {
            btn.innerHTML = '<i class="fas fa-bell" style="color:#10b981;"></i> Push ON';
            btn.title = 'Desktop/mobile push alerts are active (click to disable)';
            btn.dataset.subscribed = '1';
        } else if (perm === 'denied') {
            btn.innerHTML = '<i class="fas fa-bell-slash" style="color:#ef4444;"></i> Blocked';
            btn.title = 'Notifications blocked in browser settings';
            btn.dataset.subscribed = '0';
        } else {
            btn.innerHTML = '<i class="far fa-bell"></i> Enable Push';
            btn.title = 'Receive instant alerts even when tab is closed';
            btn.dataset.subscribed = '0';
        }
    }

    async function togglePushSubscription() {
        const btn = document.getElementById('enablePushAlertsBtn');
        if (!swReg) swReg = await registerWorker();
        if (!swReg || !('PushManager' in window)) return;

        const existing = await swReg.pushManager.getSubscription();
        if (existing) {
            await fetch(baseUrl + '/api/push/unsubscribe', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({ endpoint: existing.endpoint })
            }).catch(() => {});
            await existing.unsubscribe().catch(() => {});
            await syncPushButtonUi();
            return;
        }

        const permission = await window.Notification.requestPermission();
        if (permission !== 'granted') {
            await syncPushButtonUi();
            return;
        }

        try {
            const res = await fetch(baseUrl + '/api/push/vapid-key', {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                cache: 'no-store'
            });
            const keyData = await res.json();
            if (!keyData || !keyData.enabled || !keyData.publicKey) {
                return;
            }
            const sub = await swReg.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: urlBase64ToUint8Array(keyData.publicKey)
            });

            const subRes = await fetch(baseUrl + '/api/push/subscribe', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify(sub.toJSON())
            });
            const subData = await subRes.json().catch(() => null);

            if (btn) {
                btn.innerHTML = '<i class="fas fa-check-circle" style="color:#10b981;"></i> Push ON';
                if (subData && subData.welcome_copy && subData.welcome_copy.title) {
                    btn.title = subData.welcome_copy.title + (subData.welcome_copy.body ? ' — ' + subData.welcome_copy.body : '');
                }
            }
            await syncPushButtonUi();
        } catch (err) {
            await syncPushButtonUi();
        }
    }

    window.addEventListener('beforeinstallprompt', function (e) {
        if (window.NEXHIRE_PWA_ENABLED === false) return;
        e.preventDefault();
        deferredInstallPrompt = e;
        const installBtn = document.getElementById('pwaInstallBannerBtn');
        if (installBtn) {
            installBtn.style.display = 'inline-flex';
        }
    });

    window.addEventListener('appinstalled', function () {
        deferredInstallPrompt = null;
        const installBtn = document.getElementById('pwaInstallBannerBtn');
        if (installBtn) {
            installBtn.style.display = 'none';
        }
    });

    document.addEventListener('click', function (e) {
        const pushBtn = e.target.closest('#enablePushAlertsBtn');
        if (pushBtn) {
            e.preventDefault();
            e.stopPropagation();
            togglePushSubscription();
            return;
        }
        const installBtn = e.target.closest('#pwaInstallBannerBtn');
        if (installBtn && deferredInstallPrompt) {
            e.preventDefault();
            deferredInstallPrompt.prompt();
            deferredInstallPrompt.userChoice.finally(function () {
                deferredInstallPrompt = null;
                installBtn.style.display = 'none';
            });
        }
    });

    window.NexHirePush = {
        registerWorker: registerWorker,
        toggleSubscription: togglePushSubscription,
        syncButtonUi: syncPushButtonUi
    };

    function scheduleWorkerRegistration() {
        let scheduled = false;
        const start = function () {
            if (scheduled) return;
            scheduled = true;
            registerWorker().then(syncPushButtonUi);
        };
        const afterLoad = function () {
            // Defer background SW registration until first user interaction or 12s idle so it never blocks TTI/TBT
            const onFirstInteraction = function () {
                ['pointerdown', 'keydown', 'scroll'].forEach((evt) => window.removeEventListener(evt, onFirstInteraction));
                setTimeout(start, 200);
            };
            ['pointerdown', 'keydown', 'scroll'].forEach((evt) => window.addEventListener(evt, onFirstInteraction, { once: true, passive: true }));
            setTimeout(start, 12000);
        };
        if (document.readyState === 'complete') {
            afterLoad();
        } else {
            window.addEventListener('load', afterLoad, { once: true });
        }
    }
    scheduleWorkerRegistration();
})();
