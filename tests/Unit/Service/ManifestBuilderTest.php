<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Tests\Unit\Service;

use function is_string;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SpomkyLabs\PwaBundle\Dto\Asset;
use SpomkyLabs\PwaBundle\Dto\Icon;
use SpomkyLabs\PwaBundle\Dto\Manifest;
use SpomkyLabs\PwaBundle\Dto\ServiceWorker;
use SpomkyLabs\PwaBundle\Dto\Shortcut;
use SpomkyLabs\PwaBundle\Dto\Url;
use SpomkyLabs\PwaBundle\Service\ManifestBuilder;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * The manifest configuration is denormalized once per container, and a container lives for one request: given a
 * pool, a builder reads the Manifest another builder of the same configuration already denormalized there (#548).
 *
 * @internal
 */
final class ManifestBuilderTest extends TestCase
{
    #[Test]
    public function aBuilderGivenAPoolReadsTheManifestABuilderOfAnEarlierRequestDenormalized(): void
    {
        // Given two builders of the same configuration sharing a pool, as two requests do
        $pool = new ArrayAdapter();
        $config = [
            'name' => 'My App',
        ];
        $denormalizer = $this->createMock(DenormalizerInterface::class);
        $denormalizer->expects(static::once())
            ->method('denormalize')
            ->willReturnCallback(self::denormalize(...));
        (new ManifestBuilder($denormalizer, $config, 'pwa', $pool))->create();

        // When the second one builds the manifest
        $manifest = (new ManifestBuilder($denormalizer, $config, 'pwa', $pool))->create();

        // Then it is the manifest of the configuration, members included, without a second denormalization
        static::assertEquals(self::denormalize($config), $manifest);
    }

    #[Test]
    public function aBuilderGivenAPoolDoesNotReadTheManifestOfAnotherConfiguration(): void
    {
        // Given a pool holding the manifest of one configuration
        $pool = new ArrayAdapter();
        $denormalizer = static::createStub(DenormalizerInterface::class);
        $denormalizer->method('denormalize')
            ->willReturnCallback(self::denormalize(...));
        (new ManifestBuilder($denormalizer, [
            'name' => 'First App',
        ], 'pwa', $pool))->create();

        // When a builder of another configuration builds its manifest from the same pool
        $manifest = (new ManifestBuilder($denormalizer, [
            'name' => 'Second App',
        ], 'pwa', $pool))->create();

        // Then it is the manifest of its own configuration
        static::assertSame('Second App', $manifest->name);
    }

    #[Test]
    public function aBuilderWithoutAPoolDenormalizesTheConfigurationAsBefore(): void
    {
        // Given two builders of the same configuration and no pool
        $config = [
            'name' => 'My App',
        ];
        $denormalizer = $this->createMock(DenormalizerInterface::class);
        $denormalizer->expects(static::exactly(2))
            ->method('denormalize')
            ->willReturnCallback(self::denormalize(...));
        (new ManifestBuilder($denormalizer, $config))->create();

        // When the second one builds the manifest
        $manifest = (new ManifestBuilder($denormalizer, $config))->create();

        // Then it denormalized the configuration itself
        static::assertSame('My App', $manifest->name);
    }

    #[Test]
    public function aBuilderGivesTheSameManifestOnEveryCall(): void
    {
        // Given a builder with a pool
        $denormalizer = $this->createMock(DenormalizerInterface::class);
        $denormalizer->expects(static::once())
            ->method('denormalize')
            ->willReturnCallback(self::denormalize(...));
        $builder = new ManifestBuilder($denormalizer, [
            'name' => 'My App',
        ], 'pwa', new ArrayAdapter());
        $first = $builder->create();

        // When it is asked again within the same request
        $second = $builder->create();

        // Then it gives the very same object, which the listeners of that request may have changed
        static::assertSame($first, $second);
    }

    #[Test]
    public function aManifestReadFromThePoolCarriesTheTranslationDomainOfItsBuilder(): void
    {
        // Given a pool holding the manifest a builder of the "pwa" domain denormalized
        $pool = new ArrayAdapter();
        $config = [
            'name' => 'My App',
        ];
        $denormalizer = static::createStub(DenormalizerInterface::class);
        $denormalizer->method('denormalize')
            ->willReturnCallback(self::denormalize(...));
        (new ManifestBuilder($denormalizer, $config, 'pwa', $pool))->create();

        // When a builder of the same configuration and of the "custom" domain builds its manifest
        $manifest = (new ManifestBuilder($denormalizer, $config, 'custom', $pool))->create();

        // Then the manifest and its members are translated in the "custom" domain
        $name = $manifest->getName();
        static::assertInstanceOf(TranslatableMessage::class, $name);
        static::assertSame('custom', $name->getDomain());
        $shortcutName = $manifest->shortcuts[0]->getName();
        static::assertInstanceOf(TranslatableMessage::class, $shortcutName);
        static::assertSame('custom', $shortcutName->getDomain());
    }

    /**
     * Stands for the Serializer: a fresh Manifest, members included, made of the configuration.
     */
    private static function denormalize(mixed $data): Manifest
    {
        static::assertIsArray($data);
        $name = $data['name'] ?? null;
        static::assertTrue($name === null || is_string($name));

        $icon = new Icon();
        $icon->src = Asset::create('pwa/1920x1920.svg');
        $icon->sizeList = [48, 96];

        $shortcut = new Shortcut();
        $shortcut->name = 'Agenda';
        $shortcut->url = Url::create('app_agenda', [
            'view' => 'week',
        ]);
        $shortcut->icons = [$icon];

        $manifest = new Manifest();
        $manifest->enabled = true;
        $manifest->name = $name;
        $manifest->startUrl = Url::create('app_homepage');
        $manifest->icons = [$icon];
        $manifest->shortcuts = [$shortcut];
        $manifest->serviceWorker = new ServiceWorker();

        return $manifest;
    }
}
