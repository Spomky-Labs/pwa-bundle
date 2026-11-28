<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Dto;

use Symfony\Component\Serializer\Attribute\SerializedName;

final class ServiceWorker
{
    public bool $enabled = false;

    public null|Asset $src = null;

    public string $dest = '/sw.js';

    public null|string $scope = null;

    #[SerializedName('use_cache')]
    public null|bool $useCache = null;

    #[SerializedName('skip_waiting')]
    public bool $skipWaiting = false;

    #[SerializedName('offline_fallback')]
    public OfflineFallback $offlineFallback;

    public Workbox $workbox;

    public function __construct()
    {
        $this->offlineFallback = new OfflineFallback();
        $this->workbox = new Workbox();
    }
}
