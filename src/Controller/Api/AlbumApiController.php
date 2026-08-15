<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Album;
use App\Entity\User;
use App\Form\AlbumApiType;
use App\Repository\AlbumRepository;
use App\Repository\GenreRepository;
use App\Repository\TrackRepository;
use App\Service\Api\ApiResponseFactory;
use App\Service\AuthorizationService;
use App\Service\MusicApiService;
use App\Service\MusicBrainzReviewImportService;
use Doctrine\ORM\EntityManagerInterface;
use FOS\RestBundle\Controller\AbstractFOSRestController;
use FOS\RestBundle\Controller\Annotations as Rest;
use JMS\Serializer\SerializerInterface as JMSSerializerInterface;
use OpenApi\Attributes as OA;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\RateLimiter;

/**
 * JSON album resources under /api/v1, including nested track creation.
 *
 * Album JSON is serialized with JMS; `_links.self` is merged in mapAlbumCollectionItem().
 */
class AlbumApiController extends AbstractFOSRestController
{
    use ApiCommonTrait;
    use AlbumApiTrait;
    use TrackApiHelpersTrait;

    public function __construct(
        private readonly AlbumRepository $albumRepository,
        private readonly TrackRepository $trackRepository,
        private readonly GenreRepository $genreRepository,
        private readonly LoggerInterface $logger,
        private readonly JMSSerializerInterface $jmsSerializer,
        private readonly AuthorizationService $authorizationService,
        private readonly MusicApiService $musicApiService,
        private readonly MusicBrainzReviewImportService $musicBrainzReviewImportService,
        private readonly ApiResponseFactory $apiResponseFactory,
    ) {
    }

