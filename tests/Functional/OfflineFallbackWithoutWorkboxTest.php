<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SpomkyLabs\PwaBundle\Dto\OfflineFallback as OfflineFallbackConfiguration;
use SpomkyLabs\PwaBundle\Dto\Url;
use SpomkyLabs\PwaBundle\Service\ServiceWorkerBuilder;
use SpomkyLabs\PwaBundle\ServiceWorkerRule\OfflineFallback;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Without Workbox, the offline fallbacks are cached by a plain "install" listener and served by a plain "fetch"
 * listener. The fetch listener only answers the requests it has a fallback for: "respondWith()" stops the event,
 * so answering any other request would take it away from the fetch listeners of the application.
 *
 * The "workbox_disabled" environment of the test application has a default page, a page per locale, an image, a
 * font and a version.
 *
 * @see https://github.com/Spomky-Labs/pwa-bundle/issues/497
 *
 * @internal
 */
final class OfflineFallbackWithoutWorkboxTest extends KernelTestCase
{
    private const ONLY_GET = "  const request = event.request;\n"
        . "  if (request.method !== 'GET') {\n"
        . "    return;\n"
        . "  }\n";

    private const RESPOND_WITH = "  event.respondWith((async () => {\n"
        . "    try {\n"
        . "      return (await event.preloadResponse) ?? (await fetch(request));\n"
        . "    } catch {\n"
        . '      return (await caches.match(fallback, { cacheName: "offline" })) ?? Response.error();'
        . "\n"
        . "    }\n"
        . "  })());\n";

    #[Test]
    public function theFallbacksAreCachedByAnInstallListener(): void
    {
        // Given
        $rule = $this->rule();

        // When
        $script = $rule->process(false);

        // Then
        static::assertStringContainsString(
            "self.addEventListener('install', (event) => {\n"
            . "  const offlineFallbackVersion = \"2025-01-15\";\n"
            . "  event.waitUntil(caches.open(\"offline\").then(cache =>\n"
            . '    cache.addAll(["/offline.html","/images/offline.svg","/fonts/offline.woff2","/fr/offline","/de/offline"]'
            . ".map(url => new Request(url, { cache: 'reload' })))\n"
            . "  ));\n"
            . "});\n",
            $script
        );
    }

    #[Test]
    public function everyFallbackIsServedByAFetchListener(): void
    {
        // Given
        $rule = $this->rule();

        // When
        $script = $rule->process(false);

        // Then
        static::assertStringContainsString(
            "self.addEventListener('fetch', (event) => {\n"
            . self::ONLY_GET
            . '  const fallbacks = {"pageFallback":"/offline.html","imageFallback":"/images/offline.svg","fontFallback":"/fonts/offline.woff2"};'
            . "\n"
            . '  const pageFallbacks = [{"page":"/fr/offline","match":"^https?://[^/]+/fr(/|$)"},{"page":"/de/offline","match":"^https?://[^/]+/de(/|$)"}];'
            . "\n"
            . "  let fallback;\n"
            . "  if (request.mode === 'navigate') {\n"
            . "    fallback = pageFallbacks.find(({ match }) => new RegExp(match).test(request.url))?.page ?? fallbacks.pageFallback;\n"
            . "  } else if (request.destination === 'image') {\n"
            . "    fallback = fallbacks.imageFallback;\n"
            . "  } else if (request.destination === 'font') {\n"
            . "    fallback = fallbacks.fontFallback;\n"
            . "  }\n"
            . "  if (!fallback) {\n"
            . "    return;\n"
            . "  }\n"
            . self::RESPOND_WITH
            . "});\n",
            $script
        );
    }

    /**
     * The fetch listener returns before anything else for a request that is not a GET, whatever the fallbacks:
     * with Workbox, the default handler is registered for GET, and a form submission is never answered by the
     * offline page.
     *
     * @see https://github.com/Spomky-Labs/pwa-bundle/issues/545
     */
    #[Test]
    #[DataProvider('debugModes')]
    public function onlyGetRequestsAreAnswered(bool $debug): void
    {
        // Given
        $rule = $this->rule();
        $offlineFallback = $this->offlineFallback();

        // When
        $all = $rule->process($debug);
        $offlineFallback->pageFallback = null;
        $offlineFallback->pages = [];
        $withoutPage = $rule->process($debug);

        // Then
        foreach ([$all, $withoutPage] as $script) {
            static::assertStringContainsString("self.addEventListener('fetch', (event) => {\n" . self::ONLY_GET, $script);
            static::assertSame(1, substr_count($script, 'request.method'));
        }
    }

