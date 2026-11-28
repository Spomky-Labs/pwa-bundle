<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use SpomkyLabs\PwaBundle\Service\ServiceWorkerBuilder;
use SpomkyLabs\PwaBundle\ServiceWorkerRule\OfflineFallback;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * With localized routes, "offline_fallback.page" gives the offline page of a single locale. The pages listed under
 * "offline_fallback.pages" are all cached when the worker installs, and a failed navigation is answered with the
 * first one whose pattern matches its URL, or with the default page.
 *
 * The "offline_fallback_pages" environment of the test application adds the page of the "fr" and "de" locales, and
 * a page whose pattern is full of quotes and backslashes, pointing at the default page.
 *
 * @see https://github.com/Spomky-Labs/pwa-bundle/issues/498
 *
 * @internal
 */
final class OfflineFallbackPagesTest extends KernelTestCase
{
    private const PAGE_FALLBACKS = '[{"page":"/fr/offline","match":"^https?://[^/]+/fr(/|$)"},'
        . '{"page":"/de/offline","match":"^https?://[^/]+/de(/|$)"},'
        . '{"page":"/offline.html","match":"\\\\.html?$|\'\"</script>"}]';

    #[Test]
    public function everyPageIsCachedOnceWhenTheWorkerInstalls(): void
    {
        // Given
        $rule = $this->rule();

        // When
        $script = $rule->process(false);

        // Then
        static::assertStringContainsString(
            'cache.addAll(["/offline.html","/fr/offline","/de/offline"].map(url => new Request(url, { cache: \'reload\' })))',
            $script
        );
    }

    #[Test]
    public function theFirstPageWhosePatternMatchesTheUrlIsServed(): void
    {
        // Given
        $rule = $this->rule();

        // When
        $script = $rule->process(false);

        // Then
        static::assertStringContainsString('const fallbacks = {"pageFallback":"/offline.html"};', $script);
        static::assertStringContainsString('const pageFallbacks = ' . self::PAGE_FALLBACKS . ';', $script);
        static::assertStringContainsString(
            "  if (dest === 'document') {\n"
            . "    const page = pageFallbacks.find(({ match }) => new RegExp(match).test(request.url))?.page ?? fallbacks.pageFallback;\n"
            . "    if (page) {\n"
            . "      return await cache.match(page) ?? Response.error();\n"
            . "    }\n"
            . "  }\n",
            $script
        );
        static::assertStringNotContainsString("dest === 'document' && fallbacks.pageFallback", $script);
    }

    #[Test]
    public function thePatternsAreWrittenAsJavaScriptStrings(): void
    {
        // Given
        $rule = $this->rule();

        // When
        $script = $rule->process(false);
        $debugScript = $rule->process(true);

        // Then
        static::assertStringContainsString('"match":"\\\\.html?$|\'\"</script>"', $script);
        static::assertStringContainsString('"match": "\\\\.html?$|\'\"</script>"', $debugScript);
        foreach ([$script, $debugScript] as $output) {
            static::assertStringNotContainsString('\'"</script>', $output);
            static::assertSame(1, substr_count($output, 'new RegExp('));
            static::assertStringContainsString('new RegExp(match)', $output);
        }
    }

    #[Test]
    public function thePagesAreWrittenInDebugMode(): void
    {
        // Given
        $rule = $this->rule();

        // When
        $script = $rule->process(true);

        // Then
        static::assertStringContainsString("\"page\": \"/fr/offline\",\n        \"match\": \"^https?://[^/]+/fr(/|$)\"", $script);
        static::assertStringContainsString("\"page\": \"/de/offline\",\n        \"match\": \"^https?://[^/]+/de(/|$)\"", $script);
        static::assertStringContainsString("    \"/offline.html\",\n    \"/fr/offline\",\n    \"/de/offline\"\n]", $script);
        static::assertStringContainsString('const page = pageFallbacks.find(', $script);
    }

    #[Test]
    public function thePagesCanBeGivenWithoutDefaultPage(): void
    {
        // Given
        $rule = $this->rule();
        $this->serviceWorkerBuilder()
            ->create()
            ->workbox->offlineFallback->pageFallback = null;

        // When
        $script = $rule->process(false);

        // Then
        static::assertStringContainsString('cache.addAll(["/fr/offline","/de/offline","/offline.html"].map(', $script);
        static::assertStringContainsString('const fallbacks = {};', $script);
        static::assertStringContainsString('const pageFallbacks = ' . self::PAGE_FALLBACKS . ';', $script);
    }

    private function rule(): OfflineFallback
    {
        self::bootKernel([
            'environment' => 'offline_fallback_pages',
        ]);
        $rule = self::getContainer()->get(OfflineFallback::class);
        static::assertInstanceOf(OfflineFallback::class, $rule);

        return $rule;
    }

    private function serviceWorkerBuilder(): ServiceWorkerBuilder
    {
        $builder = self::getContainer()->get(ServiceWorkerBuilder::class);
        static::assertInstanceOf(ServiceWorkerBuilder::class, $builder);

        return $builder;
    }
}
