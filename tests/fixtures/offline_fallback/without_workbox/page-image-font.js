self.addEventListener('install', (event) => {
  event.waitUntil(caches.open("offline").then(cache =>
    cache.addAll(["/offline.html","/images/offline.svg","/fonts/offline.woff2"].map(url => new Request(url, { cache: 'reload' })))
  ));
});
self.addEventListener('fetch', (event) => {
  const request = event.request;
  if (request.method !== 'GET') {
    return;
  }
  const fallbacks = {"pageFallback":"/offline.html","imageFallback":"/images/offline.svg","fontFallback":"/fonts/offline.woff2"};
  let fallback;
  if (request.mode === 'navigate') {
    fallback = fallbacks.pageFallback;
  } else if (request.destination === 'image') {
    fallback = fallbacks.imageFallback;
  } else if (request.destination === 'font') {
    fallback = fallbacks.fontFallback;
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
