<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Tests\Functional;

use function count;
use const E_USER_DEPRECATED;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SpomkyLabs\PwaBundle\Dto\ServiceWorker;
use SpomkyLabs\PwaBundle\Dto\Workbox;
use SpomkyLabs\PwaBundle\Service\ServiceWorkerBuilder;
use SpomkyLabs\PwaBundle\ServiceWorkerRule\WorkboxDeprecatedHelpers;
use SpomkyLabs\PwaBundle\SpomkyLabsPwaBundle;
use function str_contains;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

/**
 * The deprecated service worker helpers are reported twice: by the extension, as long as
 * "keep_deprecated_helpers" is left to true, and by each helper when the service worker calls it.
 * Both have to name the same helpers, or an application reading the first one migrates only part of
 * its source and finds out about the rest in the browser console.
 */
final class DeprecatedHelpersDeprecationTest extends TestCase
{
    private const SERVICE_WORKER = [
        'enabled' => true,
        'src' => 'sw.js',
    ];

    #[Test]
    public function keepingTheDeprecatedHelpersIsDeprecated(): void
    {
        $deprecations = $this->load([
            'serviceworker' => self::SERVICE_WORKER,
        ]);

        static::assertSame([
            'Since spomky-labs/pwa-bundle 1.6.0: The service worker helpers "registerCacheFirst", "registerMessageTask", "registerPushTask", "registerNotificationAction", "registerPeriodicSyncTask", "registerBackgroundFetchTask", "openBackgroundFetchDatabase", "structuredPushNotificationSupport", "simplePushNotificationSupport" and "notifyPeriodicSyncClients" are deprecated and will be removed in 2.0.0. Replace them with plain "self.addEventListener()" calls in your own service worker source, then set "pwa.serviceworker.workbox.keep_deprecated_helpers" to false.',
        ], $deprecations);
    }

    #[Test]
    public function theDeprecationNamesEveryHelperThatWarnsWhenCalled(): void
    {
        $deprecations = $this->load([
            'serviceworker' => self::SERVICE_WORKER,
        ]);
        static::assertCount(1, $deprecations);

        $listed = mb_substr($deprecations[0], 0, (int) mb_strpos($deprecations[0], ' are deprecated'));
        preg_match_all('/"([A-Za-z]+)"/', $listed, $listedNames);
        preg_match_all("/reportDeprecatedHelper\\('([A-Za-z]+)'/", $this->deprecatedHelpers(), $warningNames);

        static::assertNotSame([], $warningNames[1]);
        static::assertEqualsCanonicalizing($warningNames[1], $listedNames[1]);
        static::assertCount(count($warningNames[1]), $listedNames[1], 'a helper is listed twice');
    }

    /**
     * @param array<string, mixed> $configuration
     */
    #[Test]
    #[DataProvider('withoutDeprecatedHelpers')]
    public function anApplicationEmittingNoDeprecatedHelperIsNotDeprecated(array $configuration): void
    {
        static::assertSame([], $this->load($configuration));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function withoutDeprecatedHelpers(): iterable
    {
        yield 'no configuration' => [[]];
        yield 'helpers switched off' => [[
            'serviceworker' => [
                ...self::SERVICE_WORKER,
                'workbox' => [
                    'keep_deprecated_helpers' => false,
                ],
            ],
        ]];
        yield 'workbox disabled' => [[
            'serviceworker' => [
                ...self::SERVICE_WORKER,
                'workbox' => [
                    'enabled' => false,
                ],
            ],
        ]];
        yield 'service worker disabled' => [[
            'serviceworker' => [
                ...self::SERVICE_WORKER,
                'enabled' => false,
            ],
        ]];
    }

    /**
     * Loads the bundle extension, as the kernel does when it builds the container.
     *
     * @param array<string, mixed> $configuration
     *
     * @return list<string> the deprecations about the service worker helpers
     */
    private function load(array $configuration): array
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'test');
        // Read before Symfony 8.0 to set up the config builders, which the bundle does not use: nothing is
        // written there.
        $container->setParameter('kernel.build_dir', sys_get_temp_dir());
        $extension = (new SpomkyLabsPwaBundle())->getContainerExtension();
        static::assertNotNull($extension);

        $deprecations = [];
        set_error_handler(static function (int $level, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;

            return true;
        }, E_USER_DEPRECATED);

        try {
            $extension->load([$configuration], $container);
        } finally {
            restore_error_handler();
        }

        return array_values(array_filter(
            $deprecations,
            static fn (string $message): bool => str_contains($message, 'service worker helpers')
        ));
    }

    /**
     * The code emitted while the deprecated helpers are kept, Workbox enabled.
     */
    private function deprecatedHelpers(): string
    {
        $serviceWorker = new ServiceWorker();
        $serviceWorker->workbox = new Workbox();
        $serviceWorker->workbox->enabled = true;

        $denormalizer = $this->createMock(DenormalizerInterface::class);
        $denormalizer
            ->method('denormalize')
            ->willReturn($serviceWorker);

        return (new WorkboxDeprecatedHelpers(new ServiceWorkerBuilder($denormalizer, [])))->process();
    }
}
