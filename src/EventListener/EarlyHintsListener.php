<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\EventListener;

use SpomkyLabs\PwaBundle\Service\BasePathResolver;
use SpomkyLabs\PwaBundle\Service\ManifestBuilder;
use SpomkyLabs\PwaBundle\Service\ManifestLink;
use SpomkyLabs\PwaBundle\Service\RequestLinks;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\WebLink\Link;

/**
 * Adds Link headers for PWA resources to enable Early Hints (HTTP 103).
 *
 * When using a server that supports Early Hints (FrankenPHP, Caddy, etc.),
 * these Link headers will be sent as 103 responses before the main response,
 * allowing browsers to start loading critical resources earlier.
 *
 * The manifest is denormalized from the configuration, which is costly: it is
 * built only for a main HTML request asking for a hint that needs it, never in
 * the constructor. The bundle registers this listener only when early hints are
 * enabled.
 *
 * The manifest is preloaded with the URL and the credentials mode of the link the
 * pwa() Twig function renders (see ManifestLink), as a browser uses a preload only
 * for the request it matches. Its "{locale}" placeholder is replaced with the
 * locale of the request: the listener runs after the locale listener of
 * HttpKernel (priority 16), which sets the locale of the route. The "Link" header
 * is written on the response anyway, so running later costs nothing.
 *
 * @see https://symfony.com/blog/new-in-symfony-6-3-early-hints
 */
#[AsEventListener(event: 'kernel.request', priority: 14)]
final readonly class EarlyHintsListener
{
    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        private ManifestBuilder $manifestBuilder,
        #[Autowire(param: 'spomky_labs_pwa.early_hints.config')]
        private array $config,
        #[Autowire(param: 'spomky_labs_pwa.manifest.public_url')]
        private string $manifestPublicUrl,
        private BasePathResolver $basePathResolver,
        private null|AssetMapperInterface $assetMapper = null,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        if (! (bool) ($this->config['enabled'] ?? false)) {
            return;
        }

        if (! $event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();

        // Don't add hints for non-HTML requests
        $acceptHeader = $request->headers->get('Accept', '');
        if (! str_contains((string) $acceptHeader, 'text/html')) {
            return;
        }

        $links = $this->collectLinks($request);
        if ($links === []) {
            return;
        }

        RequestLinks::add($request, $links);
    }

    /**
     * @return array<Link>
     */
    private function collectLinks(Request $request): array
    {
        $preloadManifest = (bool) ($this->config['preload_manifest'] ?? true);
        $preloadServiceWorker = (bool) ($this->config['preload_serviceworker'] ?? false);
        $preconnectCdn = (bool) ($this->config['preconnect_workbox_cdn'] ?? true);
        if (! $preloadManifest && ! $preloadServiceWorker && ! $preconnectCdn) {
            return [];
        }

        $manifest = $this->manifestBuilder->create();
        $links = [];

        // Preload manifest if enabled
        if ($manifest->enabled && $preloadManifest) {
            $manifestUrl = ManifestLink::href(
                $this->manifestPublicUrl,
                $request->getLocale(),
                $this->assetMapper,
                $this->basePathResolver
            );
            $links[] = (new Link(Link::REL_PRELOAD, $manifestUrl))
                ->withAttribute('as', 'fetch')
                ->withAttribute('crossorigin', ManifestLink::crossOrigin($manifest));
        }

        // Preload service worker if enabled
        $serviceWorker = $manifest->serviceWorker;
        if ($serviceWorker !== null && $serviceWorker->enabled && $preloadServiceWorker) {
            $swUrl = $this->basePathResolver->prefix('/' . trim($serviceWorker->dest, '/'));
            $links[] = (new Link(Link::REL_PRELOAD, $swUrl))
                ->withAttribute('as', 'script');
        }

        // Preconnect to Workbox CDN if using CDN
        if ($serviceWorker !== null
            && $serviceWorker->workbox->enabled
            && $serviceWorker->workbox->config->useCDN
            && $preconnectCdn) {
            $links[] = (new Link(Link::REL_PRECONNECT, 'https://storage.googleapis.com'))
                ->withAttribute('crossorigin', true);
        }

        return $links;
    }
}
