<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Service;

use function assert;
use SpomkyLabs\PwaBundle\Dto\ServiceWorker;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

final class ServiceWorkerBuilder
{
    private null|ServiceWorker $serviceWorker = null;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        private readonly DenormalizerInterface $denormalizer,
        private readonly array $config,
    ) {
    }

    public function create(): ServiceWorker
    {
        if ($this->serviceWorker === null) {
            $result = $this->denormalizer->denormalize($this->config, ServiceWorker::class);
            assert($result instanceof ServiceWorker);
            // The offline fallbacks moved out of "workbox" in 1.6.0. The deprecated property holds the same object,
            // so that reading or changing it still reads or changes what the service worker is built from.
            // @phpstan-ignore property.deprecated
            $result->workbox->offlineFallback = $result->offlineFallback;
            $this->serviceWorker = $result;
        }

        return $this->serviceWorker;
    }
}
