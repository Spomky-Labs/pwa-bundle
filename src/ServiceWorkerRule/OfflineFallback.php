<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\ServiceWorkerRule;

use function assert;
use function is_array;
use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use SpomkyLabs\PwaBundle\Dto\Asset;
use SpomkyLabs\PwaBundle\Dto\OfflineFallbackPage;
use SpomkyLabs\PwaBundle\Dto\Url;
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
    private const DOCUMENT_FALLBACK = <<<'DOCUMENT_FALLBACK'
  if (dest === 'document' && fallbacks.pageFallback) {
    return await cache.match(fallbacks.pageFallback) ?? Response.error();
  }
DOCUMENT_FALLBACK;

    private const MATCHING_DOCUMENT_FALLBACK = <<<'DOCUMENT_FALLBACK'
  if (dest === 'document') {
    const page = pageFallbacks.find(({ match }) => new RegExp(match).test(request.url))?.page ?? fallbacks.pageFallback;
    if (page) {
      return await cache.match(page) ?? Response.error();
    }
  }
DOCUMENT_FALLBACK;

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
        $pages = $this->workbox->offlineFallback->pages;
        if ($options === [] && $pages === []) {
            return '';
        }
        $pageUrls = array_map(static fn (OfflineFallbackPage $page): Url => $page->page, array_values($pages));
        $urls = $this->urls([...array_values($options), ...$pageUrls], $debug);
        // With pages alone there is no default page, and an empty array would be written "[]", not "{}".
        $fallbacks = $options === []
            ? '{}'
            : $this->serializer->serialize($options, 'json', $this->serializerOptions($debug));
        $version = $this->versionDeclaration();
        [$pageFallbacks, $documentFallback] = $this->documentFallback($pages, $debug);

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
  const fallbacks = {$fallbacks};{$pageFallbacks}

{$documentFallback}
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
        if ($pages !== []) {
            $section->comment(
                'A failed navigation is answered with the first page whose pattern matches its URL, or with the',
                'default page when none matches. The patterns are JavaScript regular expressions.'
            );
        }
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
     * The URLs to cache when the worker installs. A page can be listed more than once, e.g. as the default page and
     * as the page of the default locale, and "cache.addAll()" rejects duplicate requests: the worker would never
     * install.
     *
     * @param array<Url|Asset> $urls
     */
    private function urls(array $urls, bool $debug): string
    {
        $resolved = json_decode(
            $this->serializer->serialize($urls, 'json', $this->serializerOptions(false)),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        assert(is_array($resolved));
        /** @var array<string> $resolved */

        return $this->serializer->serialize(
            array_values(array_unique($resolved)),
            'json',
            $this->serializerOptions($debug)
        );
    }

    /**
     * Without pages, the default page is served to every failed navigation, as it always was. With pages, the first
     * one whose pattern matches the URL of the request is served instead. The patterns are written as JSON strings
     * and compiled by "new RegExp()" when a navigation fails: a pattern is never written as code, and an invalid one
     * cannot prevent the worker from being installed.
     *
     * @param array<OfflineFallbackPage> $pages
     *
     * @return array{string, string} The declaration of the pages, and the code that answers a failed navigation
     */
    private function documentFallback(array $pages, bool $debug): array
    {
        if ($pages === []) {
            return ['', self::DOCUMENT_FALLBACK];
        }

        $pageFallbacks = $this->serializer->serialize(
            array_map(static fn (OfflineFallbackPage $page): array => [
                'page' => $page->page,
                'match' => $page->match,
            ], array_values($pages)),
            'json',
            $this->serializerOptions($debug)
        );

        return [sprintf("\n  const pageFallbacks = %s;", $pageFallbacks), self::MATCHING_DOCUMENT_FALLBACK];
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
