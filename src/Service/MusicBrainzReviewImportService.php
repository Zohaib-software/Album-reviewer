<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Album;
use App\Entity\Track;
use App\Entity\User;
use App\Repository\AlbumRepository;
use App\Repository\GenreRepository;
use App\Repository\TrackRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Find-or-create local Album / Track from MusicBrainz so users can open the review form.
 * Cover art is downloaded from Cover Art Archive and stored under public/images/covers so it works offline.
 */
final class MusicBrainzReviewImportService
{
    private const PLACEHOLDER_COVER = 'images/no-album-cover.svg';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MusicApiService $musicApi,
        private readonly AlbumRepository $albumRepository,
        private readonly TrackRepository $trackRepository,
        private readonly GenreRepository $genreRepository,
        private readonly CoverArtDownloadService $coverArtDownloadService,
    ) {
    }

    private function persistLocalCoverForReleaseOrPlaceholder(?string $releaseMbid): string
    {
        if (null === $releaseMbid || '' === $releaseMbid) {
            return self::PLACEHOLDER_COVER;
        }
        $local = $this->coverArtDownloadService->getOrDownloadForReleaseMbid($releaseMbid);

        return $local ?? self::PLACEHOLDER_COVER;
    }

    public function findOrCreateAlbumFromReleaseGroup(User $user, string $releaseGroupMbid): Album
    {
        $releaseGroupMbid = trim($releaseGroupMbid);
        if ('' === $releaseGroupMbid || !$this->isValidMbid($releaseGroupMbid)) {
            throw new \InvalidArgumentException('Invalid MusicBrainz release group ID.');
        }

        $existing = $this->albumRepository->findOneBy(['musicbrainzReleaseGroupId' => $releaseGroupMbid]);
        if (null !== $existing) {
            return $existing;
        }

        $details = $this->musicApi->getAlbumDetails($releaseGroupMbid);
        if (isset($details['error'])) {
            throw new \RuntimeException($details['error']);
        }

        $genre = $this->genreRepository->findOneBy([], ['id' => 'ASC']);
        if (null === $genre) {
            throw new \RuntimeException('No genre found; load fixtures or create a genre first.');
        }

        $album = new Album();
        $album->setUser($user);
        $album->setGenre($genre);
        $album->setTitle($details['title'] ?? 'Unknown album');
        $album->setArtist($details['artist'] ?? 'Unknown artist');
        $album->setMusicbrainzReleaseGroupId($releaseGroupMbid);
        $album->setMusicbrainzFirstReleaseDate($details['first_release_date'] ?? null);

        $releaseId = $this->musicApi->getPreferredReleaseIdForReleaseGroup($releaseGroupMbid);
        $album->setCoverImage($this->persistLocalCoverForReleaseOrPlaceholder($releaseId));

        $this->entityManager->persist($album);
        $this->entityManager->flush();

        return $album;
    }

    /**
     * If the album has a MusicBrainz release group id but no cover yet, set Cover Art Archive URL.
     *
     * @param string|null $preferredReleaseId If set (e.g. from getReleaseGroupBundleForUi), skips an extra MusicBrainz releases lookup.
     */
    public function attachCoverFromReleaseGroupIfMissing(Album $album, ?string $preferredReleaseId = null): void
    {
        $existing = $album->getCoverImage();
        if (null !== $existing && '' !== $existing) {
            return;
        }

        $rg = $album->getMusicbrainzReleaseGroupId();
        if (null === $rg || '' === $rg || !$this->isValidMbid($rg)) {
            return;
        }

        $releaseId = null !== $preferredReleaseId && '' !== $preferredReleaseId
            ? $preferredReleaseId
            : $this->musicApi->getPreferredReleaseIdForReleaseGroup($rg);
        if (null === $releaseId) {
            return;
        }

        $album->setCoverImage($this->persistLocalCoverForReleaseOrPlaceholder($releaseId));
    }

    /**
     * Import tracks from MusicBrainz for this album (by release group). Skips titles already present.
     * Each track gets a CAA cover URL from the recording’s preferred release when possible only (no album cover copy).
     *
     * @param list<array{position: int, title: string, duration: ?string, recording_mbid?: ?string}>|null $prefetchedTracks
     *
     * @return int Number of new tracks persisted
     */
    public function syncAlbumTracksFromMusicBrainz(Album $album, ?array $prefetchedTracks = null): int
    {
        $rg = $album->getMusicbrainzReleaseGroupId();
        if (null === $rg || '' === $rg) {
            return 0;
        }

        $genre = $album->getGenre();
        if (null === $genre) {
            return 0;
        }

        $fromMb = $prefetchedTracks ?? $this->musicApi->getTracksForReleaseGroup($rg);
        if ([] === $fromMb) {
            return 0;
        }

        $existing = [];
        foreach ($album->getTracks() as $t) {
            $title = $t->getTitle();
            if (null !== $title && '' !== $title) {
                $existing[strtolower(trim($title))] = true;
            }
        }

        $added = 0;
        foreach ($fromMb as $row) {
            $key = strtolower(trim($row['title']));
            if ('' === $key || isset($existing[$key])) {
                continue;
            }

            $track = new Track();
            $track->setTitle($row['title']);
            $track->setGenre($genre);
            $track->setDuration($row['duration'] ?? null);
            $album->addTrack($track);
            $this->entityManager->persist($track);

            $recMbid = isset($row['recording_mbid']) && \is_string($row['recording_mbid']) ? trim($row['recording_mbid']) : null;
            if (null !== $recMbid && '' !== $recMbid) {
                $track->setMusicbrainzRecordingId($recMbid);
            }

            if (null !== $recMbid && '' !== $recMbid) {
                $trackReleaseId = $this->musicApi->getPreferredReleaseIdForRecording($recMbid);
                if (null !== $trackReleaseId) {
                    $local = $this->coverArtDownloadService->getOrDownloadForReleaseMbid($trackReleaseId);
                    if (null !== $local) {
                        $track->setCoverImage($local);
                    }
                }
                usleep(100_000);
            }

            $existing[$key] = true;
            ++$added;
        }

        if ($added > 0) {
            $this->entityManager->flush();
        }

        return $added;
    }

    /**
     * After manual track create/edit with a MusicBrainz recording id, download and store cover art
     * so the saved track matches the form preview (no cover URL is posted from the browser).
     *
     * @param array<string, mixed>|null $prefetchedRecordingMeta from {@see MusicApiService::getRecordingMetadataWithPreferredRelease} to avoid a duplicate request
     */
    public function attachTrackCoverFromRecordingIfMissing(Track $track, ?array $prefetchedRecordingMeta = null): void
    {
        $existing = $track->getCoverImage();
        if (null !== $existing && '' !== $existing) {
            return;
        }

        $mbid = $track->getMusicbrainzRecordingId();
        if (null === $mbid || '' === trim($mbid) || !$this->isValidMbid($mbid)) {
            return;
        }

        if (null !== $prefetchedRecordingMeta) {
            $meta = $prefetchedRecordingMeta;
        } else {
            $meta = $this->musicApi->getRecordingMetadataWithPreferredRelease(trim($mbid));
        }
        if (isset($meta['error'])) {
            return;
        }

        $releaseId = $meta['preferredReleaseId'] ?? null;
        if (!\is_string($releaseId) || '' === $releaseId) {
            return;
        }

        $local = $this->coverArtDownloadService->getOrDownloadForReleaseMbid($releaseId);
        if (null !== $local) {
            $track->setCoverImage($local);
        }
    }

    /**
     * Creates or reuses a standalone track from a MusicBrainz recording (no album row).
     */
    public function findOrCreateTrackFromRecording(string $recordingMbid): Track
    {
        $recordingMbid = trim($recordingMbid);
        if ('' === $recordingMbid || !$this->isValidMbid($recordingMbid)) {
            throw new \InvalidArgumentException('Invalid MusicBrainz recording ID.');
        }

        $existing = $this->trackRepository->findOneBy(['musicbrainzRecordingId' => $recordingMbid]);
        if (null !== $existing) {
            return $existing;
        }

        $meta = $this->musicApi->getRecordingMetadataWithPreferredRelease($recordingMbid);
        if (isset($meta['error'])) {
            throw new \RuntimeException($meta['error']);
        }

        $genre = $this->genreRepository->findOneBy([], ['id' => 'ASC']);
        if (null === $genre) {
            throw new \RuntimeException('No genre found; load fixtures or create a genre first.');
        }

        $track = new Track();
        $track->setTitle($meta['title'] ?? 'Unknown track');
        $track->setArtistDisplay($meta['artist'] ?? null);
        $track->setMusicbrainzRecordingId($recordingMbid);
        $track->setDuration($meta['duration'] ?? null);
        $track->setGenre($genre);
        $track->setAlbum(null);

        $this->attachTrackCoverFromRecordingIfMissing($track, $meta);

        $this->entityManager->persist($track);
        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $e) {
            if (!str_contains($e->getMessage(), 'musicbrainz_recording_id')) {
                throw $e;
            }
            $this->entityManager->clear();
            $existing = $this->trackRepository->findOneBy(['musicbrainzRecordingId' => $recordingMbid]);

            return $existing ?? throw $e;
        }

        return $track;
    }

    private function isValidMbid(string $id): bool
    {
        return (bool) preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/i', $id);
    }
}
