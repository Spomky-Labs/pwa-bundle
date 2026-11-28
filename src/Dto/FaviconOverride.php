<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Dto;

use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * How one kind of favicon file differs from the theme it is generated for. A value left null is taken from
 * that theme, so the override only ever describes the difference.
 */
final class FaviconOverride
{
    public null|Asset $src = null;

    #[SerializedName('background_color')]
    public null|string $backgroundColor = null;

    /**
     * @var int<1, 50>|null
     */
    #[SerializedName('border_radius')]
    public null|int $borderRadius = null;

    /**
     * @var int<1, 100>|null
     */
    #[SerializedName('image_scale')]
    public null|int $imageScale = null;
}
