<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Tests\Functional;

use function count;
use const JSON_THROW_ON_ERROR;
use const PHP_EOL;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use const SORT_NATURAL;
use SpomkyLabs\PwaBundle\Dto\Asset;
use SpomkyLabs\PwaBundle\Dto\FaviconOverride;
use SpomkyLabs\PwaBundle\Dto\Favicons;
use SpomkyLabs\PwaBundle\Dto\Theme;
use SpomkyLabs\PwaBundle\ImageProcessor\Configuration;
use SpomkyLabs\PwaBundle\ImageProcessor\ImageProcessorInterface;
use SpomkyLabs\PwaBundle\Service\BasePathResolver;
use SpomkyLabs\PwaBundle\Service\FaviconsBuilder;
use SpomkyLabs\PwaBundle\Service\FaviconsCompiler;
use SpomkyLabs\PwaBundle\Service\SourceImageResolver;
use SpomkyLabs\PwaBundle\SpomkyLabsPwaBundle;
use function sprintf;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Config\Definition\Configuration as BundleConfiguration;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

/**
 * The apple-touch-icon is the favicon iOS puts on the home screen, where transparent areas are filled with
 * black: "pwa.favicons.apple_touch_icon" lets it differ from the other favicons.
 *
 * @internal
 */
final class FaviconsAppleTouchIconTest extends KernelTestCase
{
    use DarkThemeFaviconsTrait;

    private const LIGHT_SOURCE = 'pwa/1920x1920.svg';

    private const DARK_SOURCE = 'pwa/screenshots/600x400.svg';

    private const OVERRIDE_SOURCE = 'pwa/screenshots/390x844.svg';

    #[Test]
    public function theOverrideChangesTheAppleTouchIconsOnly(): void
    {
        // A transparent round logo, right for the browser tabs, given a background for the home screen.

        // Given
        static::bootKernel();
        $favicons = $this->createFavicons(lowResolution: true);

        // When
        $withoutOverride = $this->compile($favicons);
        $favicons->appleTouchIcon = $this->createOverride([
            'background_color' => '#00bc7d',
            'image_scale' => 80,
        ]);
        $withOverride = $this->compile($favicons);

        // Then
        static::assertSame(
            $this->getLinks($withoutOverride, 'icon'),
            $this->getLinks($withOverride, 'icon'),
            'a favicon other than the apple-touch-icon changed'
        );

        $appleTouchIcons = $this->getLinks($withOverride, 'apple-touch-icon');
        static::assertSame(
            ['57x57', '60x60', '72x72', '76x76', '114x114', '120x120', '152x152', '180x180'],
            array_keys($appleTouchIcons)
        );
        foreach ($appleTouchIcons as $size => $link) {
            static::assertSame([
                'source' => '1920x1920',
                'size' => $size,
                'background_color' => '#00bc7d',
                'border_radius' => null,
                'image_scale' => 80,
            ], $link['image']);
        }
    }

    #[Test]
    public function theSeventyTwoPixelsIconAndAppleTouchIconBecomeTwoFiles(): void
    {
        // The low resolution block declares 72x72 both as an apple-touch-icon and as an icon. Without an
        // override this is one file; with one, the icon keeps the theme and only the apple-touch-icon changes.

        // Given
        static::bootKernel();
        $favicons = $this->createFavicons(lowResolution: true);
        $favicons->appleTouchIcon = $this->createOverride([
            'background_color' => '#00bc7d',
        ]);

        // When
        $files = $this->compile($favicons);

        // Then
        $icon = $this->getLinks($files, 'icon')['72x72'];
        $appleTouchIcon = $this->getLinks($files, 'apple-touch-icon')['72x72'];
        static::assertNotSame($icon['href'], $appleTouchIcon['href']);
        static::assertNull($icon['image']['background_color']);
        static::assertSame('#00bc7d', $appleTouchIcon['image']['background_color']);
    }

