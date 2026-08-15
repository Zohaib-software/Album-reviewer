<?php

declare(strict_types=1);

namespace App\EventListener;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimiterFactory;

class EasyAdminRateLimitListener implements EventSubscriberInterface
{
    public function __construct(
        private RateLimiterFactory $adminOperationsLimiter,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::CONTROLLER => 'onKernelController',
        ];
    }

    public function onKernelController(ControllerEvent $event): void
    {
        $request = $event->getRequest();
        $route = $request->attributes->get('_route', '');

        // Only apply to EasyAdmin routes
        if (!str_starts_with($route, 'ea_') && 'admin' !== $route) {
            return;
        }

        $limiter = $this->adminOperationsLimiter->create($request->getClientIp());
        $limit = $limiter->consume();

        if (!$limit->isAccepted()) {
            $retryAfter = $limit->getRetryAfter();
            throw new TooManyRequestsHttpException($retryAfter, 'Rate limit exceeded for admin operations.');
        }
    }
}
