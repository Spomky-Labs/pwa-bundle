<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle;

use function extension_loaded;
use function in_array;
use function is_array;
use function is_string;
use SpomkyLabs\PwaBundle\CompilerPass\LoggerCompilerPass;
use SpomkyLabs\PwaBundle\CompilerPass\PreloadUrlCompilerPass;
use SpomkyLabs\PwaBundle\Dto\LocalizationStrategy;
use SpomkyLabs\PwaBundle\EventListener\EarlyHintsListener;
use SpomkyLabs\PwaBundle\EventListener\PwaDevServerListener;
use SpomkyLabs\PwaBundle\EventListener\ResourceHintsListener;
use SpomkyLabs\PwaBundle\ImageProcessor\GDImageProcessor;
use SpomkyLabs\PwaBundle\ImageProcessor\ImageProcessorInterface;
use SpomkyLabs\PwaBundle\ImageProcessor\ImagickImageProcessor;
use function sprintf;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

final class SpomkyLabsPwaBundle extends AbstractBundle
{
    /**
     * The built-in image processors are only registered when the PHP extension they
     * are built on is loaded (see Resources/config/services.php).
     *
     * @var array<string, string>
     */
    private const IMAGE_PROCESSOR_EXTENSIONS = [
        'pwa.image_processor.imagick' => 'imagick',
        ImagickImageProcessor::class => 'imagick',
        'pwa.image_processor.gd' => 'gd',
        GDImageProcessor::class => 'gd',
    ];

    public const DEFAULT_TRANSLATION_DOMAIN = 'pwa';

