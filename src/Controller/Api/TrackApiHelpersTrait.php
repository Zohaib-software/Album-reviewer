<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Album;
use App\Entity\Track;
use App\Entity\User;
use App\Form\TrackApiType;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

trait TrackApiHelpersTrait
{
    /**
     * Same pattern as mapAlbumCollectionItem() for `Track` entities.
     *
     * @return array<string, mixed>
     */
    private function mapTrackCollectionItem(Track $track): array
    {
        $item = json_decode(
            $this->jmsSerializer->serialize($track, 'json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        $item['_links'] = [
            'self' => $this->generateUrl(
                'api_v1_tracks_show',
                ['id' => $track->getId()],
                UrlGeneratorInterface::ABSOLUTE_URL
            ),
        ];

        return $item;
    }

    private function normalizeTrackMusicbrainzRecordingIdOnEntity(Track $track): ?JsonResponse
    {
        $raw = $track->getMusicbrainzRecordingId();
        $v = null !== $raw ? trim($raw) : '';
        if ('' === $v) {
            $track->setMusicbrainzRecordingId(null);

            return null;
        }
        if (!preg_match('/^[a-f0-9-]{36}$/i', $v)) {
            return $this->apiClientError(
                'musicbrainzRecordingId must be a UUID when provided.',
                Response::HTTP_BAD_REQUEST,
                'invalid_uuid',
            );
        }
        $track->setMusicbrainzRecordingId($v);

        return null;
    }

    private function createTrackFromApiRequest(Request $request, EntityManagerInterface $em, ?Album $albumFromPath): Response
    {
        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return $this->apiClientError('Invalid JSON', Response::HTTP_BAD_REQUEST);
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->apiClientError('Unauthorised', Response::HTTP_UNAUTHORIZED);
        }

        if (null !== $albumFromPath) {
            if (!$this->authorizationService->canEditAlbum($albumFromPath)) {
                return $this->apiClientError('Forbidden', Response::HTTP_FORBIDDEN);
            }
        } else {
            $rawAlbumId = $data['albumId'] ?? null;
            if (null !== $rawAlbumId && '' !== $rawAlbumId) {
                $albumForAuth = $this->albumRepository->find((int) $rawAlbumId);
                if (null === $albumForAuth) {
                    return $this->apiClientError('Album not found', Response::HTTP_BAD_REQUEST);
                }
                if (!$this->authorizationService->canEditAlbum($albumForAuth)) {
                    return $this->apiClientError('Forbidden', Response::HTTP_FORBIDDEN);
                }
            }
        }

        $track = new Track();

        $submit = [
            'title' => $data['title'] ?? null,
            'duration' => $data['duration'] ?? null,
            'musicbrainzRecordingId' => $data['musicbrainzRecordingId'] ?? null,
            'artistDisplay' => $data['artistDisplay'] ?? null,
            'coverImage' => $data['coverImage'] ?? null,
            'genreId' => $data['genreId'] ?? null,
        ];
        if (null === $albumFromPath) {
            $submit['albumId'] = $data['albumId'] ?? null;
        }

        $form = $this->createForm(TrackApiType::class, $track);
        $form->submit($submit);

        if (!$form->isValid()) {
            return $this->firstFormErrorJsonResponse($form);
        }

        $genre = $this->genreRepository->find((int) $form->get('genreId')->getData());
        if (null === $genre) {
            return $this->apiClientError('Genre not found', Response::HTTP_BAD_REQUEST);
        }
        $track->setGenre($genre);

        if (null !== $albumFromPath) {
            $track->setAlbum($albumFromPath);
        } else {
            $albumIdRaw = $form->get('albumId')->getData();
            if (null !== $albumIdRaw && '' !== $albumIdRaw) {
                $album = $this->albumRepository->find((int) $albumIdRaw);
                if (null === $album) {
                    return $this->apiClientError('Album not found', Response::HTTP_BAD_REQUEST);
                }
                $track->setAlbum($album);
            }
        }

        $mbErr = $this->normalizeTrackMusicbrainzRecordingIdOnEntity($track);
        if (null !== $mbErr) {
            return $mbErr;
        }

        $recording = trim((string) ($track->getMusicbrainzRecordingId() ?? ''));
        if ('' !== $recording) {
            $duplicate = $this->trackRepository->findOneBy(['musicbrainzRecordingId' => $recording]);
            if (null !== $duplicate) {
                return $this->apiClientError(
                    'This MusicBrainz recording is already in the catalogue. Each recording can only be added once.',
                    Response::HTTP_CONFLICT,
                    'conflict',
                );
            }
        }

        try {
            $em->persist($track);
            $this->musicBrainzReviewImportService->attachTrackCoverFromRecordingIfMissing($track);
            $em->flush();
        } catch (UniqueConstraintViolationException $e) {
            if (!str_contains($e->getMessage(), 'musicbrainz_recording_id')) {
                throw $e;
            }

            return $this->apiClientError(
                'This MusicBrainz recording is already in the catalogue. Each recording can only be added once.',
                Response::HTTP_CONFLICT,
                'conflict',
            );
        } catch (\Throwable $e) {
            $this->logger->error('Unexpected error in createTrackFromApiRequest: '.$e->getMessage(), ['exception' => $e]);

            return $this->apiServerError('An unexpected error occurred', Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        $response = $this->apiResponseFactory->created(
            $this->mapTrackCollectionItem($track),
            $this->generateUrl('api_v1_tracks_show', ['id' => $track->getId()]),
        );
        return $response;
    }
}
