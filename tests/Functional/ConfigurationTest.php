<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Tests\Functional;

use Matthias\SymfonyConfigTest\PhpUnit\ConfigurationTestCaseTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SpomkyLabs\PwaBundle\ImageProcessor\ImagickImageProcessor;
use SpomkyLabs\PwaBundle\SpomkyLabsPwaBundle;
use SpomkyLabs\PwaBundle\Tests\DummyImageProcessor;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Config\Definition\Configuration;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Processor;

final class ConfigurationTest extends KernelTestCase
{
    use ConfigurationTestCaseTrait;

    /**
     * @param array<string, mixed> $configuration
     */
    #[Test]
    #[DataProvider('dataConfigurationIsValid')]
    public function configurationIsValid(array $configuration): void
    {
        $this->assertConfigurationIsValid($configuration);
    }

    /**
     * @return array<array-key, mixed>[]
     */
    public static function dataConfigurationIsValid(): iterable
    {
        yield 'No configuration values' => [[]];
        yield 'Empty configuration' => [[
            'pwa' => null,
        ]];
        yield 'Translation domain is defined' => [[
            'pwa' => [
                'translation_domain' => 'messages',
            ],
        ]];
        yield 'Image processor is defined' => [[
            'pwa' => [
                'image_processor' => ImagickImageProcessor::class,
                'web_client' => 'id_web_client',
                'user_agent' => 'user-agent/1.0',
            ],
        ]];
        yield 'Favicons only (old config)' => [[
            'pwa' => [
                'favicons' => [
                    'enabled' => true,
                    'src' => 'pwa/1920x1920.svg',
                ],
            ],
        ]];

        yield 'Favicons only (new config)' => [[
            'pwa' => [
                'favicons' => [
                    'enabled' => true,
                    'default' => [
                        'src' => 'pwa/1920x1920.svg',
                    ],
                ],
            ],
        ]];
        yield 'Favicons with an apple-touch-icon override' => [[
            'pwa' => [
                'favicons' => [
                    'enabled' => true,
                    'default' => [
                        'src' => 'pwa/1920x1920.svg',
                    ],
                    'apple_touch_icon' => [
                        'background_color' => '#00bc7d',
                        'image_scale' => 80,
                    ],
                ],
            ],
        ]];
        yield 'Manifest only' => [[
            'pwa' => [
                'manifest' => [
                    'enabled' => true,
                ],
            ],
        ]];
        yield 'Localized manifest members' => [[
            'pwa' => [
                'manifest' => [
                    'enabled' => true,
                    'localization_strategy' => 'both',
                    'public_url' => '/site.{locale}.webmanifest',
                    'locale_directions' => [
                        'ar' => 'rtl',
                        'pt-BR' => 'ltr',
                    ],
                    'icons_localized' => [
                        'de' => [
                            [
                                'src' => 'pwa/logo.de.svg',
                                'sizes' => [48, 96],
                            ],
                        ],
                        'ar' => ['pwa/logo.ar.svg'],
                    ],
                    'shortcuts' => [
                        [
                            'name' => 'pwa.shortcuts.agenda',
                            'url' => '/agenda',
                            'icons_localized' => [
                                'de' => ['pwa/agenda.de.svg'],
                            ],
                        ],
                    ],
                ],
            ],
        ]];
        yield 'Service Worker only' => [[
            'pwa' => [
                'serviceworker' => [
                    'enabled' => true,
                    'src' => __DIR__ . '/sw.js',
                ],
            ],
        ]];
        yield 'Service Worker with short syntax' => [[
            'pwa' => [
                'serviceworker' => 'sw.js',
            ],
        ]];
        yield 'Service Worker without source' => [
            [
                'pwa' => [
                    'serviceworker' => null,
                ],
            ],
        ];
        yield 'Complete configuration' => [[
            'pwa' => [
                'image_processor' => DummyImageProcessor::class,
                'favicons' => [
                    'enabled' => true,
                    'src' => 'pwa/1920x1920.svg',
                ],
                'manifest' => [
                    'enabled' => true,
                    'background_color' => 'red',
                    'categories' => ['pwa.categories.0', 'pwa.categories.1', 'pwa.categories.2'],
                    'description' => 'pwa.description',
                    'display' => 'standalone',
                    'display_override' => ['fullscreen', 'minimal-ui'],
                    'file_handlers' => [
                        [
                            'action' => [
                                'path' => 'audio_file_handler',
                                'params' => [
                                    'param1' => 'audio',
                                ],
                            ],
                            'accept' => [
                                'audio/wav' => ['.wav'],
                                'audio/x-wav' => ['.wav'],
                                'audio/mpeg' => ['.mp3'],
                                'audio/mp4' => ['.mp4'],
                                'audio/aac' => ['.adts'],
                                'audio/ogg' => ['.ogg'],
                                'application/ogg' => ['.ogg'],
                                'audio/webm' => ['.webm'],
                                'audio/flac' => ['.flac'],
                                'audio/mid' => ['.rmi', '.mid'],
                            ],
                        ],
                    ],
                    'icons' => [
                        [
                            'src' => 'pwa/1920x1920.svg',
                            'sizes' => [48, 72, 96, 128, 256],
                            'type' => 'webp',
                        ],
                        [
                            'src' => 'pwa/1920x1920.svg',
                            'sizes' => [48, 72, 96, 128, 256],
                            'type' => 'png',
                            'purpose' => 'maskable',
                        ],
                        [
                            'src' => 'pwa/1920x1920.svg',
                            'sizes' => [0],
                        ],
                    ],
                    'id' => '/?homescreen=1',
                    'launch_handler' => [
                        'client_mode' => ['focus-existing', 'auto'],
                    ],
                    'orientation' => 'portrait-primary',
                    'prefer_related_applications' => true,
                    'dir' => 'rtl',
                    'lang' => 'ar',
                    'name' => 'pwa.name',
                    'short_name' => 'pwa.short_name',
                    'protocol_handlers' => [
                        [
                            'protocol' => 'web+jngl',
                            'url' => '/lookup?type=%s',
                        ],
                        [
                            'protocol' => 'web+jnglstore',
                            'url' => '/shop?for=%s',
                        ],
                    ],
                    'related_applications' => [
                        [
                            'platform' => 'play',
                            'url' => 'https://play.google.com/store/apps/details?id=com.example.app1',
                            'id' => 'com.example.app1',
                        ],
                        [
                            'platform' => 'itunes',
                            'url' => 'https://itunes.apple.com/app/example-app1/id123456789',
                        ],
                        [
                            'platform' => 'windows',
                            'url' => 'https://apps.microsoft.com/store/detail/example-app1/id123456789',
                        ],
                    ],
                    'scope' => '/',
                    'start_url' => 'pwa.start_url',
                    'theme_color' => 'red',
                    'screenshots' => [
                        [
                            'src' => 'pwa/screenshots/360x800.svg',
                            'label' => 'pwa.screenshots.0',
                        ],
                    ],
                    'share_target' => [
                        'action' => [
                            'path' => 'shared_content_receiver',
                            'params' => [
                                'param1' => 'value1',
                                'param2' => 'value2',
                            ],
                        ],
                        'method' => 'GET',
                        'params' => [
                            'title' => 'name',
                            'text' => 'description',
                            'url' => 'link',
                        ],
                    ],
                    'shortcuts' => [
                        [
                            'name' => "Today's agenda",
                            'url' => [
                                'path' => 'agenda',
                                'params' => [
                                    'date' => 'today',
                                ],
                            ],
                            'description' => 'List of events planned for today',
                        ],
                        [
                            'name' => 'New event',
                            'url' => '/create/event',
                        ],
                        [
                            'name' => 'New reminder',
                            'url' => '/create/reminder',
                            'icons' => [
                                'pwa/1920x1920.svg',
                                [
                                    'src' => 'pwa/1920x1920.svg',
                                    'purpose' => 'maskable',
                                ],
                            ],
                        ],
                    ],
                    'edge_side_panel' => [
                        'preferred_width' => 480,
                    ],
                    'iarc_rating_id' => '123456',
                    'scope_extensions' => [
                        [
                            'origin' => '*.foo.com',
                        ],
                        [
                            'origin' => 'https://*.bar.com',
                        ],
                        [
                            'origin' => 'https://*.baz.com',
                        ],
                    ],
                    'widgets' => [
                        [
                            'name' => 'PWAmp mini player',
                            'description' => 'widget to control the PWAmp music player',
                            'tag' => 'pwamp',
                            'template' => 'pwamp-template',
                            'ms_ac_template' => 'app_widget_template',
                            'data' => 'app_widget_data',
                            'type' => 'application/json',
                            'screenshots' => [
                                [
                                    'src' => 'pwa/1920x1920.svg',
                                    'label' => 'The PWAmp mini-player widget',
                                ],
                            ],
                            'icons' => [
                                [
                                    'src' => 'pwa/1920x1920.svg',
                                    'sizes' => [16, 48],
                                    'type' => 'webp',
                                ],
                            ],
                            'auth' => false,
                            'update' => 86400,
                        ],
                    ],
                    'handle_links' => 'auto',
                ],
                'serviceworker' => [
                    'enabled' => true,
                    'src' => __DIR__ . '/sw.js',
                    'scope' => '/',
                    'use_cache' => true,
                    'offline_fallback' => [
                        'page' => '/offline.html',
                    ],
                    'workbox' => [
                        'resource_caches' => [
                            [
                                'match_callback' => 'regex:.*',
                                'strategy' => 'StaleWhileRevalidate',
                                'cache_name' => 'page-cache',
                                'broadcast' => true,
                                'preload_urls' => ['privacy_policy', 'terms_of_service', '@static-pages', '@widgets'],
                            ],
                        ],
                    ],
                ],
            ],
        ]];
        yield 'Offline fallback pages' => [[
            'pwa' => self::offlinePages([
                [
                    'page' => [
                        'path' => 'app_offline',
                        'params' => [
                            '_locale' => 'fr',
                        ],
                    ],
                    'match' => '^https?://[^/]+/fr(/|$)',
                ],
                [
                    'page' => 'pwa/offline-de.html',
                    'match' => '/de/',
                ],
            ]),
        ]];
        yield 'Offline fallback with a version' => [[
            'pwa' => [
                'serviceworker' => [
                    'enabled' => true,
                    'src' => 'sw.js',
                    'offline_fallback' => [
                        'page' => '/offline.html',
                        'version' => '2025-01-15',
                    ],
                ],
            ],
        ]];
        yield 'Offline fallback without Workbox' => [[
            'pwa' => [
                'serviceworker' => [
                    'enabled' => true,
                    'src' => 'sw.js',
                    'offline_fallback' => [
                        'page' => '/offline.html',
                    ],
                    'workbox' => false,
                ],
            ],
        ]];
        yield 'Offline fallback under Workbox (deprecated)' => [[
            'pwa' => [
                'serviceworker' => [
                    'enabled' => true,
                    'src' => 'sw.js',
                    'workbox' => [
                        'offline_fallback' => [
                            'page' => '/offline.html',
                        ],
                    ],
                ],
            ],
        ]];
    }