    /**
     * @param array{src?: string, background_color?: string, border_radius?: int<1, 50>, image_scale?: int<1, 100>} $override
     * @param array<string, string|int> $expected
     */
    #[Test]
    #[DataProvider('provideOverrides')]
    public function aValueLeftOutIsTakenFromTheTheme(array $override, array $expected): void
    {
        // Given
        static::bootKernel();
        $favicons = $this->createFavicons();
        $favicons->default->backgroundColor = '#111111';
        $favicons->default->borderRadius = 10;
        $favicons->default->imageScale = 50;
        $favicons->appleTouchIcon = $this->createOverride($override);

        // When
        $appleTouchIcons = $this->getLinks($this->compile($favicons), 'apple-touch-icon');

        // Then
        static::assertSame(['180x180'], array_keys($appleTouchIcons));
        static::assertSame(array_replace([
            'source' => '1920x1920',
            'size' => '180x180',
            'background_color' => '#111111',
            'border_radius' => 10,
            'image_scale' => 50,
        ], $expected), $appleTouchIcons['180x180']['image']);
    }

    /**
     * @return iterable<string, array{array{src?: string, background_color?: string, border_radius?: int<1, 50>, image_scale?: int<1, 100>}, array<string, string|int>}>
     */
    public static function provideOverrides(): iterable
    {
        yield 'nothing overridden' => [[], []];
        yield 'source only' => [
            [
                'src' => self::OVERRIDE_SOURCE,
            ],
            [
                'source' => '390x844',
            ],
        ];
        yield 'background color only' => [
            [
                'background_color' => '#00bc7d',
            ],
            [
                'background_color' => '#00bc7d',
            ],
        ];
        yield 'border radius only' => [
            [
                'border_radius' => 25,
            ],
            [
                'border_radius' => 25,
            ],
        ];
        yield 'image scale only' => [
            [
                'image_scale' => 80,
            ],
            [
                'image_scale' => 80,
            ],
        ];
    }

    #[Test]
    public function theOverrideAppliesToTheAppleTouchIconOfEveryColorScheme(): void
    {
        // Given
        static::bootKernel();
        $favicons = $this->createFavicons(withDarkTheme: true);
        $favicons->default->backgroundColor = '#ffffff';
        $favicons->appleTouchIcon = $this->createOverride([
            'image_scale' => 80,
        ]);

        // When
        $files = $this->compile($favicons);

        // Then
        $appleTouchIcons = $this->getLinks($files, 'apple-touch-icon');
        static::assertSame([
            'source' => '1920x1920',
            'size' => '180x180',
            'background_color' => '#ffffff',
            'border_radius' => null,
            'image_scale' => 80,
        ], $appleTouchIcons['180x180 (prefers-color-scheme: light)']['image']);
        static::assertSame([
            'source' => '600x400',
            'size' => '180x180',
            'background_color' => '#000000',
            'border_radius' => null,
            'image_scale' => 80,
        ], $appleTouchIcons['180x180 (prefers-color-scheme: dark)']['image']);

        $icons = $this->getLinks($files, 'icon');
        static::assertNull($icons['192x192 (prefers-color-scheme: light)']['image']['image_scale']);
        static::assertNull($icons['192x192 (prefers-color-scheme: dark)']['image']['image_scale']);
    }

    #[Test]
    public function anAppleTouchIconIdenticalForBothColorSchemesIsGeneratedOnce(): void
    {
        // Given a source and a background of its own, the apple-touch-icon owes nothing to the themes: the
        // light and the dark one are the same file, written once and linked for each color scheme.

        // Given
        static::bootKernel();
        $favicons = $this->createFavicons(withDarkTheme: true);
        $favicons->appleTouchIcon = $this->createOverride([
            'src' => self::OVERRIDE_SOURCE,
            'background_color' => '#00bc7d',
        ]);

        // When
        $files = $this->compile($favicons);

        // Then
        $appleTouchIcons = $this->getLinks($files, 'apple-touch-icon');
        static::assertSame(
            ['180x180 (prefers-color-scheme: dark)', '180x180 (prefers-color-scheme: light)'],
            array_keys($appleTouchIcons)
        );
        $light = $appleTouchIcons['180x180 (prefers-color-scheme: light)'];
        $dark = $appleTouchIcons['180x180 (prefers-color-scheme: dark)'];
        static::assertSame($light['href'], $dark['href']);
        static::assertSame([
            'source' => '390x844',
            'size' => '180x180',
            'background_color' => '#00bc7d',
            'border_radius' => null,
            'image_scale' => null,
        ], $light['image']);
    }

