<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Tests\Functional;

use function array_keys;
use const E_DEPRECATED;
use const E_USER_DEPRECATED;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use SpomkyLabs\PwaBundle\Service\ServiceWorkerCompiler;
use SpomkyLabs\PwaBundle\SpomkyLabsPwaBundle;
use SpomkyLabs\PwaBundle\Tests\ServiceWorkerKernel;
use Symfony\Component\Config\Definition\Configuration;
use Symfony\Component\Config\Definition\Processor;

/**
 * "~", "true" and "false" are the shorthands canBeDisabled() gives the Workbox section. The normalization
 * closures filling in its default caches, the navigate page cache among them, only read arrays, and
 * canBeDisabled() turns a shorthand into one only after them. Each shorthand has to resolve, and compile,
 * like the section it stands for all the same.
 *
 * @internal
 */
final class WorkboxShorthandTest extends TestCase
{
    private null|ServiceWorkerKernel $kernel = null;

    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        $this->kernel = null;
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{null|bool, array<string, mixed>}>
     */
    public static function dataShorthands(): iterable
    {
        yield '~' => [null, []];
        yield 'true' => [true, [
            'enabled' => true,
        ]];
        yield 'false' => [false, [
            'enabled' => false,
        ]];
    }

    /**
     * @return iterable<string, array{null|bool|array<string, mixed>}>
     */
    public static function dataEnabled(): iterable
    {
        yield '~' => [null];
        yield 'true' => [true];
        yield '{}' => [[]];
    }

    /**
     * @return iterable<string, array{bool|array<string, mixed>}>
     */
    public static function dataDisabled(): iterable
    {
        yield 'false' => [false];
        yield '{enabled: false}' => [[
            'enabled' => false,
        ]];
    }

    /**
     * @param array<string, mixed> $section
     */
    #[Test]
    #[DataProvider('dataShorthands')]
    public function aShorthandResolvesLikeTheSectionItStandsFor(null|bool $shorthand, array $section): void
    {
        static::assertEquals($this->resolve($section), $this->resolve($shorthand));
    }

    /**
     * @param null|bool|array<string, mixed> $workbox
     */
    #[Test]
    #[DataProvider('dataEnabled')]
    public function anEnabledSectionGetsTheDefaultPageCache(null|bool|array $workbox): void
    {
        $resolved = $this->resolve($workbox);

        static::assertTrue($resolved['enabled']);
        static::assertIsArray($resolved['resource_caches']);
        static::assertCount(1, $resolved['resource_caches']);
        static::assertIsArray($resolved['resource_caches'][0]);
        static::assertSame('navigate', $resolved['resource_caches'][0]['match_callback']);
        static::assertSame('pages', $resolved['resource_caches'][0]['cache_name']);
        static::assertSame(3, $resolved['resource_caches'][0]['network_timeout']);
        static::assertSame([], $resolved['resource_caches'][0]['preload_urls']);
    }

    /**
     * Like "{}", "~" writes no "config" section, so none of its deprecated options is reported.
     *
     * @param null|bool|array<string, mixed> $workbox
     */
    #[Test]
    #[DataProvider('dataEnabled')]
    #[DataProvider('dataDisabled')]
    public function aShorthandTriggersNoDeprecation(null|bool|array $workbox): void
    {
        $deprecations = [];
        set_error_handler(static function (int $level, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;

            return true;
        }, E_USER_DEPRECATED | E_DEPRECATED);
        try {
            $resolved = $this->resolve($workbox);
        } finally {
            restore_error_handler();
        }

        static::assertSame([], $deprecations);
        static::assertArrayNotHasKey('config', $resolved);
    }

    /**
     * "~" is an empty section, not "enabled: true": in a file loaded after one disabling Workbox, it leaves
     * Workbox disabled, as "{}" does. A boolean is the "enabled" flag, and wins.
     */
    #[Test]
    public function aLaterShorthandOnlyChangesTheEnabledFlagWhenItIsABoolean(): void
    {
        $disabled = [
            'enabled' => false,
        ];

        static::assertFalse($this->resolve($disabled, null)['enabled']);
        static::assertFalse($this->resolve($disabled, [])['enabled']);
        static::assertTrue($this->resolve($disabled, true)['enabled']);
    }

    /**
     * @param null|bool|array<string, mixed> $workbox
     */
    #[Test]
    #[DataProvider('dataEnabled')]
    public function anEnabledSectionCompilesWorkboxAndThePageCache(null|bool|array $workbox): void
    {
        $files = $this->compile($workbox);
        $serviceWorker = $files['/sw.js'];

        static::assertStringContainsString("importScripts('/workbox/workbox-sw.js')", $serviceWorker);
        static::assertStringContainsString("cacheName: registerCacheName('pages')", $serviceWorker);
        static::assertStringContainsString("if (request.mode !== 'navigate') {", $serviceWorker);
        static::assertArrayHasKey('/workbox/workbox-sw.js', $files);
        static::assertSame($this->compile([])['/sw.js'], $serviceWorker);
    }

    /**
     * @param bool|array<string, mixed> $workbox
     */
    #[Test]
    #[DataProvider('dataDisabled')]
    public function aDisabledSectionCompilesNoWorkbox(bool|array $workbox): void
    {
        $files = $this->compile($workbox);

        static::assertSame(['/sw.js'], array_keys($files));
        static::assertStringNotContainsString('importScripts', $files['/sw.js']);
        static::assertStringNotContainsString('workbox.', $files['/sw.js']);
    }

    /**
     * The "pwa.serviceworker.workbox" section of an application, one file after the other.
     *
     * @return array<string, mixed>
     */
    private function resolve(mixed ...$workbox): array
    {
        $configs = [];
        foreach ($workbox as $section) {
            $configs[] = [
                'serviceworker' => [
                    'enabled' => true,
                    'src' => 'sw.js',
                    'workbox' => $section,
                ],
            ];
        }

        $processed = (new Processor())->processConfiguration(
            new Configuration(new SpomkyLabsPwaBundle(), null, 'pwa'),
            $configs
        );
        static::assertIsArray($processed['serviceworker']);
        static::assertIsArray($processed['serviceworker']['workbox']);

        return $processed['serviceworker']['workbox'];
    }

    /**
     * @return array<string, string> the compiled files, by public URL
     */
    private function compile(mixed $workbox): array
    {
        $this->kernel?->shutdown();
        $this->kernel = new ServiceWorkerKernel(md5(serialize($workbox)), $workbox);
        $this->kernel->boot();
        $container = $this->kernel->getContainer()
            ->get('test.service_container');
        static::assertInstanceOf(ContainerInterface::class, $container);
        $compiler = $container->get(ServiceWorkerCompiler::class);
        static::assertInstanceOf(ServiceWorkerCompiler::class, $compiler);

        $files = [];
        foreach ($compiler->getFiles() as $url => $file) {
            $files[$url] = $file->getData();
        }

        return $files;
    }
}
