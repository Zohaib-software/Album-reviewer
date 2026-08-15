<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Track;
use App\Form\TrackType;
use App\Repository\AlbumRepository;
use App\Repository\ReviewRepository;
use App\Repository\TrackRepository;
use App\Service\AuthorizationService;
use App\Service\FilterService;
use App\Service\ItunesPreviewService;
use App\Service\LastFmService;
use App\Service\MusicBrainzReviewImportService;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\RateLimiter;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/tracks')]
final class TrackController extends AbstractController
{
    use Trait\NotFoundResourceResponseTrait;

    public function __construct(
        private readonly AuthorizationService $authorizationService,
        private readonly FilterService $filterService,
        private readonly MusicBrainzReviewImportService $musicBrainzReviewImportService,
        private readonly ItunesPreviewService $itunesPreviewService,
        private readonly LastFmService $lastFmService,
    ) {
    }

    #[Route(name: 'app_track_index', methods: ['GET'])]
    #[RateLimiter(name: 'read_operations')]
    public function index(
        TrackRepository $trackRepository,
        PaginatorInterface $paginator,
        Request $request,
    ): Response {
        $query = $request->query->get('q', '');
        $albumId = $request->query->getInt('album', 0);
        $artist = $request->query->get('artist', '');
        $genreId = $request->query->getInt('genre', 0);
        $userId = $request->query->getInt('username', 0);
        $rating = $request->query->get('rating', '0');
        $rating = '0' !== $rating ? (float) $rating : 0.0;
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

        if ($rating > 0) {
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
                    ->setParameter('query', '%'.$query.'%');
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
                'distinct' => false,
                'sortFieldParameterName' => '',
                'sortDirectionParameterName' => '',
            ]
        );

