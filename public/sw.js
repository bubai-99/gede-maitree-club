// Network first, cache as fallback: pages already opened keep working on a weak network
// (at the puja gate), and a new version is picked up on the next load.
// The cache is cleared on sign-out, on any sign-in page and when a page redirects to sign-in
// (see resources/js/forget.js).
//
// Only what is needed offline is kept on the phone (a shared phone must not hold the books):
// - the public website and static files (build assets, icons, photos, fonts, the scanner's .wasm);
// - member app: home, passes and events, ID cards (with the family's photos) and notices;
// - console: the gate scanner page only. Its data (pass list, queued scans) lives in IndexedDB,
//   so its JSON calls (/admin/scan/...) are never cached.
// Never cached: receipts, statement, paying, voting, profile, khata, reports, CSV exports and
// every other console page.
const CACHE = 'gmc-v4';

const SIGNED_IN_ALLOWED = [
  /^\/app$/,
  /^\/app\/events(\/|$)/,
  /^\/app\/card$/,
  /^\/app\/notices(\/|$)/,
  /^\/app\/members\/\d+\/photo$/,
  /^\/admin\/scan$/,
];

const STATIC_FILE = /\.(?:css|js|mjs|wasm|woff2?|ttf|png|jpe?g|webp|avif|gif|svg|ico|webmanifest|json)$/;

function cacheable(url) {
  const path = url.pathname;
  const signedIn = path === '/app' || path.startsWith('/app/') || path === '/admin' || path.startsWith('/admin/');

  if (!signedIn) return !path.endsWith('.csv');
  if (path.startsWith('/admin/') && STATIC_FILE.test(path)) return false; // exports, scan data
  return SIGNED_IN_ALLOWED.some((rule) => rule.test(path));
}

const offline = () => new Response('<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Offline</title><p style="font:16px system-ui;padding:24px">You are offline. This page is not kept on the phone. · আপনি অফলাইন। এই পাতা ফোনে রাখা থাকে না।</p>',
  { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } });

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(
  caches.keys()
    .then((keys) => Promise.all(keys.filter((key) => key !== CACHE).map((key) => caches.delete(key))))
    .then(() => self.clients.claim()),
));

self.addEventListener('fetch', (event) => {
  const request = event.request;
  const url = new URL(request.url);

  // Paying is always live: never serve a payment page from the cache. Scanner data is always live.
  if (request.method !== 'GET' || url.origin !== location.origin || url.pathname.endsWith('/logout')
    || url.pathname.startsWith('/app/pay') || url.pathname.startsWith('/admin/scan/')) return;

  const keep = cacheable(url);
  const fallback = url.pathname.startsWith('/admin') ? '/admin/scan' : '/app';

  event.respondWith(
    fetch(request)
      .then((response) => {
        // Sent to a sign-in page: the session has ended, so forget the last person's pages.
        if (response.redirected && new URL(response.url).pathname.endsWith('/login')) {
          caches.delete(CACHE);
          return response;
        }
        if (keep && response.ok && response.type === 'basic') {
          const copy = response.clone();
          caches.open(CACHE).then((cache) => cache.put(request, copy));
        }
        return response;
      })
      .catch(() => (keep
        ? caches.match(request, { ignoreSearch: url.pathname === '/admin/scan' })
        : Promise.resolve(undefined))
        .then((hit) => hit || (request.mode === 'navigate' ? caches.match(fallback) : undefined))
        .then((hit) => hit || offline())),
  );
});

// Web push (App\Jobs\SendPushMessage): show the notification; a tap opens its page, reusing a
// tab of this site that is already open.
self.addEventListener('push', (event) => {
  let data = {};
  try { data = event.data ? event.data.json() : {}; } catch { data = { body: event.data?.text() }; }

  const url = typeof data.url === 'string' && data.url.startsWith(self.location.origin) ? data.url : '/app';
  const icon = new URL(url).pathname.startsWith('/admin') ? '/icons/admin-192.png?v=2' : '/icons/member-192.png';

  event.waitUntil(self.registration.showNotification(data.title || 'Gede Maitree Club', {
    body: data.body || '',
    icon,
    tag: data.tag || undefined,
    renotify: Boolean(data.tag),
    data: { url },
  }));
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const url = event.notification.data?.url || '/app';

  event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((tabs) => {
    const same = tabs.find((tab) => new URL(tab.url).origin === self.location.origin);
    if (same) return same.navigate(url).then((tab) => (tab || same).focus()).catch(() => same.focus());
    return self.clients.openWindow(url);
  }));
});

self.addEventListener('message', (event) => {
  if (event.data === 'clear-cache') event.waitUntil(caches.delete(CACHE));
});
