<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Tests\Functional;

use function is_array;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SpomkyLabs\PwaBundle\Dto\Manifest;
use SpomkyLabs\PwaBundle\EventListener\EarlyHintsListener;
use SpomkyLabs\PwaBundle\EventListener\ResourceHintsListener;
use SpomkyLabs\PwaBundle\Tests\CountingDenormalizer;
use SpomkyLabs\PwaBundle\Tests\HintsKernel;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\EventListener\LocaleListener;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The "early_hints" and "resource_hints" sections are turned into a "Link" header (RFC 8288) on the response to a
 * main request for an HTML page, which a server or a CDN supporting it can also send as Early Hints (RFC 8297).
 * Disabled, they cost nothing: no listener runs, and the manifest is not built. The manifest is preloaded with the URL
 * and the credentials mode of the link the pwa() Twig function renders, the locale of the route included: a preload is
 * only used by the request it matches.
 *
 * @see https://github.com/Spomky-Labs/pwa-bundle/issues/554
 *
 * @internal
 */
final class HintsListenersTest extends TestCase
{
    private const MANIFEST_PRELOAD = '</site.webmanifest>; rel="preload"; as="fetch"; crossorigin="use-credentials"';

    private const RESOURCE_HINTS = [
        'enabled' => true,
        'auto_preconnect' => false,
        'preconnect' => ['https://api.example.com'],
        'dns_prefetch' => ['https://analytics.example.com'],
        'preload' => [
            [
                'href' => '/fonts/font.woff2',
                'as' => 'font',
                'type' => 'font/woff2',
            ],
        ],
    ];

    private const RESOURCE_HINTS_HEADER = '<https://api.example.com>; rel="preconnect"; crossorigin,'
        . '<https://analytics.example.com>; rel="dns-prefetch",'
        . '</fonts/font.woff2>; rel="preload"; as="font"; type="font/woff2"; crossorigin="anonymous"';

    private null|HintsKernel $kernel = null;

    protected function tearDown(): void
    {
        if ($this->kernel !== null) {
            $this->kernel->shutdown();
            (new Filesystem())->remove($this->kernel->getDirectory());
            $this->kernel = null;
        }
        parent::tearDown();
    }

    #[Test]
    public function theEarlyHintsPreloadTheManifestOfAnHtmlPage(): void
    {
        // Given
        $kernel = $this->boot('manifest', [
            'early_hints' => [
                'enabled' => true,
            ],
            'manifest' => [
                'enabled' => true,
            ],
        ]);

        // When
        $response = $this->handle($kernel, self::htmlRequest('/html-page'));

        // Then
        static::assertSame([self::MANIFEST_PRELOAD], $response->headers->all('link'));
        static::assertSame(1, $this->countManifestBuilds($kernel));
    }

    #[Test]
    public function theEarlyHintsPreloadTheServiceWorkerWhenAskedTo(): void
    {
        // Given
        $kernel = $this->boot('service_worker', [
            'early_hints' => [
                'enabled' => true,
                'preload_serviceworker' => true,
            ],
            'manifest' => [
                'enabled' => true,
            ],
            'serviceworker' => [
                'enabled' => true,
                'src' => 'sw.js',
            ],
        ]);

        // When
        $response = $this->handle($kernel, self::htmlRequest('/html-page'));

        // Then
        static::assertSame(
            [self::MANIFEST_PRELOAD . ',</sw.js>; rel="preload"; as="script"'],
            $response->headers->all('link')
        );
    }

    #[Test]
    public function theEarlyHintsUseTheBasePath(): void
    {
        // Given
        $kernel = $this->boot('base_path', [
            'early_hints' => [
                'enabled' => true,
            ],
            'manifest' => [
                'enabled' => true,
            ],
        ]);
        $request = Request::create('/MyProject/html-page', server: [
            'SCRIPT_FILENAME' => '/MyProject/index.php',
            'SCRIPT_NAME' => '/MyProject/index.php',
            'PHP_SELF' => '/MyProject/index.php',
            'HTTP_ACCEPT' => 'text/html',
        ]);
        static::assertSame('/MyProject', $request->getBasePath());

        // When
        $response = $this->handle($kernel, $request);

        // Then
        static::assertSame(
            ['</MyProject/site.webmanifest>; rel="preload"; as="fetch"; crossorigin="use-credentials"'],
            $response->headers->all('link')
        );
    }

