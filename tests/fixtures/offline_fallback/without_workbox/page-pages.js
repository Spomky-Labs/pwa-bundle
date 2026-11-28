self.addEventListener('install', (event) => {
  event.waitUntil(caches.open("offline").then(cache =>
    cache.addAll(["/offline.html","/fr/offline","/de/offline"].map(url => new Request(url, { cache: 'reload' })))
  ));
});
self.addEventListener('fetch', (event) => {
  const request = event.request;
  const fallbacks = {"pageFallback":"/offline.html"};
  const pageFallbacks = [{"page":"/fr/offline","match":"^https?://[^/]+/fr(/|$)"},{"page":"/de/offline","match":"^https?://[^/]+/de(/|$)"}];
  let fallback;
  if (request.mode === 'navigate') {
    fallback = pageFallbacks.find(({ match }) => new RegExp(match).test(request.url))?.page ?? fallbacks.pageFallback;
  }
  if (!fallback) {
    return;
  }
  event.respondWith(fetch(request).catch(async () => (await caches.match(fallback, { cacheName: "offline" })) ?? Response.error()));
});
