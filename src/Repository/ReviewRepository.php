<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Review;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class ReviewRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Review::class);
    }

    public function search(?string $query = null, ?int $albumId = null, ?int $trackId = null, ?float $rating = null, ?int $userId = null, ?\DateTimeImmutable $dateFrom = null, ?\DateTimeImmutable $dateTo = null, string $sort = 'newest')
    {
        $qb = $this->createQueryBuilder('r')
            ->leftJoin('r.user', 'u')
            ->addSelect('u');

        $needsAlbum = $query || $albumId;
        $needsTrack = $query || $trackId;

        if ($needsAlbum) {
            $qb->leftJoin('r.album', 'a')
                ->addSelect('a');
        }

        if ($needsTrack) {
            $qb->leftJoin('r.track', 't')
                ->addSelect('t');
        }

        if ($query) {
            $conditions = ['r.reviewText LIKE :query'];
            if ($needsAlbum) {
                $conditions[] = 'a.title LIKE :query';
                $conditions[] = 'a.artist LIKE :query';
            }
            if ($needsTrack) {
                $conditions[] = 't.title LIKE :query';
            }
            $qb->andWhere(implode(' OR ', $conditions))
                ->setParameter('query', '%'.$query.'%');
        }

        if ($albumId) {
            $qb->andWhere('r.album = :albumId')
                ->setParameter('albumId', $albumId);
        }

        if ($trackId) {
            $qb->andWhere('r.track = :trackId')
                ->setParameter('trackId', $trackId);
        }

        if (null !== $rating) {
            $roundedRating = (int) round($rating);
            $qb->andWhere('r.rating = :rating')
                ->setParameter('rating', (float) $roundedRating);
        }

        if ($userId) {
            $qb->andWhere('r.user = :userId')
                ->setParameter('userId', $userId);
        }

        if ($dateFrom) {
            $qb->andWhere('r.createdAt >= :dateFrom')
                ->setParameter('dateFrom', $dateFrom);
        }

        if ($dateTo) {
            $qb->andWhere('r.createdAt <= :dateTo')
                ->setParameter('dateTo', $dateTo);
        }

        switch ($sort) {
            case 'oldest':
                $qb->orderBy('r.createdAt', 'ASC');
                break;
            case 'rating_high':
                $qb->orderBy('r.rating', 'DESC');
                break;
            case 'rating_low':
                $qb->orderBy('r.rating', 'ASC');
                break;
            case 'username_asc':
                $qb->orderBy('u.username', 'ASC');
                break;
            case 'username_desc':
                $qb->orderBy('u.username', 'DESC');
                break;
            case 'newest':
            default:
                $qb->orderBy('r.createdAt', 'DESC');
                break;
        }

        return $qb;
    }
}