    #[Test]
    public function theOverrideIsReadFromTheConfiguration(): void
    {
        // Given
        static::bootKernel();
        $config = $this->processConfiguration([
            'enabled' => true,
            'default' => [
                'src' => self::LIGHT_SOURCE,
            ],
            'apple_touch_icon' => [
                'src' => self::OVERRIDE_SOURCE,
                'background_color' => '#00bc7d',
                'image_scale' => 80,
            ],
        ]);

        // When
        $favicons = $this->denormalize($config);

        // Then
        static::assertInstanceOf(FaviconOverride::class, $favicons->appleTouchIcon);
        static::assertInstanceOf(Asset::class, $favicons->appleTouchIcon->src);
        static::assertSame(self::OVERRIDE_SOURCE, $favicons->appleTouchIcon->src->src);
        static::assertSame('#00bc7d', $favicons->appleTouchIcon->backgroundColor);
        static::assertNull($favicons->appleTouchIcon->borderRadius);
        static::assertSame(80, $favicons->appleTouchIcon->imageScale);
    }

    #[Test]
    public function withoutTheKeyNoOverrideIsConfigured(): void
    {
        // Given
        static::bootKernel();
        $config = $this->processConfiguration([
            'enabled' => true,
            'default' => [
                'src' => self::LIGHT_SOURCE,
            ],
        ]);

        // When
        $favicons = $this->denormalize($config);

        // Then
        static::assertArrayNotHasKey('apple_touch_icon', $config);
        static::assertNull($favicons->appleTouchIcon);
    }

    #[Test]
    public function theOutputOfTheTestApplicationIsUnchanged(): void
    {
        // Pinned before the override was introduced: an application that does not configure it keeps the
        // very same files, content hashes included, and the very same tags.

        // Given
        static::bootKernel();
        $compiler = static::getContainer()->get(FaviconsCompiler::class);

        // When
        $html = [];
        foreach ($compiler->getFiles() as $url => $file) {
            $html[$url] = $file->html;
        }

        // Then
        static::assertSame([
            '/favicon.ico' => '<link rel="icon" sizes="16x16" type="image/x-icon" href="/favicon.ico">',
            '/pwa/favicon-16x16-22a889a40a78593602f30136560fe636.png' => '<link rel="icon" sizes="16x16" type="image/png" href="/pwa/favicon-16x16-22a889a40a78593602f30136560fe636.png">',
            '/pwa/favicon-32x32-8bb337c6c412e2514b58975c327c6d02.png' => '<link rel="icon" sizes="32x32" type="image/png" href="/pwa/favicon-32x32-8bb337c6c412e2514b58975c327c6d02.png">',
            '/pwa/favicon-180x180-7f85427e2d00b9a4abf5072169a43b49.png' => '<link rel="apple-touch-icon" sizes="180x180" type="image/png" href="/pwa/favicon-180x180-7f85427e2d00b9a4abf5072169a43b49.png">',
            '/pwa/favicon-192x192-64e916afc1c97c7b57a107cd57880265.png' => '<link rel="icon" sizes="192x192" type="image/png" href="/pwa/favicon-192x192-64e916afc1c97c7b57a107cd57880265.png">',
            '/pwa/favicon-512x512-9c359f6facc8ff9dde4ef4aa8d9a4311.png' => '<link rel="icon" sizes="512x512" type="image/png" href="/pwa/favicon-512x512-9c359f6facc8ff9dde4ef4aa8d9a4311.png">',
        ], $html);
    }

