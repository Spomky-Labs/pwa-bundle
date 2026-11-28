<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Dto;

use Symfony\Component\Serializer\Attribute\SerializedName;

final class OfflineFallback
{
    #[SerializedName('cache_name')]
    public null|string $cacheName = null;

    public null|string $version = null;

    #[SerializedName('page')]
    public null|Url $pageFallback = null;

    /**
     * @var array<OfflineFallbackPage>
     */
    public array $pages = [];

    /**
     * A URL node in the configuration, like the page: an asset path, a route name or a URL.
     */
    #[SerializedName('image')]
    public null|Url $imageFallback = null;

    /**
     * A URL node in the configuration, like the page: an asset path, a route name or a URL.
     */
    #[SerializedName('font')]
    public null|Url $fontFallback = null;
}
