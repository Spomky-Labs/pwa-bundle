<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Tests\Functional;

use const E_USER_DEPRECATED;
use function get_object_vars;
use function hash;
use const JSON_THROW_ON_ERROR;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SpomkyLabs\PwaBundle\ImageProcessor\Configuration;
use SpomkyLabs\PwaBundle\ImageProcessor\ImageProcessorInterface;
use SpomkyLabs\PwaBundle\Service\BasePathResolver;
use SpomkyLabs\PwaBundle\Service\ManifestBuilder;
use SpomkyLabs\PwaBundle\Service\SourceImageResolver;
use SpomkyLabs\PwaBundle\Service\StartupImagesBuilder;
use SpomkyLabs\PwaBundle\Service\StartupImagesCompiler;
use SpomkyLabs\PwaBundle\SpomkyLabsPwaBundle;
use SpomkyLabs\PwaBundle\StartupImage\DeviceCatalog;
use SpomkyLabs\PwaBundle\StartupImage\IconStartupImageRenderer;
use SpomkyLabs\PwaBundle\StartupImage\TemplateStartupImageRenderer;
use function sprintf;
use stdClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

/**
 * A startup image takes no image scale. Without a template, the image is drawn at a share of the screen
 * computed from its diagonal: a logo at a third of an iPad screen reads as a poster, the same share of an
 * iPhone SE screen reads as an icon. A template sizes its own content.
 *
 * The compiled images are pinned here, from the configuration down to what the image processor is asked
 * for: every URL, every tag, and the configuration handed to the processor for every image. An image scale
 * set on the favicons, which the startup images borrow everything else from, changes none of it.
 *
 * The digests were recorded while the startup image themes still accepted an "image_scale" of their own,
 * which reached StartupImageTheme and was then discarded: the same digests with and without it.
 */
final class StartupImageScaleTest extends KernelTestCase
{
    /**
     * The 42 images of the light color scheme.
     */
    private const LIGHT = '481eda285a1c2fde9cdd019f85e3c8aa4a8b6ba23fc4308bbb85441fd6fcf1b2';

    /**
     * The 84 images of the light and dark color schemes.
     */
    private const LIGHT_AND_DARK = '34afbdc715cf06e5c347192f632dbf2bafb67e5e9bf74fdbc1af5a13e13c2804';

    private const FAVICON = [
        'src' => 'pwa/1920x1920.svg',
        'background_color' => '#00bc7d',
        'border_radius' => 10,
    ];

    private const DARK_FAVICON = [
        'src' => 'pwa/screenshots/600x400.svg',
        'background_color' => '#000000',
    ];

    /**
     * @param array<string, mixed> $favicons
     */
    #[Test]
    #[DataProvider('configurations')]
    public function theImageScaleLeavesTheStartupImagesUntouched(array $favicons, string $expected): void
    {
        $images = $this->compile([
            'favicons' => [
                'enabled' => true,
                ...$favicons,
            ],
            'startup_images' => [
                'enabled' => true,
            ],
        ]);

        static::assertSame($expected, hash('sha256', implode('', $images)));
    }

    #[Test]
    #[DataProvider('colorSchemes')]
    public function aStartupImageThemeTakesNoImageScale(string $colorScheme): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage(
            sprintf('Unrecognized option "image_scale" under "pwa.startup_images.%s"', $colorScheme)
        );