    #[Test]
    public function theOutputWithBothColorSchemesAndTheLowResolutionIconsIsUnchanged(): void
    {
        // Pinned before the override was introduced, and before the files were gathered over both color
        // schemes: their order, names and tags stay the same.

        // Given
        static::bootKernel();
        $compiler = $this->createCompilerWithDarkTheme();

        // When
        $html = [];
        foreach ($compiler->getFiles() as $url => $file) {
            $html[$url] = $file->html;
        }

        // Then
        static::assertSame([
            '/favicon.ico' => '<link rel="icon" sizes="16x16" type="image/x-icon" href="/favicon.ico">',
            '/pwa/favicon-16x16-f6b030762912738be764384f35657ae6.png' => '<link rel="icon" sizes="16x16" type="image/png" href="/pwa/favicon-16x16-f6b030762912738be764384f35657ae6.png" media="(prefers-color-scheme: light)">',
            '/pwa/favicon-32x32-ed01f2073126add2570590f211a3ff49.png' => '<link rel="icon" sizes="32x32" type="image/png" href="/pwa/favicon-32x32-ed01f2073126add2570590f211a3ff49.png" media="(prefers-color-scheme: light)">',
            '/pwa/favicon-180x180-66bf99cd9cdb6c4fbf7cd095ab35a210.png' => '<link rel="apple-touch-icon" sizes="180x180" type="image/png" href="/pwa/favicon-180x180-66bf99cd9cdb6c4fbf7cd095ab35a210.png" media="(prefers-color-scheme: light)">',
            '/pwa/favicon-192x192-dcbda1cd9e29888825f69ef320fd85d8.png' => '<link rel="icon" sizes="192x192" type="image/png" href="/pwa/favicon-192x192-dcbda1cd9e29888825f69ef320fd85d8.png" media="(prefers-color-scheme: light)">',
            '/pwa/favicon-512x512-afb9314fb536ef1f8c22fa89843a0887.png' => '<link rel="icon" sizes="512x512" type="image/png" href="/pwa/favicon-512x512-afb9314fb536ef1f8c22fa89843a0887.png" media="(prefers-color-scheme: light)">',
            '/pwa/favicon-57x57-4c8e027299ffc6c3f6568844c21fa59b.png' => '<link rel="apple-touch-icon" sizes="57x57" type="image/png" href="/pwa/favicon-57x57-4c8e027299ffc6c3f6568844c21fa59b.png" media="(prefers-color-scheme: light)">',
            '/pwa/favicon-72x72-03cd2db904a8131aae80d8b8e7894f48.png' => '<link rel="apple-touch-icon" sizes="72x72" type="image/png" href="/pwa/favicon-72x72-03cd2db904a8131aae80d8b8e7894f48.png" media="(prefers-color-scheme: light)">' . PHP_EOL . '<link rel="icon" sizes="72x72" type="image/png" href="/pwa/favicon-72x72-03cd2db904a8131aae80d8b8e7894f48.png" media="(prefers-color-scheme: light)">',
            '/pwa/favicon-114x114-60dc689e1bb045d10a7dae1eebc47cb6.png' => '<link rel="apple-touch-icon" sizes="114x114" type="image/png" href="/pwa/favicon-114x114-60dc689e1bb045d10a7dae1eebc47cb6.png" media="(prefers-color-scheme: light)">',
            '/pwa/favicon-60x60-e5f181e72d663c3910af13d990a92bb0.png' => '<link rel="apple-touch-icon" sizes="60x60" type="image/png" href="/pwa/favicon-60x60-e5f181e72d663c3910af13d990a92bb0.png" media="(prefers-color-scheme: light)">',
            '/pwa/favicon-76x76-080823ac0c8ebd5d3713c676916dfc0f.png' => '<link rel="apple-touch-icon" sizes="76x76" type="image/png" href="/pwa/favicon-76x76-080823ac0c8ebd5d3713c676916dfc0f.png" media="(prefers-color-scheme: light)">',
            '/pwa/favicon-120x120-e68f05e29cb534f275b8a51b0a6809ad.png' => '<link rel="apple-touch-icon" sizes="120x120" type="image/png" href="/pwa/favicon-120x120-e68f05e29cb534f275b8a51b0a6809ad.png" media="(prefers-color-scheme: light)">',
            '/pwa/favicon-152x152-60e7615364fea4a2eb5f67280eb5d144.png' => '<link rel="apple-touch-icon" sizes="152x152" type="image/png" href="/pwa/favicon-152x152-60e7615364fea4a2eb5f67280eb5d144.png" media="(prefers-color-scheme: light)">',
            '/pwa/favicon-36x36-c55123a44178358e8b3fcc9b45f927e5.png' => '<link rel="icon" sizes="36x36" type="image/png" href="/pwa/favicon-36x36-c55123a44178358e8b3fcc9b45f927e5.png" media="(prefers-color-scheme: light)">',
            '/pwa/favicon-48x48-39f4239f95b8e345d08acaf0190b00b9.png' => '<link rel="icon" sizes="48x48" type="image/png" href="/pwa/favicon-48x48-39f4239f95b8e345d08acaf0190b00b9.png" media="(prefers-color-scheme: light)">',
            '/pwa/favicon-96x96-ae58a87f0c37d9db119a1dbf4df023cc.png' => '<link rel="icon" sizes="96x96" type="image/png" href="/pwa/favicon-96x96-ae58a87f0c37d9db119a1dbf4df023cc.png" media="(prefers-color-scheme: light)">',
            '/pwa/favicon-144x144-283d1ab13f58a9efa3de540ce2eeceb7.png' => '<link rel="icon" sizes="144x144" type="image/png" href="/pwa/favicon-144x144-283d1ab13f58a9efa3de540ce2eeceb7.png" media="(prefers-color-scheme: light)">',
            '/pwa/favicon-256x256-0ed44e7ae2989767f830975b5bd38105.png' => '<link rel="icon" sizes="256x256" type="image/png" href="/pwa/favicon-256x256-0ed44e7ae2989767f830975b5bd38105.png" media="(prefers-color-scheme: light)">',
            '/pwa/favicon-384x384-e68d6bcfe6b5ee90573c86b443e52521.png' => '<link rel="icon" sizes="384x384" type="image/png" href="/pwa/favicon-384x384-e68d6bcfe6b5ee90573c86b443e52521.png" media="(prefers-color-scheme: light)">',
            '/pwa/favicon-16x16-357809d6444e3bc7eb33a26d4594a9bf.png' => '<link rel="icon" sizes="16x16" type="image/png" href="/pwa/favicon-16x16-357809d6444e3bc7eb33a26d4594a9bf.png" media="(prefers-color-scheme: dark)">',
            '/pwa/favicon-32x32-4e87529f89127dcfdcc294192b26ef5b.png' => '<link rel="icon" sizes="32x32" type="image/png" href="/pwa/favicon-32x32-4e87529f89127dcfdcc294192b26ef5b.png" media="(prefers-color-scheme: dark)">',
            '/pwa/favicon-180x180-d36bad5e664080e0d2e84d49b2ab8280.png' => '<link rel="apple-touch-icon" sizes="180x180" type="image/png" href="/pwa/favicon-180x180-d36bad5e664080e0d2e84d49b2ab8280.png" media="(prefers-color-scheme: dark)">',
            '/pwa/favicon-192x192-c09584d84b0cdd234a13d09591d2f141.png' => '<link rel="icon" sizes="192x192" type="image/png" href="/pwa/favicon-192x192-c09584d84b0cdd234a13d09591d2f141.png" media="(prefers-color-scheme: dark)">',
            '/pwa/favicon-512x512-96b336ee963e860360e705bf02b9fc0a.png' => '<link rel="icon" sizes="512x512" type="image/png" href="/pwa/favicon-512x512-96b336ee963e860360e705bf02b9fc0a.png" media="(prefers-color-scheme: dark)">',
            '/pwa/favicon-57x57-b3126b57869446c3a93e280d3993ddc3.png' => '<link rel="apple-touch-icon" sizes="57x57" type="image/png" href="/pwa/favicon-57x57-b3126b57869446c3a93e280d3993ddc3.png" media="(prefers-color-scheme: dark)">',
            '/pwa/favicon-72x72-2d929ef01f625fe00f0ef08cc6414793.png' => '<link rel="apple-touch-icon" sizes="72x72" type="image/png" href="/pwa/favicon-72x72-2d929ef01f625fe00f0ef08cc6414793.png" media="(prefers-color-scheme: dark)">' . PHP_EOL . '<link rel="icon" sizes="72x72" type="image/png" href="/pwa/favicon-72x72-2d929ef01f625fe00f0ef08cc6414793.png" media="(prefers-color-scheme: dark)">',
            '/pwa/favicon-114x114-134b196b77ae3f7715987f148a0d7cd2.png' => '<link rel="apple-touch-icon" sizes="114x114" type="image/png" href="/pwa/favicon-114x114-134b196b77ae3f7715987f148a0d7cd2.png" media="(prefers-color-scheme: dark)">',
            '/pwa/favicon-60x60-1cb4487e752af9eb0de3af7d95922d67.png' => '<link rel="apple-touch-icon" sizes="60x60" type="image/png" href="/pwa/favicon-60x60-1cb4487e752af9eb0de3af7d95922d67.png" media="(prefers-color-scheme: dark)">',
            '/pwa/favicon-76x76-a6487914d7772958361a3b4629effd4b.png' => '<link rel="apple-touch-icon" sizes="76x76" type="image/png" href="/pwa/favicon-76x76-a6487914d7772958361a3b4629effd4b.png" media="(prefers-color-scheme: dark)">',
            '/pwa/favicon-120x120-b89c6cf82c37885c0fdca1d7b5b2d251.png' => '<link rel="apple-touch-icon" sizes="120x120" type="image/png" href="/pwa/favicon-120x120-b89c6cf82c37885c0fdca1d7b5b2d251.png" media="(prefers-color-scheme: dark)">',
            '/pwa/favicon-152x152-b859e35bd6a3f2335b9c693e239b59d1.png' => '<link rel="apple-touch-icon" sizes="152x152" type="image/png" href="/pwa/favicon-152x152-b859e35bd6a3f2335b9c693e239b59d1.png" media="(prefers-color-scheme: dark)">',
            '/pwa/favicon-36x36-0138045cbea21378a56ee4b6692d4bd8.png' => '<link rel="icon" sizes="36x36" type="image/png" href="/pwa/favicon-36x36-0138045cbea21378a56ee4b6692d4bd8.png" media="(prefers-color-scheme: dark)">',
            '/pwa/favicon-48x48-fcad42ad55382dc99a18295520dec265.png' => '<link rel="icon" sizes="48x48" type="image/png" href="/pwa/favicon-48x48-fcad42ad55382dc99a18295520dec265.png" media="(prefers-color-scheme: dark)">',
            '/pwa/favicon-96x96-28ea0c5668a8ef6a0477cc9ef2873268.png' => '<link rel="icon" sizes="96x96" type="image/png" href="/pwa/favicon-96x96-28ea0c5668a8ef6a0477cc9ef2873268.png" media="(prefers-color-scheme: dark)">',
            '/pwa/favicon-144x144-0e5f55031a8658d89b3f0d3ff0c007c9.png' => '<link rel="icon" sizes="144x144" type="image/png" href="/pwa/favicon-144x144-0e5f55031a8658d89b3f0d3ff0c007c9.png" media="(prefers-color-scheme: dark)">',
            '/pwa/favicon-256x256-ef91414640776e1ff674b117f47eb6a0.png' => '<link rel="icon" sizes="256x256" type="image/png" href="/pwa/favicon-256x256-ef91414640776e1ff674b117f47eb6a0.png" media="(prefers-color-scheme: dark)">',
            '/pwa/favicon-384x384-e7abe460feefeb026f03c7dc2bdfc12d.png' => '<link rel="icon" sizes="384x384" type="image/png" href="/pwa/favicon-384x384-e7abe460feefeb026f03c7dc2bdfc12d.png" media="(prefers-color-scheme: dark)">',
        ], $html);
    }

