<?php

declare(strict_types=1);

use SpomkyLabs\PwaBundle\CachingStrategy\CacheStrategyInterface;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;

return static function (DefinitionConfigurator $definition): void {
    $definition->rootNode()
        ->children()
        ->arrayNode('serviceworker')
        ->canBeEnabled()
        ->beforeNormalization()
        ->ifString()
        ->then(static fn (string $v): array => [
            'enabled' => true,
            'src' => $v,
            'dest' => '/sw.js',
            'scope' => '/',
        ])
        ->end()
        ->children()
        ->scalarNode('src')
        ->info('The path to the service worker source file. Can be served by Asset Mapper.')
        ->example('script/sw.js')
        ->end()
        ->scalarNode('dest')
        ->cannotBeEmpty()
        ->defaultValue('/sw.js')
        ->info('The public URL to the service worker.')
        ->example('/sw.js')
        ->end()
        ->booleanNode('skip_waiting')
        ->defaultFalse()
        ->info('Whether to skip waiting for the service worker to be activated.')
        ->end()
        ->scalarNode('scope')
        ->cannotBeEmpty()
        ->defaultValue('/')
        ->info('The scope of the service worker.')
        ->example('/app/')
        ->end()
        ->booleanNode('use_cache')
        ->defaultTrue()
        ->info('Whether the service worker should use the cache.')
        ->end()
        ->arrayNode('workbox')
        ->info('The configuration of the workbox.')
        ->canBeDisabled()
        ->beforeNormalization()
        ->ifTrue(is_array(...))
        ->then(static function (array $v): array {
            if (isset($v['asset_cache'])) {
                return $v;
            }
            $v['asset_cache'] = [
                'enabled' => true,
                'cache_name' => $v['asset_cache_name'] ?? 'assets',
                'regex' => $v['static_regex'] ?? '/\.(css|js|json|xml|txt|map|ico|png|jpe?g|gif|svg|webp|bmp)$/',
            ];

            return $v;
        })
        ->end()
        ->beforeNormalization()
        ->ifTrue(is_array(...))
        ->then(static function (array $v): array {
            if (isset($v['image_cache'])) {
                return $v;
            }
            $v['image_cache'] = [
                'enabled' => true,
                'cache_name' => $v['image_cache_name'] ?? 'images',
                'regex' => $v['image_regex'] ?? '/\.(ico|png|jpe?g|gif|svg|webp|bmp)$/',
                'max_entries' => $v['max_image_cache_entries'] ?? 60,
                'max_age' => $v['max_image_age'] ?? 60 * 60 * 24 * 365,
            ];

            return $v;
        })
        ->end()
        ->beforeNormalization()
        ->ifTrue(is_array(...))
        ->then(static function (array $v): array {
            if (isset($v['font_cache'])) {
                return $v;
            }
            $v['font_cache'] = [
                'enabled' => true,
                'cache_name' => $v['font_cache_name'] ?? 'fonts',
                'regex' => $v['font_regex'] ?? '/\.(ttf|eot|otf|woff2)$/',
                'max_entries' => $v['max_font_cache_entries'] ?? 60,
                'max_age' => $v['max_font_age'] ?? 60 * 60 * 24 * 365,
            ];

            return $v;
        })
        ->end()
        ->beforeNormalization()
        ->ifTrue(is_array(...))
        ->then(static function (array $v): array {
            if (isset($v['resource_caches'])) {
                return $v;
            }
            $v['resource_caches'] = [[
                'match_callback' => 'navigate',
                'preload_urls' => $v['warm_cache_urls'] ?? [],
                'cache_name' => $v['page_cache_name'] ?? 'pages',
                'network_timeout' => $v['network_timeout_seconds'] ?? 3,
            ]];

            return $v;
        })
        ->end()
        ->beforeNormalization()
        ->ifTrue(is_array(...))
        ->then(static function (array $v): array {
            if (isset($v['config'])) {
                return $v;
            }
            // Only the keys the application actually set are carried over. Writing the whole section with
            // its defaults would make the bundle trigger its own deprecations, for options nobody
            // configured. What is left out is what "WorkboxConfig" already defaults to.
            $config = [];
            foreach (['use_cdn', 'version', 'workbox_public_url'] as $key) {
                if (array_key_exists($key, $v)) {
                    $config[$key] = $v[$key];
                }
            }
            if ($config !== []) {
                $v['config'] = $config;
            }

            return $v;
        })
        ->end()
        ->children()
        ->booleanNode('use_cdn')
        ->defaultFalse()
        ->info('Whether to use the local workbox or the CDN. Deprecated: the bundled files are the supported ones.')
        ->setDeprecated(
            'spomky-labs/phpwa',
            '1.5.0',
            'The "%path%.%node%" option is deprecated and will be removed in 2.0.0. The bundle serves the Workbox version it ships from your own application.'
        )
        ->end()
        ->arrayNode('google_fonts')
        ->canBeDisabled()
        ->children()
        ->scalarNode('cache_prefix')
        ->defaultNull()
        ->info('The cache prefix for the Google fonts.')
        ->end()
        ->scalarNode('max_age')
        ->defaultNull()
        ->info('The maximum age of the Google fonts cache (in seconds).')
        ->end()
        ->integerNode('max_entries')
        ->defaultNull()
        ->info('The maximum number of entries in the Google fonts cache.')
        ->end()
        ->end()
        ->end()
        ->booleanNode('cache_manifest')
        ->defaultTrue()
        ->info('Whether to cache the manifest file.')
        ->end()
        ->scalarNode('version')
        ->defaultValue('7.4.1')
        ->setDeprecated(
            'spomky-labs/phpwa',
            '1.5.0',
            'The "%path%.%node%" option is deprecated and will be removed in 2.0.0. The bundle generates a service worker for the Workbox version it ships, and ships the only one it supports.'
        )
        ->info('The version of workbox. Deprecated: the bundle ships "7.4.1" and generates code for it.')
        ->end()
        ->scalarNode('workbox_public_url')
        ->defaultValue('/workbox')
        ->info('The public path to the local workbox. Only used if use_cdn is false.')
        ->setDeprecated(
            'spomky-labs/phpwa',
            '1.5.0',
            'The "%node%" option is deprecated and will be removed in 2.0.0. use "config.workbox_public_url" instead.'
        )
        ->end()
        ->scalarNode('idb_public_url')
        ->defaultValue('/idb')
        ->info('The public path to the local IndexDB. Only used if use_cdn is false.')
        ->end()
        ->scalarNode('workbox_import_placeholder')
        ->setDeprecated(
            'spomky-labs/phpwa',
            '1.1.0',
            'The "%node%" option is deprecated and will be removed in 2.0.0. No replacement.'
        )
        ->defaultValue('//WORKBOX_IMPORT_PLACEHOLDER')
        ->info('The placeholder for the workbox import. Will be replaced by the workbox import.')
        ->example('//WORKBOX_IMPORT_PLACEHOLDER')
        ->end()
        ->scalarNode('standard_rules_placeholder')
        ->setDeprecated(
            'spomky-labs/phpwa',
            '1.1.0',
            'The "%node%" option is deprecated and will be removed in 2.0.0. No replacement.'
        )
        ->defaultValue('//STANDARD_RULES_PLACEHOLDER')
        ->info('The placeholder for the standard rules. Will be replaced by caching strategies.')
        ->example('//STANDARD_RULES_PLACEHOLDER')
        ->end()
        ->scalarNode('offline_fallback_placeholder')
        ->setDeprecated(
            'spomky-labs/phpwa',
            '1.1.0',
            'The "%node%" option is deprecated and will be removed in 2.0.0. No replacement.'
        )
        ->defaultValue('//OFFLINE_FALLBACK_PLACEHOLDER')
        ->info('The placeholder for the offline fallback. Will be replaced by the URL.')
        ->example('//OFFLINE_FALLBACK_PLACEHOLDER')
        ->end()
        ->scalarNode('widgets_placeholder')
        ->setDeprecated(
            'spomky-labs/phpwa',
            '1.1.0',
            'The "%node%" option is deprecated and will be removed in 2.0.0. No replacement.'
        )
        ->defaultValue('//WIDGETS_PLACEHOLDER')
        ->info('The placeholder for the widgets. Will be replaced by the widgets management events.')
        ->example('//WIDGETS_PLACEHOLDER')
        ->end()
        ->booleanNode('clear_cache')
        ->defaultTrue()
        ->info('Whether to clear the cache during the service worker activation.')
        ->end()
        ->booleanNode('navigation_preload')
        ->defaultFalse()
        ->info(
            'Whether to enable navigation preload. This speeds up navigation requests by making the network request in parallel with service worker boot-up. Note: Do not enable if you are precaching HTML pages (e.g., with offline_fallback or warm_cache_urls), as it would be redundant.'
        )
        ->end()
        ->booleanNode('keep_deprecated_helpers')
        ->defaultTrue()
        ->info(
            'Whether to emit the deprecated service worker helpers (registerPushTask, registerMessageTask, registerNotificationAction, registerPeriodicSyncTask, registerBackgroundFetchTask, registerCacheFirst and the background fetch storage). They are deprecated since 1.6.0 and will be removed in 2.0.0: replace them with plain "self.addEventListener()" calls in your own service worker source, then set this option to false.'
        )
        ->end()
        ->arrayNode('config')
        ->treatNullLike([])
        ->treatFalseLike([])
        ->children()
        ->booleanNode('debug')
        ->defaultTrue()
        ->info('Controls workbox debug logging. Set to false to disable debug mode and logging.')
        ->example([true, false])
        ->end()
        ->scalarNode('version')
        ->defaultValue('7.4.1')
        ->setDeprecated(
            'spomky-labs/phpwa',
            '1.6.0',
            'The "%path%.%node%" option is deprecated and will be removed in 2.0.0. The bundle generates a service worker for the Workbox version it ships, and ships the only one it supports.'
        )
        ->info('The version of workbox. Deprecated: the bundle ships "7.4.1" and generates code for it.')
        ->end()
        ->booleanNode('use_cdn')
        ->defaultFalse()
        ->setDeprecated(
            'spomky-labs/phpwa',
            '1.6.0',
            'The "%path%.%node%" option is deprecated and will be removed in 2.0.0. The bundle serves the Workbox version it ships from your own application.'
        )
        ->info('Whether to use the local workbox or the CDN. Deprecated: the bundled files are the supported ones.')
        ->end()
        ->scalarNode('workbox_public_url')
        ->defaultValue('/workbox')
        ->info('The public path to the local workbox. Only used if use_cdn is false.')
        ->end()
        ->end()
        ->end()
        ->arrayNode('offline_fallback')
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
        ->end()
        ->end()
        ->arrayNode('image_cache')
        ->canBeDisabled()
        ->children()
        ->scalarNode('cache_name')
        ->defaultValue('images')
        ->info('The name of the image cache.')
        ->end()
        ->scalarNode('regex')
        ->defaultValue('/\.(ico|png|jpe?g|gif|svg|webp|bmp)$/')
        ->info('The regex to match the images.')
        ->example('/\.(ico|png|jpe?g|gif|svg|webp|bmp)$/')
        ->end()
        ->integerNode('max_entries')
        ->defaultValue(60)
        ->info('The maximum number of entries in the image cache.')
        ->example([50, 100, 200])
        ->end()
        ->scalarNode('max_age')
        ->defaultValue(60 * 60 * 24 * 365)
        ->info('The maximum number of seconds before the image cache is invalidated.')
        ->example([60 * 60 * 24 * 365, 60 * 60 * 24 * 30, 60 * 60 * 24 * 7])
        ->end()
        ->end()
        ->end()
        ->arrayNode('asset_cache')
        ->canBeDisabled()
        ->children()
        ->scalarNode('cache_name')
        ->defaultValue('assets')
        ->info('The name of the asset cache.')
        ->end()
        ->scalarNode('regex')
        ->defaultValue('/\.(css|js|json|xml|txt|map|ico|png|jpe?g|gif|svg|webp|bmp)$/')
        ->info('The regex to match the assets.')
        ->example('/\.(css|js|json|xml|txt|map|ico|png|jpe?g|gif|svg|webp|bmp)$/')
        ->end()
        ->scalarNode('max_age')
        ->defaultValue(60 * 60 * 24 * 365)
        ->info('The maximum number of seconds before the asset cache is invalidated.')
        ->example([60 * 60 * 24 * 365, 60 * 60 * 24 * 30, 60 * 60 * 24 * 7])
        ->end()
        ->end()
        ->end()
        ->arrayNode('font_cache')
        ->canBeDisabled()
        ->children()
        ->scalarNode('cache_name')
        ->defaultValue('fonts')
        ->info('The name of the font cache.')
        ->end()
        ->scalarNode('regex')
        ->defaultValue('/\.(ttf|eot|otf|woff2)$/')
        ->info('The regex to match the fonts.')
        ->example('/\.(ttf|eot|otf|woff2)$/')
        ->end()
        ->integerNode('max_entries')
        ->defaultValue(60)
        ->info('The maximum number of entries in the image cache.')
        ->example([50, 100, 200])
        ->end()
        ->integerNode('max_age')
        ->defaultValue(60 * 60 * 24 * 365)
        ->info('The maximum number of seconds before the font cache is invalidated.')
        ->example([60 * 60 * 24 * 365, 60 * 60 * 24 * 30, 60 * 60 * 24 * 7])
        ->end()
        ->end()
        ->end()
        ->arrayNode('resource_caches')
        ->treatNullLike([])
        ->treatFalseLike([])
        ->treatTrueLike([])
        ->arrayPrototype()
        ->children()
        ->scalarNode('match_callback')
        ->isRequired()
        ->info('The regex or callback function to match the URLs.')
        ->example(['/^\/api\//', '({url}) url.pathname === "/api/"'])
        ->end()
        ->scalarNode('cache_name')
        ->info('The name of the page cache.')
        ->example(['pages', 'api'])
        ->end()
        ->integerNode('network_timeout')
        ->defaultValue(3)
        ->info(
            'The network timeout in seconds before cache is called (for "NetworkFirst" and "NetworkOnly" strategies).'
        )
        ->example([1, 2, 5])
        ->end()
        ->scalarNode('strategy')
        ->defaultValue('StaleWhileRevalidate')
        ->info(
            'The caching strategy. Only "NetworkFirst", "CacheFirst" and "StaleWhileRevalidate" are supported. StaleWhileRevalidate provides instant page loads with background updates.'
        )
        ->example(['StaleWhileRevalidate', 'NetworkFirst', 'CacheFirst'])
        ->validate()
        ->ifNotInArray(CacheStrategyInterface::STRATEGIES)
        ->thenInvalid(
            'Invalid caching strategy "%s". Should be one of: ' . implode(', ', CacheStrategyInterface::STRATEGIES)
        )
        ->end()
        ->end()
        ->scalarNode('max_entries')
        ->defaultNull()
        ->info('The maximum number of entries in the cache (for "CacheFirst" and "NetworkFirst" strategy only).')
        ->end()
        ->scalarNode('max_age')
        ->defaultNull()
        ->info(
            'The maximum number of seconds before the cache is invalidated (for "CacheFirst" and "NetWorkFirst" strategy only).'
        )
        ->end()
        ->booleanNode('broadcast')
        ->defaultTrue()
        ->info(
            'Whether to broadcast the cache update events (for "StaleWhileRevalidate" strategy only). Enables client notification when content is updated.'
        )
        ->end()
        ->booleanNode('range_requests')
        ->defaultFalse()
        ->info('Whether to support range requests (for "CacheFirst" strategy only).')
        ->end()
        ->arrayNode('cacheable_response_headers')
        ->treatNullLike([])
        ->treatFalseLike([])
        ->treatTrueLike([])
        ->scalarPrototype()
        ->end()
        ->info(
            'The cacheable response headers. If set to ["X-Is-Cacheable" => "true"], only the response with the header "X-Is-Cacheable: true" will be cached.'
        )
        ->end()
        ->arrayNode('cacheable_response_statuses')
        ->treatNullLike([])
        ->treatFalseLike([])
        ->treatTrueLike([])
        ->integerPrototype()
        ->end()
        ->info('The cacheable response statuses. if set to [200], only 200 status will be cached.')
        ->end()
        ->arrayNode('broadcast_headers')
        ->treatNullLike(['Content-Length', 'ETag', 'Last-Modified'])
        ->treatFalseLike(['Content-Length', 'ETag', 'Last-Modified'])
        ->treatTrueLike(['Content-Length', 'ETag', 'Last-Modified'])
        ->defaultValue(['Content-Length', 'ETag', 'Last-Modified'])
        ->scalarPrototype()
        ->end()
        ->end()
        ->arrayNode('preload_urls')
        ->treatNullLike([])
        ->treatFalseLike([])
        ->treatTrueLike([])
        ->info('The URLs to warm the cache. The URLs shall be served by the application.')
        ->arrayPrototype()
        ->beforeNormalization()
        ->ifString()
        ->then(static fn (string $v): array => [
            'path' => $v,
        ])
        ->end()
        ->children()
        ->scalarNode('path')
        ->isRequired()
        ->info('The URL of the shortcut.')
        ->example('app_homepage')
        ->end()
        ->arrayNode('params')
        ->treatFalseLike([])
        ->treatTrueLike([])
        ->treatNullLike([])
        ->prototype('variable')
        ->end()
        ->info('The parameters of the action.')
        ->end()
        ->end()
        ->end()
        ->end()
        ->end()
        ->end()
        ->end()
        ->arrayNode('background_sync')
        ->treatNullLike([])
        ->treatFalseLike([])
        ->treatTrueLike([])
        ->info('The background sync configuration.')
        ->arrayPrototype()
        ->addDefaultsIfNotSet()
        ->children()
        ->scalarNode('queue_name')
        ->isRequired()
        ->info('The name of the queue.')
        ->example(['api-requests', 'image-uploads'])
        ->end()
        ->scalarNode('match_callback')
        ->isRequired()
        ->info('The regex or callback function to match the URLs.')
        ->example(['/\/api\//'])
        ->end()
        ->booleanNode('error_on_4xx')
        ->defaultTrue()
        ->info('Whether to retry the request on 4xx errors.')
        ->end()
        ->booleanNode('error_on_5xx')
        ->defaultTrue()
        ->info('Whether to retry the request on 5xx errors.')
        ->end()
        ->arrayNode('expected_status_codes')
        ->treatNullLike([])
        ->treatFalseLike([])
        ->treatTrueLike([])
        ->info(
            'The expected success status codes. If the response status code is not in the list, the request will be retried.'
        )
        ->integerPrototype()
        ->end()
        ->end()
        ->booleanNode('expect_redirect')
        ->defaultFalse()
        ->info(
            'Whether to expect a redirect (JS response type should be "opaqueredirect" or the "redirected" property is "true").'
        )
        ->end()
        ->scalarNode('method')
        ->defaultValue('POST')
        ->info('The HTTP method.')
        ->example(['POST', 'PUT', 'PATCH', 'DELETE'])
        ->end()
        ->scalarNode('broadcast_channel')
        ->defaultNull()
        ->info('The broadcast channel. Set null to disable.')
        ->example(['channel-1', 'background-sync-events'])
        ->end()
        ->integerNode('max_retention_time')
        ->defaultValue(60 * 24)
        ->info('The maximum retention time in minutes.')
        ->end()
        ->booleanNode('force_sync_fallback')
        ->defaultFalse()
        ->info(
            'If `true`, instead of attempting to use background sync events, always attempt to replay queued request at service worker startup. Most folks will not need this, unless you explicitly target a runtime like Electron that exposes the interfaces for background sync, but does not have a working implementation.'
        )
        ->end()
        ->end()
        ->end()
        ->end()
        ->arrayNode('background_fetch')
        ->canBeEnabled()
        ->setDeprecated(
            'spomky-labs/phpwa',
            '1.6.0',
            'The "%node%" option is deprecated and will be removed in 2.0.0. It imposes an IndexedDB schema and a client/service worker protocol that no application reuses as-is. Handle the "backgroundfetchsuccess" event in your own service worker source instead.'
        )
        ->children()
        ->scalarNode('db_name')
        ->info('The IndexDB name where downloads are stored')
        ->defaultValue('bgfetch-completed')
        ->cannotBeEmpty()
        ->example(['bgfetch-completed', 'bgfetch-downloads'])
        ->end()
        ->append(getUrlNode('progress_url', 'The URL of the progress page.'))
        ->append(getUrlNode('success_url', 'The URL of the success page.'))
        ->scalarNode('success_message')
        ->info('The message to display on success. This message is translated.')
        ->defaultNull()
        ->example(['The download is complete.'])
        ->end()
        ->scalarNode('failure_message')
        ->info('The message to display on success. This message is translated.')
        ->defaultNull()
        ->example(['The download is complete.'])
        ->end()
        ->end()
        ->end()
        ->scalarNode('image_cache_name')
        ->defaultValue('images')
        ->info('The name of the image cache.')
        ->setDeprecated(
            'spomky-labs/phpwa',
            '1.1.0',
            'The "%node%" option is deprecated and will be removed in 2.0.0. Please use "pwa.serviceworker.workbox.image_cache.cache_name" instead.'
        )
        ->end()
        ->scalarNode('font_cache_name')
        ->defaultValue('fonts')
        ->info('The name of the font cache.')
        ->setDeprecated(
            'spomky-labs/phpwa',
            '1.1.0',
            'The "%node%" option is deprecated and will be removed in 2.0.0. Please use "pwa.serviceworker.workbox.font_cache.cache_name" instead.'
        )
        ->end()
        ->scalarNode('page_cache_name')
        ->defaultValue('pages')
        ->info('The name of the page cache.')
        ->setDeprecated(
            'spomky-labs/phpwa',
            '1.1.0',
            'The "%node%" option is deprecated and will be removed in 2.0.0. Please use "pwa.serviceworker.workbox.resource_caches[].cache_name" instead.'
        )
        ->end()
        ->scalarNode('asset_cache_name')
        ->defaultValue('assets')
        ->info('The name of the asset cache.')
        ->setDeprecated(
            'spomky-labs/phpwa',
            '1.1.0',
            'The "%node%" option is deprecated and will be removed in 2.0.0. Please use "pwa.serviceworker.workbox.asset_cache.cache_name" instead.'
        )
        ->end()
        ->append(getUrlNode('page_fallback', 'The URL of the offline page fallback.'))
        ->append(getUrlNode('image_fallback', 'The URL of the offline image fallback.'))
        ->append(getUrlNode('font_fallback', 'The URL of the offline font fallback.'))
        ->scalarNode('image_regex')
        ->defaultValue('/\.(ico|png|jpe?g|gif|svg|webp|bmp)$/')
        ->info('The regex to match the images.')
        ->example('/\.(ico|png|jpe?g|gif|svg|webp|bmp)$/')
        ->setDeprecated(
            'spomky-labs/phpwa',
            '1.1.0',
            'The "%node%" option is deprecated and will be removed in 2.0.0. Please use "pwa.serviceworker.workbox.image_cache.regex" instead.'
        )
        ->end()
        ->scalarNode('static_regex')
        ->defaultValue('/\.(css|js|json|xml|txt|map)$/')
        ->info('The regex to match the static files.')
        ->example('/\.(css|js|json|xml|txt|map)$/')
        ->setDeprecated(
            'spomky-labs/phpwa',
            '1.1.0',
            'The "%node%" option is deprecated and will be removed in 2.0.0. Please use "pwa.serviceworker.workbox.asset_cache.regex" instead.'
        )
        ->end()
        ->scalarNode('font_regex')
        ->defaultValue('/\.(ttf|eot|otf|woff2)$/')
        ->info('The regex to match the static files.')
        ->example('/\.(ttf|eot|otf|woff2)$/')
        ->setDeprecated(
            'spomky-labs/phpwa',
            '1.1.0',
            'The "%node%" option is deprecated and will be removed in 2.0.0. Please use "pwa.serviceworker.workbox.font_cache.regex" instead.'
        )
        ->end()
        ->integerNode('max_image_cache_entries')
        ->defaultValue(60)
        ->info('The maximum number of entries in the image cache.')
        ->example([50, 100, 200])
        ->setDeprecated(
            'spomky-labs/phpwa',
            '1.1.0',
            'The "%node%" option is deprecated and will be removed in 2.0.0. Please use "pwa.serviceworker.workbox.image_cache.max_entries" instead.'
        )
        ->end()
        ->integerNode('max_image_age')
        ->defaultValue(60 * 60 * 24 * 365)
        ->info('The maximum number of seconds before the image cache is invalidated.')
        ->example([60 * 60 * 24 * 365, 60 * 60 * 24 * 30, 60 * 60 * 24 * 7])
        ->setDeprecated(
            'spomky-labs/phpwa',
            '1.1.0',
            'The "%node%" option is deprecated and will be removed in 2.0.0. Please use "pwa.serviceworker.workbox.image_cache.max_age" instead.'
        )
        ->end()
        ->integerNode('max_font_cache_entries')
        ->defaultValue(30)
        ->info('The maximum number of entries in the font cache.')
        ->example([30, 50, 100])
        ->setDeprecated(
            'spomky-labs/phpwa',
            '1.1.0',
            'The "%node%" option is deprecated and will be removed in 2.0.0. Please use "pwa.serviceworker.workbox.font_cache.max_entries" instead.'
        )
        ->end()
        ->integerNode('max_font_age')
        ->defaultValue(60 * 60 * 24 * 365)
        ->info('The maximum number of seconds before the font cache is invalidated.')
        ->example([60 * 60 * 24 * 365, 60 * 60 * 24 * 30, 60 * 60 * 24 * 7])
        ->setDeprecated(
            'spomky-labs/phpwa',
            '1.1.0',
            'The "%node%" option is deprecated and will be removed in 2.0.0. Please use "pwa.serviceworker.workbox.font_cache.max_age" instead.'
        )
        ->end()
        ->integerNode('network_timeout_seconds')
        ->defaultValue(3)
        ->info('The network timeout in seconds before cache is called (for warm cache URLs only).')
        ->example([1, 2, 5])
        ->setDeprecated(
            'spomky-labs/phpwa',
            '1.1.0',
            'The "%node%" option is deprecated and will be removed in 2.0.0. Please use "pwa.serviceworker.workbox.resource_caches[].network_timeout" instead.'
        )
        ->end()
        ->arrayNode('warm_cache_urls')
        ->treatNullLike([])
        ->treatFalseLike([])
        ->treatTrueLike([])
        ->info('The URLs to warm the cache. The URLs shall be served by the application.')
        ->setDeprecated(
            'spomky-labs/phpwa',
            '1.1.0',
            'The "%node%" option is deprecated and will be removed in 2.0.0. Please use "pwa.serviceworker.workbox.resource_caches[].urls" instead.'
        )
        ->arrayPrototype()
        ->beforeNormalization()
        ->ifString()
        ->then(static fn (string $v): array => [
            'path' => $v,
        ])
        ->end()
        ->children()
        ->scalarNode('path')
        ->isRequired()
        ->info('The URL of the shortcut.')
        ->example('app_homepage')
        ->end()
        ->arrayNode('params')
        ->treatFalseLike([])
        ->treatTrueLike([])
        ->treatNullLike([])
        ->prototype('variable')
        ->end()
        ->info('The parameters of the action.')
        ->end()
        ->end()
        ->end()
        ->end()
        ->end()
        ->end()
        ->end()
        ->end()
        ->end()
        ->end();
};
