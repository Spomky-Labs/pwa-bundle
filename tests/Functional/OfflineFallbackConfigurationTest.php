<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Tests\Functional;

use const E_USER_DEPRECATED;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SpomkyLabs\PwaBundle\SpomkyLabsPwaBundle;
use function str_contains;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\MonologBundle\MonologBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\Definition\Configuration;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\UX\Icons\UXIconsBundle;

/**
 * The offline fallbacks moved from "pwa.serviceworker.workbox.offline_fallback" to "pwa.serviceworker.offline_fallback"
 * in 1.6.0, as they work with or without Workbox. The former place keeps working until 2.0.0: it is moved to the new
 * one, and deprecated.
 *
 * What is tested here as much as the deprecation itself is its absence: the deprecation must only reach an
 * application that wrote the former place, never one that relies on the defaults or on the bundle normalization.
 *
 * @see https://github.com/Spomky-Labs/pwa-bundle/issues/497
 *
 * @internal
 */
final class OfflineFallbackConfigurationTest extends TestCase
{
    private const DEPRECATION = 'Since spomky-labs/pwa-bundle 1.6.0: The "pwa.serviceworker.workbox.offline_fallback" option is deprecated and will be removed in 2.0.0. Move it to "pwa.serviceworker.offline_fallback": it takes the same options, and the offline fallbacks work there with or without Workbox.';

    private const OFFLINE_FALLBACK = [
        'page' => '/offline.html',
        'version' => '2025-01-15',
        'pages' => [
            [
                'page' => [
                    'path' => 'app_offline',
                    'params' => [
                        '_locale' => 'fr',
                    ],
                ],
                'match' => '^https?://[^/]+/fr(/|$)',
            ],
        ],
        'image' => '/images/offline.svg',
        'font' => '/fonts/offline.woff2',
    ];

    #[Test]
    #[DataProvider('workboxStates')]
    public function theOfflineFallbacksAreConfiguredOutsideWorkbox(bool $workbox): void
    {
        // When
        $deprecations = $this->process([[
            'serviceworker' => [
                'enabled' => true,
                'src' => 'sw.js',
                'offline_fallback' => self::OFFLINE_FALLBACK,
                'workbox' => [
                    'enabled' => $workbox,
                ],
            ],
        ]], $configuration);

        // Then
        static::assertSame([], $deprecations);
        static::assertSame(self::expected(), $configuration['serviceworker']['offline_fallback']);
        static::assertArrayNotHasKey('offline_fallback', $configuration['serviceworker']['workbox']);
    }

    #[Test]
    #[DataProvider('workboxStates')]
    public function theFormerPlaceIsMovedAndDeprecated(bool $workbox): void
    {
        // When
        $deprecations = $this->process([[
            'serviceworker' => [
                'enabled' => true,
                'src' => 'sw.js',
                'workbox' => [
                    'enabled' => $workbox,
                    'offline_fallback' => self::OFFLINE_FALLBACK,
                ],
            ],
        ]], $configuration);

        // Then
        static::assertSame([self::DEPRECATION], $deprecations);
        static::assertSame(self::expected(), $configuration['serviceworker']['offline_fallback']);
        static::assertArrayNotHasKey('offline_fallback', $configuration['serviceworker']['workbox']);
    }

    /**
     * Written empty, the former place still means "offline fallbacks with their defaults", as it always did.
     */
    #[Test]
    public function anEmptyFormerPlaceIsMovedAndDeprecated(): void
    {
        // When
        $deprecations = $this->process([[
            'serviceworker' => [
                'enabled' => true,
                'workbox' => [
                    'offline_fallback' => null,
                ],
            ],
        ]], $configuration);

        // Then
        static::assertSame([self::DEPRECATION], $deprecations);
        static::assertSame([
            'cache_name' => 'offline',
            'version' => null,
            'pages' => [],
        ], $configuration['serviceworker']['offline_fallback']);
    }

    /**
     * @param list<array<string, mixed>> $configurations
     */
    #[Test]
    #[DataProvider('bothPlaces')]
    public function bothPlacesCannotBeUsedTogether(array $configurations): void
    {
        // Then
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage(
            'Invalid configuration for path "pwa.serviceworker": The offline fallbacks are configured twice: under "pwa.serviceworker.offline_fallback" and under the deprecated "pwa.serviceworker.workbox.offline_fallback". Keep "pwa.serviceworker.offline_fallback" only.'
        );

        // When
        $this->process($configurations);
    }

    /**
     * @param list<array<string, mixed>> $configurations
     */
    #[Test]
    #[DataProvider('withoutOfflineFallback')]
    public function nothingIsDeprecatedWithoutOfflineFallback(array $configurations): void
    {
        // When
        $deprecations = $this->process($configurations, $configuration);

        // Then
        static::assertSame([], $deprecations);
        static::assertArrayNotHasKey('offline_fallback', $configuration['serviceworker']);
        static::assertArrayNotHasKey('offline_fallback', $configuration['serviceworker']['workbox']);
    }

