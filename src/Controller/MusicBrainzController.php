<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\Api\ApiResponseFactory;
use App\Service\CoverArtDownloadService;
use App\Service\MusicApiService;
use OpenApi\Attributes as OA;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * JSON routes for MusicBrainz search/detail used by the web UI under /api/v1/releases and /api/v1/recordings.
 *
 * Delegates to MusicApiService (Guzzle, User-Agent required by MusicBrainz). Separate from
 * the OAuth2-protected REST resources in App\Controller\Api\*.
 *
 * Note: HTTP 502 (BAD_GATEWAY) on upstream failures is an intentional extension beyond the Fredrich PDF's short list of status codes.
 */
final class MusicBrainzController extends AbstractController
{
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly ApiResponseFactory $apiResponseFactory,
    ) {
    }

    #[OA\Hidden]
    #[Route('/api/v1/releases', name: 'api_v1_releases_list', methods: ['GET'])]
    public function listReleases(Request $request, MusicApiService $musicApi): JsonResponse
    {
        $q = trim((string) $request->query->get('q', ''));
        if (mb_strlen($q) < 2) {
            return $this->withMusicBrainzReadCacheHeaders(
                $this->apiResponseFactory->error('Enter at least 2 characters', ['albums' => []], JsonResponse::HTTP_BAD_REQUEST)
            );
        }

        try {
            $albums = $musicApi->searchAlbums($q);
            foreach ($albums as $i => $row) {
                if (!\is_array($row) || !isset($row['mbid']) || !\is_string($row['mbid'])) {
                    continue;
                }
                $albums[$i]['links'] = [
                    [
                        'rel' => 'self',
                        'href' => $this->generateUrl('api_v1_releases_show', ['mbid' => $row['mbid']], UrlGeneratorInterface::ABSOLUTE_URL),
                    ],
                ];
            }

            return $this->withMusicBrainzReadCacheHeaders(
                $this->apiResponseFactory->success(['albums' => $albums], JsonResponse::HTTP_OK)
            );
        } catch (\Throwable $e) {
            $this->logger->warning('MusicBrainz listReleases failed: '.$e->getMessage(), ['exception' => $e]);

            return $this->withMusicBrainzReadCacheHeaders(
                $this->apiResponseFactory->fail('Unable to reach MusicBrainz', ['albums' => []], JsonResponse::HTTP_BAD_GATEWAY)
            );
        }
    }

    #[OA\Hidden]
    #[Route('/api/v1/recordings', name: 'api_v1_recordings_list', methods: ['GET'])]
    public function listRecordings(Request $request, MusicApiService $musicApi): JsonResponse
    {
        $q = trim((string) $request->query->get('q', ''));
        if (mb_strlen($q) < 2) {
            return $this->withMusicBrainzReadCacheHeaders(
                $this->apiResponseFactory->error('Enter at least 2 characters', ['recordings' => []], JsonResponse::HTTP_BAD_REQUEST)
            );
        }

        try {
            $recordings = $musicApi->searchRecordings($q);
            foreach ($recordings as $i => $row) {
                if (!\is_array($row) || !isset($row['mbid']) || !\is_string($row['mbid'])) {
                    continue;
                }
                $recordings[$i]['links'] = [
                    [
                        'rel' => 'self',
                        'href' => $this->generateUrl('api_v1_recordings_show', ['mbid' => $row['mbid']], UrlGeneratorInterface::ABSOLUTE_URL),
                    ],
                ];
            }

            return $this->withMusicBrainzReadCacheHeaders(
                $this->apiResponseFactory->success(['recordings' => $recordings], JsonResponse::HTTP_OK)
            );
        } catch (\Throwable $e) {
            $this->logger->warning('MusicBrainz listRecordings failed: '.$e->getMessage(), ['exception' => $e]);

            return $this->withMusicBrainzReadCacheHeaders(
                $this->apiResponseFactory->fail('Unable to reach MusicBrainz', ['recordings' => []], JsonResponse::HTTP_BAD_GATEWAY)
            );
        }
    }

    #[OA\Hidden]
    #[Route('/api/v1/releases/{mbid}', name: 'api_v1_releases_show', methods: ['GET'])]
    public function showRelease(string $mbid, MusicApiService $musicApi, CoverArtDownloadService $coverArtDownload): JsonResponse
    {
        $mbid = trim($mbid);
        if ('' === $mbid) {
            return $this->withMusicBrainzReadCacheHeaders(
                $this->apiResponseFactory->error('Missing MusicBrainz ID', 'bad_request', JsonResponse::HTTP_BAD_REQUEST)
            );
        }

        try {
            $details = $musicApi->getAlbumDetails($mbid);
            if (isset($details['error'])) {
                return $this->withMusicBrainzReadCacheHeaders(
                    $this->apiResponseFactory->fail(
                        (string) $details['error'],
                        [
                            'details' => $details,
                            'releases' => [],
                        ],
                        JsonResponse::HTTP_BAD_GATEWAY,
                    )
                );
            }

            $bundle = $musicApi->getReleaseGroupBundleForUi($mbid);
            $preferredReleaseId = $bundle['preferredReleaseId'];
            $coverFrontUrl = $this->resolveCoverFrontUrlForRelease(
                \is_string($preferredReleaseId) ? $preferredReleaseId : null,
                $coverArtDownload,
                $musicApi,
            );

            // Note: `releases[].date` (and similar) remain date-only strings (YYYY-MM-DD) from MusicBrainz — accepted upstream deviation.

            return $this->withMusicBrainzReadCacheHeaders(
                $this->apiResponseFactory->success([
                    'details' => $details,
                    'releases' => $bundle['releases'],
                    'tracks' => $bundle['tracks'],
                    'coverFrontUrl' => $coverFrontUrl,
                ], JsonResponse::HTTP_OK)
            );
        } catch (\Throwable $e) {
            $this->logger->warning('MusicBrainz showRelease failed: '.$e->getMessage(), ['exception' => $e]);

            return $this->withMusicBrainzReadCacheHeaders(
                $this->apiResponseFactory->fail(
                    'Unable to reach MusicBrainz',
                    ['details' => null, 'releases' => []],
                    JsonResponse::HTTP_BAD_GATEWAY,
                )
            );
        }
    }

    #[OA\Hidden]
    #[Route('/api/v1/recordings/{mbid}', name: 'api_v1_recordings_show', methods: ['GET'])]
    public function showRecording(string $mbid, MusicApiService $musicApi, CoverArtDownloadService $coverArtDownload): JsonResponse
    {
        $mbid = trim($mbid);
        if ('' === $mbid) {
            return $this->withMusicBrainzReadCacheHeaders(
                $this->apiResponseFactory->error('Missing MusicBrainz ID', 'bad_request', JsonResponse::HTTP_BAD_REQUEST)
            );
        }

        try {
            $meta = $musicApi->getRecordingMetadataWithPreferredRelease($mbid);
            if (isset($meta['error'])) {
                return $this->withMusicBrainzReadCacheHeaders(
                    $this->apiResponseFactory->fail(
                        (string) $meta['error'],
                        ['details' => $meta],
                        JsonResponse::HTTP_BAD_GATEWAY,
                    )
                );
            }

            $preferredReleaseId = $meta['preferredReleaseId'] ?? null;
            $coverFrontUrl = $this->resolveCoverFrontUrlForRelease(
                \is_string($preferredReleaseId) ? $preferredReleaseId : null,
                $coverArtDownload,
                $musicApi,
            );

            return $this->withMusicBrainzReadCacheHeaders(
                $this->apiResponseFactory->success([
                    'details' => [
                        'mbid' => $mbid,
                        'title' => $meta['title'],
                        'artist' => $meta['artist'],
                        'duration' => $meta['duration'],
                    ],
                    'coverFrontUrl' => $coverFrontUrl,
                ], JsonResponse::HTTP_OK)
            );
        } catch (\Throwable $e) {
            $this->logger->warning('MusicBrainz showRecording failed: '.$e->getMessage(), ['exception' => $e]);

            return $this->withMusicBrainzReadCacheHeaders(
                $this->apiResponseFactory->fail(
                    'Unable to reach MusicBrainz',
                    ['details' => null],
                    JsonResponse::HTTP_BAD_GATEWAY,
                )
            );
        }
    }

    /**
     * Form preview: prefer already-downloaded cover under public/, else Cover Art Archive URL for the release MBID.
     */
    private function resolveCoverFrontUrlForRelease(
        ?string $preferredReleaseMbid,
        CoverArtDownloadService $coverArtDownload,
        MusicApiService $musicApi,
    ): ?string {
        $preferredReleaseMbid = null !== $preferredReleaseMbid ? trim($preferredReleaseMbid) : '';
        if ('' === $preferredReleaseMbid) {
            return null;
        }

        $coverRelative = $coverArtDownload->getExistingPathForReleaseMbidIfPresent($preferredReleaseMbid);
        if (null !== $coverRelative) {
            return '/'.$coverRelative;
        }

        $remote = $musicApi->resolveCoverArtFullImageUrl($preferredReleaseMbid);

        return null !== $remote && '' !== $remote ? $remote : null;
    }

    /** Third-party MB payloads: do not cache; still emit quoted ETag per Fredrich PDF. */
    private function withMusicBrainzReadCacheHeaders(JsonResponse $response): JsonResponse
    {
        $body = (string) $response->getContent();
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('ETag', '"'.md5($body).'"');

        return $response;
    }
}
