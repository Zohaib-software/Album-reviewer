<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Service\Api\ApiResponseFactory;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotAcceptableHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * JSON envelope for unhandled exceptions on /api routes (after ErrorListener).
 */
final class ApiExceptionSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly ApiResponseFactory $apiResponseFactory,
        private readonly KernelInterface $kernel,
    ) {
    }

    /** @return array<string, array{0: string, 1: int}> */
    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::EXCEPTION => ['onKernelException', -129],
        ];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        if (!str_starts_with($request->getPathInfo(), '/api')) {
            return;
        }

        $throwable = $event->getThrowable();

        if ($throwable instanceof TooManyRequestsHttpException) {
            $response = $this->apiResponseFactory->error(
                'Too many requests. Please slow down.',
                'TooManyRequestsHttpException',
                Response::HTTP_TOO_MANY_REQUESTS,
            );
            foreach ($throwable->getHeaders() as $name => $value) {
                $response->headers->set($name, $value);
            }
            $event->setResponse($response);

            return;
        }

        if ($throwable instanceof NotAcceptableHttpException) {
            $response = $this->apiResponseFactory->error(
                'Not acceptable. This API only supports application/json.',
                'NotAcceptableHttpException',
                Response::HTTP_NOT_ACCEPTABLE,
            );
            foreach ($throwable->getHeaders() as $name => $value) {
                $response->headers->set($name, $value);
            }
            $event->setResponse($response);

            return;
        }

        if ($throwable instanceof HttpExceptionInterface) {
            $statusCode = $throwable->getStatusCode();
            $headers = $throwable->getHeaders();
            $message = $throwable->getMessage();
            if ('' === $message) {
                $message = Response::$statusTexts[$statusCode] ?? 'Error';
            }
            if ($statusCode >= Response::HTTP_INTERNAL_SERVER_ERROR && !$this->kernel->isDebug()) {
                $message = 'An error occurred';
            }

            $cause = (new \ReflectionClass($throwable))->getShortName();
            if ($statusCode >= 500) {
                $response = $this->apiResponseFactory->fail($message, $cause, $statusCode);
            } else {
                $response = $this->apiResponseFactory->error($message, $cause, $statusCode);
            }
            foreach ($headers as $name => $value) {
                $response->headers->set($name, $value);
            }
            $event->setResponse($response);

            return;
        }

        $message = $this->kernel->isDebug()
            ? $throwable->getMessage()
            : 'An error occurred';
        $cause = (new \ReflectionClass($throwable))->getShortName();

        $event->setResponse($this->apiResponseFactory->fail(
            $message,
            $cause,
            Response::HTTP_INTERNAL_SERVER_ERROR,
        ));
    }
}
