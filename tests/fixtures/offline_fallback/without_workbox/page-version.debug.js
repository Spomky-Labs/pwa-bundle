

/**************************************************** OFFLINE FALLBACK ****************************************************/
// The configuration is set to provide offline fallbacks

// Workbox is disabled: the fallbacks are cached and served by plain listeners. The fetch listener only
// answers the GET requests it has a fallback for, and leaves every other one to the listeners that follow.
// The response of the navigation preload is used when there is one, else the request is fetched, and the
// fallback is served when the network fails.

// The fallbacks are cached when the worker installs, and browsers install a worker again only when its
// script changes. The version is part of the script: changing it installs the worker again, which caches
// the fallbacks again in the same cache.

self.addEventListener('install', (event) => {
  const offlineFallbackVersion = "2025-01-15";
  event.waitUntil(caches.open("offline").then(cache =>
    cache.addAll([
    "/offline.html"
].map(url => new Request(url, { cache: 'reload' })))
  ));
});
self.addEventListener('fetch', (event) => {
  const request = event.request;
  if (request.method !== 'GET') {
    return;
  }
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
  event.respondWith((async () => {
    try {
      return (await event.preloadResponse) ?? (await fetch(request));
    } catch {
      return (await caches.match(fallback, { cacheName: "offline" })) ?? Response.error();
    }
  })());
});
/**************************************************** END OFFLINE FALLBACK ****************************************************/



