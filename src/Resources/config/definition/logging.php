<?php

declare(strict_types=1);

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;

return static function (DefinitionConfigurator $definition): void {
    $definition->rootNode()
        ->children()
        ->scalarNode('logger')
        ->defaultNull()
        ->info(
            'The logger service the bundle logs to. If not set, the bundle logs to the default logger of the application, on the "pwa" channel when MonologBundle is installed.'
        )
        ->end()
        ->end();
};
