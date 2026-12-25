self.addEventListener('install', (event) => {
  const offlineFallbackVersion = "2025-01-15";
  event.waitUntil(caches.open("offline").then(cache =>
    cache.addAll(["/offline.html","/images/offline.svg","/fonts/offline.woff2","/fr/offline","/de/offline"].map(url => new Request(url, { cache: 'reload' })))
  ));
});
self.addEventListener('fetch', (event) => {
  const request = event.request;
  if (request.method !== 'GET') {
    return;
  }
  const fallbacks = {"pageFallback":"/offline.html","imageFallback":"/images/offline.svg","fontFallback":"/fonts/offline.woff2"};
  const pageFallbacks = [{"page":"/fr/offline","match":"^https?://[^/]+/fr(/|$)"},{"page":"/de/offline","match":"^https?://[^/]+/de(/|$)"}];
  let fallback;
  if (request.mode === 'navigate') {
    fallback = pageFallbacks.find(({ match }) => new RegExp(match).test(request.url))?.page ?? fallbacks.pageFallback;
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
