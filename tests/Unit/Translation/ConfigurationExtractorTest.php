<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Tests\Unit\Translation;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SpomkyLabs\PwaBundle\Dto\Asset;
use SpomkyLabs\PwaBundle\Dto\BackgroundFetch;
use SpomkyLabs\PwaBundle\Dto\Icon;
use SpomkyLabs\PwaBundle\Dto\Manifest;
use SpomkyLabs\PwaBundle\Dto\Screenshot;
use SpomkyLabs\PwaBundle\Dto\ServiceWorker;
use SpomkyLabs\PwaBundle\Dto\ShareTarget;
use SpomkyLabs\PwaBundle\Dto\ShareTargetParameters;
use SpomkyLabs\PwaBundle\Dto\Shortcut;
use SpomkyLabs\PwaBundle\Dto\Url;
use SpomkyLabs\PwaBundle\Dto\Widget;
use SpomkyLabs\PwaBundle\Service\ManifestBuilder;
use SpomkyLabs\PwaBundle\Service\ServiceWorkerBuilder;
use SpomkyLabs\PwaBundle\Translation\ConfigurationExtractor;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Translation\MessageCatalogue;

/**
 * @internal
 */
final class ConfigurationExtractorTest extends TestCase
{
    private const MANIFEST_MESSAGES = [
        'app.name',
        'app.short_name',
        'app.description',
        'app.categories.books',
        'app.screenshots.home',
        'app.shortcuts.agenda.name',
        'app.shortcuts.agenda.short_name',
        'app.shortcuts.agenda.description',
        "Today's events",
        'app.widgets.agenda.name',
        'app.widgets.agenda.short_name',
        'app.widgets.agenda.description',
        'app.widgets.agenda.screenshot',
    ];

    #[Test]
    public function everyTranslatableStringOfTheManifestIsAddedToTheBundleDomain(): void
    {
        // Given
        $extractor = $this->createExtractor($this->createManifest());
        $catalogue = new MessageCatalogue('fr');

        // When
        $extractor->extract('src', $catalogue);

        // Then
        static::assertSame(['pwa'], $catalogue->getDomains());
        static::assertEqualsCanonicalizing(self::MANIFEST_MESSAGES, array_keys($catalogue->all('pwa')));
        static::assertSame('app.name', $catalogue->get('app.name', 'pwa'));
    }

    #[Test]
    public function theStringsAreAddedToTheConfiguredDomain(): void
    {
        // Given
        $extractor = $this->createExtractor($this->createManifest(), translationDomain: 'messages');
        $catalogue = new MessageCatalogue('fr');

        // When
        $extractor->extract('src', $catalogue);

        // Then
        static::assertSame(['messages'], $catalogue->getDomains());
        static::assertEqualsCanonicalizing(self::MANIFEST_MESSAGES, array_keys($catalogue->all('messages')));
    }

    #[Test]
    public function thePrefixIsPrependedToTheExtractedMessages(): void
    {
        // Given
        $extractor = $this->createExtractor($this->createManifest());
        $extractor->setPrefix('__');
        $catalogue = new MessageCatalogue('fr');

        // When
        $extractor->extract('src', $catalogue);

        // Then
        static::assertSame('__app.name', $catalogue->get('app.name', 'pwa'));
        static::assertSame("__Today's events", $catalogue->get("Today's events", 'pwa'));
    }

    #[Test]
    public function theMembersTheBundleDoesNotTranslateAreLeftOut(): void
    {
        // Given
        $icon = new Icon();
        $icon->src = Asset::create('pwa/icon.svg');
        // The share target parameters are the names of query parameters, not texts.
        $parameters = new ShareTargetParameters();
        $parameters->title = 'name';
        $parameters->text = 'description';
        $parameters->url = 'link';
        $shareTarget = new ShareTarget();
        $shareTarget->action = Url::create('/share');
        $shareTarget->params = $parameters;
        $shortcut = new Shortcut();
        $shortcut->url = Url::create('/agenda');
        $manifest = new Manifest();
        $manifest->enabled = true;
        $manifest->id = 'app.id';
        $manifest->lang = 'fr';
        $manifest->dir = 'ltr';
        $manifest->display = 'standalone';
        $manifest->startUrl = Url::create('/');
        $manifest->themeColor = 'red';
        $manifest->icons = [$icon];
        $manifest->shareTarget = $shareTarget;
        $manifest->shortcuts = [$shortcut];
        $manifest->widgets = [new Widget()];
        $manifest->description = '';
        $extractor = $this->createExtractor($manifest);
        $catalogue = new MessageCatalogue('fr');

        // When
        $extractor->extract('src', $catalogue);

        // Then
        static::assertSame([], $catalogue->all());
    }

