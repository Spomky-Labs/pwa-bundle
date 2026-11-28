<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\CompilerPass;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * @internal
 */
final class LoggerCompilerPass implements CompilerPassInterface
{
    public const TAG = 'spomky_labs_pwa.can_log';

    public function process(ContainerBuilder $container): void
    {
        if (! $container->has('spomky_labs_pwa.logger')) {
            return;
        }

        // The service named by "pwa.logger", not the application's default logger.
        $logger = new Reference('spomky_labs_pwa.logger');
        $services = $container->findTaggedServiceIds(self::TAG);
        foreach ($services as $id => $tags) {
            $idDefinition = $container->findDefinition($id);
            $idDefinition->addMethodCall('setLogger', [$logger]);
        }
    }
}
