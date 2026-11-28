self.addEventListener('install', (event) => {
  event.waitUntil(caches.open("offline").then(cache =>
    cache.addAll(["/images/offline.svg"].map(url => new Request(url, { cache: 'reload' })))
  ));
});
self.addEventListener('fetch', (event) => {
  const request = event.request;
  const fallbacks = {"imageFallback":"/images/offline.svg"};
  let fallback;
  if (request.destination === 'image') {
    fallback = fallbacks.imageFallback;
  }
  if (!fallback) {
    return;
  }
  event.respondWith(fetch(request).catch(async () => (await caches.match(fallback, { cacheName: "offline" })) ?? Response.error()));
});
