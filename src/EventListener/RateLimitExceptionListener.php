<?php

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
        private Environment $twig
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

        $response = new Response(
            $this->twig->render('error/rate_limit.html.twig', [
                'retryAfter' => $exception->getRetryAfter(),
            ]),
            Response::HTTP_TOO_MANY_REQUESTS
        );
        
        if ($exception->getRetryAfter()) {
            $response->headers->set('Retry-After', (string) $exception->getRetryAfter());
        }
        
        $event->setResponse($response);
    }
}

