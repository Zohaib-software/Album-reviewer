<?php

namespace App\Controller;

use App\Entity\Album;
use App\Form\AlbumType;
use App\Repository\AlbumRepository;
use App\Repository\GenreRepository;
use App\Repository\ReviewRepository;
use App\Service\AuthorizationService;
use App\Service\FilterService;
use App\Service\ImageUploadService;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\RateLimiter;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/album')]
final class AlbumController extends AbstractController
{
    public function __construct(
        private readonly ImageUploadService $imageUploadService,
        private readonly AuthorizationService $authorizationService,
        private readonly FilterService $filterService
    ) {
    }

    #[Route(name: 'app_album_index', methods: ['GET'])]
    #[RateLimiter(name: 'read_operations')]
    public function index(
        AlbumRepository $albumRepository,
        PaginatorInterface $paginator,
        Request $request
    ): Response {
        $query = $request->query->get('q', '');
        $genreId = $request->query->getInt('genre', 0);
        $userId = $request->query->getInt('username', 0);
        $artist = $request->query->get('artist', '');
        $rating = $request->query->get('rating', '0');
        $rating = $rating !== '0' ? (float) $rating : 0.0;
        $dateFrom = $request->query->get('dateFrom') ? \DateTimeImmutable::createFromFormat('Y-m-d', $request->query->get('dateFrom')) : null;
        $dateTo = $request->query->get('dateTo') ? \DateTimeImmutable::createFromFormat('Y-m-d', $request->query->get('dateTo')) : null;
        $sort = $request->query->get('sort', 'newest');

        if ($rating > 0) {
            $rating = (float) round($rating);
            if ($rating < 1 || $rating > 5) {
                $rating = 0.0;
            }
        }

        $debugInfo = [
            'received_params' => [
                'query' => $query ?: 'empty',
                'genreId' => $genreId ?: 0,
                'userId' => $userId ?: 0,
                'artist' => $artist ?: 'empty',
                'rating' => $rating ?: 0,
                'dateFrom' => $dateFrom ? $dateFrom->format('Y-m-d') : null,
                'dateTo' => $dateTo ? $dateTo->format('Y-m-d') : null,
            ]
        ];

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

        if ($rating !== null) {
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
                    ->setParameter('query', '%' . $query . '%');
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

        $doctrineQuery = $albums->getQuery();
        $debugInfo['sql'] = $doctrineQuery->getSQL();
        $debugInfo['sql_params'] = [];
        foreach ($doctrineQuery->getParameters() as $param) {
            $debugInfo['sql_params'][$param->getName()] = $param->getValue();
        }
        $debugInfo['dql'] = $albums->getDQL();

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
        $albumTitles = [];
        foreach ($pagination as $album) {
            $albumIds[] = $album->getId();
            $albumTitles[] = $album->getTitle();
        }
        
        $debugInfo['pagination'] = [
            'total_items' => $pagination->getTotalItemCount(),
            'current_page' => $pagination->getCurrentPageNumber(),
            'items_per_page' => $pagination->getItemNumberPerPage(),
            'items_on_page' => count($albumIds),
            'album_ids' => $albumIds,
            'album_titles' => array_slice($albumTitles, 0, 5),
        ];
        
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

        $response = $this->render($template, [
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

        if ($request->isXmlHttpRequest()) {
            $response->headers->set('X-Debug-Info', json_encode($debugInfo));
        }

        return $response;
    }

    #[Route('/new', name: 'app_album_new', methods: ['GET', 'POST'])]
    #[RateLimiter(name: 'content_creation')]
    public function new(Request $request, EntityManagerInterface $entityManager, GenreRepository $genreRepository): Response
    {
        $this->authorizationService->requireAuthentication();

        $album = new Album();
        $album->setUser($this->authorizationService->getCurrentUser());

        $form = $this->createForm(AlbumType::class, $album);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $file = $form->get('coverUpload')->getData();
            if ($file) {
                $uploadedPath = $this->imageUploadService->upload($file);
                if ($uploadedPath) {
                    $album->setCoverImage($uploadedPath);
                }
            }

            $this->syncAlbumTracks($album);

            $entityManager->persist($album);
            $entityManager->flush();

            return $this->redirectToRoute('app_album_index');
        }

        $allTracks = $this->getAllTracks($entityManager);

        $allGenres = $genreRepository->findAll();

        return $this->render('album/new.html.twig', [
            'album' => $album,
            'form' => $form,
            'allTracks' => $allTracks,
            'currentAlbumTrackIds' => [],
            'allGenres' => $allGenres,
        ]);
    }

    #[Route('/{id}', name: 'app_album_show', methods: ['GET'])]
    #[RateLimiter(name: 'read_operations')]
    public function show(Album $album, AlbumRepository $albumRepository, ReviewRepository $reviewRepository, PaginatorInterface $paginator, Request $request): Response
    {
        $album = $albumRepository->createQueryBuilder('a')
            ->leftJoin('a.tracks', 't')
            ->addSelect('t')
            ->leftJoin('a.genre', 'g')
            ->addSelect('g')
            ->leftJoin('a.user', 'au')
            ->addSelect('au')
            ->where('a.id = :id')
            ->andWhere('au.id IS NOT NULL')
            ->setParameter('id', $album->getId())
            ->getQuery()
            ->getOneOrNullResult();

        if (!$album) {
            throw $this->createNotFoundException('Album not found');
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
            ->where('r.album = :albumId')
            ->setParameter('albumId', $album->getId())
            ->orderBy('r.createdAt', 'DESC');

        $reviewsPagination = $paginator->paginate(
            $reviewsQuery,
            $request->query->getInt('reviewPage', 1),
            6,
            ['distinct' => false]
        );

        return $this->render('album/show.html.twig', [
            'album' => $album,
            'averageRating' => $averageRating ? (int) round($averageRating) : null,
            'reviewCount' => $reviewCount,
            'reviewsPagination' => $reviewsPagination,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_album_edit', methods: ['GET', 'POST'])]
    #[RateLimiter(name: 'content_editing')]
    public function edit(Request $request, Album $album, EntityManagerInterface $entityManager, GenreRepository $genreRepository): Response
    {
        $this->authorizationService->requireAlbumEditPermission($album);

        $form = $this->createForm(AlbumType::class, $album);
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
            'form' => $form,
            'allTracks' => $allTracks,
            'currentAlbumTrackIds' => $currentAlbumTrackIds,
            'allGenres' => $allGenres,
        ]);
    }

    #[Route('/{id}', name: 'app_album_delete', methods: ['POST'])]
    #[RateLimiter(name: 'content_deletion')]
    public function delete(Request $request, Album $album, EntityManagerInterface $entityManager): Response
    {
        $this->authorizationService->requireAlbumEditPermission($album);

        if ($this->isCsrfTokenValid('delete' . $album->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($album);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_album_index');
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
