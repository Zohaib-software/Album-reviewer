<?php

declare(strict_types=1);

namespace App\Service;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Log\LoggerInterface;

/**
 * External MusicBrainz REST API client (Guzzle only — no HTTP in controllers).
 *
 * @see https://musicbrainz.org/doc/MusicBrainz_API
 */
final class MusicApiService
{
    private const BASE_URI = 'https://musicbrainz.org/ws/2/';

    private readonly Client $client;

    public function __construct(
        private readonly ?LoggerInterface $logger = null,
        string $userAgent = 'AlbumReviewer/1.0 ( https://example.com/album-reviewer )',
    ) {
        $this->client = new Client([
            'base_uri' => self::BASE_URI,
            'headers' => [
                'User-Agent' => $userAgent,
                'Accept' => 'application/json',
            ],
            'timeout' => 20,
            'http_errors' => false,
        ]);
    }

    /**
     * Search release groups by title (and optional artist terms in query).
     *
     * @return list<array{mbid: string, title: string, artist: string}>
     */
    public function searchAlbums(string $query): array
    {
        $query = trim($query);
        if ('' === $query) {
            return [];
        }

        try {
            $response = $this->client->get('release-group', [
                'query' => [
                    'query' => $query,
                    'fmt' => 'json',
                    'limit' => 15,
                ],
            ]);

            if (200 !== $response->getStatusCode()) {
                return [];
            }

            $data = json_decode((string) $response->getBody(), true);
            if (!\is_array($data)) {
                return [];
            }

            $groups = $data['release-groups'] ?? [];
            $out = [];

            foreach ($groups as $rg) {
                if (!\is_array($rg)) {
                    continue;
                }
                $mbid = $rg['id'] ?? null;
                $title = $rg['title'] ?? null;
                if (!\is_string($mbid) || !\is_string($title)) {
                    continue;
                }
                $out[] = [
                    'mbid' => $mbid,
                    'title' => $title,
                    'artist' => $this->formatArtistCredit($rg['artist-credit'] ?? []),
                ];
            }

            return $out;
        } catch (GuzzleException|\Throwable $e) {
            $this->logger?->warning('MusicBrainz search failed: '.$e->getMessage());

            return [];
        }
    }

    /**
     * Release group details: title, primary artist, first release date.
     *
     * @return array{
     *     mbid: string,
     *     title: ?string,
     *     artist: ?string,
     *     first_release_date: ?string,
     *     error?: string
     * }
     */
    public function getAlbumDetails(string $mbid): array
    {
        $mbid = trim($mbid);
        if ('' === $mbid) {
            return $this->emptyDetails(null, 'Missing MusicBrainz ID');
        }

        try {
            $response = $this->client->get('release-group/'.$mbid, [
                'query' => [
                    'fmt' => 'json',
                    'inc' => 'artist-credits',
                ],
            ]);

            if (200 !== $response->getStatusCode()) {
                return $this->emptyDetails($mbid, 'MusicBrainz returned HTTP '.$response->getStatusCode());
            }

            $data = json_decode((string) $response->getBody(), true);
            if (!\is_array($data)) {
                return $this->emptyDetails($mbid, 'Invalid response');
            }

            return [
                'mbid' => $mbid,
                'title' => isset($data['title']) && \is_string($data['title']) ? $data['title'] : null,
                'artist' => $this->formatArtistCredit($data['artist-credit'] ?? []),
                'first_release_date' => isset($data['first-release-date']) && \is_string($data['first-release-date'])
                    ? $data['first-release-date']
                    : null,
            ];
        } catch (GuzzleException|\Throwable $e) {
            $this->logger?->warning('MusicBrainz release-group lookup failed: '.$e->getMessage());

            return $this->emptyDetails($mbid, 'Unable to reach MusicBrainz');
        }
    }

