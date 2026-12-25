<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Tests;

use SpomkyLabs\PwaBundle\Service\FaviconsBuilder;
use SpomkyLabs\PwaBundle\Service\ManifestBuilder;
use SpomkyLabs\PwaBundle\Service\ServiceWorkerBuilder;
use SpomkyLabs\PwaBundle\SpomkyLabsPwaBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\MonologBundle\MonologBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Bundle\BundleInterface;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\UX\Icons\UXIconsBundle;

/**
 * The bundle test configuration, where the manifest, favicons and service worker builders denormalize their
 * configuration through a StaticCountingDenormalizer.
 *
 * @internal
 */
final class BuilderCacheKernel extends Kernel implements CompilerPassInterface
{
    public function __construct()
    {
        parent::__construct('test_builder_cache', false);
    }

    /**
     * @return BundleInterface[]
     */
    public function registerBundles(): array
    {
        return [
            new FrameworkBundle(),
            new MonologBundle(),
            new SpomkyLabsPwaBundle(),
            new UXIconsBundle(),
            new TwigBundle(),
        ];
    }

    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        $loader->load(__DIR__ . '/config.php');
    }

    public function process(ContainerBuilder $container): void
    {
        $container->register(StaticCountingDenormalizer::class, StaticCountingDenormalizer::class)
            ->setArguments([new Reference('serializer')])
        ;
        foreach ([ManifestBuilder::class, FaviconsBuilder::class, ServiceWorkerBuilder::class] as $builder) {
            $container->getDefinition($builder)
                ->setArgument('$denormalizer', new Reference(StaticCountingDenormalizer::class))
            ;
        }
    }
}
