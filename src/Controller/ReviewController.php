<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Review;
use App\Form\ReviewType;
use App\Repository\ReviewRepository;
use App\Service\AuthorizationService;
use App\Service\FilterService;
use App\Service\LastFmService;
use App\Service\MusicApiService;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\RateLimiter;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/reviews')]
final class ReviewController extends AbstractController
{
    public function __construct(
        private readonly AuthorizationService $authorizationService,
        private readonly FilterService $filterService,
        private readonly MusicApiService $musicApiService,
        private readonly LastFmService $lastFmService,
    ) {
    }

    #[Route(name: 'app_review_index', methods: ['GET'])]
    #[RateLimiter(name: 'read_operations')]
    public function index(
        ReviewRepository $reviewRepository,
        PaginatorInterface $paginator,
        Request $request,
    ): Response {
        $query = $request->query->get('q', '');
        $albumId = $request->query->getInt('album', 0);
        $trackId = $request->query->getInt('track', 0);
        $userId = $request->query->getInt('username', 0);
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

        $reviews = $reviewRepository->search($query ?: null, $albumId ?: null, $trackId ?: null, $rating ?: null, $userId ?: null, $dateFrom, $dateTo, $sort);

        $pagination = $paginator->paginate(
            $reviews,
            $request->query->getInt('page', 1),
            6,
            [
                'distinct' => true,
                'sortFieldParameterName' => '',
                'sortDirectionParameterName' => '',
            ]
        );

        $paginatedReviews = iterator_to_array($pagination);
        if (!empty($paginatedReviews)) {
            $reviewIds = array_map(fn ($review) => $review->getId(), $paginatedReviews);
            $reviewRepository->createQueryBuilder('r')
                ->leftJoin('r.album', 'a')
                ->addSelect('a')
                ->leftJoin('r.track', 't')
                ->addSelect('t')
                ->where('r.id IN (:ids)')
                ->setParameter('ids', $reviewIds)
                ->getQuery()
                ->getResult();
        }

        $filterData = $this->filterService->getReviewFilterData($request);

        return $this->render('review/index.html.twig', [
            'pagination' => $pagination,
            'albums' => $filterData['albums'],
            'tracks' => $filterData['tracks'],
            'users' => $filterData['users'],
            'currentQuery' => $query,
            'currentAlbum' => $albumId,
            'currentTrack' => $trackId,
            'currentUsername' => $userId,
            'currentRating' => $rating ? (int) round($rating) : null,
            'currentDateFrom' => $request->query->get('dateFrom', ''),
            'currentDateTo' => $request->query->get('dateTo', ''),
            'currentSort' => $sort,
        ]);
    }

    #[Route('/suggestions', name: 'app_review_suggestions', methods: ['GET'])]
    #[RateLimiter(name: 'read_operations')]
    public function suggestions(): Response
    {
        $this->authorizationService->requireAuthentication();

        return $this->render('review/pick.html.twig', [
            'album_search_url' => $this->generateUrl('api_v1_releases_list'),
            'recording_search_url' => $this->generateUrl('api_v1_recordings_list'),
        ]);
    }

    #[Route('/{id}', name: 'app_review_show', methods: ['GET'])]
    #[RateLimiter(name: 'read_operations')]
    public function show(Request $request, Review $review): Response
    {
        if ('edit' === $request->query->get('mode')) {
            $this->authorizationService->requireReviewEditPermission($review);

            $form = $this->createForm(ReviewType::class, $review);
            $form->handleRequest($request);

            return $this->render('review/edit.html.twig', [
                'review' => $review,
                'form' => $form,
            ]);
        }

        $musicBrainzAlbum = null;
        $musicBrainzReleases = [];
        $album = $review->getAlbum();
        if ($album && $album->getMusicbrainzReleaseGroupId()) {
            $mbid = $album->getMusicbrainzReleaseGroupId();
            $musicBrainzAlbum = $this->musicApiService->getAlbumDetails($mbid);
            $musicBrainzReleases = $this->musicApiService->getAlbumReleases($mbid);
        }

        $musicBrainzRecording = null;
        $track = $review->getTrack();
        if ($track && $track->getMusicbrainzRecordingId()) {
            $musicBrainzRecording = $this->musicApiService->getRecordingMetadata($track->getMusicbrainzRecordingId());
        }

        $lastFmArtist = [];
        $lastFmSimilar = [];
        $artistName = null;
        if (null !== $album) {
            $artistName = $album->getArtist();
        }
        if (null !== $track && null === $artistName) {
            $artistName = $track->getArtistDisplay();
            if ((null === $artistName || '' === $artistName) && null !== $track->getAlbum()) {
                $artistName = $track->getAlbum()->getArtist();
            }
        }
        if (null !== $artistName && '' !== $artistName) {
            $lastFmArtist = $this->lastFmService->getArtistInfoForDisplay($artistName);
            $lastFmSimilar = $this->lastFmService->getSimilarArtists($artistName);
        }

        return $this->render('review/show.html.twig', [
            'review' => $review,
            'musicBrainzAlbum' => $musicBrainzAlbum,
            'musicBrainzReleases' => $musicBrainzReleases,
            'musicBrainzRecording' => $musicBrainzRecording,
            'lastFmArtist' => $lastFmArtist,
            'lastFmSimilar' => $lastFmSimilar,
        ]);
    }

    #[Route('/{id}', name: 'app_review_update', methods: ['PUT'])]
    #[RateLimiter(name: 'content_editing')]
    public function update(Request $request, Review $review, EntityManagerInterface $entityManager): Response
    {
        $this->authorizationService->requireReviewEditPermission($review);

        $form = $this->createForm(ReviewType::class, $review, ['method' => 'PUT']);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();
            $this->addFlash('success', 'Review updated successfully.');

            return $this->redirectToRoute('app_review_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('review/edit.html.twig', [
            'review' => $review,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_review_delete', methods: ['POST'])]
    #[RateLimiter(name: 'content_deletion')]
    public function delete(Request $request, Review $review, EntityManagerInterface $entityManager): Response
    {
        $this->authorizationService->requireReviewEditPermission($review);

        if ($this->isCsrfTokenValid('delete'.$review->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($review);
            $entityManager->flush();
            $this->addFlash('success', 'Review deleted successfully.');
        }

        return $this->redirectToRoute('app_review_index', [], Response::HTTP_SEE_OTHER);
    }
}
