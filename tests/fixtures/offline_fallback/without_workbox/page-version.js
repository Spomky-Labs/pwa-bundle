self.addEventListener('install', (event) => {
  const offlineFallbackVersion = "2025-01-15";
  event.waitUntil(caches.open("offline").then(cache =>
    cache.addAll(["/offline.html"].map(url => new Request(url, { cache: 'reload' })))
  ));
});
self.addEventListener('fetch', (event) => {
  const request = event.request;
  if (request.method !== 'GET') {
    return;
  }
  const fallbacks = {"pageFallback":"/offline.html"};
  let fallback;
  if (request.mode === 'navigate') {
    fallback = fallbacks.pageFallback;
  }
  if (!fallback) {
    return;
  }
  event.respondWith((async () => {
    try {
      return (await event.preloadResponse) ?? (await fetch(request));
    } catch {
      return (await caches.match(fallback, { cacheName: "offline" })) ?? Response.error();
    }
  })());
});
