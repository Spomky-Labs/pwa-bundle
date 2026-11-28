<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\ServiceWorkerRule;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use SpomkyLabs\PwaBundle\Dto\Workbox;
use SpomkyLabs\PwaBundle\Service\CanLogInterface;
use SpomkyLabs\PwaBundle\Service\ServiceWorkerBuilder;
use SpomkyLabs\PwaBundle\SpomkyLabsPwaBundle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @deprecated since 1.6.0, will be removed in 2.0.0. It decides for the application that a
 * click opens a given URL, that downloads are chunked into a fixed IndexedDB schema and that
 * the notification title is rewritten. Handle the "backgroundfetchsuccess" event in your own
 * service worker source instead.
 */
final class BackgroundFetchCache implements ServiceWorkerRuleInterface, CanLogInterface
{
    private readonly Workbox $workbox;

    private LoggerInterface $logger;

    public function __construct(
        ServiceWorkerBuilder $serviceWorkerBuilder,
        private readonly RouterInterface $router,
        private readonly ?TranslatorInterface $translator = null,
        #[Autowire(param: 'spomky_labs_pwa.translation_domain')]
        private readonly string $translationDomain = SpomkyLabsPwaBundle::DEFAULT_TRANSLATION_DOMAIN,
    ) {
        $this->workbox = $serviceWorkerBuilder->create()
            ->workbox;
        $this->logger = new NullLogger();
    }

    public function process(bool $debug = false): string
    {
        // registerBackgroundFetchTask(), openBackgroundFetchDatabase() and bgFetchMetadata are declared by
        // WorkboxDeprecatedHelpers, which emits nothing when Workbox is disabled.
        if ($this->workbox->enabled === false) {
            $this->logger->debug('Workbox is disabled. The background fetch rule will not be applied.');
            return '';
        }
        $backgroundFetch = $this->workbox->backgroundFetch;
        if ($backgroundFetch === null || ! $backgroundFetch->enabled) {
            $this->logger->debug('Background fetch is disabled. The rule will not be applied.');
            return '';
        }

        $declaration = '';

        if ($backgroundFetch->successUrl !== null) {
            $path = $backgroundFetch->successUrl->path;
            $successUrl = str_starts_with($path, '/') ? $path : $this->router->generate(
                $path,
                $backgroundFetch->successUrl->params,
                $backgroundFetch->successUrl->pathTypeReference
            );
            $declaration .= <<<BACKGROUND_FETCH_CACHE
registerBackgroundFetchTask('click', async (event) => {
  const bgFetch = event.registration;
  if (bgFetch.result !== 'success') {
    return;
  }
  clients.openWindow('{$successUrl}');
}, 50);

BACKGROUND_FETCH_CACHE;
        }

        if ($backgroundFetch->progressUrl !== null) {
            $path = $backgroundFetch->progressUrl->path;
            $progressUrl = str_starts_with($path, '/') ? $path : $this->router->generate(
                $path,
                $backgroundFetch->progressUrl->params,
                $backgroundFetch->progressUrl->pathTypeReference
            );
            $declaration .= <<<BACKGROUND_FETCH_CACHE

registerBackgroundFetchTask('click', async (event) => {
  const bgFetch = event.registration;
  if (bgFetch.result === 'success') {
    return;
  }
  clients.openWindow('{$progressUrl}');
}, 50);

BACKGROUND_FETCH_CACHE;
        }

        $successMessage = $backgroundFetch->successMessage ?? '{title} ✅';
        if ($successMessage !== '') {
            $successMessage = $this->translator?->trans($successMessage, [], $this->translationDomain)
                ?? $successMessage;
        }
        $declaration .= <<<BACKGROUND_FETCH_CACHE
registerBackgroundFetchTask('success', async (event) => {
  const records = await event.registration.matchAll();
  const db = await openBackgroundFetchDatabase();
  const id = event.registration.id;
  const meta = bgFetchMetadata.get(id) || {};

  for (const record of records) {
    const response = await record.responseReady;
    const url = new URL(record.request.url);
    const fileId = url.pathname;
    const contentType = response.headers.get('Content-Type');

    const oldChunks = await db.getAllFromIndex('chunks', 'by-id', IDBKeyRange.only(fileId));
    for (const chunk of oldChunks) {
      await db.delete('chunks', [chunk.id, chunk.index]);
    }
    await db.delete('files', fileId);

    const reader = response.body.getReader();
    let i = 0;

    while (true) {
      const { done, value } = await reader.read();
      if (done) break;
      await db.put('chunks', { id: fileId, index: i++, chunk: value });
    }

    await db.put('files', {
      id: fileId,
      name: url.pathname.split('/').pop(),
      contentType,
      totalChunks: i,
      meta,
    });
  }
  
  const rawMessage = '{$successMessage}';
  const originalTitle = meta.title ?? 'Done';
  const finalTitle = rawMessage.replace('{title}', originalTitle);

  try {
    await event.updateUI({
      ...meta,
      title: finalTitle,
    });
  } catch (e) {
    console.warn("updateUI failed during success event", e);
  }

  console.log(`[SW] Stored \${records.length} file(s) from background fetch \${id} in IndexedDB`);
});

BACKGROUND_FETCH_CACHE;

        $failureMessage = $backgroundFetch->failureMessage ?? '{title} ❌';
        if ($failureMessage !== '') {
            $failureMessage = $this->translator?->trans($failureMessage, [], $this->translationDomain)
                ?? $failureMessage;
        }

        return $declaration . <<<BACKGROUND_FETCH_CACHE
registerBackgroundFetchTask('fail', async (event) => {
  const registration = event.registration;

  const meta = bgFetchMetadata.get(registration.id) || {};
  console.error(meta);
  bgFetchMetadata.delete(registration.id);

  const rawMessage = '{$failureMessage}';
  const originalTitle = meta.title ?? 'Failed';
  const finalTitle = rawMessage.replace('{title}', originalTitle);

  try {
    await event.updateUI({
      ...meta,
      title: finalTitle,
    });
  } catch (e) {
    console.warn("updateUI failed during fail event", e);
  }
});

BACKGROUND_FETCH_CACHE;
    }

    public function setLogger(LoggerInterface $logger): void
    {
        $this->logger = $logger;
    }
}
