

/**************************************************** OFFLINE FALLBACK ****************************************************/
// The configuration is set to provide offline fallbacks

workbox.routing.setDefaultHandler(new workbox.strategies.NetworkOnly());
registerInstallTask(() => {
  return openCache(registerCacheName('fallbacks')).then(cache =>
    cache.addAll([
    "/offline.html"
].map(url => new Request(url, { cache: 'reload' })))
  );
}, 10);
workbox.routing.setCatchHandler(async ({ request }) => {
  const dest = request.destination;
  const cache = await openCache('fallbacks');
  const fallbacks = {
    "pageFallback": "/offline.html"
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