    #[Test]
    public function theResourceHintsAreSentWithAnHtmlPage(): void
    {
        // Given
        $kernel = $this->boot('resource_hints', [
            'resource_hints' => self::RESOURCE_HINTS,
            'manifest' => [
                'enabled' => true,
            ],
        ]);

        // When
        $response = $this->handle($kernel, self::htmlRequest('/html-page'));

        // Then
        static::assertSame([self::RESOURCE_HINTS_HEADER], $response->headers->all('link'));
        static::assertSame(0, $this->countManifestBuilds($kernel));
    }

    #[Test]
    public function theResourceHintsAreSentOnceWithAPageRenderingThePwaFunction(): void
    {
        // Given
        $kernel = $this->boot('resource_hints_pwa', [
            'resource_hints' => self::RESOURCE_HINTS,
        ]);

        // When
        $response = $this->handle($kernel, self::htmlRequest('/html-page-with-pwa'));

        // Then
        static::assertSame([self::RESOURCE_HINTS_HEADER], $response->headers->all('link'));
    }

    #[Test]
    public function theEarlyHintsComeBeforeTheResourceHints(): void
    {
        // Given
        $kernel = $this->boot('both', [
            'early_hints' => [
                'enabled' => true,
            ],
            'resource_hints' => self::RESOURCE_HINTS,
            'manifest' => [
                'enabled' => true,
            ],
        ]);

        // When
        $response = $this->handle($kernel, self::htmlRequest('/html-page'));

        // Then
        static::assertSame(
            [self::MANIFEST_PRELOAD . ',' . self::RESOURCE_HINTS_HEADER],
            $response->headers->all('link')
        );
    }

    #[Test]
    public function theListenersAreRegisteredWithThePrioritiesOfTheirAttributes(): void
    {
        // Given
        $kernel = $this->boot('priorities', [
            'early_hints' => [
                'enabled' => true,
            ],
            'resource_hints' => self::RESOURCE_HINTS,
            'manifest' => [
                'enabled' => true,
            ],
        ]);

        // When
        $priorities = $this->requestListenerPriorities($kernel);

        // Then
        static::assertSame([
            EarlyHintsListener::class => 14,
            ResourceHintsListener::class => 13,
        ], $priorities);
        static::assertSame(0, $this->countManifestBuilds($kernel));
    }

    #[Test]
    public function theEarlyHintsRunOnceTheLocaleOfTheRouteIsKnown(): void
    {
        // Given
        $kernel = $this->boot('after_locale', [
            'early_hints' => [
                'enabled' => true,
            ],
            'manifest' => [
                'enabled' => true,
            ],
        ]);

        // When
        $priorities = $this->requestListenerPriorities($kernel);

        // Then
        static::assertLessThan($this->localeListenerPriority($kernel), $priorities[EarlyHintsListener::class] ?? null);
    }

    #[Test]
    public function theEarlyHintsPreloadTheManifestOfTheLocaleOfTheRoute(): void
    {
        // Given
        $kernel = $this->boot('locale', [
            'early_hints' => [
                'enabled' => true,
            ],
            'manifest' => [
                'enabled' => true,
                'public_url' => '/site.{locale}.webmanifest',
            ],
        ], [
            'default_locale' => 'en',
            'enabled_locales' => ['en', 'fr'],
        ]);

        // When
        $response = $this->handle($kernel, self::htmlRequest('/fr/localized-page-with-pwa'));

        // Then
        static::assertSame(['/site.fr.webmanifest', 'use-credentials'], self::manifestLinkOf($response));
        static::assertSame(
            ['</site.fr.webmanifest>; rel="preload"; as="fetch"; crossorigin="use-credentials"'],
            $response->headers->all('link')
        );
    }

    #[Test]
    public function theEarlyHintsPreloadTheManifestWithTheCredentialsModeOfItsLink(): void
    {
        // Given
        $kernel = $this->boot('credentials', [
            'early_hints' => [
                'enabled' => true,
            ],
            'manifest' => [
                'enabled' => true,
                'use_credentials' => false,
            ],
        ]);

        // When
        $response = $this->handle($kernel, self::htmlRequest('/html-page-with-pwa'));

        // Then
        static::assertSame(['/site.webmanifest', 'anonymous'], self::manifestLinkOf($response));
        static::assertSame(
            ['</site.webmanifest>; rel="preload"; as="fetch"; crossorigin="anonymous"'],
            $response->headers->all('link')
        );
    }

