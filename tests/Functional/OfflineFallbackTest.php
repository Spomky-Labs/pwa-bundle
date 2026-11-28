<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SpomkyLabs\PwaBundle\Service\ServiceWorkerBuilder;
use SpomkyLabs\PwaBundle\Service\ServiceWorkerCompiler;
use SpomkyLabs\PwaBundle\ServiceWorkerRule\OfflineFallback;

/**
 * The fallbacks are cached once, when the worker installs. They must come from the network, not from the HTTP
 * cache, or a reinstalled worker keeps the copy the browser held before the deploy.
 *
 * A browser installs a worker again only when its script changes. The "version" option is written into the code
 * so that changing it changes the script, debug mode or not, and the fallbacks are cached again.
 *
 * @see https://github.com/Spomky-Labs/pwa-bundle/issues/499
 *
 * @internal
 */
final class OfflineFallbackTest extends AbstractPwaTestCase
{
    /**
     * The script written for "offline_fallback: { page: '/offline.html' }". It must not change for an application
     * that sets no version: the browsers would install every worker again for nothing.
     */
    private const SCRIPT = <<<'JS'
workbox.routing.setDefaultHandler(new workbox.strategies.NetworkOnly());
registerInstallTask(() => {
  return openCache(registerCacheName('offline')).then(cache =>
    cache.addAll(["/offline.html"].map(url => new Request(url, { cache: 'reload' })))
  );
}, 10);
workbox.routing.setCatchHandler(async ({ request }) => {
  const dest = request.destination;
  const cache = await openCache('offline');
  const fallbacks = {"pageFallback":"/offline.html"};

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

JS;

    private const DEBUG_SCRIPT = <<<'JS'


/**************************************************** OFFLINE FALLBACK ****************************************************/
// The configuration is set to provide offline fallbacks

workbox.routing.setDefaultHandler(new workbox.strategies.NetworkOnly());
registerInstallTask(() => {
  return openCache(registerCacheName('offline')).then(cache =>
    cache.addAll([
    "/offline.html"
].map(url => new Request(url, { cache: 'reload' })))
  );
}, 10);
workbox.routing.setCatchHandler(async ({ request }) => {
  const dest = request.destination;
  const cache = await openCache('offline');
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




JS;

    private const VERSION_DECLARATION = "  const offlineFallbackVersion = \"2025-01-15\";\n";

    #[Test]
    public static function theFallbacksAreFetchedBypassingTheHttpCache(): void
    {
        // Given
        $rule = self::getContainer()->get(OfflineFallback::class);
        static::assertInstanceOf(OfflineFallback::class, $rule);

        // When
        $script = $rule->process();

        // Then
        static::assertStringContainsString(
            'cache.addAll(["/offline.html"].map(url => new Request(url, { cache: \'reload\' })))',
            $script
        );
        static::assertStringContainsString('return await cache.match(fallbacks.pageFallback)', $script);
    }

    #[Test]
    public function theScriptIsUnchangedWithoutVersion(): void
    {
        // Given
        $rule = $this->rule();

        // When
        $script = $rule->process(false);
        $debugScript = $rule->process(true);

        // Then
        static::assertSame(self::SCRIPT, $script);
        static::assertSame(self::DEBUG_SCRIPT, $debugScript);
    }

    #[Test]
    #[DataProvider('debugModes')]
    public function theVersionIsWrittenIntoTheCode(bool $debug): void
    {
        // Given
        self::bootKernel([
            'environment' => 'offline_fallback_version',
        ]);
        $rule = $this->rule();

        // When
        $script = $rule->process($debug);

        // Then
        static::assertStringContainsString(
            "registerInstallTask(() => {\n" . self::VERSION_DECLARATION . "  return openCache(registerCacheName('offline'))",
            $script
        );
        static::assertStringContainsString("const cache = await openCache('offline');", $script);
    }

    #[Test]
    public function theVersionIsWrittenIntoTheCompiledServiceWorker(): void
    {
        // Given
        self::bootKernel([
            'environment' => 'offline_fallback_version',
        ]);

        // When
        $serviceWorker = $this->compileServiceWorker();

        // Then
        static::assertStringContainsString(self::VERSION_DECLARATION, $serviceWorker);
    }

    #[Test]
    public function theVersionIsTheOnlyChangeToTheScript(): void
    {
        // Given
        self::bootKernel([
            'environment' => 'offline_fallback_version',
        ]);
        $rule = $this->rule();

        // When
        $script = $rule->process(false);

        // Then
        static::assertSame(self::SCRIPT, str_replace(self::VERSION_DECLARATION, '', $script));
    }

    #[Test]
    #[DataProvider('debugModes')]
    public function changingTheVersionChangesTheScript(bool $debug): void
    {
        // Given
        $rule = $this->rule();
        $offlineFallback = $this->serviceWorkerBuilder()
            ->create()
            ->workbox->offlineFallback;

        // When
        $offlineFallback->version = '1';
        $first = $rule->process($debug);
        $offlineFallback->version = '2';
        $second = $rule->process($debug);

        // Then
        static::assertNotSame($first, $second);
        static::assertStringContainsString('const offlineFallbackVersion = "1";', $first);
        static::assertStringContainsString('const offlineFallbackVersion = "2";', $second);
    }

    #[Test]
    public function theVersionIsWrittenAsAJavaScriptString(): void
    {
        // Given
        $rule = $this->rule();
        $this->serviceWorkerBuilder()
            ->create()
            ->workbox->offlineFallback->version = "v2'; self.skipWaiting(); \"\\";

        // When
        $script = $rule->process(false);

        // Then
        static::assertStringContainsString(
            'const offlineFallbackVersion = "v2\'; self.skipWaiting(); \"\\\\";',
            $script
        );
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
        $rule = self::getContainer()->get(OfflineFallback::class);
        static::assertInstanceOf(OfflineFallback::class, $rule);

        return $rule;
    }

    private function compileServiceWorker(): string
    {
        $compiler = self::getContainer()->get(ServiceWorkerCompiler::class);
        static::assertInstanceOf(ServiceWorkerCompiler::class, $compiler);
        foreach ($compiler->getFiles() as $file) {
            if ($file->url === '/sw.js') {
                return $file->getData();
            }
        }

        static::fail('The service worker was not compiled.');
    }

    private function serviceWorkerBuilder(): ServiceWorkerBuilder
    {
        $builder = self::getContainer()->get(ServiceWorkerBuilder::class);
        static::assertInstanceOf(ServiceWorkerBuilder::class, $builder);

        return $builder;
    }
}
