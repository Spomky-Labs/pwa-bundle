<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Dto;

use Symfony\Component\Serializer\Attribute\SerializedName;

final class WorkboxConfig
{
    /**
     * The only Workbox version the bundle ships, and therefore the only one it can serve from the application.
     */
    public const BUNDLED_VERSION = '7.4.1';

    #[SerializedName('use_cdn')]
    public bool $useCDN = false;

    public string $version = self::BUNDLED_VERSION;

    #[SerializedName('workbox_public_url')]
    public string $workboxPublicUrl = '/workbox';

    public bool $debug = true;
}
