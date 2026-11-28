<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SpomkyLabs\PwaBundle\Dto\OfflineFallback as OfflineFallbackConfiguration;
use SpomkyLabs\PwaBundle\Dto\OfflineFallbackPage;
use SpomkyLabs\PwaBundle\Dto\Url;
use SpomkyLabs\PwaBundle\Service\ServiceWorkerBuilder;
use SpomkyLabs\PwaBundle\ServiceWorkerRule\OfflineFallback;
use function sprintf;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The script written for every combination of offline fallbacks, with and without Workbox, in debug mode or not.
 *
 * The Workbox scripts under "tests/fixtures/offline_fallback/workbox" were written by the rule as it was before the
 * offline fallbacks moved out of "workbox": an application keeping Workbox must get the very same service worker,
 * or every browser installs it again for nothing.
 *
 * @see https://github.com/Spomky-Labs/pwa-bundle/issues/497
 *
 * @internal
 */
final class OfflineFallbackScriptTest extends KernelTestCase
{
    private const FIXTURES = __DIR__ . '/../fixtures/offline_fallback';

    /**
     * @param array{cache_name?: string, version?: string, page?: string, pages?: true, image?: string, font?: string} $fallbacks
     */
    #[Test]
    #[DataProvider('scripts')]
    public function theScriptIsTheExpectedOne(string $environment, string $fixture, array $fallbacks, bool $debug): void
    {
        // Given
        self::bootKernel([
            'environment' => $environment,
        ]);
        self::configure($this->offlineFallback(), $fallbacks);
        $rule = self::getContainer()->get(OfflineFallback::class);
        static::assertInstanceOf(OfflineFallback::class, $rule);

        // When
        $script = $rule->process($debug);

        // Then
        static::assertStringEqualsFile($fixture, $script);
    }

    /**
     * Until 2.0.0, the deprecated "Workbox::$offlineFallback" is the object the service worker is built from: an
     * application reading or changing it still reads or changes the offline fallbacks.
     */
    #[Test]
    public function theDeprecatedPropertyHoldsTheSameObject(): void
    {
        // Given
        self::bootKernel();
        $serviceWorker = $this->serviceWorkerBuilder()
            ->create();
        $rule = self::getContainer()->get(OfflineFallback::class);
        static::assertInstanceOf(OfflineFallback::class, $rule);

        // When
        $serviceWorker->workbox->offlineFallback->version = '3';
        $script = $rule->process(false);

        // Then
        static::assertSame($serviceWorker->offlineFallback, $serviceWorker->workbox->offlineFallback);
        static::assertStringContainsString('const offlineFallbackVersion = "3";', $script);
    }

    /**
     * @return iterable<string, array{string, string, array<string, string|true>, bool}>
     */
    public static function scripts(): iterable
    {
        $combinations = [
            'page' => [
                'page' => '/offline.html',
            ],
            'page-version' => [
                'page' => '/offline.html',
                'version' => '2025-01-15',
            ],
            'page-pages' => [
                'page' => '/offline.html',
                'pages' => true,
            ],
            'pages' => [
                'pages' => true,
            ],
            'page-image-font' => [
                'page' => '/offline.html',
                'image' => '/images/offline.svg',
                'font' => '/fonts/offline.woff2',
            ],
            'all' => [
                'page' => '/offline.html',
                'pages' => true,
                'image' => '/images/offline.svg',
                'font' => '/fonts/offline.woff2',
                'version' => '2025-01-15',
            ],
            'image' => [
                'image' => '/images/offline.svg',
            ],
            'font' => [
                'font' => '/fonts/offline.woff2',
            ],
            'pages-image' => [
                'page' => '/offline.html',
                'pages' => true,
                'image' => '/images/offline.svg',
            ],
            'cache-name' => [
                'page' => '/offline.html',
                'cache_name' => 'fallbacks',
            ],
            'duplicates' => [
                'page' => '/fr/offline',
                'pages' => true,
                'image' => '/fr/offline',
            ],
        ];
        $environments = [
            'workbox' => 'test',
            'without_workbox' => 'workbox_disabled',
        ];
        foreach ($environments as $directory => $environment) {
            foreach ($combinations as $name => $fallbacks) {
                foreach ([false, true] as $debug) {
                    $fixture = sprintf('%s/%s/%s%s.js', self::FIXTURES, $directory, $name, $debug ? '.debug' : '');
                    yield sprintf('%s, %s%s', $directory, $name, $debug ? ', debug' : '') => [
                        $environment,
                        $fixture,
                        $fallbacks,
                        $debug,
                    ];
                }
            }
        }
    }

    /**
     * @param array{cache_name?: string, version?: string, page?: string, pages?: true, image?: string, font?: string} $fallbacks
     */
    private static function configure(OfflineFallbackConfiguration $offlineFallback, array $fallbacks): void
    {
        $url = static fn (null|string $path): null|Url => $path === null ? null : Url::create($path);

        $offlineFallback->cacheName = $fallbacks['cache_name'] ?? 'offline';
        $offlineFallback->version = $fallbacks['version'] ?? null;
        $offlineFallback->pageFallback = $url($fallbacks['page'] ?? null);
        $offlineFallback->imageFallback = $url($fallbacks['image'] ?? null);
        $offlineFallback->fontFallback = $url($fallbacks['font'] ?? null);
        $offlineFallback->pages = isset($fallbacks['pages']) ? [
            new OfflineFallbackPage(Url::create('offline_page', [
                '_locale' => 'fr',
            ]), '^https?://[^/]+/fr(/|$)'),
            new OfflineFallbackPage(Url::create('offline_page', [
                '_locale' => 'de',
            ]), '^https?://[^/]+/de(/|$)'),
        ] : [];
    }

    private function offlineFallback(): OfflineFallbackConfiguration
    {
        return $this->serviceWorkerBuilder()
            ->create()
            ->offlineFallback;
    }

    private function serviceWorkerBuilder(): ServiceWorkerBuilder
    {
        $builder = self::getContainer()->get(ServiceWorkerBuilder::class);
        static::assertInstanceOf(ServiceWorkerBuilder::class, $builder);

        return $builder;
    }
}