        $this->compile([
            'favicons' => [
                'enabled' => true,
                'default' => self::FAVICON,
                'dark' => self::DARK_FAVICON,
            ],
            'startup_images' => [
                'enabled' => true,
                $colorScheme => [
                    'image_scale' => 80,
                ],
            ],
        ]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function colorSchemes(): iterable
    {
        yield 'default' => ['default'];
        yield 'dark' => ['dark'];
    }

    /**
     * What the digests above stand for, on the first image of the catalog: the 13-inch iPad Pro (M4)
     * in portrait. The scale is the one computed from its diagonal, the border radius the one of the favicon.
     */
    #[Test]
    public function theScaleOfAStartupImageIsComputedFromTheScreen(): void
    {
        $images = $this->compile([
            'favicons' => [
                'enabled' => true,
                'default' => [
                    ...self::FAVICON,
                    'image_scale' => 50,
                ],
            ],
            'startup_images' => [
                'enabled' => true,
            ],
        ]);

        static::assertSame(
            '/pwa/start-image-2064x2752-3cf013f15daf0006de5ae24c0a35a4a3.png <link rel="apple-touch-startup-image" sizes="2064x2752" type="image/png" href="/pwa/start-image-2064x2752-3cf013f15daf0006de5ae24c0a35a4a3.png" media="(device-width: 1032px) and (device-height: 1376px) and (-webkit-device-pixel-ratio: 2) and (orientation: portrait)"> {"width":2064,"height":2752,"format":"png","backgroundColor":"#00bc7d","borderRadius":10,"imageScale":31,"monochrome":false,"svgAttributes":[]}' . "\n",
            $images[0]
        );
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function configurations(): iterable
    {
        yield 'light, no scale' => [[
            'default' => self::FAVICON,
        ], self::LIGHT];
        yield 'light, favicon scale' => [[
            'default' => [
                ...self::FAVICON,
                'image_scale' => 50,
            ],
        ], self::LIGHT];
        yield 'light and dark, no scale' => [[
            'default' => self::FAVICON,
            'dark' => self::DARK_FAVICON,
        ], self::LIGHT_AND_DARK];
        yield 'light and dark, favicon scales' => [[
            'default' => [
                ...self::FAVICON,
                'image_scale' => 50,
            ],
            'dark' => [
                ...self::DARK_FAVICON,
                'image_scale' => 60,
            ],
        ], self::LIGHT_AND_DARK];
    }

    /**
     * Resolves the configuration as the bundle extension does, then compiles the startup images without a
     * template. Each image is described by its URL, its tag and the configuration the image processor gets.
     *
     * @param array<string, mixed> $configuration
     *
     * @return list<string>
     */
    private function compile(array $configuration): array
    {
        $containerBuilder = new ContainerBuilder();
        $containerBuilder->setParameter('kernel.environment', 'test');
        // Read before Symfony 8.0 to set up the config builders, which the bundle does not use: nothing is
        // written there.
        $containerBuilder->setParameter('kernel.build_dir', sys_get_temp_dir());
        $extension = (new SpomkyLabsPwaBundle())->getContainerExtension();
        static::assertNotNull($extension);
        // The deprecated favicon keys are not what is tested here.
        set_error_handler(static fn (): bool => true, E_USER_DEPRECATED);
        try {
            $extension->load([$configuration], $containerBuilder);
        } finally {
            restore_error_handler();
        }
        /** @var array<string, mixed> $config */
        $config = $containerBuilder->getParameter('spomky_labs_pwa.startup_images.config');

        static::bootKernel();
        $container = static::getContainer();
        $denormalizer = $container->get('serializer');
        static::assertInstanceOf(DenormalizerInterface::class, $denormalizer);
        $builder = new StartupImagesBuilder($denormalizer, $config);
        $sourceImageResolver = $container->get(SourceImageResolver::class);
        static::assertInstanceOf(SourceImageResolver::class, $sourceImageResolver);
        $manifestBuilder = $container->get(ManifestBuilder::class);
        static::assertInstanceOf(ManifestBuilder::class, $manifestBuilder);
        $basePathResolver = $container->get(BasePathResolver::class);
        static::assertInstanceOf(BasePathResolver::class, $basePathResolver);

        $compiler = new StartupImagesCompiler(
            $builder,
            new DeviceCatalog(),
            new IconStartupImageRenderer(new class() implements ImageProcessorInterface {
                public function process(
                    string $image,
                    ?int $width,
                    ?int $height,
                    ?string $format,
                    null|Configuration $configuration = null
                ): string {
                    return json_encode(get_object_vars($configuration ?? new stdClass()), JSON_THROW_ON_ERROR);
                }

                public function getSizes(string $image): array
                {
                    return [
                        'width' => 1920,
                        'height' => 1920,
                    ];
                }
            }, $sourceImageResolver, $builder),
            new TemplateStartupImageRenderer(
                null,
                null,
                $sourceImageResolver,
                $manifestBuilder,
                $builder,
                SpomkyLabsPwaBundle::DEFAULT_TRANSLATION_DOMAIN
            ),
            $basePathResolver,
            false
        );

        $images = [];
        foreach ($compiler->getFiles() as $url => $data) {
            $images[] = $url . ' ' . $data->html . ' ' . $data->getData() . "\n";
        }

        return $images;
    }
}
