<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Album;
use App\Form\AlbumType;
use App\Repository\AlbumRepository;
use App\Repository\GenreRepository;
use App\Repository\ReviewRepository;
use App\Service\AuthorizationService;
use App\Service\FilterService;
use App\Service\ImageUploadService;
use App\Service\LastFmService;
use App\Service\MusicApiService;
use App\Service\MusicBrainzReviewImportService;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\RateLimiter;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/albums')]
final class AlbumController extends AbstractController
{
    use Trait\NotFoundResourceResponseTrait;

    public function __construct(
        private readonly ImageUploadService $imageUploadService,
        private readonly AuthorizationService $authorizationService,
        private readonly FilterService $filterService,
        private readonly LastFmService $lastFmService,
        private readonly MusicApiService $musicApiService,
        private readonly MusicBrainzReviewImportService $musicBrainzReviewImportService,
    ) {
    }

    #[Route(name: 'app_album_index', methods: ['GET'])]
    #[RateLimiter(name: 'read_operations')]
    public function index(
        AlbumRepository $albumRepository,
        PaginatorInterface $paginator,
        Request $request,
    ): Response {
        $query = $request->query->get('q', '');
        $genreId = $request->query->getInt('genre', 0);
        $userId = $request->query->getInt('username', 0);
        $artist = $request->query->get('artist', '');
        $rating = $request->query->get('rating', '0');
        $rating = '0' !== $rating ? (float) $rating : 0.0;
        $dateFrom = $request->query->get('dateFrom') ? \DateTimeImmutable::createFromFormat('Y-m-d', $request->query->get('dateFrom')) : null;
        $dateTo = $request->query->get('dateTo') ? \DateTimeImmutable::createFromFormat('Y-m-d', $request->query->get('dateTo')) : null;
        $sort = $request->query->get('sort', 'newest');

        if ($rating > 0) {
            $rating = (float) round($rating);
            if ($rating < 1 || $rating > 5) {
                $rating = 0.0;
            }
        }

        $albums = $albumRepository->search(
            $query ?: null,
            $genreId ?: null,
            $userId ?: null,
            $artist ?: null,
            $rating ?: null,
            $dateFrom,
            $dateTo,
            $sort
        );

        if ($rating > 0) {
            $roundedRating = (int) round($rating);

            $avgRatingsQuery = $albumRepository->createQueryBuilder('a')
                ->select('a.id, AVG(r.rating) as avgRating')
                ->leftJoin('a.reviews', 'r')
                ->andWhere('r.rating IS NOT NULL')
                ->andWhere('r.rating BETWEEN 1 AND 5')
                ->andWhere('a.user IS NOT NULL')
                ->groupBy('a.id');

            if ($query) {
                $avgRatingsQuery->leftJoin('a.tracks', 't')
                    ->andWhere('a.title LIKE :query OR a.artist LIKE :query OR t.title LIKE :query')
                    ->setParameter('query', '%'.$query.'%');
            }
            if ($genreId) {
                $avgRatingsQuery->andWhere('a.genre = :genreId')
                    ->setParameter('genreId', $genreId);
            }
            if ($userId) {
                $avgRatingsQuery->andWhere('a.user = :userId')
                    ->setParameter('userId', $userId);
            }
            if ($artist) {
                $avgRatingsQuery->andWhere('a.artist = :artist')
                    ->setParameter('artist', $artist);
            }
            if ($dateFrom) {
                $avgRatingsQuery->andWhere('a.createdAt >= :dateFrom')
                    ->setParameter('dateFrom', $dateFrom);
            }
            if ($dateTo) {
                $avgRatingsQuery->andWhere('a.createdAt <= :dateTo')
                    ->setParameter('dateTo', $dateTo);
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
                $albums = $albumRepository->createQueryBuilder('a')
                    ->where('1 = 0');
            } else {
                $albums = $albumRepository->search(
                    $query ?: null,
                    $genreId ?: null,
                    $userId ?: null,
                    $artist ?: null,
                    null,
                    $dateFrom,
                    $dateTo,
                    $sort
                );
                $albums->andWhere('a.id IN (:filteredIds)')
                    ->setParameter('filteredIds', $filteredIds);
            }
        }

        $pagination = $paginator->paginate(
            $albums,
            $request->query->getInt('page', 1),
            12,
            [
                'distinct' => true,
                'sortFieldParameterName' => '',
                'sortDirectionParameterName' => '',
            ]
        );

        $albumIds = [];
        foreach ($pagination as $album) {
            $albumIds[] = $album->getId();
        }

        if (!empty($albumIds)) {
            $albumRepository->createQueryBuilder('a')
                ->leftJoin('a.reviews', 'r')
                ->addSelect('r')
                ->leftJoin('r.user', 'ru')
                ->addSelect('ru')
                ->where('a.id IN (:ids)')
                ->setParameter('ids', $albumIds)
                ->getQuery()
                ->getResult();
        }

        $filterData = $this->filterService->getAlbumFilterData($request);

        $template = $request->isXmlHttpRequest() ? 'album/_albums_grid.html.twig' : 'album/index.html.twig';

        return $this->render($template, [
            'pagination' => $pagination,
            'genres' => $filterData['genres'],
            'artists' => $filterData['artists'],
            'users' => $filterData['users'],
            'currentQuery' => $query,
            'currentGenre' => $genreId,
            'currentUsername' => $userId,
            'currentArtist' => $artist,
            'currentRating' => $rating ? (int) round($rating) : null,
            'currentDateFrom' => $request->query->get('dateFrom', ''),
            'currentDateTo' => $request->query->get('dateTo', ''),
            'currentSort' => $sort,
        ]);
    }

