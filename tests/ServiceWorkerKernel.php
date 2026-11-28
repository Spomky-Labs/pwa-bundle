<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Tests;

use SpomkyLabs\PwaBundle\SpomkyLabsPwaBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\BundleInterface;
use Symfony\Component\HttpKernel\Kernel;

/**
 * A kernel whose "pwa.serviceworker.workbox" section is given by the test, exactly as written: the bundle test
 * configuration already declares one, which any other value would be merged with.
 *
 * @internal
 */
final class ServiceWorkerKernel extends Kernel
{
    public function __construct(
        string $name,
        private readonly mixed $workbox,
    ) {
        parent::__construct('test_service_worker_' . $name, false);
    }

    /**
     * @return BundleInterface[]
     */
    public function registerBundles(): array
    {
        return [new FrameworkBundle(), new SpomkyLabsPwaBundle()];
    }

    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        $workbox = $this->workbox;
        $loader->load(static function (ContainerBuilder $container) use ($workbox): void {
            $container->register(DummyImageProcessor::class, DummyImageProcessor::class)
                ->setAutowired(true)
                ->setAutoconfigured(true);
            $container->register('asset_mapper.local_public_assets_filesystem', TestFilesystem::class)
                ->setAutowired(true);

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
            ]);
            $container->loadFromExtension('pwa', [
                'image_processor' => DummyImageProcessor::class,
                'serviceworker' => [
                    'enabled' => true,
                    'src' => 'sw.js',
                    'workbox' => $workbox,
                ],
            ]);
        });
    }
}