    /**
     * Releases belonging to a release group.
     *
     * @return list<array{id: string, title: string, date: ?string, country: ?string, status: ?string}>
     */
    public function getAlbumReleases(string $mbid): array
    {
        $mbid = trim($mbid);
        if ('' === $mbid) {
            return [];
        }

        try {
            $response = $this->client->get('release', [
                'query' => [
                    'release-group' => $mbid,
                    'fmt' => 'json',
                    'limit' => 20,
                    'inc' => 'artist-credits',
                ],
            ]);

            if (200 !== $response->getStatusCode()) {
                return [];
            }

            $data = json_decode((string) $response->getBody(), true);
            if (!\is_array($data)) {
                return [];
            }

            $releases = $data['releases'] ?? [];
            $out = [];

            foreach ($releases as $rel) {
                if (!\is_array($rel)) {
                    continue;
                }
                $id = $rel['id'] ?? null;
                if (!\is_string($id)) {
                    continue;
                }
                $out[] = [
                    'id' => $id,
                    'title' => \is_string($rel['title'] ?? null) ? $rel['title'] : '',
                    'date' => \is_string($rel['date'] ?? null) ? $rel['date'] : null,
                    'country' => \is_string($rel['country'] ?? null) ? $rel['country'] : null,
                    'status' => \is_string($rel['status'] ?? null) ? $rel['status'] : null,
                ];
            }

            return $out;
        } catch (GuzzleException|\Throwable $e) {
            $this->logger?->warning('MusicBrainz releases lookup failed: '.$e->getMessage());

            return [];
        }
    }

    /**
     * Recording-only lookup (no release/album fetch) — for standalone tracks.
     *
     * @return array{
     *     title: string,
     *     artist: string,
     *     duration: ?string,
     *     error?: string
     * }
     */
    public function getRecordingMetadata(string $recordingMbid): array
    {
        $recordingMbid = trim($recordingMbid);
        if ('' === $recordingMbid) {
            return [
                'title' => '',
                'artist' => '',
                'duration' => null,
                'error' => 'Missing recording ID',
            ];
        }

        try {
            $response = $this->client->get('recording/'.$recordingMbid, [
                'query' => [
                    'fmt' => 'json',
                    'inc' => 'artist-credits',
                ],
            ]);

            if (200 !== $response->getStatusCode()) {
                return [
                    'title' => '',
                    'artist' => '',
                    'duration' => null,
                    'error' => 'MusicBrainz returned HTTP '.$response->getStatusCode(),
                ];
            }

            $data = json_decode((string) $response->getBody(), true);
            if (!\is_array($data)) {
                return [
                    'title' => '',
                    'artist' => '',
                    'duration' => null,
                    'error' => 'Invalid recording response',
                ];
            }

            $title = isset($data['title']) && \is_string($data['title']) ? $data['title'] : 'Unknown track';
            $artist = $this->formatArtistCredit($data['artist-credit'] ?? []);
            $lengthMs = isset($data['length']) && is_numeric($data['length']) ? (int) $data['length'] : null;

            return [
                'title' => $title,
                'artist' => $artist,
                'duration' => $this->formatDurationMs($lengthMs),
            ];
        } catch (GuzzleException|\Throwable $e) {
            $this->logger?->warning('MusicBrainz recording metadata failed: '.$e->getMessage());

            return [
                'title' => '',
                'artist' => '',
                'duration' => null,
                'error' => 'Unable to reach MusicBrainz',
            ];
        }
    }

    /**
     * Pick a likely canonical release ID for a recording (for cover art lookup).
     */
    public function getPreferredReleaseIdForRecording(string $recordingMbid): ?string
    {
        $recordingMbid = trim($recordingMbid);
        if ('' === $recordingMbid) {
            return null;
        }

        try {
            $response = $this->client->get('recording/'.$recordingMbid, [
                'query' => [
                    'fmt' => 'json',
                    'inc' => 'releases',
                ],
            ]);

            if (200 !== $response->getStatusCode()) {
                return null;
            }

            $data = json_decode((string) $response->getBody(), true);
            if (!\is_array($data)) {
                return null;
            }

            return $this->extractPreferredReleaseIdFromRecordingPayload($data);
        } catch (GuzzleException|\Throwable $e) {
            $this->logger?->warning('MusicBrainz recording releases lookup failed: '.$e->getMessage());

            return null;
        }
    }