    #[Route('/new', name: 'app_album_new', methods: ['GET'])]
    #[RateLimiter(name: 'read_operations')]
    public function newForm(Request $request, EntityManagerInterface $entityManager, GenreRepository $genreRepository): Response
    {
        return $this->handleAlbumCreateFormRequest($request, $entityManager, $genreRepository);
    }

    #[Route(name: 'app_album_create', methods: ['POST'])]
    #[RateLimiter(name: 'content_creation')]
    public function create(Request $request, EntityManagerInterface $entityManager, GenreRepository $genreRepository): Response
    {
        return $this->handleAlbumCreateFormRequest($request, $entityManager, $genreRepository);
    }

    /** Find or create a local album from a MusicBrainz release group MBID (review pick flow). */
    #[Route('/imports', name: 'app_album_imports', methods: ['POST'])]
    #[RateLimiter(name: 'review_creation')]
    public function importFromMusicBrainz(Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->authorizationService->requireAuthentication();

        $syncAlbumId = $request->request->getInt('sync_album_id');
        if ($syncAlbumId > 0) {
            if (!$this->isCsrfTokenValid('album_imports', $request->request->getString('_token'))) {
                $this->addFlash('error', 'Invalid security token. Please try again.');

                return $this->redirectToRoute('app_album_show', ['id' => $syncAlbumId, 'mode' => 'edit'], Response::HTTP_SEE_OTHER);
            }

            $album = $entityManager->find(Album::class, $syncAlbumId);
            if (null === $album) {
                $this->addFlash('error', 'Album not found.');

                return $this->redirectToRoute('app_album_index', [], Response::HTTP_SEE_OTHER);
            }

            $this->authorizationService->requireAlbumEditPermission($album);

            if (!$album->getMusicbrainzReleaseGroupId()) {
                $this->addFlash('error', 'This album has no MusicBrainz release group id; nothing to sync.');

                return $this->redirectToRoute('app_album_show', ['id' => $album->getId(), 'mode' => 'edit'], Response::HTTP_SEE_OTHER);
            }

            try {
                $mbBundle = $this->musicApiService->getReleaseGroupBundleForUi($album->getMusicbrainzReleaseGroupId());

                $this->musicBrainzReviewImportService->attachCoverFromReleaseGroupIfMissing(
                    $album,
                    $mbBundle['preferredReleaseId'] ?? null
                );

                $this->syncAlbumTracks($album);

                $this->musicBrainzReviewImportService->syncAlbumTracksFromMusicBrainz(
                    $album,
                    $mbBundle['tracks'] ?? null
                );

                $entityManager->flush();
                $this->addFlash('success', 'Album cover and tracks were synced from MusicBrainz.');
            } catch (\Throwable) {
                $this->addFlash('error', 'Could not sync from MusicBrainz. Please try again later.');
            }

            return $this->redirectToRoute('app_album_show', ['id' => $album->getId(), 'mode' => 'edit'], Response::HTTP_SEE_OTHER);
        }

        if (!$this->isCsrfTokenValid('album_imports', $request->request->getString('_token'))) {
            $this->addFlash('error', 'Invalid security token. Please try again.');

            return $this->redirectToRoute('app_review_suggestions', [], Response::HTTP_SEE_OTHER);
        }

        $mbid = trim($request->request->getString('mbid'));

        try {
            $album = $this->musicBrainzReviewImportService->findOrCreateAlbumFromReleaseGroup(
                $this->authorizationService->getCurrentUser(),
                $mbid
            );

            return $this->redirectToRoute('app_album_reviews_new', ['albumId' => $album->getId()], Response::HTTP_SEE_OTHER);
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('app_review_suggestions', [], Response::HTTP_SEE_OTHER);
        }
    }

