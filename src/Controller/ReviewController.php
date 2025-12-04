<?php

namespace App\Controller;

use App\Entity\Review;
use App\Form\ReviewType;
use App\Repository\ReviewRepository;
use App\Service\AuthorizationService;
use App\Service\FilterService;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\RateLimiter;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/review')]
final class ReviewController extends AbstractController
{
    public function __construct(
        private readonly AuthorizationService $authorizationService,
        private readonly FilterService $filterService
    ) {
    }

    #[Route(name: 'app_review_index', methods: ['GET'])]
    #[RateLimiter(name: 'read_operations')]
    public function index(
        ReviewRepository $reviewRepository,
        PaginatorInterface $paginator,
        Request $request
    ): Response {
        $query = $request->query->get('q', '');
        $albumId = $request->query->getInt('album', 0);
        $trackId = $request->query->getInt('track', 0);
        $userId = $request->query->getInt('username', 0);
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
            $reviewIds = array_map(fn($review) => $review->getId(), $paginatedReviews);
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

    #[Route('/new/album/{albumId}', name: 'app_review_new_album', methods: ['GET', 'POST'])]
    #[RateLimiter(name: 'review_creation')]
    public function newAlbum(Request $request, int $albumId, EntityManagerInterface $entityManager): Response
    {
        $this->authorizationService->requireAuthentication();

        $albumRepository = $entityManager->getRepository(\App\Entity\Album::class);
        $album = $albumRepository->find($albumId);
        
        if (!$album) {
            throw $this->createNotFoundException('Album not found');
        }

        $review = new Review();
        $review->setUser($this->authorizationService->getCurrentUser());
        $review->setAlbum($album);

        $form = $this->createForm(ReviewType::class, $review);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->ensureReviewCreatedAt($review);
            
            $entityManager->persist($review);
            $entityManager->flush();

            return $this->redirectToRoute('app_album_show', ['id' => $album->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('review/new.html.twig', [
            'review' => $review,
            'form' => $form,
            'item' => $album,
            'itemType' => 'album',
        ]);
    }

    #[Route('/new/track/{trackId}', name: 'app_review_new_track', methods: ['GET', 'POST'])]
    #[RateLimiter(name: 'review_creation')]
    public function newTrack(Request $request, int $trackId, EntityManagerInterface $entityManager): Response
    {
        $this->authorizationService->requireAuthentication();

        $trackRepository = $entityManager->getRepository(\App\Entity\Track::class);
        $track = $trackRepository->find($trackId);
        
        if (!$track) {
            throw $this->createNotFoundException('Track not found');
        }

        $review = new Review();
        $review->setUser($this->authorizationService->getCurrentUser());
        $review->setTrack($track);

        $form = $this->createForm(ReviewType::class, $review);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->ensureReviewCreatedAt($review);
            
            $entityManager->persist($review);
            $entityManager->flush();

            return $this->redirectToRoute('app_track_show', ['id' => $track->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('review/new.html.twig', [
            'review' => $review,
            'form' => $form,
            'item' => $track,
            'itemType' => 'track',
        ]);
    }

    #[Route('/{id}', name: 'app_review_show', methods: ['GET'])]
    #[RateLimiter(name: 'read_operations')]
    public function show(Review $review): Response
    {
        return $this->render('review/show.html.twig', [
            'review' => $review,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_review_edit', methods: ['GET', 'POST'])]
    #[RateLimiter(name: 'content_editing')]
    public function edit(Request $request, Review $review, EntityManagerInterface $entityManager): Response
    {
        $this->authorizationService->requireReviewEditPermission($review);

        $form = $this->createForm(ReviewType::class, $review);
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

    private function ensureReviewCreatedAt(Review $review): void
    {
        if (!$review->getCreatedAt()) {
            $review->setCreatedAt(new \DateTimeImmutable());
        }
    }
}