    #[Test]
    public function nothingIsExtractedFromADisabledManifest(): void
    {
        // Given
        $manifest = $this->createManifest();
        $manifest->enabled = false;
        $extractor = $this->createExtractor($manifest);
        $catalogue = new MessageCatalogue('fr');

        // When
        $extractor->extract('src', $catalogue);

        // Then
        static::assertSame([], $catalogue->all());
    }

    #[Test]
    public function theBackgroundFetchMessagesAreAdded(): void
    {
        // Given
        $backgroundFetch = new BackgroundFetch();
        $backgroundFetch->enabled = true;
        $backgroundFetch->successMessage = 'app.background_fetch.success';
        $backgroundFetch->failureMessage = 'app.background_fetch.failure';
        $extractor = $this->createExtractor(
            new Manifest(),
            $this->createServiceWorker($backgroundFetch),
            translationDomain: 'app'
        );
        $catalogue = new MessageCatalogue('fr');

        // When
        $extractor->extract('src', $catalogue);

        // Then
        static::assertEqualsCanonicalizing(
            ['app.background_fetch.success', 'app.background_fetch.failure'],
            array_keys($catalogue->all('app'))
        );
    }

    #[Test]
    public function theDefaultBackgroundFetchMessagesAreAddedAsTheyAreTranslatedToo(): void
    {
        // Given
        $backgroundFetch = new BackgroundFetch();
        $backgroundFetch->enabled = true;
        $extractor = $this->createExtractor(new Manifest(), $this->createServiceWorker($backgroundFetch));
        $catalogue = new MessageCatalogue('fr');

        // When
        $extractor->extract('src', $catalogue);

        // Then
        static::assertEqualsCanonicalizing(['{title} ✅', '{title} ❌'], array_keys($catalogue->all('pwa')));
    }

    /**
     * @return iterable<string, array{ServiceWorker}>
     */
    public static function serviceWorkersWithoutBackgroundFetch(): iterable
    {
        $backgroundFetch = new BackgroundFetch();
        $backgroundFetch->enabled = true;
        $backgroundFetch->successMessage = 'app.background_fetch.success';

        $serviceWorker = self::createServiceWorker($backgroundFetch);
        $serviceWorker->enabled = false;
        yield 'service worker disabled' => [$serviceWorker];

        $serviceWorker = self::createServiceWorker($backgroundFetch);
        $serviceWorker->workbox->enabled = false;
        yield 'Workbox disabled' => [$serviceWorker];

        $serviceWorker = self::createServiceWorker(null);
        yield 'background fetch not configured' => [$serviceWorker];

        $disabled = clone $backgroundFetch;
        $disabled->enabled = false;
        yield 'background fetch disabled' => [self::createServiceWorker($disabled)];
    }

    #[Test]
    #[DataProvider('serviceWorkersWithoutBackgroundFetch')]
    public function theBackgroundFetchMessagesAreLeftOutWhenTheRuleDoesNotRun(ServiceWorker $serviceWorker): void
    {
        // Given
        $extractor = $this->createExtractor(new Manifest(), $serviceWorker);
        $catalogue = new MessageCatalogue('fr');

        // When
        $extractor->extract('src', $catalogue);

        // Then
        static::assertSame([], $catalogue->all());
    }

