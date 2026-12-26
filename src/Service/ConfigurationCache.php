<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Service;

use function assert;
use function hash;
use Psr\Cache\CacheItemPoolInterface;
use function serialize;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

/**
 * Denormalizes a configuration of the bundle into the object it describes, through a pool when there is one (#548).
 *
 * The configuration only changes with the container, and so does that object, as long as the denormalizers read
 * nothing but the configuration. A container lives for one request: the pool keeps the object from one request to
 * the next, under a key made of the type and of the configuration, so that two configurations never share an entry.
 *
 * @internal
 */
final class ConfigurationCache
{
    /**
     * @template T of object
     *
     * @param array<string, mixed> $config
     * @param class-string<T> $type
     *
     * @return T
     */
    public static function denormalize(
        DenormalizerInterface $denormalizer,
        null|CacheItemPoolInterface $cache,
        array $config,
        string $type,
    ): object {
        if ($cache === null) {
            return self::fromConfiguration($denormalizer, $config, $type);
        }

        $item = $cache->getItem(hash('xxh128', serialize([$type, $config])));
        $cached = $item->isHit() ? $item->get() : null;
        if ($cached instanceof $type) {
            return $cached;
        }

        $result = self::fromConfiguration($denormalizer, $config, $type);
        $cache->save($item->set($result));

        return $result;
    }

    /**
     * @template T of object
     *
     * @param array<string, mixed> $config
     * @param class-string<T> $type
     *
     * @return T
     */
    private static function fromConfiguration(DenormalizerInterface $denormalizer, array $config, string $type): object
    {
        $result = $denormalizer->denormalize($config, $type);
        assert($result instanceof $type);

        return $result;
    }
}
