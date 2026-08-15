<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Track;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class TrackRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Track::class);
    }

    public function findByAlbumOrdered(int $albumId): array
    {
        return $this->createQueryBuilder('t')
            ->where('t.album = :albumId')
            ->setParameter('albumId', $albumId)
            ->orderBy('t.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function search(?string $query = null, ?int $albumId = null, ?string $artist = null, ?int $genreId = null, ?float $rating = null, ?\DateTimeImmutable $dateFrom = null, ?\DateTimeImmutable $dateTo = null, ?int $userId = null, string $sort = 'title_asc')
    {
        $qb = $this->createQueryBuilder('t')
            ->leftJoin('t.album', 'a')
            ->addSelect('a')
            ->leftJoin('a.genre', 'g')
            ->addSelect('g')
            ->leftJoin('a.user', 'au')
            ->addSelect('au');

        if ($query) {
            $qb->andWhere('t.title LIKE :query OR a.title LIKE :query OR a.artist LIKE :query OR t.artistDisplay LIKE :query')
                ->setParameter('query', '%'.$query.'%');
        }

        if ($albumId) {
            $qb->andWhere('t.album = :albumId')
                ->setParameter('albumId', $albumId);
        }

        if ($artist) {
            $qb->andWhere('a.artist = :artist OR t.artistDisplay = :artist')
                ->setParameter('artist', $artist);
        }

        if ($genreId) {
            $qb->leftJoin('t.genre', 'tg')
                ->addSelect('tg')
                ->andWhere('t.genre = :genreId')
                ->setParameter('genreId', $genreId);
        }

        if ($dateFrom) {
            $qb->andWhere('t.createdAt >= :dateFrom')
                ->setParameter('dateFrom', $dateFrom);
        }

        if ($dateTo) {
            $qb->andWhere('t.createdAt <= :dateTo')
                ->setParameter('dateTo', $dateTo);
        }

        if ($userId) {
            $qb->andWhere('au.id = :userId')
                ->setParameter('userId', $userId);
        }

        if (null !== $rating) {
            $qb->leftJoin('t.reviews', 'r_rating')
                ->addSelect('r_rating');
        }

        switch ($sort) {
            case 'newest':
                $qb->orderBy('t.id', 'DESC');
                break;
            case 'oldest':
                $qb->orderBy('t.id', 'ASC');
                break;
            case 'title_desc':
                $qb->orderBy('t.title', 'DESC');
                break;
            case 'artist_asc':
                $qb->orderBy('a.artist', 'ASC');
                break;
            case 'artist_desc':
                $qb->orderBy('a.artist', 'DESC');
                break;
            case 'title_asc':
            default:
                $qb->orderBy('t.title', 'ASC');
                break;
        }

        return $qb;
    }

    public function getDistinctArtists(): array
    {
        return $this->createQueryBuilder('t')
            ->leftJoin('t.album', 'a')
            ->select('DISTINCT a.artist AS artist')
            ->where('a.artist IS NOT NULL')
            ->andWhere('a.artist != :empty')
            ->setParameter('empty', '')
            ->orderBy('a.artist', 'ASC')
            ->getQuery()
            ->enableResultCache(7200, 'track_distinct_artists')
            ->getResult();
    }

    public function getTopRated(int $limit = 6): array
    {
        $results = $this->createQueryBuilder('t')
            ->select('t.id, t.title, AVG(r.rating) as avgRating, COUNT(r.id) as reviewCount')
            ->leftJoin('t.reviews', 'r')
            ->leftJoin('t.album', 'a')
            ->leftJoin('a.user', 'au')
            ->where('r.rating IS NOT NULL')
            ->andWhere('r.rating BETWEEN 1 AND 5')
            ->andWhere('au.id IS NOT NULL')
            ->groupBy('t.id')
            ->having('COUNT(r.id) > 0')
            ->orderBy('avgRating', 'DESC')
            ->addOrderBy('reviewCount', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        $trackIds = array_column($results, 'id');
        if (empty($trackIds)) {
            return [];
        }

        $tracks = $this->createQueryBuilder('t')
            ->leftJoin('t.album', 'a')
            ->addSelect('a')
            ->leftJoin('a.user', 'au')
            ->addSelect('au')
            ->leftJoin('t.genre', 'g')
            ->addSelect('g')
            ->where('t.id IN (:ids)')
            ->setParameter('ids', $trackIds)
            ->getQuery()
            ->getResult();

        $ratingsMap = [];
        foreach ($results as $result) {
            $ratingsMap[$result['id']] = [
                'avgRating' => (float) $result['avgRating'],
                'reviewCount' => (int) $result['reviewCount'],
            ];
        }

        usort($tracks, function ($a, $b) use ($ratingsMap) {
            $ratingA = $ratingsMap[$a->getId()]['avgRating'] ?? 0;
            $ratingB = $ratingsMap[$b->getId()]['avgRating'] ?? 0;
            if ($ratingA === $ratingB) {
                $countA = $ratingsMap[$a->getId()]['reviewCount'] ?? 0;
                $countB = $ratingsMap[$b->getId()]['reviewCount'] ?? 0;

                return $countB <=> $countA;
            }

            return $ratingB <=> $ratingA;
        });

        return $tracks;
    }
}