    /**
     * One MusicBrainz recording request with metadata and first linked release id (cover art).
     * Use instead of getRecordingMetadata + getPreferredReleaseIdForRecording in the same flow.
     *
     * @return array{
     *     title: string,
     *     artist: string,
     *     duration: ?string,
     *     preferredReleaseId: ?string,
     *     error?: string
     * }
     */
    public function getRecordingMetadataWithPreferredRelease(string $recordingMbid): array
    {
        $recordingMbid = trim($recordingMbid);
        if ('' === $recordingMbid) {
            return [
                'title' => '',
                'artist' => '',
                'duration' => null,
                'preferredReleaseId' => null,
                'error' => 'Missing recording ID',
            ];
        }

        try {
            $response = $this->client->get('recording/'.$recordingMbid, [
                'query' => [
                    'fmt' => 'json',
                    'inc' => 'artist-credits+releases',
                ],
            ]);

            if (200 !== $response->getStatusCode()) {
                return [
                    'title' => '',
                    'artist' => '',
                    'duration' => null,
                    'preferredReleaseId' => null,
                    'error' => 'MusicBrainz returned HTTP '.$response->getStatusCode(),
                ];
            }

            $data = json_decode((string) $response->getBody(), true);
            if (!\is_array($data)) {
                return [
                    'title' => '',
                    'artist' => '',
                    'duration' => null,
                    'preferredReleaseId' => null,
                    'error' => 'Invalid recording response',
                ];
            }

            $title = isset($data['title']) && \is_string($data['title']) ? $data['title'] : 'Unknown track';
            $artist = $this->formatArtistCredit($data['artist-credit'] ?? []);
            $lengthMs = isset($data['length']) && is_numeric($data['length']) ? (int) $data['length'] : null;

            return [
                'title' => $title,
                'artist' => $artist,
                'duration' => $this->formatDurationMs($lengthMs),
                'preferredReleaseId' => $this->extractPreferredReleaseIdFromRecordingPayload($data),
            ];
        } catch (GuzzleException|\Throwable $e) {
            $this->logger?->warning('MusicBrainz recording metadata+releases failed: '.$e->getMessage());

            return [
                'title' => '',
                'artist' => '',
                'duration' => null,
                'preferredReleaseId' => null,
                'error' => 'Unable to reach MusicBrainz',
            ];
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function extractPreferredReleaseIdFromRecordingPayload(array $data): ?string
    {
        $releases = $data['releases'] ?? [];
        if (!\is_array($releases) || [] === $releases) {
            return null;
        }

        foreach ($releases as $rel) {
            if (\is_array($rel) && isset($rel['id']) && \is_string($rel['id']) && '' !== $rel['id']) {
                return $rel['id'];
            }
        }

        return null;
    }

    /**
     * Pick the canonical release MBID from a list (Official first, then earliest date).
     * Does not mutate the input array.
     *
     * @param list<array{id: string, title: string, date: ?string, country: ?string, status: ?string}> $releases
     */
    private function pickPreferredReleaseIdFromReleases(array $releases): ?string
    {
        if ([] === $releases) {
            return null;
        }

        $sorted = $releases;
        usort($sorted, static function (array $a, array $b): int {
            $aOfficial = ($a['status'] ?? '') === 'Official' ? 0 : 1;
            $bOfficial = ($b['status'] ?? '') === 'Official' ? 0 : 1;
            if ($aOfficial !== $bOfficial) {
                return $aOfficial <=> $bOfficial;
            }

            return strcmp($a['date'] ?? '9999-12-31', $b['date'] ?? '9999-12-31');
        });

        $releaseId = $sorted[0]['id'] ?? null;

        return \is_string($releaseId) && '' !== $releaseId ? $releaseId : null;
    }

    /**
     * Same release MBID used for tracklists and Cover Art Archive (Official first, then earliest date).
     */
    public function getPreferredReleaseIdForReleaseGroup(string $releaseGroupMbid): ?string
    {
        $releaseGroupMbid = trim($releaseGroupMbid);
        if ('' === $releaseGroupMbid) {
            return null;
        }

        $releases = $this->getAlbumReleases($releaseGroupMbid);

        return $this->pickPreferredReleaseIdFromReleases($releases);
    }

    /**
     * One MusicBrainz release-group fetch, then tracklist for the preferred release.
     * Use this instead of separate getAlbumReleases + getTracksForReleaseGroup calls in the same request.
     *
     * @return array{
     *     releases: list<array{id: string, title: string, date: ?string, country: ?string, status: ?string}>,
     *     preferredReleaseId: string|null,
     *     tracks: list<array{position: int, title: string, duration: ?string, recording_mbid: ?string}>
     * }
     */
    public function getReleaseGroupBundleForUi(string $releaseGroupMbid): array
    {
        $releaseGroupMbid = trim($releaseGroupMbid);
        if ('' === $releaseGroupMbid) {
            return [
                'releases' => [],
                'preferredReleaseId' => null,
                'tracks' => [],
            ];
        }

        $releases = $this->getAlbumReleases($releaseGroupMbid);
        $preferredReleaseId = $this->pickPreferredReleaseIdFromReleases($releases);
        $tracks = null !== $preferredReleaseId ? $this->getReleaseTracklist($preferredReleaseId) : [];

        return [
            'releases' => $releases,
            'preferredReleaseId' => $preferredReleaseId,
            'tracks' => $tracks,
        ];
    }

    /**
     * Track list from a canonical release in this release group (prefers Official).
     *
     * @return list<array{position: int, title: string, duration: ?string, recording_mbid: ?string}>
     */
    public function getTracksForReleaseGroup(string $releaseGroupMbid): array
    {
        $releaseGroupMbid = trim($releaseGroupMbid);
        if ('' === $releaseGroupMbid) {
            return [];
        }

        $releases = $this->getAlbumReleases($releaseGroupMbid);
        $releaseId = $this->pickPreferredReleaseIdFromReleases($releases);
        if (null === $releaseId) {
            return [];
        }

        return $this->getReleaseTracklist($releaseId);
    }

    /**
     * @return list<array{position: int, title: string, duration: ?string, recording_mbid: ?string}>
     */
    public function getReleaseTracklist(string $releaseMbid): array
    {
        $releaseMbid = trim($releaseMbid);
        if ('' === $releaseMbid) {
            return [];
        }

        try {
            $response = $this->client->get('release/'.$releaseMbid, [
                'query' => [
                    'fmt' => 'json',
                    'inc' => 'recordings+artist-credits',
                ],
            ]);

            if (200 !== $response->getStatusCode()) {
                return [];
            }

            $data = json_decode((string) $response->getBody(), true);
            if (!\is_array($data)) {
                return [];
            }

            $media = $data['media'] ?? [];
            if (!\is_array($media)) {
                return [];
            }

            $out = [];
            $position = 0;

            foreach ($media as $medium) {
                if (!\is_array($medium)) {
                    continue;
                }
                $mediumTracks = $medium['tracks'] ?? $medium['track'] ?? [];
                if (!\is_array($mediumTracks)) {
                    continue;
                }

                foreach ($mediumTracks as $tr) {
                    if (!\is_array($tr)) {
                        continue;
                    }
                    ++$position;

                    $title = null;
                    if (isset($tr['title']) && \is_string($tr['title']) && '' !== $tr['title']) {
                        $title = $tr['title'];
                    } elseif (isset($tr['recording']['title']) && \is_string($tr['recording']['title'])) {
                        $title = $tr['recording']['title'];
                    }

                    if (null === $title || '' === $title) {
                        continue;
                    }

                    $lengthMs = null;
                    if (isset($tr['length']) && is_numeric($tr['length'])) {
                        $lengthMs = (int) $tr['length'];
                    } elseif (isset($tr['recording']['length']) && is_numeric($tr['recording']['length'])) {
                        $lengthMs = (int) $tr['recording']['length'];
                    }

                    $recordingMbid = null;
                    if (isset($tr['recording']) && \is_array($tr['recording'])) {
                        $rid = $tr['recording']['id'] ?? null;
                        if (\is_string($rid) && '' !== $rid) {
                            $recordingMbid = $rid;
                        }
                    }

                    $out[] = [
                        'position' => $position,
                        'title' => $title,
                        'duration' => $this->formatDurationMs($lengthMs),
                        'recording_mbid' => $recordingMbid,
                    ];
                }
            }

            return $out;
        } catch (GuzzleException|\Throwable $e) {
            $this->logger?->warning('MusicBrainz release tracklist failed: '.$e->getMessage());

            return [];
        }
    }

    /**
     * Search recordings by title / artist query.
     *
     * @return list<array{mbid: string, title: string, artist: string}>
     */
    public function searchRecordings(string $query): array
    {
        $query = trim($query);
        if ('' === $query) {
            return [];
        }

        try {
            $response = $this->client->get('recording', [
                'query' => [
                    'query' => $query,
                    'fmt' => 'json',
                    'limit' => 15,
                ],
            ]);

            if (200 !== $response->getStatusCode()) {
                return [];
            }

            $data = json_decode((string) $response->getBody(), true);
            if (!\is_array($data)) {
                return [];
            }

            $recordings = $data['recordings'] ?? [];
            $out = [];

            foreach ($recordings as $rec) {
                if (!\is_array($rec)) {
                    continue;
                }
                $mbid = $rec['id'] ?? null;
                $title = $rec['title'] ?? null;
                if (!\is_string($mbid) || !\is_string($title)) {
                    continue;
                }
                $out[] = [
                    'mbid' => $mbid,
                    'title' => $title,
                    'artist' => $this->formatArtistCredit($rec['artist-credit'] ?? []),
                ];
            }

            return $out;
        } catch (GuzzleException|\Throwable $e) {
            $this->logger?->warning('MusicBrainz recording search failed: '.$e->getMessage());

            return [];
        }
    }

    /**
     * Resolve a recording to a release group + track metadata for import.
     *
     * @return array{
     *     recordingTitle: string,
     *     recordingMbid: string,
     *     trackDuration: ?string,
     *     releaseGroupMbid: string,
     *     albumTitle: string,
     *     artist: string,
     *     firstReleaseDate: ?string,
     *     error?: string
     * }
     */
    public function getRecordingImportContext(string $recordingMbid): array
    {
        $recordingMbid = trim($recordingMbid);
        if ('' === $recordingMbid) {
            return [
                'recordingTitle' => '',
                'recordingMbid' => '',
                'trackDuration' => null,
                'releaseGroupMbid' => '',
                'albumTitle' => '',
                'artist' => '',
                'firstReleaseDate' => null,
                'error' => 'Missing recording ID',
            ];
        }

        try {
            $response = $this->client->get('recording/'.$recordingMbid, [
                'query' => [
                    'fmt' => 'json',
                    'inc' => 'artist-credits+releases',
                ],
            ]);

            if (200 !== $response->getStatusCode()) {
                return [
                    'recordingTitle' => '',
                    'recordingMbid' => $recordingMbid,
                    'trackDuration' => null,
                    'releaseGroupMbid' => '',
                    'albumTitle' => '',
                    'artist' => '',
                    'firstReleaseDate' => null,
                    'error' => 'MusicBrainz returned HTTP '.$response->getStatusCode(),
                ];
            }

            $data = json_decode((string) $response->getBody(), true);
            if (!\is_array($data)) {
                return [
                    'recordingTitle' => '',
                    'recordingMbid' => $recordingMbid,
                    'trackDuration' => null,
                    'releaseGroupMbid' => '',
                    'albumTitle' => '',
                    'artist' => '',
                    'firstReleaseDate' => null,
                    'error' => 'Invalid recording response',
                ];
            }

            $recordingTitle = isset($data['title']) && \is_string($data['title']) ? $data['title'] : 'Unknown track';
            $artist = $this->formatArtistCredit($data['artist-credit'] ?? []);
            $lengthMs = isset($data['length']) && is_numeric($data['length']) ? (int) $data['length'] : null;
            $trackDuration = $this->formatDurationMs($lengthMs);

            $releases = $data['releases'] ?? [];
            if ([] === $releases || !\is_array($releases)) {
                return [
                    'recordingTitle' => $recordingTitle,
                    'recordingMbid' => $recordingMbid,
                    'trackDuration' => $trackDuration,
                    'releaseGroupMbid' => '',
                    'albumTitle' => '',
                    'artist' => $artist,
                    'firstReleaseDate' => null,
                    'error' => 'This recording has no linked releases in MusicBrainz',
                ];
            }

            $firstRelease = null;
            foreach ($releases as $rel) {
                if (\is_array($rel) && isset($rel['id']) && \is_string($rel['id'])) {
                    $firstRelease = $rel;
                    break;
                }
            }

            if (null === $firstRelease) {
                return [
                    'recordingTitle' => $recordingTitle,
                    'recordingMbid' => $recordingMbid,
                    'trackDuration' => $trackDuration,
                    'releaseGroupMbid' => '',
                    'albumTitle' => '',
                    'artist' => $artist,
                    'firstReleaseDate' => null,
                    'error' => 'Could not read release data for this recording',
                ];
            }

            $releaseId = $firstRelease['id'];

            $relResponse = $this->client->get('release/'.$releaseId, [
                'query' => [
                    'fmt' => 'json',
                    'inc' => 'release-groups+artist-credits',
                ],
            ]);

            if (200 !== $relResponse->getStatusCode()) {
                return [
                    'recordingTitle' => $recordingTitle,
                    'recordingMbid' => $recordingMbid,
                    'trackDuration' => $trackDuration,
                    'releaseGroupMbid' => '',
                    'albumTitle' => '',
                    'artist' => $artist,
                    'firstReleaseDate' => null,
                    'error' => 'Could not load release for this recording',
                ];
            }

            $relData = json_decode((string) $relResponse->getBody(), true);
            if (!\is_array($relData)) {
                return [
                    'recordingTitle' => $recordingTitle,
                    'recordingMbid' => $recordingMbid,
                    'trackDuration' => $trackDuration,
                    'releaseGroupMbid' => '',
                    'albumTitle' => '',
                    'artist' => $artist,
                    'firstReleaseDate' => null,
                    'error' => 'Invalid release response',
                ];
            }

            $rg = $relData['release-group'] ?? null;
            $rgMbid = \is_array($rg) && isset($rg['id']) && \is_string($rg['id']) ? $rg['id'] : null;
            $albumTitle = \is_array($rg) && isset($rg['title']) && \is_string($rg['title']) ? $rg['title'] : (
                \is_string($relData['title'] ?? null) ? $relData['title'] : $recordingTitle
            );

            if (null === $rgMbid || '' === $rgMbid) {
                return [
                    'recordingTitle' => $recordingTitle,
                    'recordingMbid' => $recordingMbid,
                    'trackDuration' => $trackDuration,
                    'releaseGroupMbid' => '',
                    'albumTitle' => $albumTitle,
                    'artist' => $artist,
                    'firstReleaseDate' => null,
                    'error' => 'Release has no release group in MusicBrainz',
                ];
            }

            $rgDetails = $this->getAlbumDetails($rgMbid);
            $firstDate = $rgDetails['first_release_date'] ?? null;
            if (isset($rgDetails['error'])) {
                $firstDate = null;
            }

            $albumArtist = $this->formatArtistCredit($relData['artist-credit'] ?? []);
            if ('Unknown artist' === $albumArtist) {
                $albumArtist = $artist;
            }

            return [
                'recordingTitle' => $recordingTitle,
                'recordingMbid' => $recordingMbid,
                'trackDuration' => $trackDuration,
                'releaseGroupMbid' => $rgMbid,
                'albumTitle' => $albumTitle,
                'artist' => $albumArtist,
                'firstReleaseDate' => \is_string($firstDate) ? $firstDate : null,
            ];
        } catch (GuzzleException|\Throwable $e) {
            $this->logger?->warning('MusicBrainz recording import context failed: '.$e->getMessage());

            return [
                'recordingTitle' => '',
                'recordingMbid' => $recordingMbid,
                'trackDuration' => null,
                'releaseGroupMbid' => '',
                'albumTitle' => '',
                'artist' => '',
                'firstReleaseDate' => null,
                'error' => 'Unable to reach MusicBrainz',
            ];
        }
    }

    private function formatDurationMs(?int $ms): ?string
    {
        if (null === $ms || $ms <= 0) {
            return null;
        }
        $totalSec = (int) floor($ms / 1000);
        $m = intdiv($totalSec, 60);
        $s = $totalSec % 60;

        return sprintf('%d:%02d', $m, $s);
    }

    /**
     * @param list<array<string, mixed>> $credit
     */
    private function formatArtistCredit(array $credit): string
    {
        if ([] === $credit) {
            return 'Unknown artist';
        }

        $names = [];
        foreach ($credit as $entry) {
            if (!\is_array($entry)) {
                continue;
            }
            if (isset($entry['name']) && \is_string($entry['name'])) {
                $names[] = $entry['name'];
            } elseif (isset($entry['artist']['name']) && \is_string($entry['artist']['name'])) {
                $names[] = $entry['artist']['name'];
            }
        }

        return [] !== $names ? implode(' / ', $names) : 'Unknown artist';
    }

    /**
     * GET https://coverartarchive.org/release/{mbid}/ (JSON index).
     *
     * @return array<string, mixed>|null
     */
    public function fetchCoverArtArchiveReleaseJson(string $releaseMbid): ?array
    {
        $releaseMbid = trim($releaseMbid);
        if ('' === $releaseMbid) {
            return null;
        }

        try {
            $response = $this->client->get('https://coverartarchive.org/release/'.$releaseMbid.'/', [
                'timeout' => 15,
                'http_errors' => false,
                'headers' => [
                    'Accept' => 'application/json',
                ],
            ]);

            if (200 !== $response->getStatusCode()) {
                return null;
            }

            $data = json_decode((string) $response->getBody(), true);

            return \is_array($data) ? $data : null;
        } catch (\Throwable $e) {
            $this->logger?->warning('Cover Art Archive release JSON failed: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Full-size front image URL for downloading/storing locally.
     *
     * @return non-empty-string|null
     */
    public function resolveCoverArtFullImageUrl(string $releaseMbid): ?string
    {
        $json = $this->fetchCoverArtArchiveReleaseJson($releaseMbid);
        if (null === $json) {
            return CoverArtArchiveUrl::releaseFrontUrl($releaseMbid, CoverArtArchiveUrl::SIZE_STANDARD);
        }

        return CoverArtArchiveUrl::fullFrontImageUrlFromIndexJson($json)
            ?? CoverArtArchiveUrl::releaseFrontUrl($releaseMbid, CoverArtArchiveUrl::SIZE_STANDARD);
    }

    /**
     * @return array{
     *     mbid: ?string,
     *     title: ?string,
     *     artist: ?string,
     *     first_release_date: ?string,
     *     error: string
     * }
     */
    private function emptyDetails(?string $mbid, string $message): array
    {
        return [
            'mbid' => $mbid ?? '',
            'title' => null,
            'artist' => null,
            'first_release_date' => null,
            'error' => $message,
        ];
    }
}
