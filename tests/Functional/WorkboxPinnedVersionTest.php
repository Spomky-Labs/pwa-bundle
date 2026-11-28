<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LogLevel;
use SpomkyLabs\PwaBundle\Dto\WorkboxConfig;
use SpomkyLabs\PwaBundle\Service\ServiceWorkerBuilder;
use SpomkyLabs\PwaBundle\Service\ServiceWorkerCompiler;
use SpomkyLabs\PwaBundle\SpomkyLabsPwaBundle;
use function sprintf;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\ErrorHandler\BufferingLogger;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

/**
 * Until 1.6.0 the bundle shipped Workbox 7.0.0 and 7.3.0, and the option description asked for "7.0.0" when the
 * files were served from the application. Only 7.4.1 is shipped now. A version pinned with the local files is
 * deprecated, but it shall not prevent the service worker from being compiled: the bundled files are served.
 *
 * @internal
 */
final class WorkboxPinnedVersionTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function pinnedVersions(): iterable
    {
        yield 'the former default, written out' => [[
            'config' => [
                'version' => '7.3.0',
            ],
        ], '7.3.0'];
        yield 'the version once documented for the local files' => [[
            'config' => [
                'version' => '7.0.0',
            ],
        ], '7.0.0'];
        yield 'the flat option of 1.4' => [[
            'version' => '7.0.0',
        ], '7.0.0'];
    }

    #[Test]
    #[DataProvider('pinnedVersions')]
    public function theBundledFilesAreServedWhateverTheVersionPinned(array $workbox, string $pinnedVersion): void
    {
        // Given
        static::bootKernel();
        $logger = new BufferingLogger();
        $compiler = $this->createCompiler($workbox);
        $compiler->setLogger($logger);

        // When
        $files = iterator_to_array($compiler->getFiles());

        // Then
        static::assertArrayHasKey('/workbox/workbox-sw.js', $files);
        static::assertSame(
            file_get_contents(sprintf(
                '%s/../../src/Resources/workbox-v%s/workbox-sw.js',
                __DIR__,
                WorkboxConfig::BUNDLED_VERSION
            )),
            $files['/workbox/workbox-sw.js']->getData()
        );

        $warnings = array_values(array_filter(
            $logger->cleanLogs(),
            static fn (array $log): bool => $log[0] === LogLevel::WARNING
        ));
        static::assertCount(1, $warnings);
        static::assertSame($pinnedVersion, $warnings[0][2]['pinned']);
        static::assertSame(WorkboxConfig::BUNDLED_VERSION, $warnings[0][2]['bundled']);
    }

    #[Test]
    public function theBundledVersionIsServedSilently(): void
    {
        // Given
        static::bootKernel();
        $logger = new BufferingLogger();
        $compiler = $this->createCompiler([]);
        $compiler->setLogger($logger);

        // When
        $files = iterator_to_array($compiler->getFiles());

        // Then
        static::assertArrayHasKey('/workbox/workbox-sw.js', $files);
        static::assertSame(
            [],
            array_filter($logger->cleanLogs(), static fn (array $log): bool => $log[0] === LogLevel::WARNING)
        );
    }

    /**
     * @param array<string, mixed> $workbox
     */
    private function createCompiler(array $workbox): ServiceWorkerCompiler
    {
        $container = static::getContainer();
        $extension = (new SpomkyLabsPwaBundle())->getContainerExtension();
        static::assertNotNull($extension);
        $configuration = $extension->getConfiguration([], new ContainerBuilder());
        static::assertInstanceOf(ConfigurationInterface::class, $configuration);
        /** @var array{serviceworker: array<string, mixed>} $config */
        $config = (new Processor())->processConfiguration($configuration, [[
            'serviceworker' => [
                'enabled' => true,
                'src' => 'sw.js',
                'workbox' => $workbox,
            ],
        ]]);
        $denormalizer = $container->get('serializer');
        static::assertInstanceOf(DenormalizerInterface::class, $denormalizer);
        $assetMapper = $container->get(AssetMapperInterface::class);
        static::assertInstanceOf(AssetMapperInterface::class, $assetMapper);

        return new ServiceWorkerCompiler(
            new ServiceWorkerBuilder($denormalizer, $config['serviceworker']),
            $assetMapper,
            [],
            false
        );
    }
}
