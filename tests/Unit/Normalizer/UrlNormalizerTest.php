<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Tests\Unit\Normalizer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SpomkyLabs\PwaBundle\Dto\Url;
use SpomkyLabs\PwaBundle\Normalizer\UrlNormalizer;
use SpomkyLabs\PwaBundle\Service\BasePathResolver;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\Routing\Generator\CompiledUrlGenerator;
use Symfony\Component\Routing\Generator\Dumper\CompiledUrlGeneratorDumper;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Serializer\Normalizer\TranslatableNormalizer;

/**
 * The locale a manifest is compiled for reaches the routes that use it, and only them: a route without a
 * `{_locale}` placeholder must not get a `?_locale=` query string (#547).
 *
 * Every test runs against both URL generators of the Routing component: the one that reads the route
 * collection and the compiled one the framework router uses.
 *
 * @internal
 */
final class UrlNormalizerTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function generators(): iterable
    {
        yield 'UrlGenerator' => [UrlGenerator::class];
        yield 'CompiledUrlGenerator' => [CompiledUrlGenerator::class];
    }

    #[Test]
    #[DataProvider('generators')]
    public function aRouteWithoutTheLocalePlaceholderGetsNoLocaleQueryParameter(string $generatorClass): void
    {
        // Given
        $normalizer = $this->normalizer($this->generator($generatorClass));

        // When
        $url = $normalizer->normalize(Url::create('homepage'), 'json', $this->localeContext('fr'));

        // Then
        static::assertSame('/homepage', $url);
    }

    #[Test]
    #[DataProvider('generators')]
    public function aRouteWhoseLocaleIsOnlyADefaultGetsNoLocaleQueryParameter(string $generatorClass): void
    {
        // Given
        $normalizer = $this->normalizer($this->generator($generatorClass));

        // When
        $url = $normalizer->normalize(Url::create('legal_notice'), 'json', $this->localeContext('fr'));

        // Then
        static::assertSame('/legal-notice', $url);
    }

    #[Test]
    #[DataProvider('generators')]
    public function theExplicitParametersAreKeptAndNoLocaleIsAdded(string $generatorClass): void
    {
        // Given
        $normalizer = $this->normalizer($this->generator($generatorClass));
        $data = Url::create('agenda', [
            'date' => '2026-12-25',
            'utm_source' => 'pwa',
        ]);

        // When
        $url = $normalizer->normalize($data, 'json', $this->localeContext('fr'));

        // Then
        static::assertSame('/agenda/2026-12-25?utm_source=pwa', $url);
    }

    #[Test]
    #[DataProvider('generators')]
    public function withoutANormalizationLocaleTheRouteTakesTheLocaleOfTheRouterContext(string $generatorClass): void
    {
        // Given
        $generator = $this->generator($generatorClass);
        $generator->getContext()
            ->setParameter('_locale', 'de');
        $normalizer = $this->normalizer($generator);

        // When
        $url = $normalizer->normalize(Url::create('offline_page'), 'json', []);

        // Then
        static::assertSame('/de/offline', $url);
    }

    #[Test]
    #[DataProvider('generators')]
    public function aRouteWithTheLocalePlaceholderGetsTheLocaleInItsPath(string $generatorClass): void
    {
        // Given
        $normalizer = $this->normalizer($this->generator($generatorClass));

        // When
        $url = $normalizer->normalize(Url::create('offline_page'), 'json', $this->localeContext('fr'));

        // Then
        static::assertSame('/fr/offline', $url);
    }

    #[Test]
    #[DataProvider('generators')]
    public function aRouteWithTheLocalePlaceholderInItsHostGetsTheLocaleInItsHost(string $generatorClass): void
    {
        // Given
        $normalizer = $this->normalizer($this->generator($generatorClass));
        $data = Url::create('contact', [], UrlGeneratorInterface::ABSOLUTE_URL);

        // When
        $url = $normalizer->normalize($data, 'json', $this->localeContext('fr'));

        // Then
        static::assertSame('http://fr.example.com/contact', $url);
    }

    #[Test]
    #[DataProvider('generators')]
    public function aLocalizedRouteResolvesToTheVariantOfTheLocale(string $generatorClass): void
    {
        // Given
        $normalizer = $this->normalizer($this->generator($generatorClass));

        // When
        $french = $normalizer->normalize(Url::create('about'), 'json', $this->localeContext('fr'));
        $english = $normalizer->normalize(Url::create('about'), 'json', $this->localeContext('en'));

        // Then
        static::assertSame('/a-propos', $french);
        static::assertSame('/about', $english);
    }

    #[Test]
    #[DataProvider('generators')]
    public function anExplicitLocaleParameterWinsOverTheNormalizationLocale(string $generatorClass): void
    {
        // Given
        $normalizer = $this->normalizer($this->generator($generatorClass));
        $data = Url::create('offline_page', [
            '_locale' => 'de',
        ]);

        // When
        $url = $normalizer->normalize($data, 'json', $this->localeContext('fr'));

        // Then
        static::assertSame('/de/offline', $url);
    }

    #[Test]
    #[DataProvider('generators')]
    public function aPathThatIsNotARouteIsReturnedUnchanged(string $generatorClass): void
    {
        // Given
        $normalizer = $this->normalizer($this->generator($generatorClass));

        // When
        $path = $normalizer->normalize(Url::create('/agenda'), 'json', $this->localeContext('fr'));
        $absolute = $normalizer->normalize(Url::create('https://example.com/app'), 'json', $this->localeContext('fr'));

        // Then
        static::assertSame('/agenda', $path);
        static::assertSame('https://example.com/app', $absolute);
    }

    #[Test]
    #[DataProvider('generators')]
    public function theParametersOfTheRouterContextAreLeftAsTheyWere(string $generatorClass): void
    {
        // Given
        $withLocale = $this->generator($generatorClass);
        $withLocale->getContext()
            ->setParameter('_locale', 'en');
        $withoutLocale = $this->generator($generatorClass);

        // When
        $this->normalizer($withLocale)
            ->normalize(Url::create('homepage'), 'json', $this->localeContext('fr'));
        $this->normalizer($withLocale)
            ->normalize(Url::create('unknown_route'), 'json', $this->localeContext('fr'));
        $this->normalizer($withoutLocale)
            ->normalize(Url::create('homepage'), 'json', $this->localeContext('fr'));
        $this->normalizer($withoutLocale)
            ->normalize(Url::create('unknown_route'), 'json', $this->localeContext('fr'));

        // Then
        static::assertSame([
            '_locale' => 'en',
        ], $withLocale->getContext()->getParameters());
        static::assertSame([], $withoutLocale->getContext()->getParameters());
    }

    /**
     * @param string $generatorClass UrlGenerator::class or CompiledUrlGenerator::class
     */
    private function generator(string $generatorClass): UrlGeneratorInterface
    {
        $routes = new RouteCollection();
        $routes->add('homepage', new Route('/homepage'));
        $routes->add('legal_notice', new Route('/legal-notice', [
            '_locale' => 'en',
        ]));
        $routes->add('agenda', new Route('/agenda/{date}'));
        $routes->add('offline_page', new Route('/{_locale}/offline', [], [
            '_locale' => 'en|fr|de',
        ]));
        $routes->add('contact', new Route('/contact', [], [
            '_locale' => 'en|fr|de',
        ], [], '{_locale}.example.com'));
        foreach ([
            'en' => '/about',
            'fr' => '/a-propos',
        ] as $locale => $path) {
            $routes->add('about.' . $locale, new Route($path, [
                '_locale' => $locale,
                '_canonical_route' => 'about',
            ], [
                '_locale' => $locale,
            ]));
        }

        $context = new RequestContext();
        if ($generatorClass === CompiledUrlGenerator::class) {
            return new CompiledUrlGenerator((new CompiledUrlGeneratorDumper($routes))->getCompiledRoutes(), $context);
        }

        return new UrlGenerator($routes, $context);
    }

    private function normalizer(UrlGeneratorInterface $generator): UrlNormalizer
    {
        return new UrlNormalizer($generator, static::createStub(AssetMapperInterface::class), new BasePathResolver());
    }

    /**
     * @return array<string, string>
     */
    private function localeContext(string $locale): array
    {
        return [
            TranslatableNormalizer::NORMALIZATION_LOCALE_KEY => $locale,
        ];
    }
}
