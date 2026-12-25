<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Service;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\WebLink\GenericLinkProvider;
use Symfony\Component\WebLink\Link;

/**
 * Adds links to a request, for the "Link" header the WebLink component writes on its response.
 *
 * A link equal to one the request already carries (same target, relation types and attributes) is left out: the
 * pwa() Twig function gives the resource hints ResourceHintsListener has already given, and both listeners
 * preconnect to the Workbox CDN. Only the links of the WebLink component, the ones the bundle and the Twig functions
 * of WebLink create, are compared.
 *
 * @internal
 */
final class RequestLinks
{
    /**
     * @param array<Link> $links
     */
    public static function add(Request $request, array $links): void
    {
        $linkProvider = $request->attributes->get('_links');
        if (! $linkProvider instanceof GenericLinkProvider) {
            $linkProvider = new GenericLinkProvider();
        }

        foreach ($links as $link) {
            if (! self::contains($linkProvider, $link)) {
                $linkProvider = $linkProvider->withLink($link);
            }
        }

        $request->attributes->set('_links', $linkProvider);
    }

    private static function contains(GenericLinkProvider $linkProvider, Link $link): bool
    {
        $rels = $link->getRels();
        sort($rels);
        $attributes = $link->getAttributes();
        ksort($attributes);

        foreach ($linkProvider->getLinks() as $existing) {
            if (! $existing instanceof Link) {
                continue;
            }
            $existingRels = $existing->getRels();
            sort($existingRels);
            $existingAttributes = $existing->getAttributes();
            ksort($existingAttributes);

            if ($existing->getHref() === $link->getHref()
                && $existingRels === $rels
                && $existingAttributes === $attributes) {
                return true;
            }
        }

        return false;
    }
}