    /**
     * The response of the navigation preload is used when there is one: with navigation preload enabled on the
     * registration, the browser has already requested the navigation. Without it, "preloadResponse" is resolved
     * with undefined and the request is fetched. When either fails, the fallback is served.
     *
     * @see https://github.com/Spomky-Labs/pwa-bundle/issues/546
     */
    #[Test]
    #[DataProvider('debugModes')]
    public function theNavigationPreloadResponseIsUsedBeforeTheNetwork(bool $debug): void
    {
        // Given
        $rule = $this->rule();

        // When
        $script = $rule->process($debug);

        // Then
        static::assertStringContainsString("  }\n" . self::RESPOND_WITH . "});\n", $script);
        static::assertSame(1, substr_count($script, 'event.preloadResponse'));
        static::assertSame(1, substr_count($script, 'fetch(request)'));
    }

    #[Test]
    #[DataProvider('debugModes')]
    public function noWorkboxNorBundleHelperIsCalled(bool $debug): void
    {
        // Given
        $rule = $this->rule();

        // When
        $script = $rule->process($debug);

        // Then
        static::assertStringNotContainsString('workbox', $script);
        foreach (['registerInstallTask', 'openCache', 'registerCacheName', 'usedCacheNames', 'cacheInstances'] as $helper) {
            static::assertStringNotContainsString($helper, $script);
        }
    }

    /**
     * The application's own service worker source is appended after the rules, in the same script. A constant or a
     * function declared at the top level by the rule could collide with one of the application.
     */
    #[Test]
    #[DataProvider('debugModes')]
    public function nothingIsDeclaredAtTheTopLevel(bool $debug): void
    {
        // Given
        $rule = $this->rule();

        // When
        $script = $rule->process($debug);

        // Then
        // The lines starting a statement, leaving out the comments and the ends of the JSON written in debug mode.
        preg_match_all('/^[^\s\/\]}].*$/m', $script, $matches);
        static::assertSame([
            "self.addEventListener('install', (event) => {",
            "self.addEventListener('fetch', (event) => {",
        ], $matches[0]);
    }

    #[Test]
    public function aNavigationIsOnlyAnsweredWhenAPageIsConfigured(): void
    {
        // Given
        $rule = $this->rule();
        $offlineFallback = $this->offlineFallback();
        $offlineFallback->pageFallback = null;
        $offlineFallback->pages = [];

        // When
        $script = $rule->process(false);

        // Then
        static::assertStringNotContainsString('navigate', $script);
        static::assertStringNotContainsString('pageFallback', $script);
        static::assertStringContainsString("  if (request.destination === 'image') {\n", $script);
        static::assertStringContainsString(self::ONLY_GET, $script);
        static::assertStringContainsString(self::RESPOND_WITH, $script);
    }

    #[Test]
    public function theDefaultPageIsServedToEveryNavigationWithoutPages(): void
    {
        // Given
        $rule = $this->rule();
        $offlineFallback = $this->offlineFallback();
        $offlineFallback->pages = [];
        $offlineFallback->imageFallback = null;
        $offlineFallback->fontFallback = null;

        // When
        $script = $rule->process(false);

        // Then
        static::assertStringContainsString(
            "  let fallback;\n"
            . "  if (request.mode === 'navigate') {\n"
            . "    fallback = fallbacks.pageFallback;\n"
            . "  }\n"
            . "  if (!fallback) {\n",
            $script
        );
        static::assertStringNotContainsString('pageFallbacks', $script);
        static::assertStringNotContainsString('RegExp', $script);
        static::assertStringNotContainsString('destination', $script);
    }

