<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Album;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class AlbumRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Album::class);
    }

    public function search(?string $query = null, ?int $genreId = null, ?int $userId = null, ?string $artist = null, ?float $rating = null, ?\DateTimeImmutable $dateFrom = null, ?\DateTimeImmutable $dateTo = null, string $sort = 'newest')
    {
        $qb = $this->createQueryBuilder('a')
            ->leftJoin('a.genre', 'g')
            ->addSelect('g')
            ->leftJoin('a.user', 'u')
            ->addSelect('u')
            ->andWhere('u.id IS NOT NULL');

        if ($query) {
            $qb->leftJoin('a.tracks', 't')
                ->andWhere('a.title LIKE :query OR a.artist LIKE :query OR t.title LIKE :query')
                ->setParameter('query', '%'.$query.'%')
                ->distinct();
        }

        if ($genreId) {
            $qb->andWhere('a.genre = :genreId')
                ->setParameter('genreId', $genreId);
        }

        if ($userId) {
            $qb->andWhere('a.user = :userId')
                ->setParameter('userId', $userId);
        }

        if ($artist) {
            $qb->andWhere('a.artist = :artist')
                ->setParameter('artist', $artist);
        }

        if ($dateFrom) {
            $qb->andWhere('a.createdAt >= :dateFrom')
                ->setParameter('dateFrom', $dateFrom);
        }

        if ($dateTo) {
            $qb->andWhere('a.createdAt <= :dateTo')
                ->setParameter('dateTo', $dateTo);
        }

        if (null !== $rating) {
            $qb->leftJoin('a.reviews', 'r_rating')
                ->addSelect('r_rating');
        }

        switch ($sort) {
            case 'oldest':
                $qb->orderBy('a.id', 'ASC');
                break;
            case 'title_asc':
                $qb->orderBy('a.title', 'ASC');
                break;
            case 'title_desc':
                $qb->orderBy('a.title', 'DESC');
                break;
            case 'artist_asc':
                $qb->orderBy('a.artist', 'ASC');
                break;
            case 'artist_desc':
                $qb->orderBy('a.artist', 'DESC');
                break;
            case 'newest':
            default:
                $qb->orderBy('a.id', 'DESC');
                break;
        }

        return $qb;
    }

    public function getDistinctArtists(): array
    {
        return $this->createQueryBuilder('a')
            ->leftJoin('a.user', 'u')
            ->select('DISTINCT a.artist')
            ->where('a.artist IS NOT NULL')
            ->andWhere('a.artist != :empty')
            ->andWhere('u.id IS NOT NULL')
            ->setParameter('empty', '')
            ->orderBy('a.artist', 'ASC')
            ->getQuery()
            ->enableResultCache(7200, 'album_distinct_artists')
            ->getResult();
    }

    public function getTopRated(int $limit = 6): array
    {
        $results = $this->createQueryBuilder('a')
            ->select('a.id, a.title, a.artist, AVG(r.rating) as avgRating, COUNT(r.id) as reviewCount')
            ->leftJoin('a.reviews', 'r')
            ->leftJoin('a.user', 'u')
            ->where('r.rating IS NOT NULL')
            ->andWhere('r.rating BETWEEN 1 AND 5')
            ->andWhere('u.id IS NOT NULL')
            ->groupBy('a.id')
            ->having('COUNT(r.id) > 0')
            ->orderBy('avgRating', 'DESC')
            ->addOrderBy('reviewCount', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        $albumIds = array_column($results, 'id');
        if (empty($albumIds)) {
            return [];
        }

        $albums = $this->createQueryBuilder('a')
            ->leftJoin('a.genre', 'g')
            ->addSelect('g')
            ->leftJoin('a.user', 'u')
            ->addSelect('u')
            ->where('a.id IN (:ids)')
            ->setParameter('ids', $albumIds)
            ->getQuery()
            ->getResult();

        $ratingsMap = [];
        foreach ($results as $result) {
            $ratingsMap[$result['id']] = [
                'avgRating' => (float) $result['avgRating'],
                'reviewCount' => (int) $result['reviewCount'],
            ];
        }

        usort($albums, function ($a, $b) use ($ratingsMap) {
            $ratingA = $ratingsMap[$a->getId()]['avgRating'] ?? 0;
            $ratingB = $ratingsMap[$b->getId()]['avgRating'] ?? 0;
            if ($ratingA === $ratingB) {
                $countA = $ratingsMap[$a->getId()]['reviewCount'] ?? 0;
                $countB = $ratingsMap[$b->getId()]['reviewCount'] ?? 0;

                return $countB <=> $countA;
            }

            return $ratingB <=> $ratingA;
        });

        return $albums;
    }
}
