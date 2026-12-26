<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\ServiceWorkerRule;

use function assert;
use function is_array;
use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use SpomkyLabs\PwaBundle\Dto\OfflineFallback as OfflineFallbackConfiguration;
use SpomkyLabs\PwaBundle\Dto\OfflineFallbackPage;
use SpomkyLabs\PwaBundle\Dto\ServiceWorker;
use SpomkyLabs\PwaBundle\Dto\Url;
use SpomkyLabs\PwaBundle\Service\CanLogInterface;
use SpomkyLabs\PwaBundle\Service\ScriptSection;
use SpomkyLabs\PwaBundle\Service\ServiceWorkerBuilder;
use function sprintf;
use Symfony\Component\Serializer\Encoder\JsonEncode;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Serializer\SerializerInterface;

/**
 * Serves the offline fallbacks, with or without Workbox.
 *
 * With Workbox, the fallbacks are cached by an install task and served by the catch handler of the router. Without
 * it, they are cached and served by plain "install" and "fetch" listeners, and no function of the bundle is called.
 */
final class OfflineFallback implements ServiceWorkerRuleInterface, CanLogInterface
{
    private const DOCUMENT_FALLBACK = <<<'DOCUMENT_FALLBACK'
  if (dest === 'document' && fallbacks.pageFallback) {
    return await cache.match(fallbacks.pageFallback) ?? Response.error();
  }
DOCUMENT_FALLBACK;

    private const MATCHING_DOCUMENT_FALLBACK = <<<'DOCUMENT_FALLBACK'
  if (dest === 'document') {
    const page = pageFallbacks.find(({ match }) => new RegExp(match).test(request.url))?.page ?? fallbacks.pageFallback;
    if (page) {
      return await cache.match(page) ?? Response.error();
    }
  }
DOCUMENT_FALLBACK;

    private const NAVIGATION_FALLBACK = <<<'NAVIGATION_FALLBACK'
if (request.mode === 'navigate') {
    fallback = fallbacks.pageFallback;
  }
NAVIGATION_FALLBACK;

    private const MATCHING_NAVIGATION_FALLBACK = <<<'NAVIGATION_FALLBACK'
if (request.mode === 'navigate') {
    fallback = pageFallbacks.find(({ match }) => new RegExp(match).test(request.url))?.page ?? fallbacks.pageFallback;
  }
NAVIGATION_FALLBACK;

    private const IMAGE_FALLBACK = <<<'IMAGE_FALLBACK'
if (request.destination === 'image') {
    fallback = fallbacks.imageFallback;
  }
IMAGE_FALLBACK;

    private const FONT_FALLBACK = <<<'FONT_FALLBACK'
if (request.destination === 'font') {
    fallback = fallbacks.fontFallback;
  }
FONT_FALLBACK;

    private readonly ServiceWorker $serviceWorker;

    private LoggerInterface $logger;

    public function __construct(
        ServiceWorkerBuilder $serviceWorkerBuilder,
        private readonly SerializerInterface $serializer,
    ) {
        $this->serviceWorker = $serviceWorkerBuilder->create();
        $this->logger = new NullLogger();
    }

