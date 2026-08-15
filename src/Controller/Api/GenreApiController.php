<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Genre;
use App\Form\GenreApiType;
use App\Repository\AlbumRepository;
use App\Repository\GenreRepository;
use App\Repository\TrackRepository;
use App\Service\Api\ApiResponseFactory;
use App\Service\AuthorizationService;
use Doctrine\ORM\EntityManagerInterface;
use FOS\RestBundle\Controller\AbstractFOSRestController;
use FOS\RestBundle\Controller\Annotations as Rest;
use OpenApi\Attributes as OA;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\RateLimiter;

/** Genres under /api/v1 (read: public; write: moderator/admin, same as web genre routes). */
class GenreApiController extends AbstractFOSRestController
{
    use ApiCommonTrait;
    use GenreApiTrait;

    public function __construct(
        private readonly GenreRepository $genreRepository,
        private readonly AlbumRepository $albumRepository,
        private readonly TrackRepository $trackRepository,
        private readonly LoggerInterface $logger,
        private readonly ApiResponseFactory $apiResponseFactory,
        private readonly AuthorizationService $authorizationService,
    ) {
    }

    /**
     * Paginated genre list sorted by name; `page` and `limit` validated like other API list endpoints (defaults 1 and 10; limit clamped to 50).
     * Public GET with `Content-Range` / `Link` headers and collection cache semantics.
     */
    #[OA\Get(
        path: '/api/v1/genres',
        summary: 'List genres',
        description: 'Returns a paginated list of genres sorted by name. GET endpoints are publicly accessible without authentication.',
        tags: ['Genres'],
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
                description: 'Paginated genres (Fredrich envelope; Content-Range and Link headers)',
                content: new OA\JsonContent(ref: '#/components/schemas/GenreListResponse'),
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
    #[Rest\Get('/api/v1/genres', name: 'api_v1_genres_list')]
    public function listGenresAction(Request $request): Response
    {
        try {
            ['page' => $page, 'limit' => $limit] = $this->parsePaginationParams($request);
        } catch (\InvalidArgumentException $e) {
            return $this->apiClientError($e->getMessage(), Response::HTTP_BAD_REQUEST, 'validation_error');
        }

        try {
            $offset = ($page - 1) * $limit;

            $total = $this->genreRepository->count([]);
            $genres = $this->genreRepository->findBy([], ['name' => 'ASC'], $limit, $offset);

            $data = array_map(fn (Genre $genre) => $this->mapGenreCollectionItem($genre), $genres);

            $response = $this->apiResponseFactory->success([
                'data' => $data,
                'pagination' => [
                    'page' => $page,
                    'limit' => $limit,
                    'total' => $total,
                    'pages' => (int) ceil($total / max(1, $limit)),
                ],
            ], Response::HTTP_OK);
            $this->applyPaginatedListHeaders($response, 'genres', $offset, $limit, $total, $page, 'api_v1_genres_list', []);
            $this->applyApiCollectionGetCache($response, $request);

            return $response;
        } catch (\Throwable $e) {
            $this->logger->error('Unexpected error in listGenresAction: '.$e->getMessage(), ['exception' => $e]);

            return $this->apiServerError('An unexpected error occurred', Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Returns one genre in the collection projection; public GET with resource cache headers and `404` when missing.
     */
    #[OA\Get(
        path: '/api/v1/genres/{id}',
        summary: 'Get genre by ID',
        tags: ['Genres'],
        security: [],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Genre identifier', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 304, description: 'Not Modified'),
            new OA\Response(response: 406, description: 'Not acceptable (application/json required)', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'NotAcceptable', value: ['code' => 406, 'status' => 'error', 'message' => 'Not acceptable. This API only supports application/json.', 'data' => 'NotAcceptableHttpException'])])),
            new OA\Response(
                response: 200,
                description: 'Genre resource',
                content: new OA\JsonContent(ref: '#/components/schemas/GenreSingleResponse'),
            ),
            new OA\Response(response: 404, description: 'Genre not found', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'GenreNotFound', value: ['code' => 404, 'status' => 'error', 'message' => 'Genre not found', 'data' => 'not_found'])])),
            new OA\Response(response: 500, description: 'Unexpected server error', content: new OA\JsonContent(ref: '#/components/schemas/FredrichFail', examples: [new OA\Examples(summary: 'Error response example', example: 'ServerError', value: ['code' => 500, 'status' => 'fail', 'message' => 'An error occurred.', 'data' => 'RuntimeException'])])),
        ],
    )]
    #[Rest\Get('/api/v1/genres/{id}', name: 'api_v1_genres_show', requirements: ['id' => '\d+'])]
    public function showGenreAction(Request $request, int $id): Response
    {
        try {
            $genre = $this->genreRepository->find($id);
            if (null === $genre) {
                return $this->apiClientError('Genre not found', Response::HTTP_NOT_FOUND);
            }

            $response = $this->apiResponseFactory->success($this->mapGenreCollectionItem($genre), Response::HTTP_OK);
            $this->applyApiResourceGetCache($response, $request, null, 300);

            return $response;
        } catch (\Throwable $e) {
            $this->logger->error('Unexpected error in showGenreAction: '.$e->getMessage(), ['exception' => $e]);

            return $this->apiServerError('An unexpected error occurred', Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Creates a genre from JSON `name` / `slug` via `GenreApiType`. Moderator or admin only (same as web); rate-limited; returns `201` with `Location`.
     */
    #[OA\Post(
        path: '/api/v1/genres',
        summary: 'Create genre',
        tags: ['Genres'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'slug'],
                properties: [
                    new OA\Property(property: 'name', type: 'string'),
                    new OA\Property(property: 'slug', type: 'string', description: 'URL slug (lowercase, hyphens)'),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 406, description: 'Not acceptable (application/json required)', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'NotAcceptable', value: ['code' => 406, 'status' => 'error', 'message' => 'Not acceptable. This API only supports application/json.', 'data' => 'NotAcceptableHttpException'])])),
            new OA\Response(
                response: 201,
                description: 'Created (Location header, Fredrich envelope)',
                content: new OA\JsonContent(ref: '#/components/schemas/CreatedGenreResponse'),
            ),
            new OA\Response(response: 400, description: 'Invalid JSON or validation error', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'BadRequest', value: ['code' => 400, 'status' => 'error', 'message' => 'Invalid JSON', 'data' => 'invalid_request'])])),
            new OA\Response(response: 401, description: 'Not authenticated', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'Unauthorised', value: ['code' => 401, 'status' => 'error', 'message' => 'Unauthorised', 'data' => 'Unauthorised'])])),
            new OA\Response(response: 403, description: 'Moderator role required', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'Forbidden', value: ['code' => 403, 'status' => 'error', 'message' => 'Forbidden', 'data' => 'forbidden'])])),
            new OA\Response(response: 429, description: 'Rate limit exceeded', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'TooManyRequests', value: ['code' => 429, 'status' => 'error', 'message' => 'Too many requests. Please slow down.', 'data' => 'TooManyRequestsHttpException'])])),
            new OA\Response(response: 500, description: 'Unexpected server error', content: new OA\JsonContent(ref: '#/components/schemas/FredrichFail', examples: [new OA\Examples(summary: 'Error response example', example: 'ServerError', value: ['code' => 500, 'status' => 'fail', 'message' => 'An error occurred.', 'data' => 'RuntimeException'])])),
        ],
    )]
    #[Rest\Post('/api/v1/genres', name: 'api_v1_genres_create')]
    #[RateLimiter(name: 'content_creation')]
    public function createGenreAction(Request $request, EntityManagerInterface $em): Response
    {
        if (null !== ($deny = $this->jsonModeratorOrDeny())) {
            return $deny;
        }

        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return $this->apiClientError('Invalid JSON', Response::HTTP_BAD_REQUEST);
        }

        $genre = new Genre();
        $form = $this->createForm(GenreApiType::class, $genre);
        $form->submit([
            'name' => $data['name'] ?? null,
            'slug' => $data['slug'] ?? null,
        ]);

        if (!$form->isValid()) {
            return $this->firstFormErrorJsonResponse($form);
        }

        try {
            $em->persist($genre);
            $em->flush();
        } catch (\Throwable $e) {
            $this->logger->error('Unexpected error in createGenreAction: '.$e->getMessage(), ['exception' => $e]);

            return $this->apiServerError('An unexpected error occurred', Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return $this->apiResponseFactory->created(
            $this->mapGenreCollectionItem($genre),
            $this->generateUrl('api_v1_genres_show', ['id' => $genre->getId()]),
        );
    }

    /**
     * Partially updates `name` / `slug` for an existing genre. Moderator or admin only; rate-limited; returns `204` with an empty body on success.
     */
    #[OA\Put(
        path: '/api/v1/genres/{id}',
        summary: 'Update genre',
        tags: ['Genres'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Genre identifier', schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'slug'],
                properties: [
                    new OA\Property(property: 'name', type: 'string'),
                    new OA\Property(property: 'slug', type: 'string'),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 406, description: 'Not acceptable (application/json required)', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'NotAcceptable', value: ['code' => 406, 'status' => 'error', 'message' => 'Not acceptable. This API only supports application/json.', 'data' => 'NotAcceptableHttpException'])])),
            new OA\Response(response: 204, description: 'Updated (no response body)'),
            new OA\Response(response: 400, description: 'Invalid JSON or validation error', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'BadRequest', value: ['code' => 400, 'status' => 'error', 'message' => 'Invalid JSON', 'data' => 'invalid_request'])])),
            new OA\Response(response: 401, description: 'Not authenticated', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'Unauthorised', value: ['code' => 401, 'status' => 'error', 'message' => 'Unauthorised', 'data' => 'Unauthorised'])])),
            new OA\Response(response: 403, description: 'Moderator role required', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'Forbidden', value: ['code' => 403, 'status' => 'error', 'message' => 'Forbidden', 'data' => 'forbidden'])])),
            new OA\Response(response: 404, description: 'Genre not found', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'GenreNotFound', value: ['code' => 404, 'status' => 'error', 'message' => 'Genre not found', 'data' => 'not_found'])])),
            new OA\Response(response: 429, description: 'Rate limit exceeded', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'TooManyRequests', value: ['code' => 429, 'status' => 'error', 'message' => 'Too many requests. Please slow down.', 'data' => 'TooManyRequestsHttpException'])])),
            new OA\Response(response: 500, description: 'Unexpected server error', content: new OA\JsonContent(ref: '#/components/schemas/FredrichFail', examples: [new OA\Examples(summary: 'Error response example', example: 'ServerError', value: ['code' => 500, 'status' => 'fail', 'message' => 'An error occurred.', 'data' => 'RuntimeException'])])),
        ],
    )]
    #[Rest\Put('/api/v1/genres/{id}', name: 'api_v1_genres_update', requirements: ['id' => '\d+'])]
    #[RateLimiter(name: 'content_editing')]
    public function updateGenreAction(int $id, Request $request, EntityManagerInterface $em): Response
    {
        if (null !== ($deny = $this->jsonModeratorOrDeny())) {
            return $deny;
        }

        $genre = $this->genreRepository->find($id);
        if (null === $genre) {
            return $this->apiClientError('Genre not found', Response::HTTP_NOT_FOUND);
        }

        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return $this->apiClientError('Invalid JSON', Response::HTTP_BAD_REQUEST);
        }

        $form = $this->createForm(GenreApiType::class, $genre);
        $form->submit([
            'name' => $data['name'] ?? null,
            'slug' => $data['slug'] ?? null,
        ]);

        if (!$form->isValid()) {
            return $this->firstFormErrorJsonResponse($form);
        }

        try {
            $em->flush();
        } catch (\Throwable $e) {
            $this->logger->error('Unexpected error in updateGenreAction: '.$e->getMessage(), ['exception' => $e]);

            return $this->apiServerError('An unexpected error occurred', Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return $this->apiResponseFactory->noContent();
    }

    /**
     * Removes a genre when no albums or tracks reference it; moderator or admin only. Returns `409` if still in use, otherwise `204`.
     */
    #[OA\Delete(
        path: '/api/v1/genres/{id}',
        summary: 'Delete genre',
        tags: ['Genres'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Genre identifier', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 406, description: 'Not acceptable (application/json required)', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'NotAcceptable', value: ['code' => 406, 'status' => 'error', 'message' => 'Not acceptable. This API only supports application/json.', 'data' => 'NotAcceptableHttpException'])])),
            new OA\Response(response: 204, description: 'Deleted (no response body)'),
            new OA\Response(response: 401, description: 'Not authenticated', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'Unauthorised', value: ['code' => 401, 'status' => 'error', 'message' => 'Unauthorised', 'data' => 'Unauthorised'])])),
            new OA\Response(response: 403, description: 'Moderator role required', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'Forbidden', value: ['code' => 403, 'status' => 'error', 'message' => 'Forbidden', 'data' => 'forbidden'])])),
            new OA\Response(response: 404, description: 'Genre not found', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'GenreNotFound', value: ['code' => 404, 'status' => 'error', 'message' => 'Genre not found', 'data' => 'not_found'])])),
            new OA\Response(
                response: 409,
                description: 'Genre is in use by one or more albums or tracks and cannot be deleted',
                content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'Conflict', value: ['code' => 409, 'status' => 'error', 'message' => 'Cannot delete a genre that is still used by albums or tracks.', 'data' => 'conflict'])]),
            ),
            new OA\Response(response: 429, description: 'Rate limit exceeded', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'TooManyRequests', value: ['code' => 429, 'status' => 'error', 'message' => 'Too many requests. Please slow down.', 'data' => 'TooManyRequestsHttpException'])])),
            new OA\Response(response: 500, description: 'Unexpected server error', content: new OA\JsonContent(ref: '#/components/schemas/FredrichFail', examples: [new OA\Examples(summary: 'Error response example', example: 'ServerError', value: ['code' => 500, 'status' => 'fail', 'message' => 'An error occurred.', 'data' => 'RuntimeException'])])),
        ],
    )]
    #[Rest\Delete('/api/v1/genres/{id}', name: 'api_v1_genres_delete', requirements: ['id' => '\d+'])]
    #[RateLimiter(name: 'content_deletion')]
    public function deleteGenreAction(int $id, EntityManagerInterface $em): Response
    {
        if (null !== ($deny = $this->jsonModeratorOrDeny())) {
            return $deny;
        }

        $genre = $this->genreRepository->find($id);
        if (null === $genre) {
            return $this->apiClientError('Genre not found', Response::HTTP_NOT_FOUND);
        }

        if ($this->albumRepository->count(['genre' => $genre]) > 0
            || $this->trackRepository->count(['genre' => $genre]) > 0) {
            return $this->apiClientError(
                'Cannot delete a genre that is still used by albums or tracks.',
                Response::HTTP_CONFLICT,
                'conflict',
            );
        }

        try {
            $em->remove($genre);
            $em->flush();
        } catch (\Throwable $e) {
            $this->logger->error('Unexpected error in deleteGenreAction: '.$e->getMessage(), ['exception' => $e]);

            return $this->apiServerError('An unexpected error occurred', Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return $this->apiResponseFactory->noContent();
    }
}