    /**
     * @param array<string, mixed> $favicons
     *
     * @return array<string, mixed>
     */
    private function processConfiguration(array $favicons): array
    {
        $config = (new Processor())->processConfiguration(
            new BundleConfiguration(new SpomkyLabsPwaBundle(), null, 'pwa'),
            [[
                'favicons' => $favicons,
            ]]
        );
        static::assertIsArray($config['favicons']);

        return $config['favicons'];
    }

    /**
     * @param array<string, mixed> $config
     */
    private function denormalize(array $config): Favicons
    {
        $denormalizer = static::getContainer()->get('serializer');
        static::assertInstanceOf(DenormalizerInterface::class, $denormalizer);

        return (new FaviconsBuilder($denormalizer, $config))->create();
    }

    private function createFavicons(bool $withDarkTheme = false, bool $lowResolution = false): Favicons
    {
        $default = new Theme();
        $default->src = Asset::create(self::LIGHT_SOURCE);

        $favicons = new Favicons();
        $favicons->enabled = true;
        $favicons->lowResolution = $lowResolution;
        $favicons->default = $default;

        if ($withDarkTheme) {
            $dark = new Theme();
            $dark->src = Asset::create(self::DARK_SOURCE);
            $dark->backgroundColor = '#000000';
            $favicons->dark = $dark;
        }

        return $favicons;
    }

