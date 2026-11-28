<?php

declare(strict_types=1);

use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;

/**
 * @param array<mixed> $icons
 * @return list<array<mixed>>
 */
function expandIcons(array $icons): array
{
    $expandedIcons = [];
    foreach ($icons as $icon) {
        if (! is_array($icon)) {
            $icon = [
                'src' => $icon,
            ];
        }
        if (! array_key_exists('sizes', $icon) || ! is_array($icon['sizes'])) {
            $expandedIcons[] = $icon;
            continue;
        }

        foreach ($icon['sizes'] as $size) {
            $expandedIcon = $icon;
            $expandedIcon['sizes'] = [$size];
            $expandedIcons[] = $expandedIcon;
        }
    }

    return $expandedIcons;
}

function getIconsNode(string $info): ArrayNodeDefinition
{
    $treeBuilder = new TreeBuilder('icons');
    $node = $treeBuilder->getRootNode();
    assert($node instanceof ArrayNodeDefinition);
    $node->info($info)
        ->treatFalseLike([])
        ->treatTrueLike([])
        ->treatNullLike([]);
    configureIconPrototype($node->arrayPrototype());

    return $node;
}

/**
 * The same icons, declined per locale. Unlike the textual members, they cannot be derived from the translation
 * catalogues and therefore have to be configured explicitly.
 */
function getLocalizedIconsNode(string $info): ArrayNodeDefinition
{
    $treeBuilder = new TreeBuilder('icons_localized');
    $node = $treeBuilder->getRootNode();
    assert($node instanceof ArrayNodeDefinition);
    $node->info($info)
        ->useAttributeAsKey('locale')
        ->normalizeKeys(false)
        ->treatFalseLike([])
        ->treatTrueLike([])
        ->treatNullLike([]);

    $localeNode = $node->arrayPrototype();
    $localeNode
        ->beforeNormalization()
        ->ifArray()
        ->then(static fn (array $v): array => expandIcons($v))
        ->end();
    configureIconPrototype($localeNode->arrayPrototype());

    return $node;
}

function configureIconPrototype(ArrayNodeDefinition $prototype): void
{
    $prototype
        ->beforeNormalization()
        ->ifString()
        ->then(static fn (string $v): array => [
            'src' => $v,
        ])
        ->end()
        ->children()
        ->scalarNode('src')
        ->isRequired()
        ->info(
            'The path to the icon. Can be served by Asset Mapper, an absolute path or a Symfony UX Icon (if the bundle is installed).'
        )
        ->example(['icon/logo.svg', '/path/to/my/logo.png', 'logos:pwa'])
        ->end()
        ->arrayNode('sizes')
        ->beforeNormalization()
        ->ifTrue(is_int(...))
        ->then(static fn (int $v): array => [$v])
        ->end()
        ->beforeNormalization()
        ->ifTrue(is_string(...))
        ->then(static function (string $v): array {
            if ($v === 'any') {
                return [0];
            }

            return [(int) $v];
        })
        ->end()
        ->info(
            'The sizes of the icon. 16 means 16x16, 32 means 32x32, etc. 0 means "any" (i.e. it is a vector image).'
        )
        ->example([['16', '32']])
        ->integerPrototype()
        ->end()
        ->end()
        ->scalarNode('background_color')
        ->defaultNull()
        ->info(
            'The background color of the application. If this value is not defined and that of the Manifest section is, the value of the latter will be used.'
        )
        ->example(['red', '#f5ef06'])
        ->end()
        ->integerNode('border_radius')
        ->defaultNull()
        ->min(1)
        ->max(50)
        ->info('The border radius of the icon.')
        ->end()
        ->integerNode('image_scale')
        ->defaultNull()
        ->min(1)
        ->max(100)
        ->info('The scale of the icon.')
        ->end()
        ->scalarNode('type')
        ->info('The icon mime type.')
        ->example(['image/webp', 'image/png'])
        ->end()
        ->scalarNode('format')
        ->info('The icon format. When set, the "type" option is ignored and the image will be converted.')
        ->example(['image/webp', 'image/png'])
        ->end()
        ->scalarNode('purpose')
        ->info('The purpose of the icon.')
        ->example(['any', 'maskable', 'monochrome'])
        ->end()
        ->arrayNode('svg_attr')
        ->useAttributeAsKey('name')
        ->info('Additional attributes to put to the SVG root')
        // ->arrayPrototype()
        ->variablePrototype()
        ->end()
        // ->end()
        ->end()
        ->end()
        ->end();
}

function getFaviconNode(string $nodeName, string $info): ArrayNodeDefinition
{
    $treeBuilder = new TreeBuilder($nodeName);
    $node = $treeBuilder->getRootNode();
    assert($node instanceof ArrayNodeDefinition);
    $node
        ->info($info)
        ->children()
        ->scalarNode('src')
        ->isRequired()
        ->info(
            'The path to the icon. Can be served by Asset Mapper, an absolute path or a Symfony UX Icon (if the bundle is installed).'
        )
        ->example(['icon/logo.svg', '/path/to/my/logo.png', 'logos:pwa'])
        ->end()
        ->scalarNode('background_color')
        ->defaultNull()
        ->info(
            'The background color of the application. If this value is not defined and that of the Manifest section is, the value of the latter will be used.'
        )
        ->example(['red', '#f5ef06'])
        ->end()
        ->integerNode('border_radius')
        ->defaultNull()
        ->min(1)
        ->max(50)
        ->info('The border radius of the icon.')
        ->end()
        ->integerNode('image_scale')
        ->defaultNull()
        ->min(1)
        ->max(100)
        ->info('The scale of the icon.')
        ->end()
        ->arrayNode('svg_attr')
        ->useAttributeAsKey('name')
        ->info('Additional attributes to put to the SVG root')
                // ->arrayPrototype()
        ->variablePrototype()
        ->end()
                // ->end()
        ->end()
        ->end()
        ->end();

    return $node;
}

/**
 * The parameters one kind of favicon file may change. Unlike a theme, nothing is required: a value left out
 * is taken from the theme the file is generated for.
 */
function getFaviconOverrideNode(string $nodeName, string $info): ArrayNodeDefinition
{
    $treeBuilder = new TreeBuilder($nodeName);
    $node = $treeBuilder->getRootNode();
    assert($node instanceof ArrayNodeDefinition);
    $node
        ->info($info)
        ->children()
        ->scalarNode('src')
        ->defaultNull()
        ->info(
            'The path to the icon. Can be served by Asset Mapper, an absolute path or a Symfony UX Icon (if the bundle is installed). Falls back to the favicon of the color scheme the icon is generated for.'
        )
        ->example(['icon/logo.svg', '/path/to/my/logo.png', 'logos:pwa'])
        ->end()
        ->scalarNode('background_color')
        ->defaultNull()
        ->info(
            'The background color of the icon. Falls back to the favicon one, then to the one declared in the Manifest section.'
        )
        ->example(['red', '#f5ef06'])
        ->end()
        ->integerNode('border_radius')
        ->defaultNull()
        ->min(1)
        ->max(50)
        ->info('The border radius of the icon. Falls back to the favicon one.')
        ->end()
        ->integerNode('image_scale')
        ->defaultNull()
        ->min(1)
        ->max(100)
        ->info('The scale of the icon. Falls back to the favicon one.')
        ->end()
        ->end()
        ->end();

    return $node;
}
