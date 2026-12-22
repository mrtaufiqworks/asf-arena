/* ASF ARENA service worker: caches static assets only (never personal pages or API data)
 * and shows payload-less push notifications after fetching the text from the server. */
'use strict';
const CACHE = 'asf-static-v1';
const PRECACHE = ['/assets/css/app.css', '/assets/js/app.js', '/assets/img/icons.svg', '/assets/img/favicon.svg', '/assets/img/icon-192.png'];

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(CACHE).then((c) => c.addAll(PRECACHE)).then(() => self.skipWaiting()));
});
self.addEventListener('activate', (e) => {
  e.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});
self.addEventListener('fetch', (e) => {
  const url = new URL(e.request.url);
  if (e.request.method !== 'GET' || url.origin !== self.location.origin) { return; }
  if (url.pathname.startsWith('/assets/')) {
    // Stale-while-revalidate for versioned static assets
    e.respondWith(caches.open(CACHE).then((c) => c.match(e.request).then((hit) => {
      const net = fetch(e.request).then((res) => { if (res.ok) { c.put(e.request, res.clone()); } return res; }).catch(() => hit);
      return hit || net;
    })));
    return;
  }
  if (e.request.mode === 'navigate') {
    // Network only; a minimal offline message if the network is down. Pages are never cached.
    e.respondWith(fetch(e.request).catch(() => new Response(
      '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>ASF ARENA</title>' +
      '<body style="font-family:system-ui;background:#0B1F3A;color:#F4E3B0;display:grid;place-items:center;min-height:100vh;text-align:center">' +
      '<div><h1>ASF ARENA</h1><p>Tiada sambungan internet. / You are offline.</p></div>',
      { headers: { 'Content-Type': 'text/html; charset=utf-8', 'Content-Security-Policy': "default-src 'none'; style-src 'unsafe-inline'" } })));
  }
});
self.addEventListener('push', (e) => {
  e.waitUntil(fetch('/api/notifications/latest', { credentials: 'include', headers: { Accept: 'application/json' } })
    .then((r) => (r.ok ? r.json() : { title: 'ASF ARENA', body: 'Notifikasi baharu / New notification', link: '/' }))
    .catch(() => ({ title: 'ASF ARENA', body: 'Notifikasi baharu / New notification', link: '/' }))
    .then((n) => self.registration.showNotification(n.title || 'ASF ARENA', { body: n.body, icon: '/assets/img/icon-192.png', badge: '/assets/img/icon-192.png', data: { link: n.link || '/' }, tag: 'asf' })));
});
self.addEventListener('notificationclick', (e) => {
  e.notification.close();
  const link = (e.notification.data && e.notification.data.link) || '/';
  const target = link.startsWith('/') ? link : '/';
  e.waitUntil(self.clients.matchAll({ type: 'window' }).then((list) => {
    for (const c of list) { if ('focus' in c) { c.navigate(target); return c.focus(); } }
    return self.clients.openWindow(target);
  }));
});
