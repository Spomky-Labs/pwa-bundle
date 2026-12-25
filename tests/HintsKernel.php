<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Tests;

use SpomkyLabs\PwaBundle\Service\ManifestBuilder;
use SpomkyLabs\PwaBundle\SpomkyLabsPwaBundle;
use SpomkyLabs\PwaBundle\Tests\Controller\HintsPagesController;
use function sprintf;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Bundle\BundleInterface;
use Symfony\Component\HttpKernel\Kernel;

/**
 * A kernel whose "pwa" configuration is given by the test, outside the "dev" and "test" environments so that the
 * development server does not compile the manifest on every request.
 *
 * Each instance compiles its container in a directory of its own: a container cached by an earlier run would not see
 * a change made to the bundle since. The manifest builder denormalizes through a CountingDenormalizer, which tells how
 * many times the manifest was built. The test may complete the "framework" configuration, with the enabled locales for
 * instance.
 *
 * @internal
 */
final class HintsKernel extends Kernel implements CompilerPassInterface
{
    private readonly string $directory;

    /**
     * @param array<string, mixed> $pwaConfig
     * @param array<string, mixed> $frameworkConfig
     */
    public function __construct(
        string $name,
        private readonly array $pwaConfig,
        private readonly array $frameworkConfig = [],
    ) {
        parent::__construct('test_hints_' . $name, false);
        $this->directory = sprintf('%s/pwa-bundle-hints-%s', sys_get_temp_dir(), bin2hex(random_bytes(8)));
    }

    public function getDirectory(): string
    {
        return $this->directory;
    }

    public function getCacheDir(): string
    {
        return $this->directory . '/cache';
    }

    public function getLogDir(): string
    {
        return $this->directory . '/log';
    }

    /**
     * @return BundleInterface[]
     */
    public function registerBundles(): array
    {
        return [new FrameworkBundle(), new TwigBundle(), new SpomkyLabsPwaBundle()];
    }

    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        $pwaConfig = $this->pwaConfig;
        $frameworkConfig = $this->frameworkConfig;
        $loader->load(static function (ContainerBuilder $container) use ($pwaConfig, $frameworkConfig): void {
            $container->register(DummyImageProcessor::class, DummyImageProcessor::class)
                ->setAutowired(true)
                ->setAutoconfigured(true);
            $container->register('asset_mapper.local_public_assets_filesystem', TestFilesystem::class)
                ->setAutowired(true);
            $container->register(HintsPagesController::class, HintsPagesController::class)
                ->setAutowired(true)
                ->setPublic(true);
            $container->register(CountingDenormalizer::class, CountingDenormalizer::class)
                ->setArgument('$denormalizer', new Reference('serializer'))
                ->setPublic(true);

            $container->loadFromExtension('framework', [
                'test' => true,
                'secret' => 'test',
                'http_method_override' => true,
                'handle_all_throwables' => true,
                'assets' => [
                    'enabled' => true,
                ],
                'asset_mapper' => [
                    'paths' => [
                        'tests/images' => 'pwa',
                    ],
                ],
                'router' => [
                    'utf8' => true,
                    'resource' => '%kernel.project_dir%/tests/routes.php',
                ],
                ...$frameworkConfig,
            ]);
            $container->loadFromExtension('pwa', [
                'image_processor' => DummyImageProcessor::class,
                ...$pwaConfig,
            ]);
        });
    }

    public function process(ContainerBuilder $container): void
    {
        $container->getDefinition(ManifestBuilder::class)
            ->setArgument('$denormalizer', new Reference(CountingDenormalizer::class));
    }
}