    /**
     * Paginated album catalogue; `page` and `limit` validated like other API list endpoints (defaults 1 and 10; limit clamped to 50).
     * Public GET; responses include `Content-Range` / `Link` headers and collection cache semantics.
     */
    #[OA\Get(
        path: '/api/v1/albums',
        summary: 'List albums',
        description: 'Returns a paginated list of albums without embedded tracks (use GET /api/v1/albums/{id} for tracks). Public GET.',
        tags: ['Albums'],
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
                description: 'Paginated albums (Fredrich envelope; Content-Range and Link headers)',
                content: new OA\JsonContent(ref: '#/components/schemas/AlbumListResponse'),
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
            new OA\Response(
                response: 500,
                description: 'Unexpected server error',
                content: new OA\JsonContent(ref: '#/components/schemas/FredrichFail'),
            ),
        ],
    )]
    #[Rest\Get('/api/v1/albums', name: 'api_v1_albums_list')]
    public function listAlbumsAction(Request $request): Response
    {
        try {
            ['page' => $page, 'limit' => $limit] = $this->parsePaginationParams($request);
        } catch (\InvalidArgumentException $e) {
            return $this->apiClientError($e->getMessage(), Response::HTTP_BAD_REQUEST, 'validation_error');
        }

        try {
            $offset = ($page - 1) * $limit;

            $total = $this->albumRepository->count([]);
            $albums = $this->albumRepository->findBy([], ['id' => 'ASC'], $limit, $offset);

            $data = array_map(fn (Album $album) => $this->mapAlbumCollectionItem($album, false), $albums);

            $response = $this->apiResponseFactory->success([
                'data' => $data,
                'pagination' => [
                    'page' => $page,
                    'limit' => $limit,
                    'total' => $total,
                    'pages' => (int) ceil($total / max(1, $limit)),
                ],
            ], Response::HTTP_OK);
            $this->applyPaginatedListHeaders($response, 'albums', $offset, $limit, $total, $page, 'api_v1_albums_list', []);
            $this->applyApiCollectionGetCache($response, $request);

            return $response;
        } catch (\Throwable $e) {
            $this->logger->error('Unexpected error in listAlbumsAction: '.$e->getMessage(), ['exception' => $e]);

            return $this->apiServerError('An unexpected error occurred', Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Returns one album as JMS JSON with embedded tracks and `_links`; public GET with resource cache headers.
     */
    #[OA\Get(
        path: '/api/v1/albums/{id}',
        summary: 'Get album by ID',
        description: 'Returns one album with embedded tracks (JMS-exposed fields only). Public GET.',
        tags: ['Albums'],
        security: [],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Album identifier', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 304, description: 'Not Modified'),
            new OA\Response(response: 406, description: 'Not acceptable (application/json required)', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'NotAcceptable', value: ['code' => 406, 'status' => 'error', 'message' => 'Not acceptable. This API only supports application/json.', 'data' => 'NotAcceptableHttpException'])])),
            new OA\Response(
                response: 200,
                description: 'Album resource with embedded tracks',
                content: new OA\JsonContent(ref: '#/components/schemas/AlbumSingleResponse'),
            ),
            new OA\Response(
                response: 404,
                description: 'Album not found',
                content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'AlbumNotFound', value: ['code' => 404, 'status' => 'error', 'message' => 'Album not found', 'data' => 'not_found'])]),
            ),
            new OA\Response(
                response: 500,
                description: 'Unexpected server error',
                content: new OA\JsonContent(ref: '#/components/schemas/FredrichFail'),
            ),
        ],
    )]
    #[Rest\Get('/api/v1/albums/{id}', name: 'api_v1_albums_show')]
    public function showAlbumAction(Request $request, int $id): Response
    {
        try {
            $album = $this->albumRepository->find($id);
            if (!$album) {
                return $this->apiClientError('Album not found', Response::HTTP_NOT_FOUND);
            }

            $response = $this->apiResponseFactory->success($this->mapAlbumCollectionItem($album), Response::HTTP_OK);
            $this->applyApiResourceGetCache($response, $request, $album->getCreatedAt(), 60);

            return $response;
        } catch (\Throwable $e) {
            $this->logger->error('Unexpected error in showAlbumAction: '.$e->getMessage(), ['exception' => $e]);

            return $this->apiServerError('An unexpected error occurred', Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Creates a track scoped to the album in the URL.
     * Requires OAuth; delegates to the same validation and MusicBrainz cover hook as flat track create.
     */
    #[OA\Post(
        path: '/api/v1/albums/{albumId}/tracks',
        summary: 'Create track under album',
        tags: ['Albums'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'albumId', in: 'path', required: true, description: 'Album identifier', schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['title', 'genreId'],
                properties: [
                    new OA\Property(property: 'title', type: 'string', description: 'Track title'),
                    new OA\Property(property: 'duration', type: 'string', nullable: true, description: 'Duration (normalized to mm:ss or hh:mm:ss)'),
                    new OA\Property(property: 'musicbrainzRecordingId', type: 'string', nullable: true, description: 'MusicBrainz recording MBID'),
                    new OA\Property(property: 'artistDisplay', type: 'string', nullable: true),
                    new OA\Property(property: 'coverImage', type: 'string', nullable: true),
                    new OA\Property(property: 'genreId', type: 'integer', description: 'Genre primary key'),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 406, description: 'Not acceptable (application/json required)', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'NotAcceptable', value: ['code' => 406, 'status' => 'error', 'message' => 'Not acceptable. This API only supports application/json.', 'data' => 'NotAcceptableHttpException'])])),
            new OA\Response(
                response: 201,
                description: 'Track created. Includes Location header pointing to GET /api/v1/tracks/{id}.',
                content: new OA\JsonContent(ref: '#/components/schemas/CreatedTrackResponse'),
            ),
            new OA\Response(response: 400, description: 'Invalid JSON, validation error, or bad MusicBrainz UUID', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'BadRequest', value: ['code' => 400, 'status' => 'error', 'message' => 'Invalid JSON', 'data' => 'invalid_request'])])),
            new OA\Response(response: 401, description: 'Missing or invalid OAuth2 token', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'Unauthorised', value: ['code' => 401, 'status' => 'error', 'message' => 'Unauthorised', 'data' => 'Unauthorised'])])),
            new OA\Response(response: 403, description: 'Not allowed to add tracks to this album', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'Forbidden', value: ['code' => 403, 'status' => 'error', 'message' => 'Forbidden', 'data' => 'forbidden'])])),
            new OA\Response(response: 404, description: 'Album not found', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'AlbumNotFound', value: ['code' => 404, 'status' => 'error', 'message' => 'Album not found', 'data' => 'not_found'])])),
            new OA\Response(response: 409, description: 'Duplicate MusicBrainz recording ID', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'Conflict', value: ['code' => 409, 'status' => 'error', 'message' => 'This MusicBrainz recording is already in the catalogue. Each recording can only be added once.', 'data' => 'conflict'])])),
            new OA\Response(response: 429, description: 'Rate limit exceeded', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'TooManyRequests', value: ['code' => 429, 'status' => 'error', 'message' => 'Too many requests. Please slow down.', 'data' => 'TooManyRequestsHttpException'])])),
            new OA\Response(response: 500, description: 'Unexpected server error', content: new OA\JsonContent(ref: '#/components/schemas/FredrichFail', examples: [new OA\Examples(summary: 'Error response example', example: 'ServerError', value: ['code' => 500, 'status' => 'fail', 'message' => 'An error occurred.', 'data' => 'RuntimeException'])])),
        ],
    )]
    #[Rest\Post('/api/v1/albums/{albumId}/tracks', name: 'api_album_tracks_create', requirements: ['albumId' => '\d+'])]
    #[RateLimiter(name: 'content_creation')]
    public function createAlbumTrackAction(int $albumId, Request $request, EntityManagerInterface $em): Response
    {
        $album = $this->albumRepository->find($albumId);
        if (null === $album) {
            return $this->apiClientError('Album not found', Response::HTTP_NOT_FOUND);
        }

        return $this->createTrackFromApiRequest($request, $em, $album);
    }

    /** Creates an album for the authenticated user. */
    #[OA\Post(
        path: '/api/v1/albums',
        summary: 'Create album',
        tags: ['Albums'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['title', 'artist', 'genreId'],
                properties: [
                    new OA\Property(property: 'title', type: 'string'),
                    new OA\Property(property: 'artist', type: 'string'),
                    new OA\Property(property: 'genreId', type: 'integer', description: 'Genre primary key'),
                    new OA\Property(property: 'musicbrainzReleaseGroupId', type: 'string', nullable: true, description: 'Release group MBID (UUID)'),
                    new OA\Property(property: 'musicbrainzFirstReleaseDate', type: 'string', nullable: true),
                    new OA\Property(property: 'coverImage', type: 'string', nullable: true),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 406, description: 'Not acceptable (application/json required)', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'NotAcceptable', value: ['code' => 406, 'status' => 'error', 'message' => 'Not acceptable. This API only supports application/json.', 'data' => 'NotAcceptableHttpException'])])),
            new OA\Response(
                response: 201,
                description: 'Album created. Includes Location header pointing to GET /api/v1/albums/{id}.',
                content: new OA\JsonContent(ref: '#/components/schemas/CreatedAlbumResponse'),
            ),
            new OA\Response(response: 400, description: 'Invalid JSON, validation error, genre not found, or invalid UUID', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'BadRequest', value: ['code' => 400, 'status' => 'error', 'message' => 'Invalid JSON', 'data' => 'invalid_request'])])),
            new OA\Response(response: 401, description: 'Not authenticated', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'Unauthorised', value: ['code' => 401, 'status' => 'error', 'message' => 'Unauthorised', 'data' => 'Unauthorised'])])),
            new OA\Response(response: 429, description: 'Rate limit exceeded', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'TooManyRequests', value: ['code' => 429, 'status' => 'error', 'message' => 'Too many requests. Please slow down.', 'data' => 'TooManyRequestsHttpException'])])),
            new OA\Response(response: 500, description: 'Unexpected server error', content: new OA\JsonContent(ref: '#/components/schemas/FredrichFail', examples: [new OA\Examples(summary: 'Error response example', example: 'ServerError', value: ['code' => 500, 'status' => 'fail', 'message' => 'An error occurred.', 'data' => 'RuntimeException'])])),
        ],
    )]
    #[Rest\Post('/api/v1/albums', name: 'api_v1_albums_create')]
    #[RateLimiter(name: 'content_creation')]
    public function createAlbumAction(Request $request, EntityManagerInterface $em): Response
    {
        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return $this->apiClientError('Invalid JSON', Response::HTTP_BAD_REQUEST);
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->apiClientError('Unauthorised', Response::HTTP_UNAUTHORIZED);
        }

        $album = new Album();
        $album->setUser($user);

        $form = $this->createForm(AlbumApiType::class, $album);
        $form->submit([
            'title' => $data['title'] ?? null,
            'artist' => $data['artist'] ?? null,
            'musicbrainzReleaseGroupId' => $data['musicbrainzReleaseGroupId'] ?? null,
            'musicbrainzFirstReleaseDate' => $data['musicbrainzFirstReleaseDate'] ?? null,
            'coverImage' => $data['coverImage'] ?? null,
            'genreId' => $data['genreId'] ?? null,
        ]);

        if (!$form->isValid()) {
            return $this->firstFormErrorJsonResponse($form);
        }

        $genreId = (int) $form->get('genreId')->getData();
        $genre = $this->genreRepository->find($genreId);
        if (null === $genre) {
            return $this->apiClientError('Genre not found', Response::HTTP_BAD_REQUEST);
        }
        $album->setGenre($genre);

        $mbId = trim((string) ($album->getMusicbrainzReleaseGroupId() ?? ''));
        if ('' !== $mbId && !preg_match('/^[a-f0-9-]{36}$/i', $mbId)) {
            return $this->apiClientError(
                'musicbrainzReleaseGroupId must be a UUID when provided.',
                Response::HTTP_BAD_REQUEST,
                'invalid_uuid',
            );
        }
        if ('' === $mbId) {
            $album->setMusicbrainzReleaseGroupId(null);
        }

        try {
            $mbBundle = null;
            if ($album->getMusicbrainzReleaseGroupId()) {
                $mbBundle = $this->musicApiService->getReleaseGroupBundleForUi($album->getMusicbrainzReleaseGroupId());
            }

            $this->musicBrainzReviewImportService->attachCoverFromReleaseGroupIfMissing(
                $album,
                $mbBundle['preferredReleaseId'] ?? null
            );

            $this->syncAlbumTracksForAlbum($album);

            $em->persist($album);
            $em->flush();

            $this->musicBrainzReviewImportService->syncAlbumTracksFromMusicBrainz(
                $album,
                $mbBundle['tracks'] ?? null
            );
            $em->flush();
        } catch (\Throwable $e) {
            $this->logger->error('Unexpected error in createAlbumAction: '.$e->getMessage(), ['exception' => $e]);

            return $this->apiServerError('An unexpected error occurred', Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return $this->apiResponseFactory->created(
            $this->mapAlbumCollectionItem($album),
            $this->generateUrl('api_v1_albums_show', ['id' => $album->getId()]),
        );
    }

    /** Updates an album resource. */
    #[OA\Put(
        path: '/api/v1/albums/{id}',
        summary: 'Update album',
        tags: ['Albums'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Album identifier', schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['title', 'artist', 'genreId'],
                properties: [
                    new OA\Property(property: 'title', type: 'string'),
                    new OA\Property(property: 'artist', type: 'string'),
                    new OA\Property(property: 'genreId', type: 'integer'),
                    new OA\Property(property: 'musicbrainzReleaseGroupId', type: 'string', nullable: true),
                    new OA\Property(property: 'musicbrainzFirstReleaseDate', type: 'string', nullable: true),
                    new OA\Property(property: 'coverImage', type: 'string', nullable: true),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 406, description: 'Not acceptable (application/json required)', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'NotAcceptable', value: ['code' => 406, 'status' => 'error', 'message' => 'Not acceptable. This API only supports application/json.', 'data' => 'NotAcceptableHttpException'])])),
            new OA\Response(response: 204, description: 'Updated (no response body)'),
            new OA\Response(response: 400, description: 'Invalid JSON, validation error, genre not found, or invalid UUID', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'BadRequest', value: ['code' => 400, 'status' => 'error', 'message' => 'Invalid JSON', 'data' => 'invalid_request'])])),
            new OA\Response(response: 401, description: 'Not authenticated', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'Unauthorised', value: ['code' => 401, 'status' => 'error', 'message' => 'Unauthorised', 'data' => 'Unauthorised'])])),
            new OA\Response(response: 403, description: 'Forbidden', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'Forbidden', value: ['code' => 403, 'status' => 'error', 'message' => 'Forbidden', 'data' => 'forbidden'])])),
            new OA\Response(response: 404, description: 'Album not found', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'AlbumNotFound', value: ['code' => 404, 'status' => 'error', 'message' => 'Album not found', 'data' => 'not_found'])])),
            new OA\Response(response: 429, description: 'Rate limit exceeded', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'TooManyRequests', value: ['code' => 429, 'status' => 'error', 'message' => 'Too many requests. Please slow down.', 'data' => 'TooManyRequestsHttpException'])])),
            new OA\Response(response: 500, description: 'Unexpected server error', content: new OA\JsonContent(ref: '#/components/schemas/FredrichFail', examples: [new OA\Examples(summary: 'Error response example', example: 'ServerError', value: ['code' => 500, 'status' => 'fail', 'message' => 'An error occurred.', 'data' => 'RuntimeException'])])),
        ],
    )]
    #[Rest\Put('/api/v1/albums/{id}', name: 'api_v1_albums_update', requirements: ['id' => '\d+'])]
    #[RateLimiter(name: 'content_editing')]
    public function updateAlbumAction(int $id, Request $request, EntityManagerInterface $em): Response
    {
        $album = $this->albumRepository->find($id);
        if (null === $album) {
            return $this->apiClientError('Album not found', Response::HTTP_NOT_FOUND);
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->apiClientError('Unauthorised', Response::HTTP_UNAUTHORIZED);
        }

        if (!$this->authorizationService->canEditAlbum($album)) {
            return $this->apiClientError('Forbidden', Response::HTTP_FORBIDDEN);
        }

        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return $this->apiClientError('Invalid JSON', Response::HTTP_BAD_REQUEST);
        }

        $submit = [
            'title' => $data['title'] ?? null,
            'artist' => $data['artist'] ?? null,
            'genreId' => $data['genreId'] ?? null,
        ];
        foreach (['musicbrainzReleaseGroupId', 'musicbrainzFirstReleaseDate', 'coverImage'] as $key) {
            if (\array_key_exists($key, $data)) {
                $submit[$key] = $data[$key];
            }
        }

        $form = $this->createForm(AlbumApiType::class, $album);
        $form->submit($submit, false);

        if (!$form->isValid()) {
            return $this->firstFormErrorJsonResponse($form);
        }

        $genreId = (int) $form->get('genreId')->getData();
        $genre = $this->genreRepository->find($genreId);
        if (null === $genre) {
            return $this->apiClientError('Genre not found', Response::HTTP_BAD_REQUEST);
        }
        $album->setGenre($genre);

        $mbId = trim((string) ($album->getMusicbrainzReleaseGroupId() ?? ''));
        if ('' !== $mbId && !preg_match('/^[a-f0-9-]{36}$/i', $mbId)) {
            return $this->apiClientError(
                'musicbrainzReleaseGroupId must be a UUID when provided.',
                Response::HTTP_BAD_REQUEST,
                'invalid_uuid',
            );
        }
        if ('' === $mbId) {
            $album->setMusicbrainzReleaseGroupId(null);
        }

        try {
            $em->flush();
        } catch (\Throwable $e) {
            $this->logger->error('Unexpected error in updateAlbumAction: '.$e->getMessage(), ['exception' => $e]);

            return $this->apiServerError('An unexpected error occurred', Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return $this->apiResponseFactory->noContent();
    }

    /**
     * Re-fetches MusicBrainz data for the album: cover (if missing), track list sync, and album–track links.
     * Use after PUT when you want upstream changes applied; not invoked by PUT itself.
     */
    #[OA\Hidden]
    #[Rest\Post('/api/v1/albums/{id}/imports', name: 'api_v1_albums_imports', requirements: ['id' => '\d+'])]
    #[RateLimiter(name: 'content_editing')]
    public function syncAlbumFromMusicBrainzAction(int $id, EntityManagerInterface $em): Response
    {
        $album = $this->albumRepository->find($id);
        if (null === $album) {
            return $this->apiClientError('Album not found', Response::HTTP_NOT_FOUND);
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->apiClientError('Unauthorised', Response::HTTP_UNAUTHORIZED);
        }

        if (!$this->authorizationService->canEditAlbum($album)) {
            return $this->apiClientError('Forbidden', Response::HTTP_FORBIDDEN);
        }

        if (!$album->getMusicbrainzReleaseGroupId()) {
            return $this->apiClientError(
                'Album has no MusicBrainz release group id; nothing to sync.',
                Response::HTTP_BAD_REQUEST,
                'nothing_to_sync',
            );
        }

        try {
            $mbBundle = $this->musicApiService->getReleaseGroupBundleForUi($album->getMusicbrainzReleaseGroupId());

            $this->musicBrainzReviewImportService->attachCoverFromReleaseGroupIfMissing(
                $album,
                $mbBundle['preferredReleaseId'] ?? null
            );

            $this->syncAlbumTracksForAlbum($album);

            $this->musicBrainzReviewImportService->syncAlbumTracksFromMusicBrainz(
                $album,
                $mbBundle['tracks'] ?? null
            );

            $em->flush();
        } catch (\Throwable $e) {
            $this->logger->error('Unexpected error in syncAlbumFromMusicBrainzAction: '.$e->getMessage(), ['exception' => $e]);

            return $this->apiServerError('An unexpected error occurred', Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return $this->apiResponseFactory->success($this->mapAlbumCollectionItem($album), Response::HTTP_OK);
    }

    /** Deletes an album resource. */
    #[OA\Delete(
        path: '/api/v1/albums/{id}',
        summary: 'Delete album',
        tags: ['Albums'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Album identifier', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 406, description: 'Not acceptable (application/json required)', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'NotAcceptable', value: ['code' => 406, 'status' => 'error', 'message' => 'Not acceptable. This API only supports application/json.', 'data' => 'NotAcceptableHttpException'])])),
            new OA\Response(response: 204, description: 'Deleted (no response body)'),
            new OA\Response(response: 401, description: 'Not authenticated', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'Unauthorised', value: ['code' => 401, 'status' => 'error', 'message' => 'Unauthorised', 'data' => 'Unauthorised'])])),
            new OA\Response(response: 403, description: 'Forbidden', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'Forbidden', value: ['code' => 403, 'status' => 'error', 'message' => 'Forbidden', 'data' => 'forbidden'])])),
            new OA\Response(response: 404, description: 'Album not found', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'AlbumNotFound', value: ['code' => 404, 'status' => 'error', 'message' => 'Album not found', 'data' => 'not_found'])])),
            new OA\Response(response: 429, description: 'Rate limit exceeded', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'TooManyRequests', value: ['code' => 429, 'status' => 'error', 'message' => 'Too many requests. Please slow down.', 'data' => 'TooManyRequestsHttpException'])])),
            new OA\Response(response: 500, description: 'Unexpected server error', content: new OA\JsonContent(ref: '#/components/schemas/FredrichFail', examples: [new OA\Examples(summary: 'Error response example', example: 'ServerError', value: ['code' => 500, 'status' => 'fail', 'message' => 'An error occurred.', 'data' => 'RuntimeException'])])),
        ],
    )]
    #[Rest\Delete('/api/v1/albums/{id}', name: 'api_v1_albums_delete', requirements: ['id' => '\d+'])]
    #[RateLimiter(name: 'content_deletion')]
    public function deleteAlbumAction(int $id, EntityManagerInterface $em): Response
    {
        $album = $this->albumRepository->find($id);
        if (null === $album) {
            return $this->apiClientError('Album not found', Response::HTTP_NOT_FOUND);
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->apiClientError('Unauthorised', Response::HTTP_UNAUTHORIZED);
        }

        if (!$this->authorizationService->canEditAlbum($album)) {
            return $this->apiClientError('Forbidden', Response::HTTP_FORBIDDEN);
        }

        try {
            $em->remove($album);
            $em->flush();
        } catch (\Throwable $e) {
            $this->logger->error('Unexpected error in deleteAlbumAction: '.$e->getMessage(), ['exception' => $e]);

            return $this->apiServerError('An unexpected error occurred', Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return $this->apiResponseFactory->noContent();
    }
}