    protected string $extensionAlias = 'pwa';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->import('Resources/config/definition/*.php');
    }

    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new PreloadUrlCompilerPass());
        $container->addCompilerPass(
            new LoggerCompilerPass(),
            PassConfig::TYPE_BEFORE_OPTIMIZATION,
            LoggerCompilerPass::PRIORITY
        );
    }

    /**
     * @param array<array-key, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->import('Resources/config/services.php');
        $this->registerConfigurationCache($builder);

        /** @var string|null $imageProcessor */
        $imageProcessor = $config['image_processor'];
        if ($imageProcessor !== null) {
            $this->checkImageProcessorRequirements($imageProcessor);
            $builder->setAlias(ImageProcessorInterface::class, $imageProcessor);
        }

        /** @var string|null $assetCompiler */
        $assetCompiler = $config['asset_compiler'];
        if ($assetCompiler !== null) {
            $builder->setParameter('spomky_labs_pwa.asset_compiler', $assetCompiler);
        }

        /** @var string|null $webClient */
        $webClient = $config['web_client'];
        if ($webClient !== null) {
            $builder->setAlias('pwa.web_client', $webClient);
        }

        /** @var string $userAgent */
        $userAgent = $config['user_agent'];
        $builder->setParameter('spomky_labs_pwa.screenshot_user_agent', $userAgent);

        /** @var array{enabled: bool, dest?: string} $serviceWorkerConfig */
        $serviceWorkerConfig = $config['serviceworker'];
        $this->checkDeprecatedHelpers($serviceWorkerConfig);
        /** @var array{enabled: bool, public_url?: string, localization_strategy?: string, locale_directions?: array<string, string>} $manifestConfig */
        $manifestConfig = $config['manifest'];
        if ($serviceWorkerConfig['enabled'] === true) {
            $manifestConfig['serviceworker'] = $serviceWorkerConfig;
        }

        /** @var string|null $logger */
        $logger = $config['logger'];
        if ($logger !== null) {
            $builder->setAlias('spomky_labs_pwa.logger', $logger);
        }

        /** @var string $translationDomain */
        $translationDomain = $config['translation_domain'];
        $builder->setParameter('spomky_labs_pwa.translation_domain', $translationDomain);

        /* Manifest */
        $builder->setParameter('spomky_labs_pwa.manifest.enabled', $manifestConfig['enabled']);
        $builder->setParameter('spomky_labs_pwa.manifest.public_url', $manifestConfig['public_url'] ?? null);
        $builder->setParameter(
            'spomky_labs_pwa.manifest.localization_strategy',
            $manifestConfig['localization_strategy'] ?? LocalizationStrategy::FILES->value
        );
        $builder->setParameter(
            'spomky_labs_pwa.manifest.locale_directions',
            $manifestConfig['locale_directions'] ?? []
        );
        $builder->setParameter('spomky_labs_pwa.manifest.config', $manifestConfig);

        /* Favicons */
        /** @var array<string, mixed> $faviconsConfig */
        $faviconsConfig = $config['favicons'];
        $faviconsConfig = $this->applyManifestBackgroundColor($faviconsConfig, $manifestConfig);
        $builder->setParameter('spomky_labs_pwa.favicons.config', $faviconsConfig);

        /* Startup images */
        /** @var array<string, mixed> $startupImagesConfig */
        $startupImagesConfig = $config['startup_images'] ?? [];
        $builder->setParameter(
            'spomky_labs_pwa.startup_images.config',
            $this->prepareStartupImagesConfig($startupImagesConfig, $faviconsConfig, $manifestConfig)
        );

        /* Service Worker */
        $builder->setParameter('spomky_labs_pwa.sw.enabled', $serviceWorkerConfig['enabled']);
        $builder->setParameter('spomky_labs_pwa.sw.public_url', $serviceWorkerConfig['dest'] ?? null);
        $builder->setParameter('spomky_labs_pwa.sw.config', $serviceWorkerConfig);

        /* Resource Hints */
        /** @var array{enabled: bool} $resourceHintsConfig */
        $resourceHintsConfig = $config['resource_hints'] ?? [
            'enabled' => false,
        ];
        $builder->setParameter('spomky_labs_pwa.resource_hints.config', $resourceHintsConfig);

        /* Early Hints */
        /** @var array{enabled: bool} $earlyHintsConfig */
        $earlyHintsConfig = $config['early_hints'] ?? [
            'enabled' => false,
        ];
        $builder->setParameter('spomky_labs_pwa.early_hints.config', $earlyHintsConfig);

        /* Speculation Rules */
        /** @var array{enabled: bool} $speculationRulesConfig */
        $speculationRulesConfig = $config['speculation_rules'] ?? [
            'enabled' => false,
        ];
        $builder->setParameter('spomky_labs_pwa.speculation_rules.config', $speculationRulesConfig);

        if (! in_array($builder->getParameter('kernel.environment'), ['dev', 'test'], true)) {
            $builder->removeDefinition(PwaDevServerListener::class);
        }

        // Disabled, the hints cost nothing: no listener is instantiated, and the manifest is not built.
        if ($earlyHintsConfig['enabled'] !== true) {
            $builder->removeDefinition(EarlyHintsListener::class);
        }
        if ($resourceHintsConfig['enabled'] !== true) {
            $builder->removeDefinition(ResourceHintsListener::class);
        }
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $this->setAssetMapperPath($builder);
    }

    /**
     * The manifest, favicons and service worker builders keep what they denormalize in a pool derived from
     * cache.system (see Service\ConfigurationCache). It lives in the kernel cache directory, so cache:clear empties it,
     * and "cache:pool:clear spomky_labs_pwa.cache" empties it alone. FrameworkBundle defines cache.system: without it,
     * the builders denormalize their configuration on every request, as before.
     */
    private function registerConfigurationCache(ContainerBuilder $builder): void
    {
        $bundles = $builder->hasParameter('kernel.bundles') ? $builder->getParameter('kernel.bundles') : [];
        if (! is_array($bundles) || ! isset($bundles['FrameworkBundle'])) {
            return;
        }

        $builder->setDefinition(
            'spomky_labs_pwa.cache',
            (new ChildDefinition('cache.system'))
                ->setPublic(false)
                ->addTag('cache.pool')
        );
    }

    /**
     * @param array<string, mixed> $serviceWorkerConfig
     */
    private function checkDeprecatedHelpers(array $serviceWorkerConfig): void
    {
        if (($serviceWorkerConfig['enabled'] ?? false) !== true) {
            return;
        }
        $workbox = $serviceWorkerConfig['workbox'] ?? [];
        if (! is_array($workbox) || ($workbox['enabled'] ?? true) !== true) {
            return;
        }

        if (($workbox['keep_deprecated_helpers'] ?? true) !== false) {
            // Not a deprecated node: leaving the option untouched is precisely what has
            // to be reported, and setDeprecated() only fires when a node is written out.
            trigger_deprecation(
                'spomky-labs/pwa-bundle',
                '1.6.0',
                'The service worker helpers "registerCacheFirst", "registerMessageTask", "registerPushTask", "registerNotificationAction", "registerPeriodicSyncTask", "registerBackgroundFetchTask", "openBackgroundFetchDatabase", "structuredPushNotificationSupport", "simplePushNotificationSupport" and "notifyPeriodicSyncClients" are deprecated and will be removed in 2.0.0. Replace them with plain "self.addEventListener()" calls in your own service worker source, then set "pwa.serviceworker.workbox.keep_deprecated_helpers" to false.'
            );

            return;
        }

        // The background fetch rule calls registerBackgroundFetchTask(), which lives in
        // the deprecated helpers. Emitting one without the other produces a service
        // worker that throws a bare ReferenceError at runtime, so refuse it up front.
        $backgroundFetch = $workbox['background_fetch'] ?? [];
        if (! is_array($backgroundFetch) || ($backgroundFetch['enabled'] ?? false) !== true) {
            return;
        }

        throw new InvalidConfigurationException(
            'The option "pwa.serviceworker.workbox.background_fetch" requires the deprecated service worker helpers, but "pwa.serviceworker.workbox.keep_deprecated_helpers" is set to false. Background fetch is deprecated since 1.6.0 and will be removed in 2.0.0: disable it and handle the "backgroundfetchsuccess" event in your own service worker source.'
        );
    }

    /**
     * Aliasing a built-in processor whose PHP extension is missing would otherwise fail
     * much later, inside AutowirePass, with a bare "You have requested a non-existent
     * service pwa.image_processor.imagick" that points at the container instead of at
     * the missing extension.
     */
    private function checkImageProcessorRequirements(string $imageProcessor): void
    {
        $extension = self::IMAGE_PROCESSOR_EXTENSIONS[$imageProcessor] ?? null;
        if ($extension === null || extension_loaded($extension)) {
            return;
        }

        throw new InvalidConfigurationException(sprintf(
            'The image processor "%s" is configured under "pwa.image_processor" but the "%s" PHP extension is not loaded. Enable it, or select another image processor.',
            $imageProcessor,
            $extension
        ));
    }

    /**
     * The startup images used to be a favicon setting, and they still borrow from it whatever they have
     * not been told: whether to generate them at all, which image to draw, and the colors to draw it on.
     *
     * Enabling the favicons generates them unless told otherwise. That default is deprecated, as about twenty
     * full-screen images are not what an application asks for when it asks for favicons: 2.0.0 only generates
     * them on request. Both keys default to null, so that only an application that set neither is told.
     *
     * @param array<string, mixed> $config
     * @param array<string, mixed> $faviconsConfig
     * @param array<string, mixed> $manifestConfig
     *
     * @return array<string, mixed>
     */
    private function prepareStartupImagesConfig(array $config, array $faviconsConfig, array $manifestConfig): array
    {
        if (($config['enabled'] ?? null) === null) {
            $faviconsEnabled = ($faviconsConfig['enabled'] ?? false) === true;
            $useStartImage = $faviconsConfig['use_start_image'] ?? null;
            if ($faviconsEnabled && $useStartImage === null) {
                trigger_deprecation(
                    'spomky-labs/pwa-bundle',
                    '1.6.0',
                    'The iOS startup images are generated by default when "pwa.favicons" is enabled. This default becomes false in 2.0.0. Set "pwa.startup_images.enabled" explicitly: true to keep generating them, false to stop.'
                );
            }
            $config['enabled'] = $faviconsEnabled && ($useStartImage ?? true) === true;
        }
        /** @var array<string, mixed> $sharedContext */
        $sharedContext = $config['context'] ?? [];
        $config['monochrome'] = $faviconsConfig['monochrome'] ?? false;

        foreach (['default', 'dark'] as $themeName) {
            /** @var array<string, mixed> $theme */
            $theme = $config[$themeName] ?? [];
            $favicon = $faviconsConfig[$themeName] ?? null;
            $favicon = is_array($favicon) ? $favicon : [];

            $theme['src'] ??= $favicon['src'] ?? null;
            if ($theme['src'] === null) {
                // A color scheme nobody described an image for is simply not declined.
                unset($config[$themeName]);
                continue;
            }
            $theme['background_color'] ??= $favicon['background_color'] ?? $manifestConfig['background_color'] ?? null;
            $theme['border_radius'] ??= $favicon['border_radius'] ?? null;
            if (($theme['svg_attr'] ?? []) === []) {
                $theme['svg_attr'] = $favicon['svg_attr'] ?? [];
            }
            /** @var array<string, mixed> $themeContext */
            $themeContext = $theme['context'] ?? [];
            $theme['context'] = [...$sharedContext, ...$themeContext];

            $config[$themeName] = $theme;
        }
        unset($config['context']);

        if (! isset($config['default'])) {
            $config['enabled'] = false;
        }

        return $config;
    }

    /**
     * The favicon themes document their background color as falling back to the manifest one. Without that
     * fallback a generated image is composited on a fully transparent background: an iOS startup image then
     * shows the application logo over whatever the system paints behind it, instead of over the color the
     * application declares.
     *
     * @param array<string, mixed> $faviconsConfig
     * @param array<string, mixed> $manifestConfig
     *
     * @return array<string, mixed>
     */
    private function applyManifestBackgroundColor(array $faviconsConfig, array $manifestConfig): array
    {
        $backgroundColor = $manifestConfig['background_color'] ?? null;
        if (! is_string($backgroundColor)) {
            return $faviconsConfig;
        }

        foreach (['default', 'dark'] as $themeName) {
            $theme = $faviconsConfig[$themeName] ?? null;
            if (! is_array($theme) || ($theme['background_color'] ?? null) !== null) {
                continue;
            }
            $theme['background_color'] = $backgroundColor;
            $faviconsConfig[$themeName] = $theme;
        }

        return $faviconsConfig;
    }

    private function setAssetMapperPath(ContainerBuilder $builder): void
    {
        $path = realpath(__DIR__ . '/../assets/src');
        if ($path === false) {
            return;
        }
        $builder->prependExtensionConfig('framework', [
            'asset_mapper' => [
                'paths' => [
                    $path => '@spomky-labs/pwa-bundle',
                ],
            ],
        ]);
    }
}
