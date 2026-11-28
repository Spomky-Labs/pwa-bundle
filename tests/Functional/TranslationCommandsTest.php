<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SpomkyLabs\PwaBundle\Tests\LocalizedManifestKernel;
use Symfony\Bundle\FrameworkBundle\Command\TranslationDebugCommand;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The translatable strings of the PWA configuration are read by debug:translation and translation:extract, which
 * otherwise only scan the PHP code and the Twig templates.
 *
 * @see https://github.com/Spomky-Labs/pwa-bundle/issues/486
 *
 * @internal
 */
final class TranslationCommandsTest extends TestCase
{
    /**
     * Every key of tests/translations/pwa+intl-icu.fr.yaml.
     */
    private const MANIFEST = [
        'name' => 'pwa.name',
        'short_name' => 'pwa.short_name',
        'description' => 'pwa.description',
        'shortcuts' => [
            [
                'name' => 'pwa.shortcuts.agenda',
                'url' => '/agenda',
            ],
        ],
    ];

    private null|LocalizedManifestKernel $kernel = null;

    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        $this->kernel = null;
        parent::tearDown();
    }

    #[Test]
    public function theTranslationsOfTheConfiguredKeysAreNotReportedAsUnused(): void
    {
        // Given
        $commandTester = $this->createCommandTester('used', 'debug:translation', self::MANIFEST);

        // When
        $commandTester->execute([
            'locale' => 'fr',
            '--domain' => 'pwa',
            '--only-unused' => true,
        ]);

        // Then
        $commandTester->assertCommandIsSuccessful();
        $display = $commandTester->getDisplay();
        static::assertStringNotContainsString('unused', $display);
        static::assertStringNotContainsString('pwa.name', $display);
    }

    #[Test]
    public function theConfiguredStringsWithoutTranslationAreReportedAsMissing(): void
    {
        // Given
        $commandTester = $this->createCommandTester('missing', 'debug:translation', [
            ...self::MANIFEST,
            'description' => 'A sausage application',
        ]);

        // When
        $commandTester->execute([
            'locale' => 'fr',
            '--domain' => 'pwa',
            '--only-missing' => true,
        ]);

        // Then
        static::assertSame(TranslationDebugCommand::EXIT_CODE_MISSING, $commandTester->getStatusCode());
        $display = $commandTester->getDisplay();
        static::assertMatchesRegularExpression('/missing\s+pwa\s+A sausage application/', $display);
        static::assertStringNotContainsString('pwa.name', $display);
    }

    #[Test]
    public function theStringsAreReportedInTheConfiguredTranslationDomain(): void
    {
        // Given
        $manifest = [
            'name' => 'app.name',
            'shortcuts' => [
                [
                    'name' => 'app.shortcuts.agenda',
                    'url' => '/agenda',
                ],
            ],
        ];
        $commandTester = $this->createCommandTester('domain', 'debug:translation', $manifest, [
            'translation_domain' => 'app',
        ]);

        // When
        $appStatusCode = $commandTester->execute([
            'locale' => 'fr',
            '--domain' => 'app',
            '--only-unused' => true,
        ]);
        $pwaStatusCode = $commandTester->execute([
            'locale' => 'fr',
            '--domain' => 'pwa',
            '--only-unused' => true,
        ]);

        // Then
        static::assertSame(0, $appStatusCode);
        // The keys of the default domain are no longer used by the configuration.
        static::assertSame(TranslationDebugCommand::EXIT_CODE_UNUSED, $pwaStatusCode);
        static::assertMatchesRegularExpression('/unused\s+pwa\s+pwa\.name/', $commandTester->getDisplay());
    }

    #[Test]
    public function theConfiguredStringsAreExtracted(): void
    {
        // Given
        $commandTester = $this->createCommandTester('extract', 'translation:extract', [
            ...self::MANIFEST,
            'description' => 'A sausage application',
        ]);

        // When
        $commandTester->execute([
            'locale' => 'fr',
            '--domain' => 'pwa',
            '--dump-messages' => true,
        ]);

        // Then
        $commandTester->assertCommandIsSuccessful();
        static::assertStringContainsString('* A sausage application', $commandTester->getDisplay());
    }

    /**
     * @param array<string, mixed> $manifestConfig
     * @param array<string, mixed> $bundleConfig
     */
    private function createCommandTester(
        string $name,
        string $command,
        array $manifestConfig,
        array $bundleConfig = [],
    ): CommandTester {
        $this->kernel = new LocalizedManifestKernel('translation_' . $name, $manifestConfig, $bundleConfig);
        $application = new Application($this->kernel);

        return new CommandTester($application->find($command));
    }
}
