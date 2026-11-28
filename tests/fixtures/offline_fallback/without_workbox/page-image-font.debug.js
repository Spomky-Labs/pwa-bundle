

/**************************************************** OFFLINE FALLBACK ****************************************************/
// The configuration is set to provide offline fallbacks

// Workbox is disabled: the fallbacks are cached and served by plain listeners. The fetch listener only
// answers the requests it has a fallback for, and leaves every other one to the listeners that follow.

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open("offline").then(cache =>
    cache.addAll([
    "/offline.html",
    "/images/offline.svg",
    "/fonts/offline.woff2"
].map(url => new Request(url, { cache: 'reload' })))
  ));
});
self.addEventListener('fetch', (event) => {
  const request = event.request;
  const fallbacks = {
    "pageFallback": "/offline.html",
    "imageFallback": "/images/offline.svg",
    "fontFallback": "/fonts/offline.woff2"
};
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
  event.respondWith(fetch(request).catch(async () => (await caches.match(fallback, { cacheName: "offline" })) ?? Response.error()));
});
/**************************************************** END OFFLINE FALLBACK ****************************************************/



