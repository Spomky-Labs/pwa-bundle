<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Tests\Functional;

use const JSON_THROW_ON_ERROR;
use PHPUnit\Framework\Attributes\Test;
use SpomkyLabs\PwaBundle\Service\ServiceWorkerBuilder;
use SpomkyLabs\PwaBundle\Service\ServiceWorkerCompiler;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Runs the service worker compiled without Workbox in Node.js, against stubs of "self", "caches" and "fetch":
 * the worker is installed, then requests are dispatched to it, online and offline. The application's own fetch
 * listener, which comes after the rules in the compiled worker, is stubbed as well.
 *
 * Skipped when Node.js is not installed, e.g. in the PHP QA image.
 *
 * @see https://github.com/Spomky-Labs/pwa-bundle/issues/497
 *
 * @internal
 */
final class OfflineFallbackWithoutWorkboxRuntimeTest extends KernelTestCase
{
    private const RUNNER = __DIR__ . '/../fixtures/offline_fallback/run_without_workbox.mjs';

    private const REQUESTS = [
        [
            'name' => 'online navigation',
            'url' => 'https://example.com/fr/products',
            'mode' => 'navigate',
            'destination' => 'document',
            'online' => true,
        ],
        [
            'name' => 'offline navigation in French',
            'url' => 'https://example.com/fr/products?page=2',
            'mode' => 'navigate',
            'destination' => 'document',
            'online' => false,
        ],
        [
            'name' => 'offline navigation in German',
            'url' => 'https://example.com/de',
            'mode' => 'navigate',
            'destination' => 'document',
            'online' => false,
        ],
        [
            'name' => 'offline navigation in another language',
            'url' => 'https://example.com/about',
            'mode' => 'navigate',
            'destination' => 'document',
            'online' => false,
        ],
        [
            'name' => 'offline image',
            'url' => 'https://example.com/images/logo.png',
            'mode' => 'no-cors',
            'destination' => 'image',
            'online' => false,
        ],
        [
            'name' => 'offline font',
            'url' => 'https://example.com/fonts/title.woff2',
            'mode' => 'cors',
            'destination' => 'font',
            'online' => false,
        ],
        [
            'name' => 'offline script',
            'url' => 'https://example.com/app.js',
            'mode' => 'no-cors',
            'destination' => 'script',
            'online' => false,
        ],
        [
            'name' => 'online API call',
            'url' => 'https://example.com/api/products',
            'mode' => 'cors',
            'destination' => '',
            'online' => true,
        ],
    ];

    #[Test]
    public function theFallbacksAreCachedWhenTheWorkerInstalls(): void
    {
        // When
        $result = $this->runWorker(self::REQUESTS);

        // Then
        static::assertSame([
            'offline' => ['/offline.html', '/images/offline.svg', '/fonts/offline.woff2', '/fr/offline', '/de/offline'],
        ], $result['install']['caches']);
        static::assertSame(
            ['reload'],
            array_values(array_unique(array_column($result['install']['fetched'], 'cache')))
        );
        static::assertTrue($result['install']['skippedWaiting']);
    }

    #[Test]
    public function anOnlineNavigationGetsTheNetworkResponse(): void
    {
        // When
        $result = $this->runWorker(self::REQUESTS);

        // Then
        static::assertSame([
            'answered' => true,
            'body' => 'network https://example.com/fr/products',
            'type' => 'basic',
            'reachedApplication' => false,
        ], $result['requests']['online navigation']);
    }

    #[Test]
    public function anOfflineNavigationGetsThePageMatchingItsUrl(): void
    {
        // When
        $requests = $this->runWorker(self::REQUESTS)['requests'];

        // Then
        static::assertSame('cached /fr/offline', $requests['offline navigation in French']['body']);
        static::assertSame('cached /de/offline', $requests['offline navigation in German']['body']);
        static::assertSame('cached /offline.html', $requests['offline navigation in another language']['body']);
    }

