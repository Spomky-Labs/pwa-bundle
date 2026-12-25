<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Service;

use Psr\Cache\CacheItemPoolInterface;
use SpomkyLabs\PwaBundle\Dto\Manifest;
use SpomkyLabs\PwaBundle\SpomkyLabsPwaBundle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

final class ManifestBuilder
{
    private null|Manifest $manifest = null;

    /**
     * @param array<string, mixed> $config
     * @param null|CacheItemPoolInterface $cache Where the denormalized configuration is kept, see ConfigurationCache
     */
    public function __construct(
        private readonly DenormalizerInterface $denormalizer,
        private readonly array $config,
        #[Autowire(param: 'spomky_labs_pwa.translation_domain')]
        private readonly string $translationDomain = SpomkyLabsPwaBundle::DEFAULT_TRANSLATION_DOMAIN,
        private readonly null|CacheItemPoolInterface $cache = null,
    ) {
    }

    public function create(): Manifest
    {
        if ($this->manifest === null) {
            $result = ConfigurationCache::denormalize(
                $this->denormalizer,
                $this->cache,
                $this->config,
                Manifest::class
            );
            $result->setTranslationDomain($this->translationDomain);
            $this->manifest = $result;
        }

        return $this->manifest;
    }
}