    /**
     * @param array{src?: string, background_color?: string, border_radius?: int<1, 50>, image_scale?: int<1, 100>} $values
     */
    private function createOverride(array $values): FaviconOverride
    {
        $override = new FaviconOverride();
        $override->src = isset($values['src']) ? Asset::create($values['src']) : null;
        $override->backgroundColor = $values['background_color'] ?? null;
        $override->borderRadius = $values['border_radius'] ?? null;
        $override->imageScale = $values['image_scale'] ?? null;

        return $override;
    }

    /**
     * Compiles the favicons with an image processor that answers what it was asked to draw, so that each
     * file tells the source and the parameters it was generated from.
     *
     * @return array<string, array{html: string, image: array<string, mixed>}>
     */
    private function compile(Favicons $favicons): array
    {
        $denormalizer = static::createStub(DenormalizerInterface::class);
        $denormalizer->method('denormalize')
            ->willReturn($favicons);

        $compiler = new FaviconsCompiler(
            $this->createDescribingImageProcessor(),
            new FaviconsBuilder($denormalizer, []),
            static::getContainer()->get(SourceImageResolver::class),
            static::getContainer()->get(BasePathResolver::class),
            false
        );

        $files = [];
        foreach ($compiler->getFiles() as $url => $file) {
            static::assertArrayNotHasKey($url, $files, sprintf('%s is generated more than once', $url));
            /** @var array<string, mixed> $image */
            $image = json_decode($file->getData(), true, 512, JSON_THROW_ON_ERROR);
            $files[$url] = [
                'html' => (string) $file->html,
                'image' => $image,
            ];
        }

        return $files;
    }