    /**
     * debug:translation and translation:extract call the extractors once per scanned directory, all of them
     * filling the same catalogue. The configuration belongs to none of them.
     */
    #[Test]
    public function theStringsAreAddedOncePerCatalogueWhateverTheScannedPaths(): void
    {
        // Given
        $extractor = $this->createExtractor($this->createManifest());
        $catalogue = new MessageCatalogue('fr');
        $anotherCatalogue = new MessageCatalogue('de');

        // When
        $extractor->extract('/a/directory/that/does/not/exist', $catalogue);
        $catalogue->set('app.name', 'Filled by another extractor', 'pwa');
        $extractor->extract(['templates/base.html.twig', 'templates/home.html.twig'], $catalogue);
        $extractor->extract([], $anotherCatalogue);

        // Then
        static::assertCount(13, $catalogue->all('pwa'));
        static::assertSame('Filled by another extractor', $catalogue->get('app.name', 'pwa'));
        static::assertEqualsCanonicalizing(self::MANIFEST_MESSAGES, array_keys($anotherCatalogue->all('pwa')));
    }

    private function createManifest(): Manifest
    {
        $screenshot = new Screenshot();
        $screenshot->src = Asset::create('pwa/screenshots/home.png');
        $screenshot->label = 'app.screenshots.home';
        $agenda = new Shortcut();
        $agenda->name = 'app.shortcuts.agenda.name';
        $agenda->shortName = 'app.shortcuts.agenda.short_name';
        $agenda->description = 'app.shortcuts.agenda.description';
        $agenda->url = Url::create('/agenda');
        $today = new Shortcut();
        $today->name = "Today's events";
        $today->url = Url::create('/agenda/today');
        $widgetScreenshot = new Screenshot();
        $widgetScreenshot->src = Asset::create('pwa/screenshots/widget.png');
        $widgetScreenshot->label = 'app.widgets.agenda.screenshot';
        $widget = new Widget();
        $widget->name = 'app.widgets.agenda.name';
        $widget->shortName = 'app.widgets.agenda.short_name';
        $widget->description = 'app.widgets.agenda.description';
        $widget->screenshots = [$widgetScreenshot];
        $parameters = new ShareTargetParameters();
        $parameters->title = 'title';
        $parameters->text = 'text';
        $parameters->url = 'link';
        $shareTarget = new ShareTarget();
        $shareTarget->action = Url::create('/share');
        $shareTarget->params = $parameters;

        $manifest = new Manifest();
        $manifest->enabled = true;
        $manifest->name = 'app.name';
        $manifest->shortName = 'app.short_name';
        $manifest->description = 'app.description';
        $manifest->categories = ['app.categories.books'];
        $manifest->lang = 'fr';
        $manifest->startUrl = Url::create('/');
        $manifest->screenshots = [$screenshot];
        // The same string twice is a single message.
        $manifest->shortcuts = [$agenda, $today, clone $today];
        $manifest->widgets = [$widget];
        $manifest->shareTarget = $shareTarget;

        return $manifest;
    }

    private static function createServiceWorker(null|BackgroundFetch $backgroundFetch): ServiceWorker
    {
        $serviceWorker = new ServiceWorker();
        $serviceWorker->enabled = true;
        $serviceWorker->workbox->enabled = true;
        $serviceWorker->workbox->backgroundFetch = $backgroundFetch;

        return $serviceWorker;
    }

    private function createExtractor(
        Manifest $manifest,
        ServiceWorker $serviceWorker = new ServiceWorker(),
        string $translationDomain = 'pwa',
    ): ConfigurationExtractor {
        $manifestDenormalizer = static::createStub(DenormalizerInterface::class);
        $manifestDenormalizer
            ->method('denormalize')
            ->willReturn($manifest);
        $serviceWorkerDenormalizer = static::createStub(DenormalizerInterface::class);
        $serviceWorkerDenormalizer
            ->method('denormalize')
            ->willReturn($serviceWorker);

        return new ConfigurationExtractor(
            new ManifestBuilder($manifestDenormalizer, [], $translationDomain),
            new ServiceWorkerBuilder($serviceWorkerDenormalizer, []),
            $translationDomain
        );
    }
}