        $paginatedTracks = iterator_to_array($pagination);
        if (!empty($paginatedTracks)) {
            $trackIds = array_map(fn ($track) => $track->getId(), $paginatedTracks);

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

    #[Route('/new', name: 'app_track_new', methods: ['GET'])]
    #[RateLimiter(name: 'read_operations')]
    public function newForm(Request $request, EntityManagerInterface $entityManager, TrackRepository $trackRepository): Response
    {
        return $this->handleTrackCreateFormRequest($request, $entityManager, $trackRepository);
    }

    #[Route(name: 'app_track_create', methods: ['POST'])]
    #[RateLimiter(name: 'content_creation')]
    public function create(Request $request, EntityManagerInterface $entityManager, TrackRepository $trackRepository): Response
    {
        return $this->handleTrackCreateFormRequest($request, $entityManager, $trackRepository);
    }

    /** Find or create a local track from a MusicBrainz recording MBID (review pick flow). */
    #[Route('/imports', name: 'app_track_imports', methods: ['POST'])]
    #[RateLimiter(name: 'review_creation')]
    public function importFromMusicBrainz(Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->authorizationService->requireAuthentication();

        $syncTrackId = $request->request->getInt('sync_track_id');
        if ($syncTrackId > 0) {
            if (!$this->isCsrfTokenValid('track_imports', $request->request->getString('_token'))) {
                $this->addFlash('error', 'Invalid security token. Please try again.');

                return $this->redirectToRoute('app_track_show', ['id' => $syncTrackId, 'mode' => 'edit'], Response::HTTP_SEE_OTHER);
            }

            $track = $entityManager->find(Track::class, $syncTrackId);
            if (null === $track) {
                $this->addFlash('error', 'Track not found.');

                return $this->redirectToRoute('app_track_index', [], Response::HTTP_SEE_OTHER);
            }

            $this->authorizationService->requireTrackEditPermission($track);

            try {
                $this->musicBrainzReviewImportService->attachTrackCoverFromRecordingIfMissing($track);
                $entityManager->flush();
                $this->addFlash('success', 'Track cover was synced from MusicBrainz where available.');
            } catch (\Throwable) {
                $this->addFlash('error', 'Could not sync cover from MusicBrainz. Please try again later.');
            }

            return $this->redirectToRoute('app_track_show', ['id' => $track->getId(), 'mode' => 'edit'], Response::HTTP_SEE_OTHER);
        }

        if (!$this->isCsrfTokenValid('track_imports', $request->request->getString('_token'))) {
            $this->addFlash('error', 'Invalid security token. Please try again.');

            return $this->redirectToRoute('app_review_suggestions', [], Response::HTTP_SEE_OTHER);
        }

        $recordingMbid = trim($request->request->getString('recording_mbid'));

        try {
            $track = $this->musicBrainzReviewImportService->findOrCreateTrackFromRecording($recordingMbid);

            return $this->redirectToRoute('app_track_reviews_new', ['trackId' => $track->getId()], Response::HTTP_SEE_OTHER);
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('app_review_suggestions', [], Response::HTTP_SEE_OTHER);
        }
    }

    #[Route('/{id}', name: 'app_track_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[RateLimiter(name: 'read_operations')]
    public function show(int $id, TrackRepository $trackRepository, ReviewRepository $reviewRepository, AlbumRepository $albumRepository, PaginatorInterface $paginator, Request $request): Response
    {
        $track = $trackRepository->createQueryBuilder('t')
            ->leftJoin('t.album', 'a')
            ->addSelect('a')
            ->leftJoin('a.user', 'au')
            ->addSelect('au')
            ->where('t.id = :id')
            ->andWhere('a.id IS NULL OR au.id IS NOT NULL')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();

        if (!$track) {
            return $this->notFoundResourceResponse(
                'Track not found',
                'We could not find a track with this link. It may have been removed or the URL is incorrect.',
                $this->generateUrl('app_track_index'),
                'Browse tracks',
            );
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
        $reviewCount = (int) ($avgRatingResult['reviewCount'] ?? 0);

        if ($reviewCount > 0 && null !== $avgRatingResult['avgRating']) {
            $avg = (float) $avgRatingResult['avgRating'];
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

        if ('edit' === $request->query->get('mode')) {
            $this->authorizationService->requireTrackEditPermission($track);

            $form = $this->createForm(TrackType::class, $track);
            $form->handleRequest($request);

            return $this->render('track/edit.html.twig', [
                'track' => $track,
                'form' => $form,
            ]);
        }

        $artistForLastFm = $this->resolveArtistNameForLastFm($track, $albumRepository);
        $lastFmArtist = $this->lastFmService->getArtistInfoForDisplay($artistForLastFm);
        $lastFmSimilar = '' !== $artistForLastFm
            ? $this->lastFmService->getSimilarArtists($artistForLastFm)
            : [];

        return $this->render('track/show.html.twig', [
            'track' => $track,
            'averageRating' => $averageRating ? (int) round($averageRating) : null,
            'reviewCount' => $reviewCount,
            'reviewsPagination' => $reviewsPagination,
            'itunesPreviewUrl' => $track->isEligibleForItunesPreview()
                ? $this->itunesPreviewService->getPreviewUrlForTrack($track)
                : null,
            'lastFmArtist' => $lastFmArtist,
            'lastFmSimilar' => $lastFmSimilar,
        ]);
    }

    #[Route('/{id}', name: 'app_track_update', methods: ['PUT'], requirements: ['id' => '\d+'])]
    #[RateLimiter(name: 'content_editing')]
    public function update(Request $request, int $id, EntityManagerInterface $entityManager, TrackRepository $trackRepository): Response
    {
        $track = $entityManager->find(Track::class, $id);
        if (null === $track) {
            return $this->notFoundResourceResponse(
                'Track not found',
                'We could not find a track with this link.',
                $this->generateUrl('app_track_index'),
                'Browse tracks',
            );
        }

        $this->authorizationService->requireTrackEditPermission($track);

        $musicbrainzRecordingIdBefore = $track->getMusicbrainzRecordingId();
        $form = $this->createForm(TrackType::class, $track, ['method' => 'PUT']);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $mbidAfter = $track->getMusicbrainzRecordingId();
            $after = null !== $mbidAfter ? trim($mbidAfter) : '';
            if ('' !== $after) {
                $duplicate = $trackRepository->findOneBy(['musicbrainzRecordingId' => $after]);
                if (null !== $duplicate && $duplicate->getId() !== $track->getId()) {
                    $this->addFlash('error', 'This MusicBrainz recording is already linked to another track. Each recording can only be used once.');

                    return $this->render('track/edit.html.twig', [
                        'track' => $track,
                        'form' => $form,
                    ]);
                }
            }

            $before = null !== $musicbrainzRecordingIdBefore ? trim($musicbrainzRecordingIdBefore) : '';
            if ($before !== $after && '' !== $after) {
                $track->setCoverImage(null);
            }
            try {
                $entityManager->flush();
            } catch (UniqueConstraintViolationException $e) {
                if (!str_contains($e->getMessage(), 'musicbrainz_recording_id')) {
                    throw $e;
                }
                $entityManager->clear();
                $this->addFlash('error', 'This MusicBrainz recording is already linked to another track. Each recording can only be used once.');
                $track = $trackRepository->find($request->attributes->getInt('id'));
                if (null === $track) {
                    throw $this->createNotFoundException('Track not found');
                }
                $form = $this->createForm(TrackType::class, $track, ['method' => 'PUT']);

                return $this->render('track/edit.html.twig', [
                    'track' => $track,
                    'form' => $form,
                ]);
            }

            return $this->redirectToRoute('app_track_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('track/edit.html.twig', [
            'track' => $track,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_track_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[RateLimiter(name: 'content_deletion')]
    public function delete(Request $request, int $id, EntityManagerInterface $entityManager): Response
    {
        $track = $entityManager->find(Track::class, $id);
        if (null === $track) {
            return $this->notFoundResourceResponse(
                'Track not found',
                'We could not find a track with this link.',
                $this->generateUrl('app_track_index'),
                'Browse tracks',
            );
        }

        $this->authorizationService->requireTrackEditPermission($track);

        if ($this->isCsrfTokenValid('delete'.$track->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($track);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_track_index', [], Response::HTTP_SEE_OTHER);
    }

    private function handleTrackCreateFormRequest(
        Request $request,
        EntityManagerInterface $entityManager,
        TrackRepository $trackRepository,
    ): Response {
        $this->authorizationService->requireAuthentication();

        $track = new Track();

        $form = $this->createForm(TrackType::class, $track);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $recordingMbid = $track->getMusicbrainzRecordingId();
            if (null !== $recordingMbid && '' !== trim($recordingMbid)) {
                $duplicate = $trackRepository->findOneBy(['musicbrainzRecordingId' => trim($recordingMbid)]);
                if (null !== $duplicate) {
                    $this->addFlash('error', 'This MusicBrainz recording is already in the catalogue. Each recording can only be added once.');

                    return $this->render('track/new.html.twig', [
                        'track' => $track,
                        'form' => $form,
                    ]);
                }
            }

            $entityManager->persist($track);
            $this->musicBrainzReviewImportService->attachTrackCoverFromRecordingIfMissing($track);
            try {
                $entityManager->flush();
            } catch (UniqueConstraintViolationException $e) {
                if (!str_contains($e->getMessage(), 'musicbrainz_recording_id')) {
                    throw $e;
                }
                $entityManager->clear();
                $this->addFlash('error', 'This MusicBrainz recording is already in the catalogue. Each recording can only be added once.');

                return $this->render('track/new.html.twig', [
                    'track' => $track,
                    'form' => $form,
                ]);
            }

            return $this->redirectToRoute('app_track_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('track/new.html.twig', [
            'track' => $track,
            'form' => $form,
        ]);
    }

    /**
     * Same artist string users see under the track title, using a fresh Album row when linked so
     * Last.fm matches the album page even if the in-memory association were incomplete.
     */
    private function resolveArtistNameForLastFm(Track $track, AlbumRepository $albumRepository): string
    {
        $album = $track->getAlbum();
        if (null !== $album) {
            $id = $album->getId();
            if (null !== $id) {
                $loaded = $albumRepository->find($id);
                if (null !== $loaded) {
                    $fromAlbum = trim((string) $loaded->getArtist());
                    if ('' !== $fromAlbum) {
                        return $fromAlbum;
                    }
                }
            }
        }

        $display = $track->getArtistDisplay();
        if (null !== $display && '' !== trim($display)) {
            return trim($display);
        }

        return '';
    }
}