    public function process(bool $debug = false): string
    {
        $offlineFallback = $this->serviceWorker->offlineFallback;
        $options = [
            'pageFallback' => $offlineFallback->pageFallback,
            'imageFallback' => $offlineFallback->imageFallback,
            'fontFallback' => $offlineFallback->fontFallback,
        ];
        $options = array_filter($options, static fn (mixed $v): bool => $v !== null);
        $pages = array_values($offlineFallback->pages);
        if ($options === [] && $pages === []) {
            $this->logger->debug('No offline fallback is set. The rule will not be applied.');
            return '';
        }

        $cacheName = $offlineFallback->cacheName ?? 'offline';
        $pageUrls = array_map(static fn (OfflineFallbackPage $page): Url => $page->page, $pages);
        $urls = $this->urls([...array_values($options), ...$pageUrls], $debug);
        // With pages alone there is no default page, and an empty array would be written "[]", not "{}".
        $fallbacks = $options === []
            ? '{}'
            : $this->serializer->serialize($options, 'json', $this->serializerOptions($debug));
        $version = $this->versionDeclaration($offlineFallback);
        $pageFallbacks = $this->pageFallbacks($pages, $debug);

        $section = ScriptSection::create('OFFLINE FALLBACK', $debug)
            ->comment('The configuration is set to provide offline fallbacks');
        if ($this->serviceWorker->workbox->enabled) {
            $offlineFallbackScript = $this->workboxScript($cacheName, $urls, $fallbacks, $version, $pageFallbacks);
        } else {
            $section->comment(
                'Workbox is disabled: the fallbacks are cached and served by plain listeners. The fetch listener only',
                'answers the GET requests it has a fallback for, and leaves every other one to the listeners that follow.',
                'The response of the navigation preload is used when there is one, else the request is fetched, and the',
                'fallback is served when the network fails.'
            );
            $offlineFallbackScript = $this->plainScript(
                $offlineFallback,
                $cacheName,
                $urls,
                $fallbacks,
                $version,
                $pageFallbacks
            );
        }
        if ($pages !== []) {
            $section->comment(
                'A failed navigation is answered with the first page whose pattern matches its URL, or with the',
                'default page when none matches. The patterns are JavaScript regular expressions.'
            );
        }
        if ($version !== '') {
            $section->comment(
                'The fallbacks are cached when the worker installs, and browsers install a worker again only when its',
                'script changes. The version is part of the script: changing it installs the worker again, which caches',
                'the fallbacks again in the same cache.'
            );
        }
        $declaration = $section
            ->code($offlineFallbackScript)
            ->render();

        $this->logger->debug('Offline fallback rule added.', [
            'declaration' => $declaration,
        ]);

        return $declaration;
    }

    public function setLogger(LoggerInterface $logger): void
    {
        $this->logger = $logger;
    }

    private function workboxScript(
        string $cacheName,
        string $urls,
        string $fallbacks,
        string $version,
        string $pageFallbacks,
    ): string {
        $documentFallback = $pageFallbacks === '' ? self::DOCUMENT_FALLBACK : self::MATCHING_DOCUMENT_FALLBACK;

        return <<<OFFLINE_FALLBACK_STRATEGY
workbox.routing.setDefaultHandler(new workbox.strategies.NetworkOnly());
registerInstallTask(() => {
{$version}  return openCache(registerCacheName('{$cacheName}')).then(cache =>
    cache.addAll({$urls}.map(url => new Request(url, { cache: 'reload' })))
  );
}, 10);
workbox.routing.setCatchHandler(async ({ request }) => {
  const dest = request.destination;
  const cache = await openCache('{$cacheName}');
  const fallbacks = {$fallbacks};{$pageFallbacks}

{$documentFallback}
  if (dest === 'image' && fallbacks.imageFallback) {
    return await cache.match(fallbacks.imageFallback) ?? Response.error();
  }
  if (dest === 'font' && fallbacks.fontFallback) {
    return await cache.match(fallbacks.fontFallback) ?? Response.error();
  }

  return Response.error();
});

OFFLINE_FALLBACK_STRATEGY;
    }

