const CACHE_NAME = 'playspots-static-v22';
const STATIC_ASSETS = [
  './assets/css/app.css',
  './assets/js/api.js',
  './assets/js/home.js',
  './assets/js/effects-5d.js',
  './assets/js/turf-detail.js',
  './assets/js/slot-picker.js',
  './assets/img/mahix-logo.png',
  './assets/img/icon-192.svg',
  './assets/img/playspots-arena-night.webp',
  './assets/img/playspots-pitch-dusk.webp',
  './assets/img/playspots-cricket-net.webp'
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME).then((cache) => cache.addAll(STATIC_ASSETS)).catch(() => {})
  );
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(keys.filter((k) => k !== CACHE_NAME).map((k) => caches.delete(k)))
    )
  );
  self.clients.claim();
});

self.addEventListener('fetch', (event) => {
  const url = new URL(event.request.url);
  if (event.request.method !== 'GET' || url.pathname.includes('/api/')) {
    return;
  }

  if (url.pathname.includes('/assets/')) {
    event.respondWith(
      caches.match(event.request).then((cached) => cached || fetch(event.request))
    );
  }
});
