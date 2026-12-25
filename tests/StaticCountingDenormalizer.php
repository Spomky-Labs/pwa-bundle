<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Tests;

use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

/**
 * Hands every denormalization over to the Serializer, and counts them by type. The count is static because a kernel
 * that reboots builds a new instance with every container.
 *
 * @internal
 */
final class StaticCountingDenormalizer implements DenormalizerInterface
{
    /**
     * @var array<string, int>
     */
    private static array $denormalized = [];

    public function __construct(
        private readonly DenormalizerInterface $denormalizer,
    ) {
    }

    public static function reset(): void
    {
        self::$denormalized = [];
    }

    public static function count(string $type): int
    {
        return self::$denormalized[$type] ?? 0;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): mixed
    {
        self::$denormalized[$type] = self::count($type) + 1;

        return $this->denormalizer->denormalize($data, $type, $format, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsDenormalization(
        mixed $data,
        string $type,
        ?string $format = null,
        array $context = []
    ): bool {
        return $this->denormalizer->supportsDenormalization($data, $type, $format, $context);
    }

    /**
     * @return array<class-string|'*'|'object'|string, bool|null>
     */
    public function getSupportedTypes(?string $format): array
    {
        return $this->denormalizer->getSupportedTypes($format);
    }
}
