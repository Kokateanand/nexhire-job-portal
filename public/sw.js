/* Progressive Web App Service Worker (Hostinger Shared-Hosting Compatible) */
const SW_URL = new URL(self.location.href);
const CACHE_VERSION = 'portal-pwa-v12';
const OFFLINE_CACHE_ENABLED = SW_URL.searchParams.get('offline') !== '0';
const PORTAL_SITE_NAME = (SW_URL.searchParams.get('site') || '').trim() || 'Job Portal';
const RAW_THEME = (SW_URL.searchParams.get('theme') || '').trim();
const PORTAL_THEME_COLOR = /^#[0-9a-f]{3,8}$/i.test(RAW_THEME) ? RAW_THEME : '#6c63ff';
const RAW_ICON = (SW_URL.searchParams.get('icon') || '').trim();
const PORTAL_PUSH_ICON = (RAW_ICON.startsWith('/') || RAW_ICON.startsWith('https://') || RAW_ICON.startsWith('http://'))
  ? RAW_ICON
  : '/android-chrome-192x192.png';
const PORTAL_SITE_SLUG = PORTAL_SITE_NAME.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '') || 'portal';
const STATIC_ASSETS = [
  '/',
  '/manifest.json',
  '/site.webmanifest',
  '/favicon.svg',
  '/android-chrome-192x192.png',
  '/css/style.min.css',
  '/js/app.min.js',
  '/js/modules/pwa.min.js'
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    (OFFLINE_CACHE_ENABLED
      ? caches.open(CACHE_VERSION).then(async (cache) => {
          await Promise.all(
            STATIC_ASSETS.map((url) =>
              fetch(url, { credentials: 'omit' })
                .then((res) => (res && res.ok ? cache.put(url, res) : null))
                .catch(() => null)
            )
          );
        })
      : Promise.resolve()
    ).then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(
        keys
          .filter((k) => !OFFLINE_CACHE_ENABLED || k !== CACHE_VERSION)
          .map((k) => caches.delete(k))
      )
    ).then(() => self.clients.claim())
  );
});

function isCacheableStatic(pathname) {
  return (
    pathname.startsWith('/css/') ||
    pathname.startsWith('/js/') ||
    pathname.startsWith('/images/') ||
    pathname.startsWith('/vendor/fontawesome/') ||
    pathname.startsWith('/location/') ||
    pathname === '/manifest.json' ||
    pathname === '/site.webmanifest'
  );
}

function isOfflineReadablePage(pathname) {
  return (
    pathname === '/jobs' ||
    pathname.startsWith('/jobs/') ||
    pathname === '/companies' ||
    pathname.startsWith('/companies/') ||
    pathname === '/seeker/saved-jobs' ||
    pathname === '/tools' ||
    pathname.startsWith('/tools/')
  );
}

self.addEventListener('fetch', (event) => {
  if (!OFFLINE_CACHE_ENABLED) return;
  const req = event.request;
  if (req.method !== 'GET') return;

  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;
  if (url.hostname === 'localhost' || url.hostname === '127.0.0.1' || url.hostname === '::1') return;

  const p = url.pathname;
  if (
    p.startsWith('/api/') ||
    p.startsWith('/admin/') ||
    p.startsWith('/webhook/') ||
    p.startsWith('/checkout') ||
    p.startsWith('/interview/') ||
    p.includes('logout') ||
    p.endsWith('.ics')
  ) {
    return;
  }

  // Stylesheets & Scripts: always Network-First so CSS/JS updates deploy immediately without unstyled flashes
  if (p.startsWith('/css/') || p.startsWith('/js/')) {
    event.respondWith(
      fetch(req).then((res) => {
        if (res && res.status === 200 && res.headers.get('content-length') !== '0') {
          const copy = res.clone();
          caches.open(CACHE_VERSION).then((c) => c.put(req, copy)).catch(() => {});
        }
        return res;
      }).catch(() => caches.match(req))
    );
    return;
  }

  if (isCacheableStatic(p)) {
    event.respondWith(
      caches.match(req).then((cached) => {
        const net = fetch(req).then((res) => {
          if (res && res.status === 200 && res.headers.get('content-length') !== '0') {
            const copy = res.clone();
            caches.open(CACHE_VERSION).then((c) => c.put(req, copy)).catch(() => {});
          }
          return res;
        }).catch(() => cached);
        return cached || net;
      })
    );
    return;
  }

  if (req.mode === 'navigate' && isOfflineReadablePage(p)) {
    event.respondWith(
      fetch(req).then((res) => {
        if (res && res.ok) {
          const copy = res.clone();
          caches.open(CACHE_VERSION).then((c) => c.put(req, copy)).catch(() => {});
        }
        return res;
      }).catch(async () => {
        const cached = await caches.match(req);
        if (cached) return cached;
        return new Response(
          `<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Offline - ${PORTAL_SITE_NAME.replace(/[<>&"']/g, '')}</title><style>body{font-family:Inter,Arial,sans-serif;background:#f8fafc;color:#0f172a;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:20px;text-align:center}.card{background:#fff;padding:32px;border-radius:16px;max-width:420px;box-shadow:0 10px 30px rgba(0,0,0,.08);border:1px solid #e2e8f0}a{display:inline-block;margin-top:14px;padding:10px 18px;border-radius:8px;background:${PORTAL_THEME_COLOR};color:#fff;text-decoration:none;font-weight:700}</style></head><body><div class="card"><h2>You are currently offline</h2><p>Previously opened jobs, saved listings, and companies are available in your cache once online again.</p><a href="/">Retry Connection</a></div></body></html>`,
          { headers: { 'Content-Type': 'text/html; charset=utf-8' } }
        );
      })
    );
  }
});

self.addEventListener('push', (event) => {
  let data = { title: `${PORTAL_SITE_NAME} Alert`, body: 'You have a new update.', url: '/notifications', icon: PORTAL_PUSH_ICON, badge: '/favicon-32x32.png', tag: `${PORTAL_SITE_SLUG}-alert` };
  try {
    if (event.data) {
      const parsed = event.data.json();
      data = Object.assign(data, parsed || {});
    }
  } catch (e) {
    if (event.data) {
      data.body = event.data.text();
    }
  }

  event.waitUntil(
    self.registration.showNotification(data.title || PORTAL_SITE_NAME, {
      body: data.body || '',
      icon: data.icon || PORTAL_PUSH_ICON,
      badge: data.badge || '/favicon-32x32.png',
      tag: data.tag || `${PORTAL_SITE_SLUG}-alert`,
      data: { url: data.url || '/notifications' }
    })
  );
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const targetUrl = (event.notification.data && event.notification.data.url) ? event.notification.data.url : '/notifications';
  event.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clients) => {
      for (const client of clients) {
        if ('focus' in client) {
          client.navigate(targetUrl).catch(() => {});
          return client.focus();
        }
      }
      if (self.clients.openWindow) {
        return self.clients.openWindow(targetUrl);
      }
    })
  );
});
