<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Tests\Functional;

use Monolog\Logger;
use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use SpomkyLabs\PwaBundle\Service\FileCompiler;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Without "pwa.logger", the bundle logs to the default logger of the application. The test application leaves the
 * option out, and registers MonologBundle before the bundle.
 *
 * @internal
 */
final class DefaultLoggerTest extends KernelTestCase
{
    #[Test]
    public function theServicesLogOnThePwaChannel(): void
    {
        // Given
        static::bootKernel();

        // When
        $compiler = static::getContainer()->get(FileCompiler::class);

        // Then
        static::assertInstanceOf(FileCompiler::class, $compiler);
        $logger = (new ReflectionProperty(FileCompiler::class, 'logger'))->getValue($compiler);
        static::assertInstanceOf(Logger::class, $logger);
        static::assertSame('pwa', $logger->getName());
        static::assertNotSame([], $logger->getHandlers());
    }
}
