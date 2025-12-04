<?php

namespace App\Controller;

use App\Entity\Track;
use App\Form\TrackType;
use App\Repository\ReviewRepository;
use App\Repository\TrackRepository;
use App\Service\AuthorizationService;
use App\Service\FilterService;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\RateLimiter;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/track')]
final class TrackController extends AbstractController
{
    public function __construct(
        private readonly AuthorizationService $authorizationService,
        private readonly FilterService $filterService
    ) {
    }

    #[Route(name: 'app_track_index', methods: ['GET'])]
    #[RateLimiter(name: 'read_operations')]
    public function index(
        TrackRepository $trackRepository,
        PaginatorInterface $paginator,
        Request $request
    ): Response {
        $query = $request->query->get('q', '');
        $albumId = $request->query->getInt('album', 0);
        $artist = $request->query->get('artist', '');
        $genreId = $request->query->getInt('genre', 0);
        $userId = $request->query->getInt('username', 0);
        $rating = $request->query->get('rating', '0');
        $rating = $rating !== '0' ? (float) $rating : 0.0;
        $dateFrom = $request->query->get('dateFrom') ? \DateTimeImmutable::createFromFormat('Y-m-d', $request->query->get('dateFrom')) : null;
        $dateTo = $request->query->get('dateTo') ? \DateTimeImmutable::createFromFormat('Y-m-d', $request->query->get('dateTo')) : null;
        $sort = $request->query->get('sort', 'title_asc');

        if ($rating > 0) {
            $rating = (float) round($rating);
            if ($rating < 1 || $rating > 5) {
                $rating = 0.0;
            }
        }

        $tracks = $trackRepository->search($query ?: null, $albumId ?: null, $artist ?: null, $genreId ?: null, $rating ?: null, $dateFrom, $dateTo, $userId ?: null, $sort);

        if ($rating !== null) {
            $roundedRating = (int) round($rating);
            
            $avgRatingsQuery = $trackRepository->createQueryBuilder('t')
                ->select('t.id, AVG(r.rating) as avgRating')
                ->leftJoin('t.reviews', 'r')
                ->leftJoin('t.album', 'a')
                ->andWhere('r.rating IS NOT NULL')
                ->andWhere('r.rating BETWEEN 1 AND 5')
                ->andWhere('a.user IS NOT NULL')
                ->groupBy('t.id');
            
            if ($query) {
                $avgRatingsQuery->andWhere('t.title LIKE :query OR a.title LIKE :query OR a.artist LIKE :query')
                    ->setParameter('query', '%' . $query . '%');
            }
            if ($albumId) {
                $avgRatingsQuery->andWhere('t.album = :albumId')
                    ->setParameter('albumId', $albumId);
            }
            if ($artist) {
                $avgRatingsQuery->andWhere('a.artist = :artist')
                    ->setParameter('artist', $artist);
            }
            if ($genreId) {
                $avgRatingsQuery->leftJoin('t.genre', 'tg')
                    ->andWhere('t.genre = :genreId')
                    ->setParameter('genreId', $genreId);
            }
            if ($dateFrom) {
                $avgRatingsQuery->andWhere('t.createdAt >= :dateFrom')
                    ->setParameter('dateFrom', $dateFrom);
            }
            if ($dateTo) {
                $avgRatingsQuery->andWhere('t.createdAt <= :dateTo')
                    ->setParameter('dateTo', $dateTo);
            }
            if ($userId) {
                $avgRatingsQuery->leftJoin('a.user', 'au')
                    ->andWhere('au.id = :userId')
                    ->setParameter('userId', $userId);
            }
            
            $avgRatings = $avgRatingsQuery->getQuery()->getResult();
            
            $filteredIds = [];
            foreach ($avgRatings as $result) {
                $avg = (float) $result['avgRating'];
                $roundedAvg = (int) round($avg);
                if ($roundedAvg >= $roundedRating) {
                    $filteredIds[] = $result['id'];
                }
            }
            
            if (empty($filteredIds)) {
                $tracks = $trackRepository->createQueryBuilder('t')
                    ->where('1 = 0');
            } else {
                $tracks = $trackRepository->search(
                    $query ?: null,
                    $albumId ?: null,
                    $artist ?: null,
                    $genreId ?: null,
                    null,
                    $dateFrom,
                    $dateTo,
                    $userId ?: null,
                    $sort
                );
                $tracks->andWhere('t.id IN (:filteredIds)')
                    ->setParameter('filteredIds', $filteredIds);
            }
        }

        $pagination = $paginator->paginate(
            $tracks,
            $request->query->getInt('page', 1),
            12,
            [
                'distinct' => true,
                'sortFieldParameterName' => '',
                'sortDirectionParameterName' => '',
            ]
        );
        
        $paginatedTracks = iterator_to_array($pagination);
        if (!empty($paginatedTracks)) {
            $trackIds = array_map(fn($track) => $track->getId(), $paginatedTracks);
            $trackRepository->createQueryBuilder('t')
                ->leftJoin('t.reviews', 'r')
                ->addSelect('r')
                ->leftJoin('r.user', 'ru')
                ->addSelect('ru')
                ->where('t.id IN (:ids)')
                ->setParameter('ids', $trackIds)
                ->getQuery()
                ->getResult();
        }

        $filterData = $this->filterService->getTrackFilterData($request);

        return $this->render('track/index.html.twig', [
            'pagination' => $pagination,
            'albums' => $filterData['albums'],
            'artists' => $filterData['artists'],
            'genres' => $filterData['genres'],
            'users' => $filterData['users'],
            'currentQuery' => $query,
            'currentAlbum' => $albumId,
            'currentArtist' => $artist,
            'currentGenre' => $genreId,
            'currentUsername' => $userId,
            'currentRating' => $rating ? (int) round($rating) : null,
            'currentDateFrom' => $request->query->get('dateFrom', ''),
            'currentDateTo' => $request->query->get('dateTo', ''),
            'currentSort' => $sort,
        ]);
    }

