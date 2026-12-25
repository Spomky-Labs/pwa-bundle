<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Normalizer;

use function assert;
use const FILTER_VALIDATE_URL;
use SpomkyLabs\PwaBundle\Dto\Url;
use SpomkyLabs\PwaBundle\Service\BasePathResolver;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\Serializer\Normalizer\TranslatableNormalizer;
use Throwable;

final class UrlNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly AssetMapperInterface $assetMapper,
        private readonly BasePathResolver $basePathResolver,
    ) {
    }

    public function normalize(mixed $data, ?string $format = null, array $context = []): string
    {
        assert($data instanceof Url);

        // If the path is a valid URL, we return it directly
        if (str_starts_with($data->path, '/') && filter_var($data->path, FILTER_VALIDATE_URL) !== false) {
            return $data->path;
        }

        // If the path is an asset, we return the public path
        $asset = $this->assetMapper->getAsset($data->path);
        if ($asset !== null) {
            return $this->basePathResolver->prefix($asset->publicPath);
        }

        // Otherwise, we try to generate the URL. The URL generator already takes the base path into account.
        return $this->generate($data, $context[TranslatableNormalizer::NORMALIZATION_LOCALE_KEY] ?? null);
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof Url;
    }

    /**
     * @return array<class-string, bool>
     */
    public function getSupportedTypes(?string $format): array
    {
        return [
            Url::class => true,
        ];
    }

    /**
     * Generates the URL of a route, or returns the path as is when it cannot be generated.
     *
     * The locale the document is normalized for reaches the generator as a parameter of its request context,
     * the way the HttpKernel LocaleListener hands the locale of the current request to the router, and not as
     * a route parameter: the generator puts every route parameter that is not a variable of the route in the
     * query string, which gave `?_locale=xx` to `start_url` and to every other route without a `{_locale}`
     * placeholder (#547). A context parameter only fills the `{_locale}` variable of the path or of the host
     * and selects the variant of a localized route; an explicit `_locale` in the parameters of the URL still
     * wins over it.
     *
     * The parameters of the request context are restored as they were afterwards, so the locale does not leak
     * into the URLs the application generates next. They are restored as a whole: a `_locale` parameter set
     * back to null would replace the default value of a `{_locale}` variable.
     */
    private function generate(Url $data, mixed $locale): string
    {
        $requestContext = $this->urlGenerator->getContext();
        $previousParameters = $requestContext->getParameters();
        if ($locale !== null) {
            $requestContext->setParameter('_locale', $locale);
        }

        try {
            return $this->urlGenerator->generate($data->path, $data->params, $data->pathTypeReference);
        } catch (Throwable) {
            return $data->path;
        } finally {
            $requestContext->setParameters($previousParameters);
        }
    }
}
