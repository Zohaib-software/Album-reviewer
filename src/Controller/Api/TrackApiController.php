<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Track;
use App\Entity\User;
use App\Form\TrackApiType;
use App\Repository\AlbumRepository;
use App\Repository\GenreRepository;
use App\Repository\TrackRepository;
use App\Service\Api\ApiResponseFactory;
use App\Service\AuthorizationService;
use App\Service\ItunesPreviewService;
use App\Service\MusicBrainzReviewImportService;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use FOS\RestBundle\Controller\AbstractFOSRestController;
use FOS\RestBundle\Controller\Annotations as Rest;
use JMS\Serializer\SerializerInterface as JMSSerializerInterface;
use OpenApi\Attributes as OA;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\RateLimiter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * JSON track resources under /api/v1, including imports and iTunes preview sub-resources.
 */
class TrackApiController extends AbstractFOSRestController
{
    use ApiCommonTrait;
    use TrackApiHelpersTrait;

    public function __construct(
        private readonly TrackRepository $trackRepository,
        private readonly AlbumRepository $albumRepository,
        private readonly GenreRepository $genreRepository,
        private readonly LoggerInterface $logger,
        private readonly JMSSerializerInterface $jmsSerializer,
        private readonly AuthorizationService $authorizationService,
        private readonly MusicBrainzReviewImportService $musicBrainzReviewImportService,
        private readonly ApiResponseFactory $apiResponseFactory,
        private readonly ItunesPreviewService $itunesPreviewService,
    ) {
    }

