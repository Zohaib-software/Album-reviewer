<?php

declare(strict_types=1);

namespace App\EventListener;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Twig\Environment;

class RateLimitExceptionListener implements EventSubscriberInterface
{
    public function __construct(
        private Environment $twig,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::EXCEPTION => 'onKernelException',
        ];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();

        if (!$exception instanceof TooManyRequestsHttpException) {
            return;
        }

        // JSON for /api/* is handled by App\EventListener\ApiExceptionSubscriber (after ErrorListener).
        if (str_starts_with($event->getRequest()->getPathInfo(), '/api')) {
            return;
        }

        $retryAfter = $exception->getHeaders()['Retry-After'] ?? null;

        $response = new Response(
            $this->twig->render('error/rate_limit.html.twig', [
                'retryAfter' => $retryAfter,
            ]),
            Response::HTTP_TOO_MANY_REQUESTS
        );

        foreach ($exception->getHeaders() as $name => $value) {
            $response->headers->set($name, $value);
        }

        $event->setResponse($response);
    }
}
