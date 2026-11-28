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

    #[SerializedName('image')]
    public null|Asset $imageFallback = null;

    #[SerializedName('font')]
    public null|Asset $fontFallback = null;
}
