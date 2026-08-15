<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Review;
use App\Form\ReviewType;
use App\Service\AuthorizationService;
use App\Service\MusicApiService;
use App\Service\MusicBrainzReviewImportService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\RateLimiter;
use Symfony\Component\Routing\Attribute\Route;

/**
 * HTML review creation nested under album/track resources (no verb segments in path).
 */
final class NestedReviewController extends AbstractController
{
    public function __construct(
        private readonly AuthorizationService $authorizationService,
        private readonly MusicApiService $musicApiService,
        private readonly MusicBrainzReviewImportService $musicBrainzReviewImportService,
    ) {
    }

    #[Route('/albums/{albumId}/reviews', name: 'app_album_reviews_new', methods: ['GET', 'POST'], requirements: ['albumId' => '\d+'])]
    #[RateLimiter(name: 'review_creation')]
    public function forAlbum(Request $request, int $albumId, EntityManagerInterface $entityManager): Response
    {
        $this->authorizationService->requireAuthentication();

        $albumRepository = $entityManager->getRepository(\App\Entity\Album::class);
        $album = $albumRepository->find($albumId);

        if (!$album) {
            throw $this->createNotFoundException('Album not found');
        }

        $mbBundle = null;
        if ($album->getMusicbrainzReleaseGroupId()) {
            $mbBundle = $this->musicApiService->getReleaseGroupBundleForUi($album->getMusicbrainzReleaseGroupId());
        }

        $review = new Review();
        $review->setUser($this->authorizationService->getCurrentUser());
        $review->setAlbum($album);

        $form = $this->createForm(ReviewType::class, $review);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($album->getMusicbrainzReleaseGroupId() && null !== $mbBundle) {
                $this->musicBrainzReviewImportService->syncAlbumTracksFromMusicBrainz(
                    $album,
                    $mbBundle['tracks']
                );
                $entityManager->refresh($album);
            }

            $this->ensureReviewCreatedAt($review);

            $entityManager->persist($review);
            $entityManager->flush();

            return $this->redirectToRoute('app_album_show', ['id' => $album->getId()], Response::HTTP_SEE_OTHER);
        }

        $musicBrainzAlbum = null;
        $musicBrainzReleases = [];
        if ($album->getMusicbrainzReleaseGroupId()) {
            $mbid = $album->getMusicbrainzReleaseGroupId();
            $musicBrainzAlbum = $this->musicApiService->getAlbumDetails($mbid);
            $musicBrainzReleases = null !== $mbBundle
                ? $mbBundle['releases']
                : $this->musicApiService->getAlbumReleases($mbid);
        }

        return $this->render('review/new.html.twig', [
            'review' => $review,
            'form' => $form,
            'item' => $album,
            'itemType' => 'album',
            'musicBrainzAlbum' => $musicBrainzAlbum,
            'musicBrainzReleases' => $musicBrainzReleases,
        ]);
    }

    #[Route('/tracks/{trackId}/reviews', name: 'app_track_reviews_new', methods: ['GET', 'POST'], requirements: ['trackId' => '\d+'])]
    #[RateLimiter(name: 'review_creation')]
    public function forTrack(Request $request, int $trackId, EntityManagerInterface $entityManager): Response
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

        $musicBrainzAlbum = null;
        $musicBrainzReleases = [];
        $trackAlbum = $track->getAlbum();
        if ($trackAlbum && $trackAlbum->getMusicbrainzReleaseGroupId()) {
            $musicBrainzAlbum = $this->musicApiService->getAlbumDetails($trackAlbum->getMusicbrainzReleaseGroupId());
            $musicBrainzReleases = $this->musicApiService->getAlbumReleases($trackAlbum->getMusicbrainzReleaseGroupId());
        }

        $musicBrainzRecording = null;
        if ($track->getMusicbrainzRecordingId()) {
            $musicBrainzRecording = $this->musicApiService->getRecordingMetadata($track->getMusicbrainzRecordingId());
        }

        return $this->render('review/new.html.twig', [
            'review' => $review,
            'form' => $form,
            'item' => $track,
            'itemType' => 'track',
            'musicBrainzAlbum' => $musicBrainzAlbum,
            'musicBrainzReleases' => $musicBrainzReleases,
            'musicBrainzRecording' => $musicBrainzRecording,
        ]);
    }

    private function ensureReviewCreatedAt(Review $review): void
    {
        if (!$review->getCreatedAt()) {
            $review->setCreatedAt(new \DateTimeImmutable());
        }
    }
}
