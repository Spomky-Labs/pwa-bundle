<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\ServiceWorkerRule;

use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use SpomkyLabs\PwaBundle\Dto\Workbox;
use SpomkyLabs\PwaBundle\Service\CanLogInterface;
use SpomkyLabs\PwaBundle\Service\ScriptSection;
use SpomkyLabs\PwaBundle\Service\ServiceWorkerBuilder;
use function sprintf;
use Symfony\Component\Serializer\Encoder\JsonEncode;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Serializer\SerializerInterface;

final class OfflineFallback implements ServiceWorkerRuleInterface, CanLogInterface
{
    private readonly Workbox $workbox;

    private LoggerInterface $logger;

    public function __construct(
        ServiceWorkerBuilder $serviceWorkerBuilder,
        private readonly SerializerInterface $serializer,
    ) {
        $this->workbox = $serviceWorkerBuilder->create()
            ->workbox;
        $this->logger = new NullLogger();
    }

    public function process(bool $debug = false): string
    {
        if ($this->workbox->enabled === false || ! isset($this->workbox->offlineFallback)) {
            $this->logger->debug('Workbox is disabled or offline fallback is not set. The rule will not be applied.');
            return '';
        }

        $cacheName = $this->workbox->offlineFallback->cacheName ?? 'offline';
        $options = [
            'pageFallback' => $this->workbox->offlineFallback->pageFallback,
            'imageFallback' => $this->workbox->offlineFallback->imageFallback,
            'fontFallback' => $this->workbox->offlineFallback->fontFallback,
        ];
        $options = array_filter($options, static fn (mixed $v): bool => $v !== null);
        if ($options === []) {
            return '';
        }
        $urls = $this->serializer->serialize(array_values($options), 'json', $this->serializerOptions($debug));
        $fallbacks = $this->serializer->serialize($options, 'json', $this->serializerOptions($debug));
        $version = $this->versionDeclaration();

        $offlineFallback = <<<OFFLINE_FALLBACK_STRATEGY
workbox.routing.setDefaultHandler(new workbox.strategies.NetworkOnly());
registerInstallTask(() => {
{$version}  return openCache(registerCacheName('{$cacheName}')).then(cache =>
    cache.addAll({$urls}.map(url => new Request(url, { cache: 'reload' })))
  );
}, 10);
workbox.routing.setCatchHandler(async ({ request }) => {
  const dest = request.destination;
  const cache = await openCache('{$cacheName}');
  const fallbacks = {$fallbacks};

  if (dest === 'document' && fallbacks.pageFallback) {
    return await cache.match(fallbacks.pageFallback) ?? Response.error();
  }
  if (dest === 'image' && fallbacks.imageFallback) {
    return await cache.match(fallbacks.imageFallback) ?? Response.error();
  }
  if (dest === 'font' && fallbacks.fontFallback) {
    return await cache.match(fallbacks.fontFallback) ?? Response.error();
  }

  return Response.error();
});

OFFLINE_FALLBACK_STRATEGY;

        $section = ScriptSection::create('OFFLINE FALLBACK', $debug)
            ->comment('The configuration is set to provide offline fallbacks');
        if ($version !== '') {
            $section->comment(
                'The fallbacks are cached when the worker installs, and browsers install a worker again only when its',
                'script changes. The version is part of the script: changing it installs the worker again, which caches',
                'the fallbacks again in the same cache.'
            );
        }
        $declaration = $section
            ->code($offlineFallback)
            ->render();

        $this->logger->debug('Offline fallback rule added.', [
            'declaration' => $declaration,
        ]);

        return $declaration;
    }

    public function setLogger(LoggerInterface $logger): void
    {
        $this->logger = $logger;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializerOptions(bool $debug): array
    {
        $jsonOptions = [
            AbstractObjectNormalizer::SKIP_UNINITIALIZED_VALUES => true,
            AbstractObjectNormalizer::SKIP_NULL_VALUES => true,
            JsonEncode::OPTIONS => JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        ];
        if ($debug) {
            $jsonOptions[JsonEncode::OPTIONS] |= JSON_PRETTY_PRINT;
        }

        return $jsonOptions;
    }

    /**
     * The version is written into the code, never into a comment, so that changing it changes the script whatever
     * the debug mode. Without a version, nothing is written and the script stays as it was.
     */
    private function versionDeclaration(): string
    {
        $version = $this->workbox->offlineFallback->version;
        if ($version === null || $version === '') {
            return '';
        }

        return sprintf(
            "  const offlineFallbackVersion = %s;\n",
            json_encode($version, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
        );
    }
}