    /** Paginated track catalogue. */
    #[OA\Get(
        path: '/api/v1/tracks',
        summary: 'List tracks',
        description: 'Returns a paginated list of all tracks. GET endpoints are publicly accessible without authentication.',
        tags: ['Tracks'],
        security: [],
        parameters: [
            new OA\Parameter(
                name: 'page',
                in: 'query',
                required: false,
                description: 'Decimal digits only; integer ≥ 1 when provided. Default 1 if omitted.',
                schema: new OA\Schema(type: 'string', example: '1', pattern: '^[1-9][0-9]*$'),
            ),
            new OA\Parameter(
                name: 'limit',
                in: 'query',
                required: false,
                description: 'Decimal digits only; integer ≥ 1 when provided; values above 50 are clamped to 50. Default 10 if omitted.',
                schema: new OA\Schema(type: 'string', example: '10', pattern: '^[1-9][0-9]*$'),
            ),
        ],
        responses: [
            new OA\Response(response: 304, description: 'Not Modified'),
            new OA\Response(response: 406, description: 'Not acceptable (application/json required)', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'NotAcceptable', value: ['code' => 406, 'status' => 'error', 'message' => 'Not acceptable. This API only supports application/json.', 'data' => 'NotAcceptableHttpException'])])),
            new OA\Response(
                response: 200,
                description: 'Paginated tracks (Fredrich envelope; Content-Range and Link headers)',
                content: new OA\JsonContent(ref: '#/components/schemas/TrackListResponse'),
            ),
            new OA\Response(
                response: 400,
                description: 'Invalid page or limit query parameter',
                content: new OA\JsonContent(
                    ref: '#/components/schemas/FredrichError',
                    examples: [
                        new OA\Examples(summary: 'Invalid page', example: 'InvalidPage', value: ['code' => 400, 'status' => 'error', 'message' => 'page must be a positive integer', 'data' => 'validation_error']),
                        new OA\Examples(summary: 'Invalid limit', example: 'InvalidLimit', value: ['code' => 400, 'status' => 'error', 'message' => 'limit must be a positive integer between 1 and 50', 'data' => 'validation_error']),
                    ],
                ),
            ),
            new OA\Response(response: 500, description: 'Unexpected server error', content: new OA\JsonContent(ref: '#/components/schemas/FredrichFail', examples: [new OA\Examples(summary: 'Error response example', example: 'ServerError', value: ['code' => 500, 'status' => 'fail', 'message' => 'An error occurred.', 'data' => 'RuntimeException'])])),
        ],
    )]
    #[Rest\Get('/api/v1/tracks', name: 'api_v1_tracks_list')]
    public function listTracksAction(Request $request): Response
    {
        try {
            ['page' => $page, 'limit' => $limit] = $this->parsePaginationParams($request);
        } catch (\InvalidArgumentException $e) {
            return $this->apiClientError($e->getMessage(), Response::HTTP_BAD_REQUEST, 'validation_error');
        }

        try {
            $offset = ($page - 1) * $limit;

            $total = $this->trackRepository->count([]);
            $tracks = $this->trackRepository->findBy([], ['id' => 'ASC'], $limit, $offset);

            $data = array_map(fn (Track $track) => $this->mapTrackCollectionItem($track), $tracks);

            $response = $this->apiResponseFactory->success([
                'data' => $data,
                'pagination' => [
                    'page' => $page,
                    'limit' => $limit,
                    'total' => $total,
                    'pages' => (int) ceil($total / max(1, $limit)),
                ],
            ], Response::HTTP_OK);
            $this->applyPaginatedListHeaders($response, 'tracks', $offset, $limit, $total, $page, 'api_v1_tracks_list', []);
            $this->applyApiCollectionGetCache($response, $request);

            return $response;
        } catch (\Throwable $e) {
            $this->logger->error('Unexpected error in listTracksAction: '.$e->getMessage(), ['exception' => $e]);

            return $this->apiServerError('An unexpected error occurred', Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Returns one track as JMS JSON with `_links`; public GET with resource cache headers.
     */
    #[OA\Get(
        path: '/api/v1/tracks/{id}',
        summary: 'Get track by ID',
        description: 'Returns one track (JMS-exposed fields only). Public GET.',
        tags: ['Tracks'],
        security: [],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Track identifier', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 304, description: 'Not Modified'),
            new OA\Response(response: 406, description: 'Not acceptable (application/json required)', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'NotAcceptable', value: ['code' => 406, 'status' => 'error', 'message' => 'Not acceptable. This API only supports application/json.', 'data' => 'NotAcceptableHttpException'])])),
            new OA\Response(
                response: 200,
                description: 'Track resource',
                content: new OA\JsonContent(ref: '#/components/schemas/TrackSingleResponse'),
            ),
            new OA\Response(response: 404, description: 'Track not found', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'TrackNotFound', value: ['code' => 404, 'status' => 'error', 'message' => 'Track not found', 'data' => 'not_found'])])),
            new OA\Response(response: 500, description: 'Unexpected server error', content: new OA\JsonContent(ref: '#/components/schemas/FredrichFail', examples: [new OA\Examples(summary: 'Error response example', example: 'ServerError', value: ['code' => 500, 'status' => 'fail', 'message' => 'An error occurred.', 'data' => 'RuntimeException'])])),
        ],
    )]
    #[Rest\Get('/api/v1/tracks/{id}', name: 'api_v1_tracks_show')]
    public function showTrackAction(Request $request, int $id): Response
    {
        try {
            $track = $this->trackRepository->find($id);
            if (!$track) {
                return $this->apiClientError('Track not found', Response::HTTP_NOT_FOUND);
            }

            $response = $this->apiResponseFactory->success($this->mapTrackCollectionItem($track), Response::HTTP_OK);
            $this->applyApiResourceGetCache($response, $request, $track->getCreatedAt(), 60);

            return $response;
        } catch (\Throwable $e) {
            $this->logger->error('Unexpected error in showTrackAction: '.$e->getMessage(), ['exception' => $e]);

            return $this->apiServerError('An unexpected error occurred', Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Creates a track for any authenticated user; duplicate MusicBrainz recording IDs are rejected and cover art may be fetched from MusicBrainz.
     */
    #[OA\Post(
        path: '/api/v1/tracks',
        summary: 'Create track',
        tags: ['Tracks'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['title', 'genreId'],
                properties: [
                    new OA\Property(property: 'title', type: 'string'),
                    new OA\Property(property: 'duration', type: 'string', nullable: true),
                    new OA\Property(property: 'musicbrainzRecordingId', type: 'string', nullable: true),
                    new OA\Property(property: 'artistDisplay', type: 'string', nullable: true),
                    new OA\Property(property: 'coverImage', type: 'string', nullable: true),
                    new OA\Property(property: 'genreId', type: 'integer'),
                    new OA\Property(property: 'albumId', type: 'integer', nullable: true),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 406, description: 'Not acceptable (application/json required)', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'NotAcceptable', value: ['code' => 406, 'status' => 'error', 'message' => 'Not acceptable. This API only supports application/json.', 'data' => 'NotAcceptableHttpException'])])),
            new OA\Response(
                response: 201,
                description: 'Created. Includes Location header.',
                headers: [
                    new OA\Header(header: 'Location', description: 'URL of the created track', schema: new OA\Schema(type: 'string')),
                ],
                content: new OA\JsonContent(ref: '#/components/schemas/CreatedTrackResponse'),
            ),
            new OA\Response(response: 400, description: 'Invalid JSON, validation error, or bad UUID', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'BadRequest', value: ['code' => 400, 'status' => 'error', 'message' => 'Invalid JSON', 'data' => 'invalid_request'])])),
            new OA\Response(response: 401, description: 'Not authenticated', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'Unauthorised', value: ['code' => 401, 'status' => 'error', 'message' => 'Unauthorised', 'data' => 'Unauthorised'])])),
            new OA\Response(response: 403, description: 'Forbidden (album edit rules)', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'Forbidden', value: ['code' => 403, 'status' => 'error', 'message' => 'Forbidden', 'data' => 'forbidden'])])),
            new OA\Response(response: 404, description: 'Album not found (when albumId provided)', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'AlbumNotFound', value: ['code' => 404, 'status' => 'error', 'message' => 'Album not found', 'data' => 'not_found'])])),
            new OA\Response(response: 409, description: 'Duplicate MusicBrainz recording', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'Conflict', value: ['code' => 409, 'status' => 'error', 'message' => 'This MusicBrainz recording is already in the catalogue. Each recording can only be added once.', 'data' => 'conflict'])])),
            new OA\Response(response: 429, description: 'Rate limit exceeded', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'TooManyRequests', value: ['code' => 429, 'status' => 'error', 'message' => 'Too many requests. Please slow down.', 'data' => 'TooManyRequestsHttpException'])])),
            new OA\Response(response: 500, description: 'Unexpected server error', content: new OA\JsonContent(ref: '#/components/schemas/FredrichFail', examples: [new OA\Examples(summary: 'Error response example', example: 'ServerError', value: ['code' => 500, 'status' => 'fail', 'message' => 'An error occurred.', 'data' => 'RuntimeException'])])),
        ],
    )]
    #[Rest\Post('/api/v1/tracks', name: 'api_v1_tracks_create')]
    #[RateLimiter(name: 'content_creation')]
    public function createTrackAction(Request $request, EntityManagerInterface $em): Response
    {
        return $this->createTrackFromApiRequest($request, $em, null);
    }

    /** Updates a track resource. */
    #[OA\Put(
        path: '/api/v1/tracks/{id}',
        summary: 'Update track',
        tags: ['Tracks'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Track identifier', schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['title', 'genreId'],
                properties: [
                    new OA\Property(property: 'title', type: 'string'),
                    new OA\Property(property: 'genreId', type: 'integer'),
                    new OA\Property(property: 'duration', type: 'string', nullable: true),
                    new OA\Property(property: 'musicbrainzRecordingId', type: 'string', nullable: true),
                    new OA\Property(property: 'artistDisplay', type: 'string', nullable: true),
                    new OA\Property(property: 'coverImage', type: 'string', nullable: true),
                    new OA\Property(property: 'albumId', type: 'integer', nullable: true, description: 'Set or clear parent album'),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 406, description: 'Not acceptable (application/json required)', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'NotAcceptable', value: ['code' => 406, 'status' => 'error', 'message' => 'Not acceptable. This API only supports application/json.', 'data' => 'NotAcceptableHttpException'])])),
            new OA\Response(response: 204, description: 'Updated (no response body)'),
            new OA\Response(response: 400, description: 'Invalid JSON, validation error, genre/album not found, or bad UUID', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'BadRequest', value: ['code' => 400, 'status' => 'error', 'message' => 'Invalid JSON', 'data' => 'invalid_request'])])),
            new OA\Response(response: 401, description: 'Not authenticated', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'Unauthorised', value: ['code' => 401, 'status' => 'error', 'message' => 'Unauthorised', 'data' => 'Unauthorised'])])),
            new OA\Response(response: 403, description: 'Forbidden', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'Forbidden', value: ['code' => 403, 'status' => 'error', 'message' => 'Forbidden', 'data' => 'forbidden'])])),
            new OA\Response(response: 404, description: 'Track not found', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'TrackNotFound', value: ['code' => 404, 'status' => 'error', 'message' => 'Track not found', 'data' => 'not_found'])])),
            new OA\Response(response: 409, description: 'Duplicate MusicBrainz recording', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'Conflict', value: ['code' => 409, 'status' => 'error', 'message' => 'This MusicBrainz recording is already in the catalogue. Each recording can only be added once.', 'data' => 'conflict'])])),
            new OA\Response(response: 429, description: 'Rate limit exceeded', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'TooManyRequests', value: ['code' => 429, 'status' => 'error', 'message' => 'Too many requests. Please slow down.', 'data' => 'TooManyRequestsHttpException'])])),
            new OA\Response(response: 500, description: 'Unexpected server error', content: new OA\JsonContent(ref: '#/components/schemas/FredrichFail', examples: [new OA\Examples(summary: 'Error response example', example: 'ServerError', value: ['code' => 500, 'status' => 'fail', 'message' => 'An error occurred.', 'data' => 'RuntimeException'])])),
        ],
    )]
    #[Rest\Put('/api/v1/tracks/{id}', name: 'api_v1_tracks_update', requirements: ['id' => '\d+'])]
    #[RateLimiter(name: 'content_editing')]
    public function updateTrackAction(int $id, Request $request, EntityManagerInterface $em): Response
    {
        $track = $this->trackRepository->find($id);
        if (null === $track) {
            return $this->apiClientError('Track not found', Response::HTTP_NOT_FOUND);
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->apiClientError('Unauthorised', Response::HTTP_UNAUTHORIZED);
        }

        if (!$this->authorizationService->canEditTrack($track)) {
            return $this->apiClientError('Forbidden', Response::HTTP_FORBIDDEN);
        }

        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return $this->apiClientError('Invalid JSON', Response::HTTP_BAD_REQUEST);
        }

        $musicbrainzRecordingIdBefore = $track->getMusicbrainzRecordingId();

        $submit = [
            'title' => $data['title'] ?? null,
            'genreId' => $data['genreId'] ?? null,
        ];
        foreach (['duration', 'musicbrainzRecordingId', 'artistDisplay', 'coverImage'] as $key) {
            if (\array_key_exists($key, $data)) {
                $submit[$key] = $data[$key];
            }
        }
        if (\array_key_exists('albumId', $data)) {
            $submit['albumId'] = $data['albumId'];
        }

        $form = $this->createForm(TrackApiType::class, $track);
        $form->submit($submit, false);

        if (!$form->isValid()) {
            return $this->firstFormErrorJsonResponse($form);
        }

        $genre = $this->genreRepository->find((int) $form->get('genreId')->getData());
        if (null === $genre) {
            return $this->apiClientError('Genre not found', Response::HTTP_BAD_REQUEST);
        }
        $track->setGenre($genre);

        if (\array_key_exists('albumId', $data)) {
            $albumIdRaw = $form->get('albumId')->getData();
            if (null === $albumIdRaw || '' === $albumIdRaw) {
                $track->setAlbum(null);
            } else {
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

        $after = null !== $track->getMusicbrainzRecordingId() ? trim((string) $track->getMusicbrainzRecordingId()) : '';
        if ('' !== $after) {
            $duplicate = $this->trackRepository->findOneBy(['musicbrainzRecordingId' => $after]);
            if (null !== $duplicate && $duplicate->getId() !== $track->getId()) {
                return $this->apiClientError(
                    'This MusicBrainz recording is already linked to another track. Each recording can only be used once.',
                    Response::HTTP_CONFLICT,
                    'conflict',
                );
            }
        }

        $before = null !== $musicbrainzRecordingIdBefore ? trim((string) $musicbrainzRecordingIdBefore) : '';
        if ($before !== $after && '' !== $after) {
            $track->setCoverImage(null);
        }

        try {
            $em->flush();
        } catch (UniqueConstraintViolationException $e) {
            if (!str_contains($e->getMessage(), 'musicbrainz_recording_id')) {
                throw $e;
            }

            return $this->apiClientError(
                'This MusicBrainz recording is already linked to another track. Each recording can only be used once.',
                Response::HTTP_CONFLICT,
                'conflict',
            );
        } catch (\Throwable $e) {
            $this->logger->error('Unexpected error in updateTrackAction: '.$e->getMessage(), ['exception' => $e]);

            return $this->apiServerError('An unexpected error occurred', Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return $this->apiResponseFactory->noContent();
    }

    /** Syncs a track cover from MusicBrainz. */
    #[OA\Hidden]
    #[Rest\Post('/api/v1/tracks/{id}/imports', name: 'api_v1_tracks_imports', requirements: ['id' => '\d+'])]
    #[RateLimiter(name: 'content_editing')]
    public function syncTrackFromMusicBrainzAction(int $id, EntityManagerInterface $em): Response
    {
        $track = $this->trackRepository->find($id);
        if (null === $track) {
            return $this->apiClientError('Track not found', Response::HTTP_NOT_FOUND);
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->apiClientError('Unauthorised', Response::HTTP_UNAUTHORIZED);
        }

        if (!$this->authorizationService->canEditTrack($track)) {
            return $this->apiClientError('Forbidden', Response::HTTP_FORBIDDEN);
        }

        try {
            $this->musicBrainzReviewImportService->attachTrackCoverFromRecordingIfMissing($track);
            $em->flush();
        } catch (\Throwable $e) {
            $this->logger->error('Unexpected error in syncTrackFromMusicBrainzAction: '.$e->getMessage(), ['exception' => $e]);

            return $this->apiServerError('An unexpected error occurred', Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return $this->apiResponseFactory->success($this->mapTrackCollectionItem($track), Response::HTTP_OK);
    }

    /** Deletes a track resource. */
    #[OA\Delete(
        path: '/api/v1/tracks/{id}',
        summary: 'Delete track',
        tags: ['Tracks'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Track identifier', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 406, description: 'Not acceptable (application/json required)', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'NotAcceptable', value: ['code' => 406, 'status' => 'error', 'message' => 'Not acceptable. This API only supports application/json.', 'data' => 'NotAcceptableHttpException'])])),
            new OA\Response(response: 204, description: 'Deleted (no response body)'),
            new OA\Response(response: 401, description: 'Not authenticated', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'Unauthorised', value: ['code' => 401, 'status' => 'error', 'message' => 'Unauthorised', 'data' => 'Unauthorised'])])),
            new OA\Response(response: 403, description: 'Forbidden', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'Forbidden', value: ['code' => 403, 'status' => 'error', 'message' => 'Forbidden', 'data' => 'forbidden'])])),
            new OA\Response(response: 404, description: 'Track not found', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'TrackNotFound', value: ['code' => 404, 'status' => 'error', 'message' => 'Track not found', 'data' => 'not_found'])])),
            new OA\Response(response: 429, description: 'Rate limit exceeded', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'TooManyRequests', value: ['code' => 429, 'status' => 'error', 'message' => 'Too many requests. Please slow down.', 'data' => 'TooManyRequestsHttpException'])])),
            new OA\Response(response: 500, description: 'Unexpected server error', content: new OA\JsonContent(ref: '#/components/schemas/FredrichFail', examples: [new OA\Examples(summary: 'Error response example', example: 'ServerError', value: ['code' => 500, 'status' => 'fail', 'message' => 'An error occurred.', 'data' => 'RuntimeException'])])),
        ],
    )]
    #[Rest\Delete('/api/v1/tracks/{id}', name: 'api_v1_tracks_delete', requirements: ['id' => '\d+'])]
    #[RateLimiter(name: 'content_deletion')]
    public function deleteTrackAction(int $id, EntityManagerInterface $em): Response
    {
        $track = $this->trackRepository->find($id);
        if (null === $track) {
            return $this->apiClientError('Track not found', Response::HTTP_NOT_FOUND);
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->apiClientError('Unauthorised', Response::HTTP_UNAUTHORIZED);
        }

        if (!$this->authorizationService->canEditTrack($track)) {
            return $this->apiClientError('Forbidden', Response::HTTP_FORBIDDEN);
        }

        try {
            $em->remove($track);
            $em->flush();
        } catch (\Throwable $e) {
            $this->logger->error('Unexpected error in deleteTrackAction: '.$e->getMessage(), ['exception' => $e]);

            return $this->apiServerError('An unexpected error occurred', Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return $this->apiResponseFactory->noContent();
    }

    /**
     * Discovery document for preview providers; currently advertises the iTunes sub-resource URL. Public GET with private cache headers.
     */
    #[OA\Hidden]
    #[Route('/api/v1/tracks/{id}/previews', name: 'api_track_previews_list', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[RateLimiter(name: 'api')]
    public function listSources(int $id): JsonResponse
    {
        $track = $this->trackRepository->find($id);
        if (null === $track) {
            return $this->withItunesReadCacheHeaders(
                $this->apiResponseFactory->error('Track not found', 'not_found', JsonResponse::HTTP_NOT_FOUND)
            );
        }

        $href = $this->generateUrl('api_track_itunes_previews', ['id' => $id], UrlGeneratorInterface::ABSOLUTE_URL);

        return $this->withItunesReadCacheHeaders(
            $this->apiResponseFactory->success([
                'trackId' => $id,
                'sources' => [
                    [
                        'rel' => 'self',
                        'href' => $href,
                        'id' => 'itunes',
                    ],
                ],
            ], JsonResponse::HTTP_OK)
        );
    }

    /** Gets iTunes preview data for a track. */
    #[OA\Hidden]
    #[Route('/api/v1/tracks/{id}/previews/itunes', name: 'api_track_itunes_previews', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[RateLimiter(name: 'itunes_preview_api')]
    public function itunes(int $id, Request $request): JsonResponse
    {
        $track = $this->trackRepository->find($id);
        if (null === $track) {
            return $this->withItunesReadCacheHeaders(
                $this->apiResponseFactory->error('Track not found', 'not_found', JsonResponse::HTTP_NOT_FOUND)
            );
        }

        if (!$track->isEligibleForItunesPreview()) {
            return $this->withItunesReadCacheHeaders(
                $this->apiResponseFactory->success(['previewUrl' => null, 'eligible' => false], JsonResponse::HTTP_OK)
            );
        }

        $country = $request->query->getString('country');
        $country = 2 === strlen($country) ? strtoupper($country) : null;

        $previewUrl = $this->itunesPreviewService->getPreviewUrlForTrack($track, $country);

        return $this->withItunesReadCacheHeaders(
            $this->apiResponseFactory->success(['previewUrl' => $previewUrl, 'eligible' => true], JsonResponse::HTTP_OK)
        );
    }

    private function withItunesReadCacheHeaders(JsonResponse $response): JsonResponse
    {
        $body = (string) $response->getContent();
        $response->headers->set('ETag', '"'.md5($body).'"');
        $response->headers->set('Cache-Control', 'private, max-age=3600');
        $response->headers->set('Expires', (new \DateTimeImmutable('+3600 seconds'))->format(\DateTimeInterface::RFC1123));

        return $response;
    }
}