    #[Route('/new', name: 'app_track_new', methods: ['GET', 'POST'])]
    #[RateLimiter(name: 'content_creation')]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->authorizationService->requireAuthentication();

        $track = new Track();
        $form = $this->createForm(TrackType::class, $track);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($track);
            $entityManager->flush();

            return $this->redirectToRoute('app_track_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('track/new.html.twig', [
            'track' => $track,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_track_show', methods: ['GET'])]
    #[RateLimiter(name: 'read_operations')]
    public function show(Track $track, TrackRepository $trackRepository, ReviewRepository $reviewRepository, PaginatorInterface $paginator, Request $request): Response
    {
        $track = $trackRepository->createQueryBuilder('t')
            ->leftJoin('t.album', 'a')
            ->addSelect('a')
            ->leftJoin('a.user', 'au')
            ->addSelect('au')
            ->where('t.id = :id')
            ->andWhere('au.id IS NOT NULL')
            ->setParameter('id', $track->getId())
            ->getQuery()
            ->getOneOrNullResult();

        if (!$track) {
            throw $this->createNotFoundException('Track not found');
        }

        $avgRatingResult = $trackRepository->createQueryBuilder('t')
            ->select('AVG(r.rating) as avgRating, COUNT(r.id) as reviewCount')
            ->leftJoin('t.reviews', 'r')
            ->where('t.id = :id')
            ->andWhere('r.rating IS NOT NULL')
            ->setParameter('id', $track->getId())
            ->getQuery()
            ->getSingleResult();

        $averageRating = null;
        $reviewCount = (int)($avgRatingResult['reviewCount'] ?? 0);
        
        if ($reviewCount > 0 && $avgRatingResult['avgRating'] !== null) {
            $avg = (float)$avgRatingResult['avgRating'];
            if ($avg >= 1 && $avg <= 5) {
                $averageRating = min(round($avg), 5.0);
            }
        }

        $reviewsQuery = $reviewRepository->createQueryBuilder('r')
            ->leftJoin('r.user', 'u')
            ->addSelect('u')
            ->where('r.track = :trackId')
            ->setParameter('trackId', $track->getId())
            ->orderBy('r.createdAt', 'DESC');

        $reviewsPagination = $paginator->paginate(
            $reviewsQuery,
            $request->query->getInt('reviewPage', 1),
            6,
            ['distinct' => false]
        );

        return $this->render('track/show.html.twig', [
            'track' => $track,
            'averageRating' => $averageRating ? (int) round($averageRating) : null,
            'reviewCount' => $reviewCount,
            'reviewsPagination' => $reviewsPagination,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_track_edit', methods: ['GET', 'POST'])]
    #[RateLimiter(name: 'content_editing')]
    public function edit(Request $request, Track $track, EntityManagerInterface $entityManager): Response
    {
        $this->authorizationService->requireTrackEditPermission($track);

        $form = $this->createForm(TrackType::class, $track);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_track_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('track/edit.html.twig', [
            'track' => $track,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_track_delete', methods: ['POST'])]
    #[RateLimiter(name: 'content_deletion')]
    public function delete(Request $request, Track $track, EntityManagerInterface $entityManager): Response
    {
        $this->authorizationService->requireTrackEditPermission($track);

        if ($this->isCsrfTokenValid('delete' . $track->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($track);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_track_index', [], Response::HTTP_SEE_OTHER);
    }
}

