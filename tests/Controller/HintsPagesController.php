<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Tests\Controller;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

/**
 * HTML pages: one written by hand, and two rendering the pwa() Twig function in their head, one of them under a route
 * that carries the locale.
 *
 * @internal
 */
final readonly class HintsPagesController
{
    public function __construct(
        private Environment $twig,
    ) {
    }

    #[Route('/html-page', name: 'html_page')]
    public function page(): Response
    {
        return new Response(
            '<!DOCTYPE html><html><head><title>Page</title></head><body></body></html>',
            Response::HTTP_OK,
            [
                'Content-Type' => 'text/html; charset=UTF-8',
            ]
        );
    }

    #[Route('/html-page-with-pwa', name: 'html_page_with_pwa')]
    public function pageWithPwa(): Response
    {
        return $this->renderPwa();
    }

    #[Route('/{_locale}/localized-page-with-pwa', name: 'localized_page_with_pwa', requirements: [
        '_locale' => 'en|fr',
    ])]
    public function localizedPageWithPwa(): Response
    {
        return $this->renderPwa();
    }

    private function renderPwa(): Response
    {
        $html = $this->twig
            ->createTemplate('<!DOCTYPE html><html><head>{{ pwa() }}</head><body></body></html>')
            ->render();

        return new Response($html, Response::HTTP_OK, [
            'Content-Type' => 'text/html; charset=UTF-8',
        ]);
    }
}
