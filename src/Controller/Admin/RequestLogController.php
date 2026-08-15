<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Repository\RequestLogRepository;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/logs', name: 'admin_request_logs_')]
#[IsGranted('ROLE_MODERATOR')]
class RequestLogController extends AbstractController
{
    public function __construct(
        private RequestLogRepository $requestLogRepository,
        private PaginatorInterface $paginator,
    ) {
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $filters = [
            'method' => $request->query->get('method') ?: null,
            'status_code' => $request->query->get('status_code') ? (int) $request->query->get('status_code') : null,
            'ip_address' => $request->query->get('ip_address') ?: null,
            'endpoint' => $request->query->get('endpoint') ?: null,
            'date_from' => $request->query->get('date_from') ? new \DateTimeImmutable($request->query->get('date_from')) : null,
            'date_to' => $request->query->get('date_to') ? new \DateTimeImmutable($request->query->get('date_to')) : null,
        ];

        $activeFilters = array_filter($filters, fn ($value) => null !== $value && '' !== $value);

        $query = $this->requestLogRepository->createQueryBuilder('rl')
            ->orderBy('rl.createdAt', 'DESC');

        if (isset($activeFilters['method'])) {
            $query->andWhere('rl.method = :method')
                ->setParameter('method', $activeFilters['method']);
        }
        if (isset($activeFilters['status_code'])) {
            $query->andWhere('rl.statusCode = :statusCode')
                ->setParameter('statusCode', $activeFilters['status_code']);
        }
        if (isset($activeFilters['ip_address'])) {
            $query->andWhere('rl.ipAddress = :ipAddress')
                ->setParameter('ipAddress', $activeFilters['ip_address']);
        }
        if (isset($activeFilters['endpoint'])) {
            $query->andWhere('rl.endpoint LIKE :endpoint')
                ->setParameter('endpoint', '%'.$activeFilters['endpoint'].'%');
        }
        if (isset($activeFilters['date_from'])) {
            $query->andWhere('rl.createdAt >= :dateFrom')
                ->setParameter('dateFrom', $activeFilters['date_from']);
        }
        if (isset($activeFilters['date_to'])) {
            $query->andWhere('rl.createdAt <= :dateTo')
                ->setParameter('dateTo', $activeFilters['date_to']);
        }

        $pagination = $this->paginator->paginate(
            $query,
            $request->query->getInt('page', 1),
            50
        );

        $stats = $this->requestLogRepository->getStatistics();

        return $this->render('admin/request_logs/index.html.twig', [
            'pagination' => $pagination,
            'filters' => $filters,
            'stats' => $stats,
        ]);
    }

    #[Route('/{id}', name: 'show', methods: ['GET'])]
    public function show(int $id): Response
    {
        $log = $this->requestLogRepository->find($id);

        if (!$log) {
            throw $this->createNotFoundException('Log not found');
        }

        return $this->render('admin/request_logs/show.html.twig', [
            'log' => $log,
        ]);
    }
}