    #[Test]
    public function theOfflinePagesAreReadWithTheirOwnRouteParameters(): void
    {
        // When
        $configuration = (new Processor())->processConfiguration($this->getConfiguration(), [
            'pwa' => self::offlinePages([
                [
                    'page' => [
                        'path' => 'app_offline',
                        'params' => [
                            '_locale' => 'fr',
                        ],
                    ],
                    'match' => '^https?://[^/]+/fr(/|$)',
                ],
                [
                    'page' => '/de/offline',
                    'match' => '/de/',
                ],
            ]),
        ]);

        // Then
        static::assertEquals([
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
            [
                'page' => [
                    'path' => '/de/offline',
                    'path_type_reference' => 1,
                    'params' => [],
                ],
                'match' => '/de/',
            ],
        ], $configuration['serviceworker']['offline_fallback']['pages']);
    }

    #[Test]
    public function thereIsNoOfflinePageByDefault(): void
    {
        // When
        $configuration = (new Processor())->processConfiguration($this->getConfiguration(), [
            'pwa' => self::offlinePages(null),
        ]);

        // Then
        static::assertSame([], $configuration['serviceworker']['offline_fallback']['pages']);
    }

    #[Test]
    public function anIntegerOfflineFallbackVersionIsReadAsAString(): void
    {
        // When
        $configuration = (new Processor())->processConfiguration($this->getConfiguration(), [
            'pwa' => [
                'serviceworker' => [
                    'enabled' => true,
                    'src' => 'sw.js',
                    'offline_fallback' => [
                        'page' => '/offline.html',
                        'version' => 2,
                    ],
                ],
            ],
        ]);

        // Then
        static::assertSame('2', $configuration['serviceworker']['offline_fallback']['version']);
    }

