<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Service;

use function assert;
use function count;
use function in_array;
use function is_array;
use function is_string;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use SpomkyLabs\PwaBundle\Dto\ServiceWorker;
use SpomkyLabs\PwaBundle\Dto\WorkboxConfig;
use SpomkyLabs\PwaBundle\ServiceWorkerRule\ServiceWorkerRuleInterface;
use function sprintf;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final class ServiceWorkerCompiler implements FileCompilerInterface, CanLogInterface
{
    private readonly string $serviceWorkerPublicUrl;

    private readonly null|string $workboxPublicUrl;

    private readonly null|string $workboxVersion;

    private readonly null|string $idbPublicUrl;

    private LoggerInterface $logger;

    private readonly ServiceWorker $serviceWorker;

    /**
     * @param iterable<ServiceWorkerRuleInterface> $serviceworkerRules
     */
    public function __construct(
        ServiceWorkerBuilder $serviceWorkerBuilder,
        private readonly AssetMapperInterface $assetMapper,
        #[AutowireIterator('spomky_labs_pwa.service_worker_rule')]
        private readonly iterable $serviceworkerRules,
        #[Autowire(param: 'kernel.debug')]
        public readonly bool $debug,
    ) {
        $this->serviceWorker = $serviceWorkerBuilder->create();
        $serviceWorkerPublicUrl = $this->serviceWorker->dest;
        $this->serviceWorkerPublicUrl = '/' . trim($serviceWorkerPublicUrl, '/');
        if ($this->serviceWorker->enabled && $this->serviceWorker->workbox->enabled) {
            // The files served from the application are always the bundled ones. A version pinned before 1.6.0,
            // when 7.0.0 and 7.3.0 were bundled too, is only honoured by the CDN: its files are gone.
            $this->workboxVersion = WorkboxConfig::BUNDLED_VERSION;
            $this->workboxPublicUrl = '/' . trim($this->serviceWorker->workbox->config->workboxPublicUrl, '/');
            $this->idbPublicUrl = '/' . trim($this->serviceWorker->workbox->indexDBPublicUrl, '/');
        } else {
            $this->workboxVersion = null;
            $this->workboxPublicUrl = null;
            $this->idbPublicUrl = null;
        }
        $this->logger = new NullLogger();
    }

    /**
     * @return iterable<string, Data>
     */
    public function getFiles(): iterable
    {
        if ($this->serviceWorker->enabled === false) {
            yield from [];
            return;
        }
        $sw = $this->compileSW();
        yield $sw->url => $sw;
        yield from $this->getWorkboxFiles();
        yield from $this->getIndexDBFiles();
    }

    public function setLogger(LoggerInterface $logger): void
    {
        $this->logger = $logger;
    }

    private function compileSW(): Data
    {
        $this->logger->debug('Service Worker compilation started.');
        $callback = function (): string {
            $body = '';

            foreach ($this->serviceworkerRules as $rule) {
                $this->logger->debug('Processing service worker rule.', [
                    'rule' => $rule::class,
                ]);
                $ruleBody = $rule->process($this->debug);
                if ($this->debug === false) {
                    $ruleBody = trim($ruleBody);
                }
                $body .= $ruleBody;
            }
            $body .= $this->includeRootSW();
            $this->logger->debug('Service Worker compilation completed.', [
                'body' => $body,
            ]);

            return $body;
        };

        return Data::create(
            $this->serviceWorkerPublicUrl,
            $callback,
            [
                'Content-Type' => 'application/javascript',
                'X-Pwa-Dev' => true,
            ],
            null,
            false
        );
    }

    private function includeRootSW(): string
    {
        $source = $this->serviceWorker->src;
        if ($source === null) {
            return '';
        }
        if (! str_starts_with($source->src, '/')) {
            $asset = $this->assetMapper->getAsset($source->src);
            if ($asset === null) {
                return '';
            }
            $body = $asset->content ?? file_get_contents($asset->sourcePath);
        } else {
            assert(file_exists($source->src), 'Unable to find service worker source file');
            $body = file_get_contents($source->src);
        }
        return is_string($body) ? $body : '';
    }

    /**
     * @return iterable<string, Data>
     */
    private function getWorkboxFiles(): iterable
    {
        if ($this->serviceWorker->workbox->enabled === false) {
            return [];
        }
        if ($this->serviceWorker->workbox->config->useCDN) {
            return [];
        }
        $pinnedVersion = $this->serviceWorker->workbox->config->version;
        if ($pinnedVersion !== WorkboxConfig::BUNDLED_VERSION) {
            $this->logger->warning(
                'The Workbox version "{pinned}" is ignored: only the bundled version "{bundled}" can be served from the application. Remove the "version" option from the Workbox configuration.',
                [
                    'pinned' => $pinnedVersion,
                    'bundled' => WorkboxConfig::BUNDLED_VERSION,
                ]
            );
        }
        $fileLocator = new FileLocator(__DIR__ . '/../Resources');
        $resourcePath = $fileLocator->locate(sprintf('workbox-v%s', $this->workboxVersion));

        $files = scandir($resourcePath);
        assert(is_array($files), 'Unable to list the files.');
        foreach ($files as $file) {
            if (in_array($file, ['.', '..'], true)) {
                continue;
            }
            if ($this->debug === false && str_contains($file, '.dev.')) {
                continue;
            }
            $path = sprintf('%s/%s', $resourcePath, $file);

            if (! is_file($path) || ! is_readable($path)) {
                continue;
            }
            $publicUrl = sprintf('%s/%s', $this->workboxPublicUrl, $file);
            $data = $this->getWorkboxFile($publicUrl);
            if ($data === null) {
                continue;
            }
            yield $data->url => $data;
        }
    }

    /**
     * @return iterable<string, Data>
     */
    private function getIndexDBFiles(): iterable
    {
        if ($this->serviceWorker->workbox->enabled === false) {
            return [];
        }
        if ($this->serviceWorker->workbox->config->useCDN) {
            return [];
        }
        // Only the deprecated helpers rely on self.idb. Once they are switched off, the
        // library is never imported, so there is nothing to copy to the public folder.
        if ($this->serviceWorker->workbox->keepDeprecatedHelpers === false) {
            return [];
        }
        $fileLocator = new FileLocator(__DIR__ . '/../Resources');
        $resourcePath = $fileLocator->locate('idb');

        $files = scandir($resourcePath);
        assert(is_array($files), 'Unable to list the files.');
        foreach ($files as $file) {
            if (in_array($file, ['.', '..'], true)) {
                continue;
            }
            if ($this->debug === false && str_contains($file, '.dev.')) {
                continue;
            }
            $path = sprintf('%s/%s', $resourcePath, $file);

            if (! is_file($path) || ! is_readable($path)) {
                continue;
            }
            $publicUrl = sprintf('%s/%s', $this->idbPublicUrl, $file);
            $data = $this->getIndexDBFile($publicUrl);
            if ($data === null) {
                continue;
            }
            yield $data->url => $data;
        }
    }

    private function getWorkboxFile(string $publicUrl): null|Data
    {
        $asset = mb_substr($publicUrl, mb_strlen((string) $this->workboxPublicUrl));
        $fileLocator = new FileLocator(__DIR__ . '/../Resources');
        $resource = sprintf('workbox-v%s%s', $this->workboxVersion, $asset);
        $resourcePath = $fileLocator->locate($resource, null, false);
        if (is_array($resourcePath)) {
            if (count($resourcePath) === 1) {
                $resourcePath = $resourcePath[0];
            } else {
                return null;
            }
        }
        if (! is_string($resourcePath)) {
            return null;
        }
        if (! is_file($resourcePath) || ! is_readable($resourcePath)) {
            return null;
        }

        $callback = function () use ($resourcePath): string {
            $body = file_get_contents($resourcePath);
            assert(is_string($body), 'Unable to load the file content.');

            return $body;
        };

        return Data::create(
            $publicUrl,
            $callback,
            [
                'Content-Type' => 'application/javascript',
                'X-Pwa-Dev' => true,
            ]
        );
    }

    private function getIndexDBFile(string $publicUrl): null|Data
    {
        $asset = mb_substr($publicUrl, mb_strlen((string) $this->idbPublicUrl));
        $fileLocator = new FileLocator(__DIR__ . '/../Resources');
        $resource = sprintf('idb%s', $asset);
        $resourcePath = $fileLocator->locate($resource, null, false);
        if (is_array($resourcePath)) {
            if (count($resourcePath) === 1) {
                $resourcePath = $resourcePath[0];
            } else {
                return null;
            }
        }
        if (! is_string($resourcePath)) {
            return null;
        }
        if (! is_file($resourcePath) || ! is_readable($resourcePath)) {
            return null;
        }

        $callback = function () use ($resourcePath): string {
            $body = file_get_contents($resourcePath);
            assert(is_string($body), 'Unable to load the file content.');

            return $body;
        };

        return Data::create(
            $publicUrl,
            $callback,
            [
                'Content-Type' => 'application/javascript',
                'X-Pwa-Dev' => true,
            ]
        );
    }
}