    /**
     * Without Workbox, nothing declared by the bundle can be called: the fallbacks are cached by an "install"
     * listener and served by a "fetch" listener. Everything is declared inside the listeners, so that nothing
     * collides with the service worker source of the application, appended after the rules.
     *
     * The fetch listener only calls "respondWith()" for the GET requests it has a fallback for. "respondWith()" stops
     * the propagation of the event: any other request reaches the fetch listeners of the application untouched. A
     * form submission is a navigation: it is left to the application and the browser, as with Workbox, whose default
     * handler is registered for GET only.
     *
     * Navigation preload is a setting of the registration, and it stays on when the worker that turned it on is
     * replaced. When it is on, the browser has already requested the navigation, and "event.preloadResponse" resolves
     * with its response: that response is used, so that the navigation is not requested twice. Without navigation
     * preload, the promise resolves with undefined and the request is fetched. A failed preload is a failed request to
     * the network: the fallback is served, as with Workbox, which awaits the preload response the same way.
     *
     * @see https://w3c.github.io/ServiceWorker/#dom-fetchevent-preloadresponse
     * @see https://w3c.github.io/ServiceWorker/#service-worker-registration-navigation-preload-enabled-flag
     * @see https://w3c.github.io/ServiceWorker/#handle-fetch
     */
    private function plainScript(
        OfflineFallbackConfiguration $offlineFallback,
        string $cacheName,
        string $urls,
        string $fallbacks,
        string $version,
        string $pageFallbacks,
    ): string {
        $branches = [];
        if ($offlineFallback->pageFallback !== null || $pageFallbacks !== '') {
            $branches[] = $pageFallbacks === '' ? self::NAVIGATION_FALLBACK : self::MATCHING_NAVIGATION_FALLBACK;
        }
        if ($offlineFallback->imageFallback !== null) {
            $branches[] = self::IMAGE_FALLBACK;
        }
        if ($offlineFallback->fontFallback !== null) {
            $branches[] = self::FONT_FALLBACK;
        }
        $fallback = implode(' else ', $branches);
        $cacheName = json_encode($cacheName, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return <<<OFFLINE_FALLBACK_LISTENERS
self.addEventListener('install', (event) => {
{$version}  event.waitUntil(caches.open({$cacheName}).then(cache =>
    cache.addAll({$urls}.map(url => new Request(url, { cache: 'reload' })))
  ));
});
self.addEventListener('fetch', (event) => {
  const request = event.request;
  if (request.method !== 'GET') {
    return;
  }
  const fallbacks = {$fallbacks};{$pageFallbacks}
  let fallback;
  {$fallback}
  if (!fallback) {
    return;
  }
  event.respondWith((async () => {
    try {
      return (await event.preloadResponse) ?? (await fetch(request));
    } catch {
      return (await caches.match(fallback, { cacheName: {$cacheName} })) ?? Response.error();
    }
  })());
});

OFFLINE_FALLBACK_LISTENERS;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializerOptions(bool $debug): array
    {
        $jsonOptions = [
            AbstractObjectNormalizer::SKIP_UNINITIALIZED_VALUES => true,
            AbstractObjectNormalizer::SKIP_NULL_VALUES => true,
            JsonEncode::OPTIONS => JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        ];
        if ($debug) {
            $jsonOptions[JsonEncode::OPTIONS] |= JSON_PRETTY_PRINT;
        }

        return $jsonOptions;
    }

    /**
     * The URLs to cache when the worker installs. A page can be listed more than once, e.g. as the default page and
     * as the page of the default locale, and "cache.addAll()" rejects duplicate requests: the worker would never
     * install.
     *
     * @param array<Url> $urls
     */
    private function urls(array $urls, bool $debug): string
    {
        $resolved = json_decode(
            $this->serializer->serialize($urls, 'json', $this->serializerOptions(false)),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        assert(is_array($resolved));
        /** @var array<string> $resolved */

        return $this->serializer->serialize(
            array_values(array_unique($resolved)),
            'json',
            $this->serializerOptions($debug)
        );
    }

    /**
     * Without pages, the default page is served to every failed navigation, as it always was. With pages, the first
     * one whose pattern matches the URL of the request is served instead. The patterns are written as JSON strings
     * and compiled by "new RegExp()" in the handler: a pattern is never written as code, and an invalid one cannot
     * prevent the worker from being installed.
     *
     * @param list<OfflineFallbackPage> $pages
     *
     * @return string The declaration of the pages, empty without pages
     */
    private function pageFallbacks(array $pages, bool $debug): string
    {
        if ($pages === []) {
            return '';
        }

        $pageFallbacks = $this->serializer->serialize(
            array_map(static fn (OfflineFallbackPage $page): array => [
                'page' => $page->page,
                'match' => $page->match,
            ], $pages),
            'json',
            $this->serializerOptions($debug)
        );

        return sprintf("\n  const pageFallbacks = %s;", $pageFallbacks);
    }

    /**
     * The version is written into the code, never into a comment, so that changing it changes the script whatever
     * the debug mode. Without a version, nothing is written and the script stays as it was.
     */
    private function versionDeclaration(OfflineFallbackConfiguration $offlineFallback): string
    {
        $version = $offlineFallback->version;
        if ($version === null || $version === '') {
            return '';
        }

        return sprintf(
            "  const offlineFallbackVersion = %s;\n",
            json_encode($version, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
        );
    }
}
