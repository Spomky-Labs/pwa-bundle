

/**************************************************** OFFLINE FALLBACK ****************************************************/
// The configuration is set to provide offline fallbacks

// A failed navigation is answered with the first page whose pattern matches its URL, or with the
// default page when none matches. The patterns are JavaScript regular expressions.

// The fallbacks are cached when the worker installs, and browsers install a worker again only when its
// script changes. The version is part of the script: changing it installs the worker again, which caches
// the fallbacks again in the same cache.

workbox.routing.setDefaultHandler(new workbox.strategies.NetworkOnly());
registerInstallTask(() => {
  const offlineFallbackVersion = "2025-01-15";
  return openCache(registerCacheName('offline')).then(cache =>
    cache.addAll([
    "/offline.html",
    "/images/offline.svg",
    "/fonts/offline.woff2",
    "/fr/offline",
    "/de/offline"
].map(url => new Request(url, { cache: 'reload' })))
  );
}, 10);
workbox.routing.setCatchHandler(async ({ request }) => {
  const dest = request.destination;
  const cache = await openCache('offline');
  const fallbacks = {
    "pageFallback": "/offline.html",
    "imageFallback": "/images/offline.svg",
    "fontFallback": "/fonts/offline.woff2"
};
  const pageFallbacks = [
    {
        "page": "/fr/offline",
        "match": "^https?://[^/]+/fr(/|$)"
    },
    {
        "page": "/de/offline",
        "match": "^https?://[^/]+/de(/|$)"
    }
];

  if (dest === 'document') {
    const page = pageFallbacks.find(({ match }) => new RegExp(match).test(request.url))?.page ?? fallbacks.pageFallback;
    if (page) {
      return await cache.match(page) ?? Response.error();
    }
  }
  if (dest === 'image' && fallbacks.imageFallback) {
    return await cache.match(fallbacks.imageFallback) ?? Response.error();
  }
  if (dest === 'font' && fallbacks.fontFallback) {
    return await cache.match(fallbacks.fontFallback) ?? Response.error();
  }

  return Response.error();
});
/**************************************************** END OFFLINE FALLBACK ****************************************************/



