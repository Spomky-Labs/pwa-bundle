<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Tests\Unit\CompilerPass;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use SpomkyLabs\PwaBundle\CompilerPass\LoggerCompilerPass;
use SpomkyLabs\PwaBundle\Service\CanLogInterface;
use SpomkyLabs\PwaBundle\ServiceWorkerRule\SkipWaiting;
use SpomkyLabs\PwaBundle\SpomkyLabsPwaBundle;
use Symfony\Bundle\MonologBundle\DependencyInjection\MonologExtension;
use Symfony\Bundle\MonologBundle\MonologBundle;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * @internal
 */
final class LoggerCompilerPassTest extends TestCase
{
    #[Test]
    public function theConfiguredLoggerIsGivenToTheServicesThatCanLog(): void
    {
        // Given
        $container = new ContainerBuilder();
        $container->setDefinition(LoggerInterface::class, new Definition(NullLogger::class));
        $container->setDefinition('monolog.logger', new Definition(NullLogger::class));
        $container->setDefinition('app.pwa_logger', new Definition(NullLogger::class));
        $container->setAlias('spomky_labs_pwa.logger', 'app.pwa_logger');
        $container->setDefinition('a_rule', (new Definition(NullLogger::class))->addTag(LoggerCompilerPass::TAG));

        // When
        (new LoggerCompilerPass())->process($container);

        // Then
        $definition = $container->getDefinition('a_rule');
        $calls = $definition->getMethodCalls();
        static::assertCount(1, $calls);
        static::assertSame('setLogger', $calls[0][0]);
        static::assertEquals([new Reference('spomky_labs_pwa.logger')], $calls[0][1]);
        // The configured logger is used as it is, whatever its channel.
        static::assertFalse($definition->hasTag('monolog.logger'));
    }

    #[Test]
    public function theDefaultLoggerIsGivenWithoutAConfiguredLogger(): void
    {
        // Given
        $container = new ContainerBuilder();
        $container->setDefinition('logger', new Definition(NullLogger::class));
        $container->setDefinition('a_rule', (new Definition(NullLogger::class))->addTag(LoggerCompilerPass::TAG));

        // When
        (new LoggerCompilerPass())->process($container);

        // Then
        $definition = $container->getDefinition('a_rule');
        $calls = $definition->getMethodCalls();
        static::assertCount(1, $calls);
        static::assertSame('setLogger', $calls[0][0]);
        static::assertEquals(
            [new Reference('logger', ContainerInterface::IGNORE_ON_INVALID_REFERENCE)],
            $calls[0][1]
        );
        static::assertFalse($definition->hasTag('monolog.logger'));
    }

    #[Test]
    public function theServicesAreGivenThePwaChannelWhenMonologIsInstalled(): void
    {
        // Given
        $container = new ContainerBuilder();
        $container->setDefinition('monolog.logger', new Definition(NullLogger::class));
        $container->setAlias('logger', 'monolog.logger');
        $container->setDefinition('a_rule', (new Definition(NullLogger::class))->addTag(LoggerCompilerPass::TAG));

        // When
        (new LoggerCompilerPass())->process($container);

        // Then
        $definition = $container->getDefinition('a_rule');
        static::assertEquals(
            [['setLogger', [new Reference('logger', ContainerInterface::IGNORE_ON_INVALID_REFERENCE)]]],
            $definition->getMethodCalls()
        );
        static::assertSame([
            [
                'channel' => LoggerCompilerPass::CHANNEL,
            ],
        ], $definition->getTag('monolog.logger'));
    }

    #[Test]
    public function nothingIsLoggedWithoutALoggerService(): void
    {
        // Given
        $container = new ContainerBuilder();
        $container->setDefinition(
            'a_rule',
            (new Definition(NullLogger::class))->setPublic(true)->addTag(LoggerCompilerPass::TAG)
        );
        (new SpomkyLabsPwaBundle())->build($container);

        // When
        $container->compile(true);

        // Then
        static::assertSame([], $container->getDefinition('a_rule')->getMethodCalls());
    }

    /**
     * MonologBundle hands the services tagged "monolog.logger" the logger of their channel in a compiler pass of its
     * own. The tag has to be there before it runs, whatever the order the bundles are registered in: here,
     * MonologBundle comes first.
     */
    #[Test]
    public function monologGivesTheServicesTheLoggerOfThePwaChannel(): void
    {
        // Given
        $container = new ContainerBuilder();
        $container->setParameter('kernel.debug', false);
        $container->registerExtension(new MonologExtension());
        $container->loadFromExtension('monolog', [
            'handlers' => [
                'main' => [
                    'type' => 'stream',
                    'path' => 'php://stderr',
                    'channels' => ['!' . LoggerCompilerPass::CHANNEL],
                ],
                'pwa' => [
                    'type' => 'stream',
                    'path' => 'php://stderr',
                    'channels' => [LoggerCompilerPass::CHANNEL],
                ],
            ],
        ]);
        (new MonologBundle())->build($container);
        (new SpomkyLabsPwaBundle())->build($container);
        // Tagged as in the services.php file of the bundle.
        $container->setDefinition('a_rule', (new Definition(SkipWaiting::class))->setInstanceofConditionals([
            CanLogInterface::class => (new ChildDefinition(''))->addTag(LoggerCompilerPass::TAG),
        ]));
        // Only the passes that wire the services: the optimization would inline the loggers.
        $passConfig = $container->getCompilerPassConfig();
        $passConfig->setOptimizationPasses([]);
        $passConfig->setRemovingPasses([]);
        $passConfig->setAfterRemovingPasses([]);

        // When
        $container->compile(true);

        // Then
        static::assertEquals(
            [['setLogger', [new Reference('monolog.logger.pwa', ContainerInterface::IGNORE_ON_INVALID_REFERENCE)]]],
            $container->getDefinition('a_rule')
                ->getMethodCalls()
        );
        static::assertSame(['monolog.handler.pwa'], self::getHandlers($container->getDefinition('monolog.logger.pwa')));
        static::assertSame(['monolog.handler.main'], self::getHandlers($container->getDefinition('monolog.logger')));
    }

    /**
     * @return list<string>
     */
    private static function getHandlers(Definition $logger): array
    {
        $handlers = [];
        foreach ($logger->getMethodCalls() as [$method, $arguments]) {
            if ($method === 'pushHandler') {
                $handlers[] = (string) $arguments[0];
            }
        }

        return $handlers;
    }
}
