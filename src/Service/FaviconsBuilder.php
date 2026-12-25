<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Service;

use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use SpomkyLabs\PwaBundle\Dto\Favicons;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

final class FaviconsBuilder implements CanLogInterface
{
    private null|Favicons $favicons = null;

    private LoggerInterface $logger;

    /**
     * @param array<string, mixed> $config
     * @param null|CacheItemPoolInterface $cache Where the denormalized configuration is kept, see ConfigurationCache
     */
    public function __construct(
        private readonly DenormalizerInterface $denormalizer,
        private readonly array $config,
        private readonly null|CacheItemPoolInterface $cache = null,
    ) {
        $this->logger = new NullLogger();
    }

    public function create(): Favicons
    {
        if ($this->favicons === null) {
            $this->logger->debug('Creating favicons.', [
                'config' => $this->config,
            ]);
            $this->favicons = ConfigurationCache::denormalize(
                $this->denormalizer,
                $this->cache,
                $this->config,
                Favicons::class
            );
            $this->logger->debug('Favicons created.', [
                'favicons' => $this->favicons,
            ]);
        }

        return $this->favicons;
    }

    public function setLogger(LoggerInterface $logger): void
    {
        $this->logger = $logger;
    }
}
