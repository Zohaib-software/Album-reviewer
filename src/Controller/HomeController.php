<?php

namespace App\Controller;

use App\Repository\AlbumRepository;
use App\Repository\GenreRepository;
use App\Repository\TrackRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\RateLimiter;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home')]
    #[RateLimiter(name: 'read_operations')]
    public function index(
        AlbumRepository $albumRepository,
        TrackRepository $trackRepository,
        GenreRepository $genreRepository
    ): Response {
        $topAlbums = $albumRepository->getTopRated(5);
        $topTracks = $trackRepository->getTopRated(5);
        $topGenres = $genreRepository->getTopRated(5);

        $albumRatings = [];
        foreach ($topAlbums as $album) {
            $avgRatingResult = $albumRepository->createQueryBuilder('a')
                ->select('AVG(r.rating) as avgRating, COUNT(r.id) as reviewCount')
                ->leftJoin('a.reviews', 'r')
                ->where('a.id = :id')
                ->andWhere('r.rating IS NOT NULL')
                ->setParameter('id', $album->getId())
                ->getQuery()
                ->getSingleResult();
            
            $avg = $avgRatingResult['avgRating'] ? (float) $avgRatingResult['avgRating'] : null;
            $albumRatings[$album->getId()] = [
                'rating' => $avg ? (int) round($avg) : null,
                'count' => (int) ($avgRatingResult['reviewCount'] ?? 0)
            ];
        }

        $trackRatings = [];
        foreach ($topTracks as $track) {
            $avgRatingResult = $trackRepository->createQueryBuilder('t')
                ->select('AVG(r.rating) as avgRating, COUNT(r.id) as reviewCount')
                ->leftJoin('t.reviews', 'r')
                ->where('t.id = :id')
                ->andWhere('r.rating IS NOT NULL')
                ->setParameter('id', $track->getId())
                ->getQuery()
                ->getSingleResult();
            
            $avg = $avgRatingResult['avgRating'] ? (float) $avgRatingResult['avgRating'] : null;
            $trackRatings[$track->getId()] = [
                'rating' => $avg ? (int) round($avg) : null,
                'count' => (int) ($avgRatingResult['reviewCount'] ?? 0)
            ];
        }

        $genreRatings = [];
        foreach ($topGenres as $genre) {
            $avgRatingResult = $genreRepository->createQueryBuilder('g')
                ->select('AVG(r.rating) as avgRating, COUNT(r.id) as reviewCount, COUNT(DISTINCT a.id) as albumCount')
                ->leftJoin('g.albums', 'a')
                ->leftJoin('a.reviews', 'r')
                ->leftJoin('a.user', 'u')
                ->where('g.id = :id')
                ->andWhere('r.rating IS NOT NULL')
                ->andWhere('u.id IS NOT NULL')
                ->setParameter('id', $genre->getId())
                ->getQuery()
                ->getSingleResult();
            
            $avg = $avgRatingResult['avgRating'] ? (float) $avgRatingResult['avgRating'] : null;
            $genreRatings[$genre->getId()] = [
                'rating' => $avg ? (int) round($avg) : null,
                'count' => (int) ($avgRatingResult['reviewCount'] ?? 0),
                'albumCount' => (int) ($avgRatingResult['albumCount'] ?? 0)
            ];
        }

        return $this->render('home/index.html.twig', [
            'topAlbums' => $topAlbums,
            'topTracks' => $topTracks,
            'topGenres' => $topGenres,
            'albumRatings' => $albumRatings,
            'trackRatings' => $trackRatings,
            'genreRatings' => $genreRatings,
        ]);
    }
}