    #[Test]
    public function anOfflineImageOrFontGetsItsFallback(): void
    {
        // When
        $requests = $this->runWorker(self::REQUESTS)['requests'];

        // Then
        static::assertSame('cached /images/offline.svg', $requests['offline image']['body']);
        static::assertSame('cached /fonts/offline.woff2', $requests['offline font']['body']);
    }

    #[Test]
    public function theOtherRequestsAreLeftToTheApplication(): void
    {
        // When
        $requests = $this->runWorker(self::REQUESTS)['requests'];

        // Then
        foreach (['offline script', 'online API call'] as $name) {
            static::assertSame([
                'answered' => false,
                'body' => null,
                'type' => null,
                'reachedApplication' => true,
            ], $requests[$name], $name);
        }
    }

    /**
     * With pages and no default page, a navigation matching none of the patterns has no fallback: it is left to the
     * application, as any other request.
     */
    #[Test]
    public function aNavigationWithoutPageIsLeftToTheApplication(): void
    {
        // When
        $requests = $this->runWorker(self::REQUESTS, static function (ServiceWorkerBuilder $builder): void {
            $offlineFallback = $builder->create()
                ->offlineFallback;
            $offlineFallback->pageFallback = null;
            $offlineFallback->imageFallback = null;
        })['requests'];

        // Then
        static::assertSame('cached /fr/offline', $requests['offline navigation in French']['body']);
        static::assertSame([
            'answered' => false,
            'body' => null,
            'type' => null,
            'reachedApplication' => true,
        ], $requests['offline navigation in another language']);
        static::assertFalse($requests['offline image']['answered']);
        static::assertTrue($requests['offline image']['reachedApplication']);
    }

    /**
     * Before the worker is installed, or when a fallback could not be cached, a failed request is answered with a
     * network error, as with Workbox.
     */
    #[Test]
    public function aFallbackMissingFromTheCacheGivesANetworkError(): void
    {
        // When
        $requests = $this->runWorker(self::REQUESTS, null, false)['requests'];

        // Then
        static::assertSame([
            'answered' => true,
            'body' => null,
            'type' => 'error',
            'reachedApplication' => false,
        ], $requests['offline navigation in French']);
    }

    /**
     * @param list<array{name: string, url: string, mode: string, destination: string, online: bool}> $requests
     * @param null|callable(ServiceWorkerBuilder): void $configure
     *
     * @return array{install: array{caches: array<string, list<string>>, fetched: list<array{url: string, cache: string}>, skippedWaiting: bool}, requests: array<string, array{answered: bool, body: null|string, type: null|string, reachedApplication: bool}>}
     */
    private function runWorker(array $requests, null|callable $configure = null, bool $install = true): array
    {
        $node = (new ExecutableFinder())->find('node');
        if ($node === null) {
            // The CI sets PWA_REQUIRE_NODE: there, a missing Node.js is a broken job, not a reason to skip.
            if (getenv('PWA_REQUIRE_NODE') === '1') {
                static::fail('Node.js is needed to run the compiled service worker, and PWA_REQUIRE_NODE is set.');
            }
            static::markTestSkipped('Node.js is needed to run the compiled service worker.');
        }
        self::bootKernel([
            'environment' => 'workbox_disabled',
        ]);
        $builder = self::getContainer()->get(ServiceWorkerBuilder::class);
        static::assertInstanceOf(ServiceWorkerBuilder::class, $builder);
        if ($configure !== null) {
            $configure($builder);
        }
        $file = tempnam(sys_get_temp_dir(), 'sw');
        static::assertIsString($file);
        file_put_contents($file, $this->compileServiceWorker());

        try {
            $command = [$node, self::RUNNER, $file, json_encode($requests, JSON_THROW_ON_ERROR)];
            if (! $install) {
                $command[] = '--without-install';
            }
            $process = new Process($command);
            $process->mustRun();
        } finally {
            unlink($file);
        }

        /** @var array{install: array{caches: array<string, list<string>>, fetched: list<array{url: string, cache: string}>, skippedWaiting: bool}, requests: array<string, array{answered: bool, body: null|string, type: null|string, reachedApplication: bool}>} $result */
        $result = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);

        return $result;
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
}
