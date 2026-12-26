

/**************************************************** OFFLINE FALLBACK ****************************************************/
// The configuration is set to provide offline fallbacks

// Workbox is disabled: the fallbacks are cached and served by plain listeners. The fetch listener only
// answers the GET requests it has a fallback for, and leaves every other one to the listeners that follow.
// The response of the navigation preload is used when there is one, else the request is fetched, and the
// fallback is served when the network fails.

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open("offline").then(cache =>
    cache.addAll([
    "/images/offline.svg"
].map(url => new Request(url, { cache: 'reload' })))
  ));
});
self.addEventListener('fetch', (event) => {
  const request = event.request;
  if (request.method !== 'GET') {
    return;
  }
  const fallbacks = {
    "imageFallback": "/images/offline.svg"
};
  let fallback;
  if (request.destination === 'image') {
    fallback = fallbacks.imageFallback;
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
/**************************************************** END OFFLINE FALLBACK ****************************************************/