    #[Route('/{id}', name: 'app_album_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[RateLimiter(name: 'read_operations')]
    public function show(
        int $id,
        AlbumRepository $albumRepository,
        ReviewRepository $reviewRepository,
        PaginatorInterface $paginator,
        Request $request,
        EntityManagerInterface $entityManager,
        GenreRepository $genreRepository,
    ): Response {
        $album = $albumRepository->createQueryBuilder('a')
            ->leftJoin('a.tracks', 't')
            ->addSelect('t')
            ->leftJoin('a.genre', 'g')
            ->addSelect('g')
            ->leftJoin('a.user', 'au')
            ->addSelect('au')
            ->where('a.id = :id')
            ->andWhere('au.id IS NOT NULL')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();

        if (!$album) {
            return $this->notFoundResourceResponse(
                'Album not found',
                'We could not find an album with this link. It may have been removed or the URL is incorrect.',
                $this->generateUrl('app_album_index'),
                'Browse albums',
            );
        }

        $avgRatingResult = $albumRepository->createQueryBuilder('a')
            ->select('AVG(r.rating) as avgRating, COUNT(r.id) as reviewCount')
            ->leftJoin('a.reviews', 'r')
            ->where('a.id = :id')
            ->andWhere('r.rating IS NOT NULL')
            ->setParameter('id', $album->getId())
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
            ->where('r.album = :albumId')
            ->setParameter('albumId', $album->getId())
            ->orderBy('r.createdAt', 'DESC');

        $reviewsPagination = $paginator->paginate(
            $reviewsQuery,
            $request->query->getInt('reviewPage', 1),
            6,
            ['distinct' => false]
        );

        if ('edit' === $request->query->get('mode')) {
            $this->authorizationService->requireAlbumEditPermission($album);

            $form = $this->createForm(AlbumType::class, $album);
            $form->get('currentCoverImage')->setData($album->getCoverImage());
            $form->handleRequest($request);

            $allTracks = $this->getAllTracks($entityManager);
            $allGenres = $genreRepository->findAll();

            $currentAlbumTrackIds = [];
            foreach ($album->getTracks() as $track) {
                if ($track->getId()) {
                    $currentAlbumTrackIds[] = $track->getId();
                }
            }

            return $this->render('album/edit.html.twig', [
                'album' => $album,
                'form' => $form->createView(),
                'allTracks' => $allTracks,
                'currentAlbumTrackIds' => $currentAlbumTrackIds,
                'allGenres' => $allGenres,
            ]);
        }

        $albumArtist = trim((string) ($album->getArtist() ?? ''));
        $lastFmArtist = $this->lastFmService->getArtistInfoForDisplay($albumArtist);
        $lastFmSimilar = '' !== $albumArtist
            ? $this->lastFmService->getSimilarArtists($albumArtist)
            : [];

        return $this->render('album/show.html.twig', [
            'album' => $album,
            'averageRating' => $averageRating ? (int) round($averageRating) : null,
            'reviewCount' => $reviewCount,
            'reviewsPagination' => $reviewsPagination,
            'lastFmArtist' => $lastFmArtist,
            'lastFmSimilar' => $lastFmSimilar,
        ]);
    }

