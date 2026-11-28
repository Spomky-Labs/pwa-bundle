<?php

declare(strict_types=1);

use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;

require_once __DIR__ . '/url_node.php';

/**
 * The offline fallbacks. They are configured under "pwa.serviceworker.offline_fallback" and, until 2.0.0, under the
 * deprecated "pwa.serviceworker.workbox.offline_fallback": both places take exactly the same options.
 *
 * The node has no default: it is only present in the processed configuration when the application wrote it.
 */
function getOfflineFallbackNode(string $info): ArrayNodeDefinition
{
    $treeBuilder = new TreeBuilder('offline_fallback');
    $node = $treeBuilder->getRootNode();
    assert($node instanceof ArrayNodeDefinition);
    $node
        ->info($info)
        ->treatNullLike([])
        ->treatFalseLike([])
        ->treatTrueLike([])
        ->children()
        ->scalarNode('cache_name')
        ->info('The name of the offline cache.')
        ->defaultValue('offline')
        ->example(['offline', 'fallback'])
        ->end()
        ->scalarNode('version')
        ->defaultNull()
        ->info(
            'The version of the offline fallbacks, written into the service worker. The fallbacks are cached when the worker installs, and browsers install a worker again only when its script changes. Change this value when a fallback changes but its URL does not: the worker is installed again and caches the fallbacks again, in the same cache.'
        )
        ->example(['1', '2025-01-15'])
        ->beforeNormalization()
        ->ifTrue(static fn (mixed $v): bool => is_int($v))
        ->then(static fn (int $v): string => (string) $v)
        ->end()
        ->validate()
        ->ifTrue(static fn (mixed $v): bool => $v !== null && ! is_string($v))
        ->thenInvalid('The offline fallback version must be a string, %s given.')
        ->end()
        ->end()
        ->append(getUrlNode('page', 'The URL of the offline page fallback.'))
        ->arrayNode('pages')
        ->info(
            'Offline pages chosen by the URL of the failed navigation, e.g. one per locale. All of them are cached when the worker installs. The first page whose "match" pattern matches the URL is served; "page" is served when none matches.'
        )
        ->example([
            [
                'page' => [
                    'path' => 'app_offline',
                    'params' => [
                        '_locale' => 'fr',
                    ],
                ],
                'match' => '^https?://[^/]+/fr(/|$)',
            ],
        ])
        ->arrayPrototype()
        ->children()
        ->append(
            getUrlNode(
                'page',
                'The URL of the offline page, as for "page": a URL, a route name with its parameters, or an asset.'
            )->isRequired()
        )
        ->scalarNode('match')
        ->isRequired()
        ->cannotBeEmpty()
        ->info(
            'A JavaScript regular expression, written without delimiters or flags. It is given to "new RegExp()" and tested against the full URL of the failed navigation, e.g. "https://example.com/fr/products?page=2", so anchor it after the host to match a path prefix.'
        )
        ->example(['^https?://[^/]+/fr(/|$)', '/de/'])
        ->validate()
        ->ifTrue(static fn (mixed $v): bool => ! is_string($v))
        ->thenInvalid('The offline page "match" pattern must be a string, %s given.')
        ->end()
        ->end()
        ->end()
        ->end()
        ->end()
        ->append(getUrlNode('image', 'The URL of the offline image fallback.'))
        ->append(getUrlNode('font', 'The URL of the offline font fallback.'))
        ->end();

    return $node;
}
