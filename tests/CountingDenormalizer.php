<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Tests;

use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

/**
 * Hands every denormalization over to another denormalizer and counts, by type, those it was asked for.
 *
 * @internal
 */
final class CountingDenormalizer implements DenormalizerInterface
{
    /**
     * @var array<string, int>
     */
    private array $calls = [];

    public function __construct(
        private readonly DenormalizerInterface $denormalizer,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     */
    public function denormalize(mixed $data, string $type, null|string $format = null, array $context = []): mixed
    {
        $this->calls[$type] = ($this->calls[$type] ?? 0) + 1;

        return $this->denormalizer->denormalize($data, $type, $format, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsDenormalization(
        mixed $data,
        string $type,
        null|string $format = null,
        array $context = []
    ): bool {
        return $this->denormalizer->supportsDenormalization($data, $type, $format, $context);
    }

    public function getSupportedTypes(null|string $format): array
    {
        return $this->denormalizer->getSupportedTypes($format);
    }

    public function count(string $type): int
    {
        return $this->calls[$type] ?? 0;
    }
}
