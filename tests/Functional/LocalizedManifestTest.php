<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Tests\Functional;

use const JSON_THROW_ON_ERROR;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use SpomkyLabs\PwaBundle\Dto\Shortcut;
use SpomkyLabs\PwaBundle\Event\PreManifestCompileEvent;
use SpomkyLabs\PwaBundle\Service\ApplicationIconCompiler;
use SpomkyLabs\PwaBundle\Service\ManifestBuilder;
use SpomkyLabs\PwaBundle\Service\ManifestCompiler;
use SpomkyLabs\PwaBundle\Tests\LocalizedManifestKernel;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * @internal
 */
final class LocalizedManifestTest extends TestCase
{
    private const SHORTCUTS = [
        [
            'name' => 'pwa.shortcuts.agenda',
            'url' => '/agenda',
        ],
    ];

    private null|LocalizedManifestKernel $kernel = null;

    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        $this->kernel = null;
        parent::tearDown();
    }

    #[Test]
    public function theInlineStrategyCompilesASingleManifestCarryingEveryTranslation(): void
    {
        // Given
        $manifests = $this->compile('inline', [
            'localization_strategy' => 'inline',
            'name' => 'pwa.name',
            'short_name' => 'pwa.short_name',
            'description' => 'pwa.description',
        ]);

        // Then
        static::assertSame(['/site.webmanifest'], array_keys($manifests));
        $manifest = $manifests['/site.webmanifest'];
        static::assertSame('pwa.name', $manifest['name']);
        static::assertSame('en', $manifest['lang']);
        static::assertSame([
            'fr' => "L'application SuperSausage",
            'de' => 'Die SuperWurst-App',
            'ar' => [
                'value' => 'تطبيق سوبر سوسيج',
                'dir' => 'rtl',
            ],
        ], $manifest['name_localized']);
    }

    #[Test]
    public function aMinimalManifestCarriesOnlyItsConfiguredMembers(): void
    {
        // Given
        $manifestConfig = [
            'name' => 'My app',
            'start_url' => '/',
            'icons' => [
                [
                    'src' => 'pwa/1920x1920.svg',
                    'sizes' => [48],
                ],
            ],
        ];

        // When
        $manifests = $this->compile('minimal', $manifestConfig);
        $members = array_keys($manifests['/site.webmanifest']);

        // Then
        static::assertEqualsCanonicalizing(['icons', 'lang', 'name', 'start_url'], $members);
    }

    #[Test]
    public function anEmptyObjectMemberIsKept(): void
    {
        // Given
        $manifestConfig = [
            'name' => 'My app',
            'edge_side_panel' => null,
        ];

        // When
        $manifests = $this->compile('empty_object', $manifestConfig);

        // Then
        static::assertArrayHasKey('edge_side_panel', $manifests['/site.webmanifest']);
    }

    #[Test]
    public function theLocalesWithoutTranslationAreLeftOut(): void
    {
        // Given
        $manifests = $this->compile('untranslated', [
            'localization_strategy' => 'inline',
            'description' => 'pwa.description',
        ]);

        // Then
        // Only French translates the description, and English resolves to the key itself.
        static::assertSame([
            'fr' => 'Une application de saucisse',
        ], $manifests['/site.webmanifest']['description_localized']);
    }

    #[Test]
    public function anUntranslatedMemberGetsNoLocalizedCounterpart(): void
    {
        // Given
        $manifests = $this->compile('plain', [
            'localization_strategy' => 'inline',
            'name' => 'A plain name, not a translation key',
        ]);

        // Then
        static::assertArrayNotHasKey('name_localized', $manifests['/site.webmanifest']);
    }

    #[Test]
    public function theShortcutsCarryTheirOwnLocalizedMembers(): void
    {
        // Given
        $manifests = $this->compile('shortcuts', [
            'localization_strategy' => 'inline',
            'shortcuts' => self::SHORTCUTS,
        ]);

        // Then
        $shortcut = $manifests['/site.webmanifest']['shortcuts'][0];
        static::assertSame([
            'fr' => "L'agenda du jour",
            'de' => 'Tagesordnung',
        ], $shortcut['name_localized']);
    }

    #[Test]
    public function theExplicitDirectionOfTheManifestIsTheBaseline(): void
    {
        // Given
        $manifests = $this->compile('rtl', [
            'localization_strategy' => 'inline',
            'dir' => 'rtl',
            'name' => 'pwa.name',
        ]);

        // Then
        // The manifest is right to left, so the RTL locale is a plain string and the LTR ones are declined.
        $localized = $manifests['/site.webmanifest']['name_localized'];
        static::assertSame('تطبيق سوبر سوسيج', $localized['ar']);
        static::assertSame([
            'value' => "L'application SuperSausage",
            'dir' => 'ltr',
        ], $localized['fr']);
    }

    #[Test]
    public function theDetectedDirectionCanBeOverridden(): void
    {
        // Given
        $manifests = $this->compile('directions', [
            'localization_strategy' => 'inline',
            'name' => 'pwa.name',
            'locale_directions' => [
                'ar' => 'ltr',
            ],
        ]);

        // Then
        static::assertSame('تطبيق سوبر سوسيج', $manifests['/site.webmanifest']['name_localized']['ar']);
    }

    #[Test]
    public function theLocalizedIconsAreDeclaredAndCompiled(): void
    {
        // Given
        $manifestConfig = [
            'localization_strategy' => 'inline',
            'icons' => [
                [
                    'src' => 'pwa/1920x1920.svg',
                    'sizes' => [48, 96],
                ],
            ],
            'icons_localized' => [
                'de' => [
                    [
                        'src' => 'pwa/screenshots/600x400.svg',
                        'sizes' => [48, 96],
                    ],
                ],
            ],
        ];

        // When
        $manifests = $this->compile('icons', $manifestConfig);
        $iconCompiler = $this->container()
            ->get(ApplicationIconCompiler::class);
        static::assertInstanceOf(ApplicationIconCompiler::class, $iconCompiler);
        $iconUrls = array_keys(iterator_to_array($iconCompiler->getFiles()));

        // Then
        $localizedIcons = $manifests['/site.webmanifest']['icons_localized']['de'];
        static::assertCount(2, $localizedIcons);
        static::assertSame('48x48', $localizedIcons[0]['sizes']);
        foreach ($localizedIcons as $icon) {
            static::assertContains($icon['src'], $iconUrls, 'the localized icon was not compiled');
        }
    }

    #[Test]
    public function theFilesStrategyDropsTheLocalizedMembers(): void
    {
        // Given
        $manifests = $this->compile('files', [
            'public_url' => '/site.{locale}.webmanifest',
            'name' => 'pwa.name',
            'icons_localized' => [
                'de' => [
                    [
                        'src' => 'pwa/1920x1920.svg',
                        'sizes' => [48],
                    ],
                ],
            ],
        ]);

        // Then
        static::assertSame([
            '/site.en.webmanifest',
            '/site.fr.webmanifest',
            '/site.de.webmanifest',
            '/site.ar.webmanifest',
        ], array_keys($manifests));
        foreach ($manifests as $manifest) {
            static::assertArrayNotHasKey('name_localized', $manifest);
            static::assertArrayNotHasKey('icons_localized', $manifest);
        }
    }

    #[Test]
    public function theBothStrategyCombinesTheFilesAndTheLocalizedMembers(): void
    {
        // Given
        $manifests = $this->compile('both', [
            'localization_strategy' => 'both',
            'public_url' => '/site.{locale}.webmanifest',
            'name' => 'pwa.name',
        ]);

        // Then
        static::assertCount(4, $manifests);
        $french = $manifests['/site.fr.webmanifest'];
        static::assertSame("L'application SuperSausage", $french['name']);
        static::assertSame('fr', $french['lang']);
        // The locale of the file itself is already carried by the plain member.
        static::assertArrayNotHasKey('fr', $french['name_localized']);
        static::assertSame('Die SuperWurst-App', $french['name_localized']['de']);
    }

    #[Test]
    public function theTranslatableMembersUseTheConfiguredTranslationDomain(): void
    {
        // Given
        $manifests = $this->compile('domain', [
            'localization_strategy' => 'both',
            'public_url' => '/site.{locale}.webmanifest',
            'name' => 'app.name',
            'shortcuts' => [
                [
                    'name' => 'app.shortcuts.agenda',
                    'url' => '/agenda',
                ],
            ],
        ], [
            'translation_domain' => 'app',
        ]);

        // Then
        $french = $manifests['/site.fr.webmanifest'];
        static::assertSame("L'application de l'app", $french['name']);
        static::assertSame('Die App', $french['name_localized']['de']);
        static::assertSame("L'agenda de l'app", $french['shortcuts'][0]['name']);
    }

    #[Test]
    public function theGettersUseTheConfiguredTranslationDomain(): void
    {
        // Given
        $this->boot('getters', [
            'name' => 'app.name',
            'shortcuts' => [
                [
                    'name' => 'app.shortcuts.agenda',
                    'url' => '/agenda',
                ],
            ],
        ], [
            'translation_domain' => 'app',
        ]);
        $builder = $this->manifestBuilder();

        // When
        $manifest = $builder->create();

        // Then
        static::assertEquals(new TranslatableMessage('app.name', [], 'app'), $manifest->getName());
        static::assertEquals(
            new TranslatableMessage('app.shortcuts.agenda', [], 'app'),
            $manifest->shortcuts[0]->getName()
        );
    }

    #[Test]
    public function theMembersAddedByAListenerUseTheConfiguredTranslationDomain(): void
    {
        // Given
        $this->boot('listener', [
            'public_url' => '/site.{locale}.webmanifest',
        ], [
            'translation_domain' => 'app',
        ]);
        $this->eventDispatcher()
            ->addListener(PreManifestCompileEvent::class, static function (PreManifestCompileEvent $event): void {
                $shortcut = new Shortcut();
                $shortcut->name = 'app.shortcuts.agenda';
                $event->manifest->shortcuts[] = $shortcut;
            });

        // When
        $manifests = $this->compiledManifests();

        // Then
        static::assertSame("L'agenda de l'app", $manifests['/site.fr.webmanifest']['shortcuts'][0]['name']);
    }

    #[Test]
    public function eachLocalizedFileGivesItsLocaleOnlyToTheRoutesThatUseIt(): void
    {
        // Given
        $manifests = $this->compile('route_locale_files', [
            'public_url' => '/site.{locale}.webmanifest',
            'start_url' => 'homepage',
            'shortcuts' => [
                [
                    'name' => 'pwa.shortcuts.agenda',
                    'url' => 'privacy_policy',
                ],
                [
                    'name' => 'pwa.shortcuts.agenda',
                    'url' => 'offline_page',
                ],
            ],
        ]);

        // Then
        static::assertCount(4, $manifests);
        foreach ($manifests as $manifest) {
            static::assertSame('/homepage', $manifest['start_url']);
            static::assertSame('/privacy-policy', $manifest['shortcuts'][0]['url']);
        }
        static::assertSame('/en/offline', $manifests['/site.en.webmanifest']['shortcuts'][1]['url']);
        static::assertSame('/fr/offline', $manifests['/site.fr.webmanifest']['shortcuts'][1]['url']);
        static::assertSame('/de/offline', $manifests['/site.de.webmanifest']['shortcuts'][1]['url']);
    }

    #[Test]
    public function theInlineStrategyGivesTheDefaultLocaleOnlyToTheRoutesThatUseIt(): void
    {
        // Given
        $manifests = $this->compile('route_locale_inline', [
            'localization_strategy' => 'inline',
            'start_url' => 'homepage',
            'shortcuts' => [
                [
                    'name' => 'pwa.shortcuts.agenda',
                    'url' => 'offline_page',
                ],
            ],
        ]);

        // Then
        $manifest = $manifests['/site.webmanifest'];
        static::assertSame('/homepage', $manifest['start_url']);
        static::assertSame('/en/offline', $manifest['shortcuts'][0]['url']);
    }

    /**
     * @param array<string, mixed> $manifestConfig
     * @param array<string, mixed> $bundleConfig
     *
     * @return array<string, array<string, mixed>> Public URL to decoded manifest
     */
    private function compile(string $name, array $manifestConfig, array $bundleConfig = []): array
    {
        $this->boot($name, $manifestConfig, $bundleConfig);

        return $this->compiledManifests();
    }

    /**
     * @param array<string, mixed> $manifestConfig
     * @param array<string, mixed> $bundleConfig
     */
    private function boot(string $name, array $manifestConfig, array $bundleConfig = []): void
    {
        $this->kernel = new LocalizedManifestKernel($name, $manifestConfig, $bundleConfig);
        $this->kernel->boot();
    }

    /**
     * @return array<string, array<string, mixed>> Public URL to decoded manifest
     */
    private function compiledManifests(): array
    {
        $compiler = $this->container()
            ->get(ManifestCompiler::class);
        static::assertInstanceOf(ManifestCompiler::class, $compiler);

        $manifests = [];
        foreach ($compiler->getFiles() as $url => $data) {
            $manifests[$url] = json_decode($data->getData(), true, 512, JSON_THROW_ON_ERROR);
        }

        return $manifests;
    }

    private function manifestBuilder(): ManifestBuilder
    {
        $builder = $this->container()
            ->get(ManifestBuilder::class);
        static::assertInstanceOf(ManifestBuilder::class, $builder);

        return $builder;
    }

    private function eventDispatcher(): EventDispatcherInterface
    {
        $dispatcher = $this->container()
            ->get('event_dispatcher');
        static::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        return $dispatcher;
    }

    private function container(): ContainerInterface
    {
        static::assertInstanceOf(LocalizedManifestKernel::class, $this->kernel);
        $container = $this->kernel->getContainer()
            ->get('test.service_container');
        static::assertInstanceOf(ContainerInterface::class, $container);

        return $container;
    }
}
