<?php

declare(strict_types=1);

namespace App\Controller\Trait;

use Symfony\Component\HttpFoundation\Response;

trait NotFoundResourceResponseTrait
{
    /**
     * Friendly HTML 404 for missing album/track/genre (avoids the Symfony exception page in the browser).
     *
     * @param non-empty-string $backHref URL or path (use generateUrl)
     */
    protected function notFoundResourceResponse(
        string $headline,
        string $message,
        string $backHref,
        string $backText = 'Go back',
    ): Response {
        return $this->render('error/not_found_resource.html.twig', [
            'page_title' => $headline,
            'headline' => $headline,
            'message' => $message,
            'back_href' => $backHref,
            'back_text' => $backText,
        ], new Response('', Response::HTTP_NOT_FOUND));
    }
}
