<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\EventListener;

use SpomkyLabs\PwaBundle\Service\RequestLinks;
use SpomkyLabs\PwaBundle\Service\ResourceHintsBuilder;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;

/**
 * Adds Resource Hints Link headers early in the request cycle.
 *
 * This allows compatible servers (FrankenPHP, Caddy) to send HTTP 103 Early Hints
 * responses with preconnect, dns-prefetch, and preload hints before the main
 * response is ready.
 *
 * The bundle registers this listener only when resource hints are enabled. It runs
 * right after EarlyHintsListener, so that the hints keep their order in the "Link"
 * header.
 *
 * @see https://developer.chrome.com/docs/web-platform/early-hints
 */
#[AsEventListener(event: 'kernel.request', priority: 13)]
final readonly class ResourceHintsListener
{
    public function __construct(
        private ResourceHintsBuilder $resourceHintsBuilder,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        if (! $this->resourceHintsBuilder->isEnabled()) {
            return;
        }

        if (! $event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();

        // Only add hints for HTML requests
        $acceptHeader = $request->headers->get('Accept', '');
        if (! str_contains((string) $acceptHeader, 'text/html')) {
            return;
        }

        $links = $this->resourceHintsBuilder->getLinks();
        if ($links === []) {
            return;
        }

        RequestLinks::add($request, $links);
    }
}
