

/**************************************************** OFFLINE FALLBACK ****************************************************/
// The configuration is set to provide offline fallbacks

workbox.routing.setDefaultHandler(new workbox.strategies.NetworkOnly());
registerInstallTask(() => {
  return openCache(registerCacheName('offline')).then(cache =>
    cache.addAll([
    "/images/offline.svg"
].map(url => new Request(url, { cache: 'reload' })))
  );
}, 10);
workbox.routing.setCatchHandler(async ({ request }) => {
  const dest = request.destination;
  const cache = await openCache('offline');
  const fallbacks = {
    "imageFallback": "/images/offline.svg"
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



