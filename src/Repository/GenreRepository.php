<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Genre;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class GenreRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Genre::class);
    }

    public function search(?string $query = null)
    {
        $qb = $this->createQueryBuilder('g')
            ->leftJoin('g.albums', 'a')
            ->addSelect('a')
            ->leftJoin('a.user', 'au')
            ->addSelect('au');

        if ($query) {
            $qb->andWhere('g.name LIKE :query OR g.slug LIKE :query')
                ->setParameter('query', '%'.$query.'%');
        }

        return $qb->orderBy('g.name', 'ASC');
    }

    public function getTopRated(int $limit = 6): array
    {
        $results = $this->createQueryBuilder('g')
            ->select('g.id, g.name, g.slug, AVG(r.rating) as avgRating, COUNT(DISTINCT a.id) as albumCount, COUNT(r.id) as reviewCount')
            ->leftJoin('g.albums', 'a')
            ->leftJoin('a.reviews', 'r')
            ->leftJoin('a.user', 'u')
            ->where('r.rating IS NOT NULL')
            ->andWhere('r.rating BETWEEN 1 AND 5')
            ->andWhere('u.id IS NOT NULL')
            ->groupBy('g.id')
            ->having('COUNT(r.id) > 0')
            ->orderBy('avgRating', 'DESC')
            ->addOrderBy('reviewCount', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        $genreIds = array_column($results, 'id');
        if (empty($genreIds)) {
            return [];
        }

        $genres = $this->createQueryBuilder('g')
            ->where('g.id IN (:ids)')
            ->setParameter('ids', $genreIds)
            ->getQuery()
            ->getResult();

        $ratingsMap = [];
        foreach ($results as $result) {
            $ratingsMap[$result['id']] = [
                'avgRating' => (float) $result['avgRating'],
                'reviewCount' => (int) $result['reviewCount'],
                'albumCount' => (int) $result['albumCount'],
            ];
        }

        usort($genres, function ($a, $b) use ($ratingsMap) {
            $ratingA = $ratingsMap[$a->getId()]['avgRating'] ?? 0;
            $ratingB = $ratingsMap[$b->getId()]['avgRating'] ?? 0;
            if ($ratingA === $ratingB) {
                $countA = $ratingsMap[$a->getId()]['reviewCount'] ?? 0;
                $countB = $ratingsMap[$b->getId()]['reviewCount'] ?? 0;

                return $countB <=> $countA;
            }

            return $ratingB <=> $ratingA;
        });

        return $genres;
    }
}
