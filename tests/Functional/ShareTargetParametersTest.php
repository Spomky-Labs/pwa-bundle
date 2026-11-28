<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use SpomkyLabs\PwaBundle\Dto\ShareTargetParameters;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\Serializer\Normalizer\TranslatableNormalizer;
use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * "title", "text" and "url" name the query parameters the shared data is sent in. They are identifiers the
 * receiving endpoint reads, not texts shown to the user: translating them would rename the parameters for each
 * locale, and break the endpoint.
 *
 * @internal
 */
final class ShareTargetParametersTest extends AbstractPwaTestCase
{
    #[Test]
    public static function theParameterNamesAreNotTranslated(): void
    {
        // Given
        $translator = self::getContainer()->get(TranslatorInterface::class);
        static::assertInstanceOf(TranslatorBagInterface::class, $translator);
        $translator->getCatalogue('fr')
            ->add([
                'name' => 'nom',
                'description' => 'description traduite',
            ], 'pwa');
        $serializer = self::getContainer()->get(NormalizerInterface::class);
        static::assertInstanceOf(NormalizerInterface::class, $serializer);
        $parameters = new ShareTargetParameters();
        $parameters->title = 'name';
        $parameters->text = 'description';
        $parameters->url = 'link';

        // When
        $normalized = $serializer->normalize($parameters, 'json', [
            TranslatableNormalizer::NORMALIZATION_LOCALE_KEY => 'fr',
        ]);

        // Then
        static::assertIsArray($normalized);
        static::assertSame('name', $normalized['title']);
        static::assertSame('description', $normalized['text']);
        static::assertSame('link', $normalized['url']);
    }
}