    #[Route('/{id}', name: 'app_album_update', methods: ['PUT'], requirements: ['id' => '\d+'])]
    #[RateLimiter(name: 'content_editing')]
    public function update(Request $request, int $id, EntityManagerInterface $entityManager, GenreRepository $genreRepository): Response
    {
        $album = $entityManager->find(Album::class, $id);
        if (null === $album) {
            return $this->notFoundResourceResponse(
                'Album not found',
                'We could not find an album with this link.',
                $this->generateUrl('app_album_index'),
                'Browse albums',
            );
        }

        $this->authorizationService->requireAlbumEditPermission($album);

        $form = $this->createForm(AlbumType::class, $album, ['method' => 'PUT']);
        $form->get('currentCoverImage')->setData($album->getCoverImage());

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $file = $form->get('coverUpload')->getData();
            $oldImage = $form->get('currentCoverImage')->getData();

            if ($file) {
                $uploadedPath = $this->imageUploadService->upload($file);
                if ($uploadedPath) {
                    $album->setCoverImage($uploadedPath);
                }
            } else {
                $album->setCoverImage($oldImage);
            }

            $this->syncAlbumTracks($album);

            $entityManager->flush();

            return $this->redirectToRoute('app_album_index');
        }

        $allTracks = $this->getAllTracks($entityManager);
        $allGenres = $genreRepository->findAll();

        $currentAlbumTrackIds = [];
        foreach ($album->getTracks() as $track) {
            if ($track->getId()) {
                $currentAlbumTrackIds[] = $track->getId();
            }
        }

        return $this->render('album/edit.html.twig', [
            'album' => $album,
            'form' => $form->createView(),
            'allTracks' => $allTracks,
            'currentAlbumTrackIds' => $currentAlbumTrackIds,
            'allGenres' => $allGenres,
        ]);
    }

    #[Route('/{id}', name: 'app_album_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[RateLimiter(name: 'content_deletion')]
    public function delete(Request $request, int $id, EntityManagerInterface $entityManager): Response
    {
        $album = $entityManager->find(Album::class, $id);
        if (null === $album) {
            return $this->notFoundResourceResponse(
                'Album not found',
                'We could not find an album with this link.',
                $this->generateUrl('app_album_index'),
                'Browse albums',
            );
        }

        $this->authorizationService->requireAlbumEditPermission($album);

        if ($this->isCsrfTokenValid('delete'.$album->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($album);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_album_index');
    }

    private function handleAlbumCreateFormRequest(
        Request $request,
        EntityManagerInterface $entityManager,
        GenreRepository $genreRepository,
    ): Response {
        $this->authorizationService->requireAuthentication();

        $album = new Album();
        $album->setUser($this->authorizationService->getCurrentUser());

        $form = $this->createForm(AlbumType::class, $album);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            $title = trim((string) $album->getTitle());
            if ('' === $title) {
                $form->get('title')->addError(new FormError('Title is required.'));
            }
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $file = $form->get('coverUpload')->getData();
            if ($file) {
                $uploadedPath = $this->imageUploadService->upload($file);
                if ($uploadedPath) {
                    $album->setCoverImage($uploadedPath);
                }
            }

            $mbBundle = null;
            if ($album->getMusicbrainzReleaseGroupId()) {
                $mbBundle = $this->musicApiService->getReleaseGroupBundleForUi($album->getMusicbrainzReleaseGroupId());
            }

            $this->musicBrainzReviewImportService->attachCoverFromReleaseGroupIfMissing(
                $album,
                $mbBundle['preferredReleaseId'] ?? null
            );

            $this->syncAlbumTracks($album);

            $entityManager->persist($album);
            $entityManager->flush();

            $this->musicBrainzReviewImportService->syncAlbumTracksFromMusicBrainz(
                $album,
                $mbBundle['tracks'] ?? null
            );

            return $this->redirectToRoute('app_album_index');
        }

        $allTracks = $this->getAllTracks($entityManager);

        $allGenres = $genreRepository->findAll();

        return $this->render('album/new.html.twig', [
            'album' => $album,
            'form' => $form->createView(),
            'allTracks' => $allTracks,
            'currentAlbumTrackIds' => [],
            'allGenres' => $allGenres,
        ], new Response(status: Response::HTTP_OK));
    }

    private function syncAlbumTracks(Album $album): void
    {
        foreach ($album->getTracks() as $track) {
            $track->setAlbum($album);
            if (!$track->getGenre()) {
                $track->setGenre($album->getGenre());
            }
        }
    }

    private function getAllTracks(EntityManagerInterface $entityManager): array
    {
        $trackRepository = $entityManager->getRepository(\App\Entity\Track::class);

        return $trackRepository->createQueryBuilder('t')
            ->leftJoin('t.album', 'a')
            ->addSelect('a')
            ->leftJoin('t.genre', 'tg')
            ->addSelect('tg')
            ->orderBy('a.title', 'ASC')
            ->addOrderBy('t.title', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