    /**
     * Every environment of the test application, read from "tests/config.php" as the kernel reads it.
     */
    #[Test]
    #[DataProvider('applicationEnvironments')]
    public function theTestApplicationIsNotDeprecated(string $environment): void
    {
        // Given
        $container = new ContainerBuilder();
        foreach ([
            new FrameworkBundle(),
            new MonologBundle(),
            new SpomkyLabsPwaBundle(),
            new UXIconsBundle(),
            new TwigBundle(),
        ] as $bundle) {
            $extension = $bundle->getContainerExtension();
            static::assertNotNull($extension);
            $container->registerExtension($extension);
        }
        (new PhpFileLoader($container, new FileLocator(__DIR__ . '/..'), $environment))->load('config.php');

        // When
        /** @var list<array<string, mixed>> $configurations */
        $configurations = $container->getExtensionConfig('pwa');
        $deprecations = $this->process($configurations, $configuration);

        // Then
        static::assertSame([], $deprecations);
        static::assertArrayHasKey('offline_fallback', $configuration['serviceworker']);
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function workboxStates(): iterable
    {
        yield 'with Workbox' => [true];
        yield 'without Workbox' => [false];
    }

    /**
     * @return iterable<string, array{list<array<string, mixed>>}>
     */
    public static function bothPlaces(): iterable
    {
        yield 'in the same file' => [[
            [
                'serviceworker' => [
                    'enabled' => true,
                    'offline_fallback' => [
                        'page' => '/offline.html',
                    ],
                    'workbox' => [
                        'offline_fallback' => [
                            'page' => '/offline.html',
                        ],
                    ],
                ],
            ],
        ]];
        yield 'in two files' => [[
            [
                'serviceworker' => [
                    'enabled' => true,
                    'workbox' => [
                        'offline_fallback' => [
                            'page' => '/offline.html',
                        ],
                    ],
                ],
            ],
            [
                'serviceworker' => [
                    'offline_fallback' => [
                        'version' => '2',
                    ],
                ],
            ],
        ]];
    }

    /**
     * @return iterable<string, array{list<array<string, mixed>>}>
     */
    public static function withoutOfflineFallback(): iterable
    {
        yield 'no configuration' => [[[]]];
        yield 'a service worker given as a string' => [[
            [
                'serviceworker' => 'sw.js',
            ],
        ]];
        yield 'a service worker with its defaults' => [[
            [
                'serviceworker' => [
                    'enabled' => true,
                ],
            ],
        ]];
        yield 'a Workbox section filled by the legacy normalization' => [[
            [
                'serviceworker' => [
                    'enabled' => true,
                    'workbox' => [
                        'image_cache_name' => 'images',
                        'warm_cache_urls' => ['app_homepage'],
                    ],
                ],
            ],
        ]];
        yield 'Workbox disabled' => [[
            [
                'serviceworker' => [
                    'enabled' => true,
                    'workbox' => false,
                ],
            ],
        ]];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function applicationEnvironments(): iterable
    {
        foreach (['test', 'offline_fallback_version', 'offline_fallback_pages', 'workbox_disabled'] as $environment) {
            yield $environment => [$environment];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function expected(): array
    {
        $url = static fn (string $path, array $params = []): array => [
            'path' => $path,
            'path_type_reference' => 1,
            'params' => $params,
        ];

        return [
            'page' => $url('/offline.html'),
            'version' => '2025-01-15',
            'pages' => [
                [
                    'page' => [
                        'path' => 'app_offline',
                        'params' => [
                            '_locale' => 'fr',
                        ],
                        'path_type_reference' => 1,
                    ],
                    'match' => '^https?://[^/]+/fr(/|$)',
                ],
            ],
            'image' => $url('/images/offline.svg'),
            'font' => $url('/fonts/offline.woff2'),
            'cache_name' => 'offline',
        ];
    }

    /**
     * @param list<array<string, mixed>> $configurations
     * @param array<string, mixed>|null  $processed
     *
     * @return list<string> The deprecations mentioning the offline fallbacks
     */
    private function process(array $configurations, null|array &$processed = null): array
    {
        $deprecations = [];
        set_error_handler(static function (int $level, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;

            return true;
        }, E_USER_DEPRECATED);

        try {
            $processed = (new Processor())->processConfiguration(
                new Configuration(new SpomkyLabsPwaBundle(), null, 'pwa'),
                $configurations
            );
        } finally {
            restore_error_handler();
        }

        return array_values(array_filter(
            $deprecations,
            static fn (string $message): bool => str_contains($message, 'offline_fallback')
        ));
    }
}
