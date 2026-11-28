<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Tests\Functional;

use const JSON_THROW_ON_ERROR;
use PHPUnit\Framework\Attributes\Test;
use SpomkyLabs\PwaBundle\Dto\OfflineFallback;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Serializer\SerializerInterface;

/**
 * The configuration turns "image" and "font" into a URL node, as it does for "page": a path, a path type reference
 * and route parameters. The DTO must accept that shape, or the service worker cannot be built at all.
 *
 * @internal
 */
final class OfflineFallbackAssetsTest extends AbstractPwaTestCase
{
    #[Test]
    public static function theImageAndFontFallbacksAreResolvedLikeThePage(): void
    {
        // Given
        $serializer = self::getContainer()->get(SerializerInterface::class);
        static::assertInstanceOf(SerializerInterface::class, $serializer);
        $urlNode = static fn (string $path): array => [
            'path' => $path,
            'path_type_reference' => UrlGeneratorInterface::ABSOLUTE_PATH,
            'params' => [],
        ];

        // When
        $fallback = $serializer->denormalize([
            'cache_name' => 'offline',
            'page' => $urlNode('/offline.html'),
            'image' => $urlNode('pwa/1920x1920.svg'),
            'font' => $urlNode('/fonts/fallback.woff2'),
        ], OfflineFallback::class);
        static::assertInstanceOf(OfflineFallback::class, $fallback);
        $normalized = json_decode(
            $serializer->serialize([
                'image' => $fallback->imageFallback,
                'font' => $fallback->fontFallback,
            ], 'json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        // Then
        static::assertIsArray($normalized);
        static::assertIsString($normalized['image']);
        static::assertStringStartsWith('/assets/pwa/1920x1920-', $normalized['image']);
        static::assertStringEndsWith('.svg', $normalized['image']);
        static::assertSame('/fonts/fallback.woff2', $normalized['font']);
    }
}
