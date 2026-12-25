<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Tests\Unit\Service;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SpomkyLabs\PwaBundle\Dto\Asset;
use SpomkyLabs\PwaBundle\Dto\Favicons;
use SpomkyLabs\PwaBundle\Dto\ServiceWorker;
use SpomkyLabs\PwaBundle\Dto\Theme;
use SpomkyLabs\PwaBundle\Service\FaviconsBuilder;
use SpomkyLabs\PwaBundle\Service\ServiceWorkerBuilder;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

/**
 * The favicons configuration is denormalized once per container, and a container lives for one request: given a
 * pool, a builder reads the Favicons another builder of the same configuration already denormalized there (#548).
 *
 * @internal
 */
final class FaviconsBuilderTest extends TestCase
{
    #[Test]
    public function aBuilderGivenAPoolReadsTheFaviconsABuilderOfAnEarlierRequestDenormalized(): void
    {
        // Given two builders of the same configuration sharing a pool, as two requests do
        $pool = new ArrayAdapter();
        $config = [
            'src' => 'pwa/1920x1920.svg',
        ];
        $denormalizer = $this->createMock(DenormalizerInterface::class);
        $denormalizer->expects(static::once())
            ->method('denormalize')
            ->willReturnCallback(self::denormalize(...));
        (new FaviconsBuilder($denormalizer, $config, $pool))->create();

        // When the second one builds the favicons
        $favicons = (new FaviconsBuilder($denormalizer, $config, $pool))->create();

        // Then they are the favicons of the configuration, without a second denormalization
        static::assertEquals(self::denormalize($config), $favicons);
    }

    #[Test]
    public function aBuilderGivenAPoolDoesNotReadTheFaviconsOfAnotherConfiguration(): void
    {
        // Given a pool holding the favicons of one configuration
        $pool = new ArrayAdapter();
        $denormalizer = static::createStub(DenormalizerInterface::class);
        $denormalizer->method('denormalize')
            ->willReturnCallback(self::denormalize(...));
        (new FaviconsBuilder($denormalizer, [
            'src' => 'pwa/first.svg',
        ], $pool))->create();

        // When a builder of another configuration builds its favicons from the same pool
        $favicons = (new FaviconsBuilder($denormalizer, [
            'src' => 'pwa/second.svg',
        ], $pool))->create();

        // Then they are the favicons of its own configuration
        static::assertSame('pwa/second.svg', $favicons->default->src->src);
    }

    #[Test]
    public function aServiceWorkerBuilderOfTheSameConfigurationDoesNotTakeTheEntryOfTheFavicons(): void
    {
        // Given a pool shared by a favicons builder and a service worker builder of the same configuration
        $pool = new ArrayAdapter();
        $faviconsDenormalizer = $this->createMock(DenormalizerInterface::class);
        $faviconsDenormalizer->expects(static::once())
            ->method('denormalize')
            ->willReturnCallback(self::denormalize(...));
        $serviceWorkerDenormalizer = static::createStub(DenormalizerInterface::class);
        $serviceWorkerDenormalizer->method('denormalize')
            ->willReturnCallback(static fn (): ServiceWorker => new ServiceWorker());
        (new FaviconsBuilder($faviconsDenormalizer, [], $pool))->create();
        (new ServiceWorkerBuilder($serviceWorkerDenormalizer, [], $pool))->create();

        // When a favicons builder of a later request builds the favicons
        $favicons = (new FaviconsBuilder($faviconsDenormalizer, [], $pool))->create();

        // Then it still reads them from the pool
        static::assertTrue($favicons->enabled);
    }

    #[Test]
    public function aBuilderWithoutAPoolDenormalizesTheConfigurationAsBefore(): void
    {
        // Given two builders of the same configuration and no pool
        $denormalizer = $this->createMock(DenormalizerInterface::class);
        $denormalizer->expects(static::exactly(2))
            ->method('denormalize')
            ->willReturnCallback(self::denormalize(...));
        (new FaviconsBuilder($denormalizer, []))->create();

        // When the second one builds the favicons
        $favicons = (new FaviconsBuilder($denormalizer, []))->create();

        // Then it denormalized the configuration itself
        static::assertTrue($favicons->enabled);
    }

    #[Test]
    public function aBuilderGivesTheSameFaviconsOnEveryCall(): void
    {
        // Given a builder with a pool
        $denormalizer = $this->createMock(DenormalizerInterface::class);
        $denormalizer->expects(static::once())
            ->method('denormalize')
            ->willReturnCallback(self::denormalize(...));
        $builder = new FaviconsBuilder($denormalizer, [], new ArrayAdapter());
        $first = $builder->create();

        // When it is asked again within the same request
        $second = $builder->create();

        // Then it gives the very same object
        static::assertSame($first, $second);
    }

    /**
     * Stands for the Serializer: fresh Favicons made of the configuration.
     */
    private static function denormalize(mixed $data): Favicons
    {
        static::assertIsArray($data);
        $src = $data['src'] ?? 'pwa/1920x1920.svg';
        static::assertIsString($src);

        $theme = new Theme();
        $theme->src = Asset::create($src);
        $theme->backgroundColor = '#ffffff';

        $favicons = new Favicons();
        $favicons->enabled = true;
        $favicons->default = $theme;
        $favicons->tileColor = '#1f2937';

        return $favicons;
    }
}