    #[Test]
    public function thePagesCanBeGivenWithoutDefaultPage(): void
    {
        // Given
        $rule = $this->rule();
        $offlineFallback = $this->offlineFallback();
        $offlineFallback->pageFallback = null;
        $offlineFallback->imageFallback = null;
        $offlineFallback->fontFallback = null;

        // When
        $script = $rule->process(false);

        // Then
        static::assertStringContainsString('cache.addAll(["/fr/offline","/de/offline"].map(', $script);
        static::assertStringContainsString('const fallbacks = {};', $script);
        static::assertStringContainsString(
            "    fallback = pageFallbacks.find(({ match }) => new RegExp(match).test(request.url))?.page ?? fallbacks.pageFallback;\n  }\n  if (!fallback) {\n",
            $script
        );
        static::assertSame(1, substr_count($script, 'new RegExp('));
    }

    #[Test]
    public function anImageOrAFontIsOnlyAnsweredWhenItsFallbackIsConfigured(): void
    {
        // Given
        $rule = $this->rule();
        $offlineFallback = $this->offlineFallback();

        // When
        $offlineFallback->fontFallback = null;
        $withoutFont = $rule->process(false);
        $offlineFallback->fontFallback = Url::create('/fonts/offline.woff2');
        $offlineFallback->imageFallback = null;
        $withoutImage = $rule->process(false);

        // Then
        static::assertStringContainsString("request.destination === 'image'", $withoutFont);
        static::assertStringNotContainsString("request.destination === 'font'", $withoutFont);
        static::assertStringNotContainsString('fontFallback', $withoutFont);
        static::assertStringContainsString(
            "  } else if (request.destination === 'font') {\n    fallback = fallbacks.fontFallback;\n  }\n",
            $withoutImage
        );
        static::assertStringNotContainsString("request.destination === 'image'", $withoutImage);
    }

    #[Test]
    #[DataProvider('debugModes')]
    public function changingTheVersionChangesTheScript(bool $debug): void
    {
        // Given
        $rule = $this->rule();
        $offlineFallback = $this->offlineFallback();

        // When
        $offlineFallback->version = '1';
        $first = $rule->process($debug);
        $offlineFallback->version = '2';
        $second = $rule->process($debug);
        $offlineFallback->version = null;
        $none = $rule->process($debug);

        // Then
        static::assertStringContainsString(
            "self.addEventListener('install', (event) => {\n  const offlineFallbackVersion = \"1\";\n  event.waitUntil(",
            $first
        );
        static::assertSame(
            str_replace('const offlineFallbackVersion = "1";', 'const offlineFallbackVersion = "2";', $first),
            $second
        );
        static::assertStringNotContainsString('offlineFallbackVersion', $none);
    }

    #[Test]
    public function theCacheNameIsWrittenAsAJavaScriptString(): void
    {
        // Given
        $rule = $this->rule();
        $this->offlineFallback()
            ->cacheName = "offline'); self.skipWaiting(); (\"";

        // When
        $script = $rule->process(false);

        // Then
        static::assertStringContainsString('caches.open("offline\'); self.skipWaiting(); (\"")', $script);
        static::assertStringContainsString('{ cacheName: "offline\'); self.skipWaiting(); (\"" }', $script);
    }

    #[Test]
    public function nothingIsWrittenWithoutFallback(): void
    {
        // Given
        $rule = $this->rule();
        $offlineFallback = $this->offlineFallback();
        $offlineFallback->pageFallback = null;
        $offlineFallback->pages = [];
        $offlineFallback->imageFallback = null;
        $offlineFallback->fontFallback = null;

        // When
        $script = $rule->process(true);

        // Then
        static::assertSame('', $script);
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function debugModes(): iterable
    {
        yield 'debug' => [true];
        yield 'no debug' => [false];
    }

    private function rule(): OfflineFallback
    {
        self::bootKernel([
            'environment' => 'workbox_disabled',
        ]);
        $rule = self::getContainer()->get(OfflineFallback::class);
        static::assertInstanceOf(OfflineFallback::class, $rule);

        return $rule;
    }

    private function offlineFallback(): OfflineFallbackConfiguration
    {
        $builder = self::getContainer()->get(ServiceWorkerBuilder::class);
        static::assertInstanceOf(ServiceWorkerBuilder::class, $builder);

        return $builder->create()
            ->offlineFallback;
    }
}
