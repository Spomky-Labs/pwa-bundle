<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Translation;

use function array_values;
use SpomkyLabs\PwaBundle\Dto\Manifest;
use SpomkyLabs\PwaBundle\Dto\ServiceWorker;
use SpomkyLabs\PwaBundle\Service\ManifestBuilder;
use SpomkyLabs\PwaBundle\Service\ServiceWorkerBuilder;
use SpomkyLabs\PwaBundle\SpomkyLabsPwaBundle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Translation\Extractor\ExtractorInterface;
use Symfony\Component\Translation\MessageCatalogue;
use WeakMap;

/**
 * Hands the translatable strings of the PWA configuration over to `debug:translation` and `translation:extract`.
 *
 * These strings live in the bundle configuration, which neither the PHP nor the Twig extractor reads: their
 * translations were reported as unused, and they never made it to the catalogues.
 *
 * The commands call every extractor once per scanned directory, all of them filling the same catalogue. The
 * configuration belongs to no directory, so its strings are added to a catalogue on the first call, whatever the
 * directory is, and left alone on the following ones.
 */
final class ConfigurationExtractor implements ExtractorInterface
{
    /**
     * The texts the background fetch rule notifies when none is configured, translated like configured ones.
     */
    private const DEFAULT_BACKGROUND_FETCH_SUCCESS_MESSAGE = '{title} ✅';

    private const DEFAULT_BACKGROUND_FETCH_FAILURE_MESSAGE = '{title} ❌';

    private string $prefix = '';

    /**
     * @var WeakMap<MessageCatalogue, true>
     */
    private WeakMap $filledCatalogues;

    public function __construct(
        private readonly ManifestBuilder $manifestBuilder,
        private readonly ServiceWorkerBuilder $serviceWorkerBuilder,
        #[Autowire(param: 'spomky_labs_pwa.translation_domain')]
        private readonly string $translationDomain = SpomkyLabsPwaBundle::DEFAULT_TRANSLATION_DOMAIN,
    ) {
        $this->filledCatalogues = new WeakMap();
    }

    public function extract(string|iterable $resource, MessageCatalogue $catalogue): void
    {
        if (isset($this->filledCatalogues[$catalogue])) {
            return;
        }
        $this->filledCatalogues[$catalogue] = true;

        foreach ($this->getMessages() as $message) {
            $catalogue->set($message, $this->prefix . $message, $this->translationDomain);
        }
    }

    public function setPrefix(string $prefix): void
    {
        $this->prefix = $prefix;
    }

    /**
     * @return iterable<string>
     */
    private function getMessages(): iterable
    {
        $candidates = [
            ...$this->getManifestMessages($this->manifestBuilder->create()),
            ...$this->getBackgroundFetchMessages($this->serviceWorkerBuilder->create()),
        ];
        foreach ($candidates as $message) {
            // An absent or empty member is left out of the compiled files: there is nothing to translate.
            if ($message !== null && $message !== '') {
                yield $message;
            }
        }
    }

    /**
     * The texts of the manifest, which its serialization translates. The `*_localized` members are built from the
     * same strings, translated in each enabled locale. The share target parameters are left out: they name query
     * parameters, and a translation, or the prefix translation:extract fills a missing one with, would rename them.
     *
     * @return list<null|string>
     */
    private function getManifestMessages(Manifest $manifest): array
    {
        if ($manifest->enabled === false) {
            return [];
        }

        $messages = [
            $manifest->name,
            $manifest->shortName,
            $manifest->description,
            ...array_values($manifest->categories),
        ];
        foreach ($manifest->screenshots as $screenshot) {
            $messages[] = $screenshot->label;
        }
        foreach ($manifest->shortcuts as $shortcut) {
            $messages[] = $shortcut->name;
            $messages[] = $shortcut->shortName;
            $messages[] = $shortcut->description;
        }
        foreach ($manifest->widgets as $widget) {
            $messages[] = $widget->name;
            $messages[] = $widget->shortName;
            $messages[] = $widget->description;
            foreach ($widget->screenshots as $screenshot) {
                $messages[] = $screenshot->label;
            }
        }
        return $messages;
    }

    /**
     * The notification texts of the background fetch rule, which only runs in a service worker built on Workbox.
     * The rule is deprecated and goes away in 2.0.0, along with this method; until then, it translates them.
     *
     * @return list<string>
     */
    private function getBackgroundFetchMessages(ServiceWorker $serviceWorker): array
    {
        if (! $serviceWorker->enabled || ! $serviceWorker->workbox->enabled) {
            return [];
        }
        // @phpstan-ignore property.deprecated
        $backgroundFetch = $serviceWorker->workbox->backgroundFetch;
        // @phpstan-ignore property.deprecatedClass
        if ($backgroundFetch === null || ! $backgroundFetch->enabled) {
            return [];
        }

        return [
            // @phpstan-ignore property.deprecatedClass
            $backgroundFetch->successMessage ?? self::DEFAULT_BACKGROUND_FETCH_SUCCESS_MESSAGE,
            // @phpstan-ignore property.deprecatedClass
            $backgroundFetch->failureMessage ?? self::DEFAULT_BACKGROUND_FETCH_FAILURE_MESSAGE,
        ];
    }
}
