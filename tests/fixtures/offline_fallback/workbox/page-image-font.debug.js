

/**************************************************** OFFLINE FALLBACK ****************************************************/
// The configuration is set to provide offline fallbacks

workbox.routing.setDefaultHandler(new workbox.strategies.NetworkOnly());
registerInstallTask(() => {
  return openCache(registerCacheName('offline')).then(cache =>
    cache.addAll([
    "/offline.html",
    "/images/offline.svg",
    "/fonts/offline.woff2"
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

  if (dest === 'document' && fallbacks.pageFallback) {
    return await cache.match(fallbacks.pageFallback) ?? Response.error();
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



