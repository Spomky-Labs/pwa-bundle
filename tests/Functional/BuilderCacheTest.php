<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SpomkyLabs\PwaBundle\Dto\Favicons;
use SpomkyLabs\PwaBundle\Dto\Manifest;
use SpomkyLabs\PwaBundle\Dto\ServiceWorker;
use SpomkyLabs\PwaBundle\Service\FaviconsBuilder;
use SpomkyLabs\PwaBundle\Service\ManifestBuilder;
use SpomkyLabs\PwaBundle\Service\ServiceWorkerBuilder;
use SpomkyLabs\PwaBundle\Tests\BuilderCacheKernel;
use SpomkyLabs\PwaBundle\Tests\StaticCountingDenormalizer;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\CacheClearer\Psr6CacheClearer;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

/**
 * A container lives for one request. The manifest, favicons and service worker configurations only change when the
 * container is rebuilt, so the objects they are denormalized to are kept in a pool derived from cache.system, from one
 * container to the next (#548).
 *
 * @internal
 */
final class BuilderCacheTest extends TestCase
{
    private null|BuilderCacheKernel $kernel = null;

    protected function setUp(): void
    {
        parent::setUp();
        StaticCountingDenormalizer::reset();
    }

    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        $this->kernel = null;
        StaticCountingDenormalizer::reset();
        parent::tearDown();
    }

    #[Test]
    public function aNewContainerReadsTheObjectsAnEarlierContainerDenormalized(): void
    {
        // Given a container that built the manifest, the favicons and the service worker, as a request does
        $this->kernel = new BuilderCacheKernel();
        $this->kernel->boot();
        $this->build($this->container());

        // When the container of the next request builds them
        $this->kernel->shutdown();
        $this->kernel->boot();
        $container = $this->container();
        [$manifest, $favicons, $serviceWorker] = $this->build($container);

        // Then no configuration was denormalized by both containers
        static::assertLessThanOrEqual(
            1,
            StaticCountingDenormalizer::count(Manifest::class),
            'The manifest configuration is denormalized by every container.'
        );
        static::assertLessThanOrEqual(
            1,
            StaticCountingDenormalizer::count(Favicons::class),
            'The favicons configuration is denormalized by every container.'
        );
        static::assertLessThanOrEqual(
            1,
            StaticCountingDenormalizer::count(ServiceWorker::class),
            'The service worker configuration is denormalized by every container.'
        );
        // And the objects read from the pool are those the configuration denormalizes to
        $denormalizer = $container->get('serializer');
        static::assertInstanceOf(DenormalizerInterface::class, $denormalizer);
        $translationDomain = $container->getParameter('spomky_labs_pwa.translation_domain');
        static::assertIsString($translationDomain);
        static::assertEquals(
            (new ManifestBuilder(
                $denormalizer,
                $this->config($container, 'spomky_labs_pwa.manifest.config'),
                $translationDomain
            ))->create(),
            $manifest
        );
        static::assertEquals(
            (new FaviconsBuilder($denormalizer, $this->config($container, 'spomky_labs_pwa.favicons.config')))->create(),
            $favicons
        );
        static::assertEquals(
            (new ServiceWorkerBuilder($denormalizer, $this->config($container, 'spomky_labs_pwa.sw.config')))->create(),
            $serviceWorker
        );
    }

    #[Test]
    public function thePoolIsASystemPoolThatCanBeClearedOnItsOwn(): void
    {
        // Given the container
        $this->kernel = new BuilderCacheKernel();
        $this->kernel->boot();
        $container = $this->container();

        // When the cache clearers are read
        $systemClearer = $container->get('cache.system_clearer');
        $globalClearer = $container->get('cache.global_clearer');

        // Then the pool goes with the system pools, and "cache:pool:clear spomky_labs_pwa.cache" empties it
        static::assertInstanceOf(Psr6CacheClearer::class, $systemClearer);
        static::assertTrue($systemClearer->hasPool('spomky_labs_pwa.cache'));
        static::assertInstanceOf(Psr6CacheClearer::class, $globalClearer);
        static::assertTrue($globalClearer->hasPool('spomky_labs_pwa.cache'));
    }

    /**
     * @return array{Manifest, Favicons, ServiceWorker}
     */
    private function build(ContainerInterface $container): array
    {
        $manifestBuilder = $container->get(ManifestBuilder::class);
        static::assertInstanceOf(ManifestBuilder::class, $manifestBuilder);
        $faviconsBuilder = $container->get(FaviconsBuilder::class);
        static::assertInstanceOf(FaviconsBuilder::class, $faviconsBuilder);
        $serviceWorkerBuilder = $container->get(ServiceWorkerBuilder::class);
        static::assertInstanceOf(ServiceWorkerBuilder::class, $serviceWorkerBuilder);

        return [$manifestBuilder->create(), $faviconsBuilder->create(), $serviceWorkerBuilder->create()];
    }

    /**
     * @return array<string, mixed>
     */
    private function config(ContainerInterface $container, string $name): array
    {
        $config = $container->getParameter($name);
        static::assertIsArray($config);
        foreach (array_keys($config) as $key) {
            static::assertIsString($key);
        }

        /** @var array<string, mixed> $config */
        return $config;
    }

    private function container(): ContainerInterface
    {
        static::assertNotNull($this->kernel);
        $container = $this->kernel->getContainer()
            ->get('test.service_container');
        static::assertInstanceOf(ContainerInterface::class, $container);

        return $container;
    }
}