    #[Test]
    public function theOfflineFallbackVersionIsNotSetByDefault(): void
    {
        // When
        $configuration = (new Processor())->processConfiguration($this->getConfiguration(), [
            'pwa' => [
                'serviceworker' => [
                    'enabled' => true,
                    'src' => 'sw.js',
                    'offline_fallback' => [
                        'page' => '/offline.html',
                    ],
                ],
            ],
        ]);

        // Then
        static::assertNull($configuration['serviceworker']['offline_fallback']['version']);
    }

    /**
     * @param array<string, mixed> $configuration
     */
    #[Test]
    #[DataProvider('dataConfigurationIsInvalid')]
    public function configurationIsInvalid(array $configuration, string $message): void
    {
        $this->assertConfigurationIsInvalid($configuration, $message);
    }

    /**
     * @return array<array-key, mixed>[]
     */
    public static function dataConfigurationIsInvalid(): iterable
    {
        yield 'No configuration values' => [
            [
                'pwa' => [
                    'favicons' => 10,
                ],
            ],
            'Invalid type for path "pwa.favicons". Expected "array", but got "int"',
        ];
        yield 'No favicon source' => [
            [
                'pwa' => [
                    'favicons' => [
                        'enabled' => true,
                    ],
                ],
            ],
            'Invalid configuration for path "pwa.favicons": The default theme favicon shall be defined',
        ];
        yield 'Apple-touch-icon image scale out of range' => [
            [
                'pwa' => [
                    'favicons' => [
                        'enabled' => true,
                        'default' => [
                            'src' => 'pwa/1920x1920.svg',
                        ],
                        'apple_touch_icon' => [
                            'image_scale' => 120,
                        ],
                    ],
                ],
            ],
            'The value 120 is too big for path "pwa.favicons.apple_touch_icon.image_scale". Should be less than or equal to 100',
        ];
        yield 'Inline localization with a locale placeholder' => [
            [
                'pwa' => [
                    'manifest' => [
                        'enabled' => true,
                        'localization_strategy' => 'inline',
                        'public_url' => '/site.{locale}.webmanifest',
                    ],
                ],
            ],
            'The "{locale}" placeholder cannot be used in "pwa.manifest.public_url" with the "inline" localization strategy',
        ];
        yield 'Unknown localization strategy' => [
            [
                'pwa' => [
                    'manifest' => [
                        'enabled' => true,
                        'localization_strategy' => 'per_request',
                    ],
                ],
            ],
            'The value "per_request" is not allowed for path "pwa.manifest.localization_strategy"',
        ];
        yield 'Unknown text direction' => [
            [
                'pwa' => [
                    'manifest' => [
                        'enabled' => true,
                        'locale_directions' => [
                            'ar' => 'right-to-left',
                        ],
                    ],
                ],
            ],
            'The value "right-to-left" is not allowed for path "pwa.manifest.locale_directions.ar"',
        ];
        yield 'Non-string translation domain' => [
            [
                'pwa' => [
                    'translation_domain' => 123,
                ],
            ],
            'Invalid configuration for path "pwa.translation_domain": The translation domain must be a string, 123 given.',
        ];
        yield 'Offline fallback version that is not a string' => [
            [
                'pwa' => [
                    'serviceworker' => [
                        'enabled' => true,
                        'src' => 'sw.js',
                        'offline_fallback' => [
                            'page' => '/offline.html',
                            'version' => true,
                        ],
                    ],
                ],
            ],
            'The offline fallback version must be a string, true given.',
        ];
        yield 'Offline page without pattern' => [
            [
                'pwa' => self::offlinePages([
                    [
                        'page' => 'app_offline',
                    ],
                ]),
            ],
            'The child config "match" under "pwa.serviceworker.offline_fallback.pages.0" must be configured',
        ];
        yield 'Offline page pattern without page' => [
            [
                'pwa' => self::offlinePages([
                    [
                        'match' => '/fr/',
                    ],
                ]),
            ],
            'The child config "page" under "pwa.serviceworker.offline_fallback.pages.0" must be configured',
        ];
        yield 'Offline page with an empty pattern' => [
            [
                'pwa' => self::offlinePages([
                    [
                        'page' => 'app_offline',
                        'match' => '',
                    ],
                ]),
            ],
            'The path "pwa.serviceworker.offline_fallback.pages.0.match" cannot contain an empty value',
        ];
        yield 'Offline page with a pattern that is not a string' => [
            [
                'pwa' => self::offlinePages([
                    [
                        'page' => 'app_offline',
                        'match' => 1,
                    ],
                ]),
            ],
            'The offline page "match" pattern must be a string, 1 given.',
        ];
        yield 'Offline page given as a URL node' => [
            [
                'pwa' => self::offlinePages([
                    [
                        'path' => 'app_offline',
                        'params' => [
                            '_locale' => 'fr',
                        ],
                        'match' => '/fr/',
                    ],
                ]),
            ],
            'Unrecognized options "path, params" under "pwa.serviceworker.offline_fallback.pages.0"',
        ];
    }

    /**
     * @param array<array-key, mixed>|null $pages
     *
     * @return array<string, mixed>
     */
    private static function offlinePages(null|array $pages): array
    {
        $offlineFallback = [
            'page' => '/offline.html',
        ];
        if ($pages !== null) {
            $offlineFallback['pages'] = $pages;
        }

        return [
            'serviceworker' => [
                'enabled' => true,
                'src' => 'sw.js',
                'offline_fallback' => $offlineFallback,
            ],
        ];
    }

    protected function getConfiguration(): ConfigurationInterface
    {
        return new Configuration(new SpomkyLabsPwaBundle(), null, 'pwa');
    }
}