    /**
     * The links of one rel, each with the file it points at. They are keyed by size, followed by the type
     * when it is not PNG and by the media query when there is one, and sorted by key.
     *
     * @param array<string, array{html: string, image: array<string, mixed>}> $files
     *
     * @return array<string, array{href: string, image: array<string, mixed>}>
     */
    private function getLinks(array $files, string $rel): array
    {
        $links = [];
        foreach ($files as $url => $file) {
            foreach (explode(PHP_EOL, $file['html']) as $link) {
                if (! str_contains($link, sprintf('rel="%s"', $rel))) {
                    continue;
                }
                preg_match('/ sizes="([^"]+)"/', $link, $size);
                preg_match('/ type="([^"]+)"/', $link, $type);
                $media = $this->extractMedia($link);
                $key = ($size[1] ?? '')
                    . (($type[1] ?? '') === 'image/png' ? '' : ' ' . ($type[1] ?? ''))
                    . ($media === null ? '' : ' ' . $media);
                static::assertArrayNotHasKey($key, $links, sprintf('two %s links for %s', $rel, $key));
                $links[$key] = [
                    'href' => $url,
                    'image' => $file['image'],
                ];
            }
        }
        ksort($links, SORT_NATURAL);

        return $links;
    }

    private function createDescribingImageProcessor(): ImageProcessorInterface
    {
        return new class() implements ImageProcessorInterface {
            public function process(
                string $image,
                ?int $width,
                ?int $height,
                ?string $format,
                null|Configuration $configuration = null
            ): string {
                preg_match('/<svg[^>]* width="(\d+)" height="(\d+)"/', $image, $source);

                return json_encode([
                    'source' => count($source) === 3 ? $source[1] . 'x' . $source[2] : null,
                    'size' => $configuration === null ? null : $configuration->width . 'x' . $configuration->height,
                    'background_color' => $configuration?->backgroundColor,
                    'border_radius' => $configuration?->borderRadius,
                    'image_scale' => $configuration?->imageScale,
                ], JSON_THROW_ON_ERROR);
            }

            /**
             * @return array{width: int, height: int}
             */
            public function getSizes(string $image): array
            {
                return [
                    'width' => 1024,
                    'height' => 1920,
                ];
            }
        };
    }
}
