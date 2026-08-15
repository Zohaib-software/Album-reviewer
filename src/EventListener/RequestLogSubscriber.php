<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\RequestLog;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\HttpKernel\KernelInterface;

class RequestLogSubscriber implements EventSubscriberInterface
{
    private array $startTimes = [];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
        private Security $security,
        private KernelInterface $kernel,
        private bool $enabled = true,
    ) {
        if ('test' === $this->kernel->getEnvironment()) {
            $this->enabled = false;
        }
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onKernelRequest', 0],
            KernelEvents::TERMINATE => ['onKernelTerminate', 0],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$this->enabled || !$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $this->startTimes[$request->getUri()] = microtime(true);
    }

    public function onKernelTerminate(TerminateEvent $event): void
    {
        if (!$this->enabled || !$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $response = $event->getResponse();

        $path = $request->getPathInfo();
        if ($this->shouldSkipLogging($path)) {
            return;
        }

        try {
            $startTime = $this->startTimes[$request->getUri()] ?? microtime(true);
            $responseTime = (int) ((microtime(true) - $startTime) * 1000);

            $log = new RequestLog();
            $log->setMethod($request->getMethod());
            $log->setEndpoint($request->getRequestUri());
            $log->setIpAddress($this->getClientIp($request));
            $log->setStatusCode($response->getStatusCode());
            $log->setResponseTime($responseTime);
            $log->setUserAgent($request->headers->get('User-Agent'));

            $user = $this->security->getUser();
            if ($user) {
                $log->setUser($user);
            }

            $this->entityManager->persist($log);
            $this->entityManager->flush();

            $context = [
                'method' => $log->getMethod(),
                'endpoint' => $log->getEndpoint(),
                'ip' => $log->getIpAddress(),
                'status' => $log->getStatusCode(),
                'response_time' => $log->getResponseTime(),
                'user' => $user?->getUserIdentifier(),
            ];

            $this->logger->info('HTTP Request', $context);
        } catch (\Exception $e) {
            $this->logger->error('Failed to log request', [
                'error' => $e->getMessage(),
                'endpoint' => $request->getRequestUri(),
            ]);
        } finally {
            unset($this->startTimes[$request->getUri()]);
        }
    }

    private function getClientIp(Request $request): string
    {
        $ip = $request->server->get('HTTP_X_FORWARDED_FOR');
        if ($ip) {
            $ips = explode(',', $ip);

            return trim($ips[0]);
        }

        $ip = $request->server->get('HTTP_X_REAL_IP');
        if ($ip) {
            return $ip;
        }

        return $request->getClientIp() ?? 'unknown';
    }

    private function shouldSkipLogging(string $path): bool
    {
        $skipPaths = [
            '/_wdt',
            '/_profiler',
            '/_fragment',
        ];

        foreach ($skipPaths as $skipPath) {
            if (str_starts_with($path, $skipPath)) {
                return true;
            }
        }

        return false;
    }
}
