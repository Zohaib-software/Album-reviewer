<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\RequestLog;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class RequestLogRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RequestLog::class);
    }

    public function findPaginated(int $page = 1, int $limit = 50, array $filters = []): array
    {
        $qb = $this->createQueryBuilder('rl')
            ->orderBy('rl.createdAt', 'DESC')
            ->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit);

        if (!empty($filters['method'])) {
            $qb->andWhere('rl.method = :method')
                ->setParameter('method', $filters['method']);
        }

        if (!empty($filters['status_code'])) {
            $qb->andWhere('rl.statusCode = :statusCode')
                ->setParameter('statusCode', $filters['status_code']);
        }

        if (!empty($filters['ip_address'])) {
            $qb->andWhere('rl.ipAddress = :ipAddress')
                ->setParameter('ipAddress', $filters['ip_address']);
        }

        if (!empty($filters['date_from'])) {
            $qb->andWhere('rl.createdAt >= :dateFrom')
                ->setParameter('dateFrom', $filters['date_from']);
        }

        if (!empty($filters['date_to'])) {
            $qb->andWhere('rl.createdAt <= :dateTo')
                ->setParameter('dateTo', $filters['date_to']);
        }

        if (!empty($filters['endpoint'])) {
            $qb->andWhere('rl.endpoint LIKE :endpoint')
                ->setParameter('endpoint', '%'.$filters['endpoint'].'%');
        }

        return $qb->getQuery()->getResult();
    }

    public function countWithFilters(array $filters = []): int
    {
        $qb = $this->createQueryBuilder('rl')
            ->select('COUNT(rl.id)');

        if (!empty($filters['method'])) {
            $qb->andWhere('rl.method = :method')
                ->setParameter('method', $filters['method']);
        }

        if (!empty($filters['status_code'])) {
            $qb->andWhere('rl.statusCode = :statusCode')
                ->setParameter('statusCode', $filters['status_code']);
        }

        if (!empty($filters['ip_address'])) {
            $qb->andWhere('rl.ipAddress = :ipAddress')
                ->setParameter('ipAddress', $filters['ip_address']);
        }

        if (!empty($filters['date_from'])) {
            $qb->andWhere('rl.createdAt >= :dateFrom')
                ->setParameter('dateFrom', $filters['date_from']);
        }

        if (!empty($filters['date_to'])) {
            $qb->andWhere('rl.createdAt <= :dateTo')
                ->setParameter('dateTo', $filters['date_to']);
        }

        if (!empty($filters['endpoint'])) {
            $qb->andWhere('rl.endpoint LIKE :endpoint')
                ->setParameter('endpoint', '%'.$filters['endpoint'].'%');
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    public function getStatistics(?\DateTimeImmutable $from = null, ?\DateTimeImmutable $to = null): array
    {
        $qb = $this->createQueryBuilder('rl');

        if ($from) {
            $qb->andWhere('rl.createdAt >= :from')
                ->setParameter('from', $from);
        }

        if ($to) {
            $qb->andWhere('rl.createdAt <= :to')
                ->setParameter('to', $to);
        }

        $total = (int) $qb->select('COUNT(rl.id)')
            ->getQuery()
            ->getSingleScalarResult();

        $avgResponseTime = (float) $qb->select('AVG(rl.responseTime)')
            ->getQuery()
            ->getSingleScalarResult();

        $statusCodes = $qb->select('rl.statusCode, COUNT(rl.id) as count')
            ->groupBy('rl.statusCode')
            ->getQuery()
            ->getResult();

        $methods = $qb->select('rl.method, COUNT(rl.id) as count')
            ->groupBy('rl.method')
            ->getQuery()
            ->getResult();

        return [
            'total' => $total,
            'avg_response_time' => round($avgResponseTime, 2),
            'status_codes' => $statusCodes,
            'methods' => $methods,
        ];
    }

    public function cleanOldLogs(int $days = 30): int
    {
        $date = new \DateTimeImmutable("-{$days} days");

        return $this->createQueryBuilder('rl')
            ->delete()
            ->where('rl.createdAt < :date')
            ->setParameter('date', $date)
            ->getQuery()
            ->execute();
    }
}
