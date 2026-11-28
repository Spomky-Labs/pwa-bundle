<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\CompilerPass;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Reference;

/**
 * @internal
 */
final class LoggerCompilerPass implements CompilerPassInterface
{
    public const TAG = 'spomky_labs_pwa.can_log';

    /**
     * The Monolog channel the bundle logs to when no logger is configured.
     */
    public const CHANNEL = 'pwa';

    /**
     * The pass has to run after ResolveInstanceofConditionalsPass (priority 100), which gives the services their
     * tag, and before the LoggerChannelPass of MonologBundle (priority 0), which hands the services tagged
     * "monolog.logger" the logger of their channel. At the same priority as the latter, the order of the two
     * would depend on the order the bundles are registered in.
     */
    public const PRIORITY = 1;

    public function process(ContainerBuilder $container): void
    {
        $services = $container->findTaggedServiceIds(self::TAG);

        if ($container->has('spomky_labs_pwa.logger')) {
            // The service named by "pwa.logger", as it is.
            $logger = new Reference('spomky_labs_pwa.logger');
            foreach ($services as $id => $tags) {
                $container->findDefinition($id)
                    ->addMethodCall('setLogger', [$logger]);
            }

            return;
        }

        // The default logger of the application. The call is dropped when there is none, and the
        // service keeps its null logger.
        $logger = new Reference('logger', ContainerInterface::IGNORE_ON_INVALID_REFERENCE);
        // MonologBundle swaps that reference for the logger of the channel.
        $hasMonolog = $container->hasDefinition('monolog.logger');
        foreach ($services as $id => $tags) {
            $definition = $container->findDefinition($id);
            $definition->addMethodCall('setLogger', [$logger]);
            if ($hasMonolog) {
                $definition->addTag('monolog.logger', [
                    'channel' => self::CHANNEL,
                ]);
            }
        }
    }
}