    #[Test]
    public function nothingRunsWhenTheHintsAreDisabled(): void
    {
        // Given
        $kernel = $this->boot('disabled', [
            'manifest' => [
                'enabled' => true,
            ],
        ]);

        // When
        $response = $this->handle($kernel, self::htmlRequest('/html-page'));

        // Then
        static::assertFalse($response->headers->has('Link'));
        static::assertSame([], $this->requestListenerPriorities($kernel));
        static::assertSame(0, $this->countManifestBuilds($kernel));
    }

    #[Test]
    public function nothingIsSentWithANonHtmlResponse(): void
    {
        // Given
        $kernel = $this->boot('non_html', [
            'early_hints' => [
                'enabled' => true,
            ],
            'resource_hints' => self::RESOURCE_HINTS,
            'manifest' => [
                'enabled' => true,
            ],
        ]);
        $request = Request::create('/html-page', server: [
            'HTTP_ACCEPT' => 'application/json',
        ]);

        // When
        $response = $this->handle($kernel, $request);

        // Then
        static::assertFalse($response->headers->has('Link'));
        static::assertSame(0, $this->countManifestBuilds($kernel));
    }

    #[Test]
    public function nothingIsGivenToASubRequest(): void
    {
        // Given
        $kernel = $this->boot('sub_request', [
            'early_hints' => [
                'enabled' => true,
            ],
            'resource_hints' => self::RESOURCE_HINTS,
            'manifest' => [
                'enabled' => true,
            ],
        ]);
        $request = self::htmlRequest('/html-page');

        // When
        $response = $kernel->handle($request, HttpKernelInterface::SUB_REQUEST);

        // Then
        static::assertFalse($request->attributes->has('_links'));
        static::assertFalse($response->headers->has('Link'));
        static::assertSame(0, $this->countManifestBuilds($kernel));
    }

    /**
     * @param array<string, mixed> $pwaConfig
     * @param array<string, mixed> $frameworkConfig
     */
    private function boot(string $name, array $pwaConfig, array $frameworkConfig = []): HintsKernel
    {
        $this->kernel = new HintsKernel($name, $pwaConfig, $frameworkConfig);
        $this->kernel->boot();

        return $this->kernel;
    }

    private function handle(HintsKernel $kernel, Request $request): Response
    {
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);

        return $response;
    }

    private function countManifestBuilds(HintsKernel $kernel): int
    {
        $denormalizer = $kernel->getContainer()
            ->get(CountingDenormalizer::class);
        static::assertInstanceOf(CountingDenormalizer::class, $denormalizer);

        return $denormalizer->count(Manifest::class);
    }

    /**
     * @return array<class-string, int|null> the priority of the PWA listeners of the "kernel.request" event
     */
    private function requestListenerPriorities(HintsKernel $kernel): array
    {
        $dispatcher = $kernel->getContainer()
            ->get('event_dispatcher');
        static::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        $priorities = [];
        foreach ($dispatcher->getListeners(KernelEvents::REQUEST) as $listener) {
            $object = is_array($listener) ? $listener[0] : $listener;
            if ($object instanceof EarlyHintsListener || $object instanceof ResourceHintsListener) {
                $priorities[$object::class] = $dispatcher->getListenerPriority(KernelEvents::REQUEST, $listener);
            }
        }

        return $priorities;
    }

    /**
     * The priority of the listener of HttpKernel that sets the locale of the request from the "_locale" of its route.
     */
    private function localeListenerPriority(HintsKernel $kernel): int
    {
        $dispatcher = $kernel->getContainer()
            ->get('event_dispatcher');
        static::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        foreach ($dispatcher->getListeners(KernelEvents::REQUEST) as $listener) {
            if (is_array($listener) && $listener[0] instanceof LocaleListener && $listener[1] === 'onKernelRequest') {
                $priority = $dispatcher->getListenerPriority(KernelEvents::REQUEST, $listener);
                static::assertIsInt($priority);

                return $priority;
            }
        }

        static::fail('The locale listener of HttpKernel is not registered.');
    }

    /**
     * @return array{string, string} the URL and the credentials mode of the manifest link the pwa() Twig function renders
     */
    private static function manifestLinkOf(Response $response): array
    {
        static::assertSame(1, preg_match(
            '/<link rel="manifest" href="([^"]+)" crossorigin="([^"]+)">/',
            (string) $response->getContent(),
            $matches
        ));

        return [$matches[1], $matches[2]];
    }

    private static function htmlRequest(string $uri): Request
    {
        return Request::create($uri, server: [
            'HTTP_ACCEPT' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
        ]);
    }
}
