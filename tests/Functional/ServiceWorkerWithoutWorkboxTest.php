<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Tests\Functional;

use function count;
use PHPUnit\Framework\Attributes\Test;
use SpomkyLabs\PwaBundle\Dto\ServiceWorker;
use SpomkyLabs\PwaBundle\Dto\Workbox;
use SpomkyLabs\PwaBundle\Service\ServiceWorkerBuilder;
use SpomkyLabs\PwaBundle\Service\ServiceWorkerCompiler;
use SpomkyLabs\PwaBundle\ServiceWorkerRule\WorkboxDeprecatedHelpers;
use SpomkyLabs\PwaBundle\ServiceWorkerRule\WorkboxHelpers;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

/**
 * The functions and constants called by the rules are declared by WorkboxHelpers and WorkboxDeprecatedHelpers,
 * which write nothing when Workbox is disabled. A rule calling one of them anyway produces a service worker that throws a ReferenceError
 * when it is evaluated, and is never installed.
 *
 * The "workbox_disabled" environment of the test application turns Workbox off and every rule that has
 * something to write on, the offline fallbacks included.
 *
 * @see https://github.com/Spomky-Labs/pwa-bundle/issues/496
 * @see https://github.com/Spomky-Labs/pwa-bundle/issues/497
 *
 * @internal
 */
final class ServiceWorkerWithoutWorkboxTest extends KernelTestCase
{
    #[Test]
    public function theCompiledServiceWorkerCallsNoWorkboxHelper(): void
    {
        // Given
        self::bootKernel([
            'environment' => 'workbox_disabled',
        ]);
        $helpers = $this->workboxHelperNames();
        static::assertGreaterThan(10, count($helpers));

        // When
        $serviceWorker = $this->compileServiceWorker();

        // Then
        foreach ($helpers as $helper) {
            static::assertDoesNotMatchRegularExpression('/\b' . $helper . '\b/', $serviceWorker);
        }
        static::assertStringNotContainsString('workbox.', $serviceWorker);
    }

    #[Test]
    public function skipWaitingIsDeclaredWithPlainListeners(): void
    {
        // Given
        self::bootKernel([
            'environment' => 'workbox_disabled',
        ]);

        // When
        $serviceWorker = $this->compileServiceWorker();

        // Then
        static::assertStringContainsString(
            "self.addEventListener(\"install\", function (event) {\n  event.waitUntil(self.skipWaiting());\n});",
            $serviceWorker
        );
        static::assertStringContainsString(
            "self.addEventListener(\"activate\", function (event) {\n  event.waitUntil(self.clients.claim());\n});",
            $serviceWorker
        );
    }

    /**
     * The offline fallbacks come first, then the skip waiting listeners: several "install" listeners are fine, and
     * the fetch listener of the offline fallbacks only answers the requests it has a fallback for.
     */
    #[Test]
    public function theOfflineFallbacksAreServedWithPlainListeners(): void
    {
        // Given
        self::bootKernel([
            'environment' => 'workbox_disabled',
        ]);

        // When
        $serviceWorker = $this->compileServiceWorker();

        // Then
        static::assertStringStartsWith("self.addEventListener('install', (event) => {\n", $serviceWorker);
        static::assertStringContainsString(
            'event.waitUntil(caches.open("offline").then(cache =>',
            $serviceWorker
        );
        static::assertStringContainsString("self.addEventListener('fetch', (event) => {\n", $serviceWorker);
        static::assertSame(1, substr_count($serviceWorker, "self.addEventListener('fetch'"));
        static::assertSame(1, substr_count($serviceWorker, 'event.respondWith('));
        static::assertLessThan(
            strpos($serviceWorker, 'self.skipWaiting()'),
            strpos($serviceWorker, "self.addEventListener('fetch'")
        );
    }

    private function compileServiceWorker(): string
    {
        $builder = self::getContainer()->get(ServiceWorkerBuilder::class);
        static::assertInstanceOf(ServiceWorkerBuilder::class, $builder);
        $configuration = $builder->create();
        static::assertFalse($configuration->workbox->enabled);
        static::assertTrue($configuration->skipWaiting);
        static::assertTrue($configuration->workbox->clearCache);
        static::assertTrue($configuration->workbox->navigationPreload);
        static::assertTrue($configuration->workbox->backgroundFetch?->enabled);
        static::assertNotSame([], $configuration->workbox->backgroundSync);
        static::assertNotNull($configuration->offlineFallback->pageFallback);
        static::assertCount(2, $configuration->offlineFallback->pages);
        static::assertNotNull($configuration->offlineFallback->imageFallback);
        static::assertNotNull($configuration->offlineFallback->fontFallback);
        static::assertNotNull($configuration->offlineFallback->version);

        $compiler = self::getContainer()->get(ServiceWorkerCompiler::class);
        static::assertInstanceOf(ServiceWorkerCompiler::class, $compiler);
        foreach ($compiler->getFiles() as $file) {
            if ($file->url === '/sw.js') {
                return $file->getData();
            }
        }

        static::fail('The service worker was not compiled.');
    }

    /**
     * Every top-level function and constant that WorkboxHelpers and WorkboxDeprecatedHelpers declare when Workbox is
     * enabled.
     *
     * @return list<string>
     */
    private function workboxHelperNames(): array
    {
        $workbox = new Workbox();
        $workbox->enabled = true;
        $workbox->keepDeprecatedHelpers = true;
        $serviceWorker = new ServiceWorker();
        $serviceWorker->workbox = $workbox;

        $denormalizer = static::createStub(DenormalizerInterface::class);
        $denormalizer
            ->method('denormalize')
            ->willReturn($serviceWorker);

        $builder = new ServiceWorkerBuilder($denormalizer, []);
        $declarations = (new WorkboxHelpers($builder))->process() . (new WorkboxDeprecatedHelpers($builder))->process();
        preg_match_all('/^(?:async\s+)?(?:function|const)\s+(\w+)/m', $declarations, $matches);

        return $matches[1];
    }
}
