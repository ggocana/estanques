const CACHE_NAME = 'tintal-v1';
const urlsToCache = [
  '/',
  '/estanques/index.html',
  '/estanques/manifest.json',
  '/estanques/icon-192.png',
  '/estanques/icon-512.png'
];

self.addEventListener('install', event => {
  event.waitUntil(
    caches.open(CACHE_NAME)
      .then(cache => cache.addAll(urlsToCache))
  );
});

self.addEventListener('fetch', event => {
  event.respondWith(
    caches.match(event.request)
      .then(response => response || fetch(event.request))
  );
});