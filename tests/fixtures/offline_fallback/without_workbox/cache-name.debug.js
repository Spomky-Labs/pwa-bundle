

/**************************************************** OFFLINE FALLBACK ****************************************************/
// The configuration is set to provide offline fallbacks

// Workbox is disabled: the fallbacks are cached and served by plain listeners. The fetch listener only
// answers the requests it has a fallback for, and leaves every other one to the listeners that follow.

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open("fallbacks").then(cache =>
    cache.addAll([
    "/offline.html"
].map(url => new Request(url, { cache: 'reload' })))
  ));
});
self.addEventListener('fetch', (event) => {
  const request = event.request;
  const fallbacks = {
    "pageFallback": "/offline.html"
};
  let fallback;
  if (request.mode === 'navigate') {
    fallback = fallbacks.pageFallback;
  }
  if (!fallback) {
    return;
  }
  event.respondWith(fetch(request).catch(async () => (await caches.match(fallback, { cacheName: "fallbacks" })) ?? Response.error()));
});
/**************************************************** END OFFLINE FALLBACK ****************************************************/



