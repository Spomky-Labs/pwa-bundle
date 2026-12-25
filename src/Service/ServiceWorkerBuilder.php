<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Service;

use Psr\Cache\CacheItemPoolInterface;
use SpomkyLabs\PwaBundle\Dto\ServiceWorker;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

final class ServiceWorkerBuilder
{
    private null|ServiceWorker $serviceWorker = null;

    /**
     * @param array<string, mixed> $config
     * @param null|CacheItemPoolInterface $cache Where the denormalized configuration is kept, see ConfigurationCache
     */
    public function __construct(
        private readonly DenormalizerInterface $denormalizer,
        private readonly array $config,
        private readonly null|CacheItemPoolInterface $cache = null,
    ) {
    }

    public function create(): ServiceWorker
    {
        if ($this->serviceWorker === null) {
            $result = ConfigurationCache::denormalize(
                $this->denormalizer,
                $this->cache,
                $this->config,
                ServiceWorker::class
            );
            // The offline fallbacks moved out of "workbox" in 1.6.0. The deprecated property holds the same object,
            // so that reading or changing it still reads or changes what the service worker is built from.
            // @phpstan-ignore property.deprecated
            $result->workbox->offlineFallback = $result->offlineFallback;
            $this->serviceWorker = $result;
        }

        return $this->serviceWorker;
    }
}
