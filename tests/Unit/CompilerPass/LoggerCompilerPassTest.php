<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Tests\Unit\CompilerPass;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use SpomkyLabs\PwaBundle\CompilerPass\LoggerCompilerPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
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
        $container->setDefinition('app.pwa_logger', new Definition(NullLogger::class));
        $container->setAlias('spomky_labs_pwa.logger', 'app.pwa_logger');
        $container->setDefinition('a_rule', (new Definition(NullLogger::class))->addTag(LoggerCompilerPass::TAG));

        // When
        (new LoggerCompilerPass())->process($container);

        // Then
        $calls = $container->getDefinition('a_rule')
            ->getMethodCalls();
        static::assertCount(1, $calls);
        static::assertSame('setLogger', $calls[0][0]);
        static::assertEquals([new Reference('spomky_labs_pwa.logger')], $calls[0][1]);
    }

    #[Test]
    public function nothingIsLoggedWithoutAConfiguredLogger(): void
    {
        // Given
        $container = new ContainerBuilder();
        $container->setDefinition(LoggerInterface::class, new Definition(NullLogger::class));
        $container->setDefinition('a_rule', (new Definition(NullLogger::class))->addTag(LoggerCompilerPass::TAG));

        // When
        (new LoggerCompilerPass())->process($container);

        // Then
        static::assertSame([], $container->getDefinition('a_rule')->getMethodCalls());
    }
}
