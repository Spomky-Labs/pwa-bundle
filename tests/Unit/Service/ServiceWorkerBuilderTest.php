<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Tests\Unit\Service;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SpomkyLabs\PwaBundle\Dto\Asset;
use SpomkyLabs\PwaBundle\Dto\ResourceCache;
use SpomkyLabs\PwaBundle\Dto\ServiceWorker;
use SpomkyLabs\PwaBundle\Dto\Url;
use SpomkyLabs\PwaBundle\Service\ServiceWorkerBuilder;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

/**
 * The service worker configuration is denormalized once per container, and a container lives for one request: given
 * a pool, a builder reads the ServiceWorker another builder of the same configuration already denormalized there
 * (#548).
 *
 * @internal
 */
final class ServiceWorkerBuilderTest extends TestCase
{
    #[Test]
    public function aBuilderGivenAPoolReadsTheServiceWorkerABuilderOfAnEarlierRequestDenormalized(): void
    {
        // Given two builders of the same configuration sharing a pool, as two requests do
        $pool = new ArrayAdapter();
        $config = [
            'dest' => '/sw.js',
        ];
        $denormalizer = $this->createMock(DenormalizerInterface::class);
        $denormalizer->expects(static::once())
            ->method('denormalize')
            ->willReturnCallback(self::denormalize(...));
        (new ServiceWorkerBuilder($denormalizer, $config, $pool))->create();

        // When the second one builds the service worker
        $serviceWorker = (new ServiceWorkerBuilder($denormalizer, $config, $pool))->create();

        // Then it is the service worker of the configuration, without a second denormalization
        static::assertSame('/sw.js', $serviceWorker->dest);
        static::assertCount(1, $serviceWorker->workbox->resourceCaches);
        static::assertSame('/offline', $serviceWorker->offlineFallback->pageFallback?->path);
    }

    #[Test]
    public function aBuilderGivenAPoolDoesNotReadTheServiceWorkerOfAnotherConfiguration(): void
    {
        // Given a pool holding the service worker of one configuration
        $pool = new ArrayAdapter();
        $denormalizer = static::createStub(DenormalizerInterface::class);
        $denormalizer->method('denormalize')
            ->willReturnCallback(self::denormalize(...));
        (new ServiceWorkerBuilder($denormalizer, [
            'dest' => '/first-sw.js',
        ], $pool))->create();

        // When a builder of another configuration builds its service worker from the same pool
        $serviceWorker = (new ServiceWorkerBuilder($denormalizer, [
            'dest' => '/second-sw.js',
        ], $pool))->create();

        // Then it is the service worker of its own configuration
        static::assertSame('/second-sw.js', $serviceWorker->dest);
    }

    #[Test]
    public function theDeprecatedWorkboxOfflineFallbackIsTheSameObjectOnAServiceWorkerReadFromThePool(): void
    {
        // Given a pool holding the service worker a builder of an earlier request denormalized
        $pool = new ArrayAdapter();
        $denormalizer = static::createStub(DenormalizerInterface::class);
        $denormalizer->method('denormalize')
            ->willReturnCallback(self::denormalize(...));
        (new ServiceWorkerBuilder($denormalizer, [], $pool))->create();

        // When a builder of the same configuration builds the service worker
        $serviceWorker = (new ServiceWorkerBuilder($denormalizer, [], $pool))->create();

        // Then the deprecated "workbox" property still holds the offline fallbacks the service worker is built from
        static::assertSame($serviceWorker->offlineFallback, $serviceWorker->workbox->offlineFallback);
    }

    #[Test]
    public function aBuilderWithoutAPoolDenormalizesTheConfigurationAsBefore(): void
    {
        // Given two builders of the same configuration and no pool
        $denormalizer = $this->createMock(DenormalizerInterface::class);
        $denormalizer->expects(static::exactly(2))
            ->method('denormalize')
            ->willReturnCallback(self::denormalize(...));
        (new ServiceWorkerBuilder($denormalizer, []))->create();

        // When the second one builds the service worker
        $serviceWorker = (new ServiceWorkerBuilder($denormalizer, []))->create();

        // Then it denormalized the configuration itself
        static::assertTrue($serviceWorker->enabled);
    }

    #[Test]
    public function aBuilderGivesTheSameServiceWorkerOnEveryCall(): void
    {
        // Given a builder with a pool
        $denormalizer = $this->createMock(DenormalizerInterface::class);
        $denormalizer->expects(static::once())
            ->method('denormalize')
            ->willReturnCallback(self::denormalize(...));
        $builder = new ServiceWorkerBuilder($denormalizer, [], new ArrayAdapter());
        $first = $builder->create();

        // When it is asked again within the same request
        $second = $builder->create();

        // Then it gives the very same object
        static::assertSame($first, $second);
    }

    /**
     * Stands for the Serializer: a fresh ServiceWorker made of the configuration.
     */
    private static function denormalize(mixed $data): ServiceWorker
    {
        static::assertIsArray($data);
        $dest = $data['dest'] ?? '/sw.js';
        static::assertIsString($dest);

        $resourceCache = new ResourceCache();
        $resourceCache->matchCallback = 'navigate';
        $resourceCache->cacheName = 'pages';

        $serviceWorker = new ServiceWorker();
        $serviceWorker->enabled = true;
        $serviceWorker->src = Asset::create('sw.js');
        $serviceWorker->dest = $dest;
        $serviceWorker->offlineFallback->pageFallback = Url::create('/offline');
        $serviceWorker->workbox->enabled = true;
        $serviceWorker->workbox->resourceCaches = [$resourceCache];

        return $serviceWorker;
    }
}
