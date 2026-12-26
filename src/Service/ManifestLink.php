<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Service;

use SpomkyLabs\PwaBundle\Dto\Manifest;
use function str_replace;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use function trim;

/**
 * The URL and the credentials mode of the manifest, as the pwa() Twig function links it and EarlyHintsListener
 * preloads it (#554).
 *
 * A browser uses a preload only for the request it matches: same URL and same credentials mode. Both compute them here,
 * so that the preload is the request the manifest link makes.
 *
 * @internal
 */
final class ManifestLink
{
    /**
     * @param string $publicUrl The "pwa.manifest.public_url" setting
     * @param null|string $locale The locale the "{locale}" placeholder is replaced with, if any
     */
    public static function href(
        string $publicUrl,
        null|string $locale,
        null|AssetMapperInterface $assetMapper,
        BasePathResolver $basePathResolver,
    ): string {
        $url = '/' . trim($publicUrl, '/');
        if ($locale !== null) {
            $url = str_replace('{locale}', $locale, $url);
        }

        return $basePathResolver->prefix($assetMapper?->getPublicPath($url) ?? $url);
    }

    /**
     * The value of the "crossorigin" attribute of the manifest link.
     */
    public static function crossOrigin(Manifest $manifest): string
    {
        return $manifest->useCredentials ? 'use-credentials' : 'anonymous';
    }
}
