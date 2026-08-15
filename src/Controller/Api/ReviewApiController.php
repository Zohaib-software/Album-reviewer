<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Review;
use App\Entity\User;
use App\Form\ReviewApiType;
use App\Repository\AlbumRepository;
use App\Repository\ReviewRepository;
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

/**
 * JSON review resources under /api/v1 (top-level and nested under albums/tracks).
 *
 * The `api` firewall (FOS OAuth) applies here: GET is allowed without a user; POST, PUT, and
 * DELETE require a valid OAuth2 bearer token (see `config/packages/security.yaml`).
 *
 * Paginated collections set `Content-Range` and `Link` (RFC 7233 / 8288) as well as a
 * `pagination` object in the JSON body.
 *
 * Review JSON uses a fixed array shape from mapReviewCollectionItem().
 */
class ReviewApiController extends AbstractFOSRestController
{
    use ApiCommonTrait;
    use ReviewApiTrait;

    public function __construct(
        private readonly AlbumRepository $albumRepository,
        private readonly TrackRepository $trackRepository,
        private readonly LoggerInterface $logger,
        private readonly ApiResponseFactory $apiResponseFactory,
        private readonly AuthorizationService $authorizationService,
    ) {
    }

    /**
     * Paginated global review feed; `page` and `limit` are validated query strings (defaults 1 and 10; limit clamped to 50).
     * Public GET with collection pagination headers and cache semantics.
     */
    #[OA\Get(
        path: '/api/v1/reviews',
        summary: 'List reviews',
        tags: ['Reviews'],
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
                description: 'Paginated reviews (Fredrich envelope; Content-Range and Link headers)',
                content: new OA\JsonContent(ref: '#/components/schemas/ReviewListResponse'),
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
            new OA\Response(response: 429, description: 'Rate limit exceeded', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'TooManyRequests', value: ['code' => 429, 'status' => 'error', 'message' => 'Too many requests. Please slow down.', 'data' => 'TooManyRequestsHttpException'])])),
            new OA\Response(response: 500, description: 'Unexpected server error', content: new OA\JsonContent(ref: '#/components/schemas/FredrichFail', examples: [new OA\Examples(summary: 'Error response example', example: 'ServerError', value: ['code' => 500, 'status' => 'fail', 'message' => 'An error occurred.', 'data' => 'RuntimeException'])])),
        ],
    )]
    #[Rest\Get('/api/v1/reviews', name: 'reviews_list')]
    #[RateLimiter(name: 'api_review_read')]
    public function listAction(ReviewRepository $reviewRepository, Request $request): Response
    {
        try {
            ['page' => $page, 'limit' => $limit] = $this->parsePaginationParams($request);
        } catch (\InvalidArgumentException $e) {
            return $this->apiClientError($e->getMessage(), Response::HTTP_BAD_REQUEST, 'validation_error');
        }

        $offset = ($page - 1) * $limit;

        $reviews = $reviewRepository->findBy([], ['id' => 'DESC'], $limit, $offset);

        $total = $reviewRepository->count([]);

        $data = array_map(fn (Review $review) => $this->mapReviewCollectionItem($review), $reviews);

        $response = $this->apiResponseFactory->success([
            'data' => $data,
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'pages' => (int) ceil($total / $limit),
            ],
        ], Response::HTTP_OK);
        $this->applyPaginatedListHeaders($response, 'reviews', $offset, $limit, $total, $page, 'reviews_list', []);
        $this->applyApiCollectionGetCache($response, $request);

        return $response;
    }

    /**
     * Returns one review using the stable projection (`mapReviewCollectionItem`); public GET with resource cache headers.
     */
    #[OA\Get(
        path: '/api/v1/reviews/{id}',
        summary: 'Get review by ID',
        tags: ['Reviews'],
        security: [],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Review identifier', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 304, description: 'Not Modified'),
            new OA\Response(response: 406, description: 'Not acceptable (application/json required)', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'NotAcceptable', value: ['code' => 406, 'status' => 'error', 'message' => 'Not acceptable. This API only supports application/json.', 'data' => 'NotAcceptableHttpException'])])),
            new OA\Response(
                response: 200,
                description: 'Review resource',
                content: new OA\JsonContent(ref: '#/components/schemas/ReviewSingleResponse'),
            ),
            new OA\Response(response: 404, description: 'Review not found', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'ReviewNotFound', value: ['code' => 404, 'status' => 'error', 'message' => 'Review not found', 'data' => 'not_found'])])),
            new OA\Response(response: 429, description: 'Rate limit exceeded', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'TooManyRequests', value: ['code' => 429, 'status' => 'error', 'message' => 'Too many requests. Please slow down.', 'data' => 'TooManyRequestsHttpException'])])),
            new OA\Response(response: 500, description: 'Unexpected server error', content: new OA\JsonContent(ref: '#/components/schemas/FredrichFail', examples: [new OA\Examples(summary: 'Error response example', example: 'ServerError', value: ['code' => 500, 'status' => 'fail', 'message' => 'An error occurred.', 'data' => 'RuntimeException'])])),
        ],
    )]
    #[Rest\Get('/api/v1/reviews/{id}', name: 'api_review_show', requirements: ['id' => '\d+'])]
    #[RateLimiter(name: 'api_review_read')]
    public function showAction(ReviewRepository $reviewRepository, Request $request, int $id): Response
    {
        $review = $reviewRepository->find($id);

        if (!$review) {
            return $this->apiClientError('Review not found', Response::HTTP_NOT_FOUND);
        }

        $response = $this->apiResponseFactory->success($this->mapReviewCollectionItem($review), Response::HTTP_OK);
        $this->applyApiResourceGetCache($response, $request, $review->getCreatedAt(), 15);

        return $response;
    }

    /**
     * Deletes a review; requires OAuth and must be the review author. Returns `204` with an empty body on success.
     */
    #[OA\Delete(
        path: '/api/v1/reviews/{id}',
        summary: 'Delete review',
        tags: ['Reviews'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Review identifier', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 406, description: 'Not acceptable (application/json required)', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'NotAcceptable', value: ['code' => 406, 'status' => 'error', 'message' => 'Not acceptable. This API only supports application/json.', 'data' => 'NotAcceptableHttpException'])])),
            new OA\Response(response: 204, description: 'Deleted (no response body)'),
            new OA\Response(response: 401, description: 'Not authenticated', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'Unauthorised', value: ['code' => 401, 'status' => 'error', 'message' => 'Unauthorised', 'data' => 'Unauthorised'])])),
            new OA\Response(response: 403, description: 'Forbidden', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'Forbidden', value: ['code' => 403, 'status' => 'error', 'message' => 'Forbidden', 'data' => 'Forbidden'])])),
            new OA\Response(response: 404, description: 'Review not found', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'ReviewNotFound', value: ['code' => 404, 'status' => 'error', 'message' => 'Review not found', 'data' => 'not_found'])])),
            new OA\Response(response: 429, description: 'Rate limit exceeded', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'TooManyRequests', value: ['code' => 429, 'status' => 'error', 'message' => 'Too many requests. Please slow down.', 'data' => 'TooManyRequestsHttpException'])])),
            new OA\Response(response: 500, description: 'Unexpected server error', content: new OA\JsonContent(ref: '#/components/schemas/FredrichFail', examples: [new OA\Examples(summary: 'Error response example', example: 'ServerError', value: ['code' => 500, 'status' => 'fail', 'message' => 'An error occurred.', 'data' => 'RuntimeException'])])),
        ],
    )]
    #[Rest\Delete('/api/v1/reviews/{id}', name: 'api_reviews_delete', requirements: ['id' => '\d+'])]
    #[RateLimiter(name: 'api_review_write')]
    public function deleteAction(
        int $id,
        EntityManagerInterface $em,
        ReviewRepository $reviewRepository,
    ): Response {
        $review = $reviewRepository->find($id);
        if (!$review) {
            return $this->apiClientError('Review not found', Response::HTTP_NOT_FOUND);
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->apiClientError('Unauthorised', Response::HTTP_UNAUTHORIZED);
        }

        if (!$this->authorizationService->canEditReview($review)) {
            return $this->apiClientError('Forbidden', Response::HTTP_FORBIDDEN);
        }

        $em->remove($review);
        try {
            $em->flush();
        } catch (\Throwable $e) {
            $this->logger->error('Unexpected error in deleteAction: '.$e->getMessage(), ['exception' => $e]);

            return $this->apiServerError('An unexpected error occurred', Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return $this->apiResponseFactory->noContent();
    }

    /** Lists reviews for one album. */
    #[OA\Get(
        path: '/api/v1/albums/{id}/reviews',
        summary: 'List reviews for album',
        tags: ['Reviews'],
        security: [],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Album identifier', schema: new OA\Schema(type: 'integer')),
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
                description: 'Paginated reviews for album',
                content: new OA\JsonContent(ref: '#/components/schemas/ReviewListResponse'),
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
            new OA\Response(response: 404, description: 'Album not found', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'AlbumNotFound', value: ['code' => 404, 'status' => 'error', 'message' => 'Album not found', 'data' => 'not_found'])])),
            new OA\Response(response: 429, description: 'Rate limit exceeded', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'TooManyRequests', value: ['code' => 429, 'status' => 'error', 'message' => 'Too many requests. Please slow down.', 'data' => 'TooManyRequestsHttpException'])])),
            new OA\Response(response: 500, description: 'Unexpected server error', content: new OA\JsonContent(ref: '#/components/schemas/FredrichFail', examples: [new OA\Examples(summary: 'Error response example', example: 'ServerError', value: ['code' => 500, 'status' => 'fail', 'message' => 'An error occurred.', 'data' => 'RuntimeException'])])),
        ],
    )]
    #[Rest\Get('/api/v1/albums/{id}/reviews', name: 'api_album_reviews_list', requirements: ['id' => '\d+'])]
    #[RateLimiter(name: 'api_review_read')]
    public function listByAlbumAction(
        AlbumRepository $albumRepository,
        ReviewRepository $reviewRepository,
        Request $request,
        int $id,
    ): Response {
        $album = $albumRepository->find($id);

        if (!$album) {
            return $this->apiClientError('Album not found', Response::HTTP_NOT_FOUND);
        }

        try {
            ['page' => $page, 'limit' => $limit] = $this->parsePaginationParams($request);
        } catch (\InvalidArgumentException $e) {
            return $this->apiClientError($e->getMessage(), Response::HTTP_BAD_REQUEST, 'validation_error');
        }

        $offset = ($page - 1) * $limit;

        $reviews = $reviewRepository->findBy(['album' => $album], ['id' => 'DESC'], $limit, $offset);
        $total = $reviewRepository->count(['album' => $album]);

        $data = array_map(fn (Review $review) => $this->mapReviewCollectionItem($review), $reviews);

        $response = $this->apiResponseFactory->success([
            'data' => $data,
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'pages' => (int) ceil($total / $limit),
            ],
        ], Response::HTTP_OK);
        $this->applyPaginatedListHeaders($response, 'reviews', $offset, $limit, $total, $page, 'api_album_reviews_list', ['id' => $id]);
        $this->applyApiCollectionGetCache($response, $request);

        return $response;
    }

    /**
     * Canonical create for an album review; body is `rating` and `reviewText` only. Requires OAuth; one review per user per album (`409` on duplicate).
     */
    #[OA\Post(
        path: '/api/v1/albums/{id}/reviews',
        summary: 'Create album review',
        tags: ['Reviews'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Album identifier', schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['rating', 'reviewText'],
                properties: [
                    new OA\Property(property: 'rating', type: 'integer', minimum: 1, maximum: 5, description: 'Star rating 1–5 (stored as float server-side)'),
                    new OA\Property(property: 'reviewText', type: 'string'),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 406, description: 'Not acceptable (application/json required)', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'NotAcceptable', value: ['code' => 406, 'status' => 'error', 'message' => 'Not acceptable. This API only supports application/json.', 'data' => 'NotAcceptableHttpException'])])),
            new OA\Response(
                response: 201,
                description: 'Created (Fredrich envelope + Location header)',
                content: new OA\JsonContent(ref: '#/components/schemas/CreatedReviewResponse'),
            ),
            new OA\Response(response: 400, description: 'Invalid JSON or validation error', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'BadRequest', value: ['code' => 400, 'status' => 'error', 'message' => 'Invalid JSON', 'data' => 'invalid_request'])])),
            new OA\Response(response: 401, description: 'Not authenticated', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'Unauthorised', value: ['code' => 401, 'status' => 'error', 'message' => 'Unauthorised', 'data' => 'Unauthorised'])])),
            new OA\Response(response: 404, description: 'Album not found', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'AlbumNotFound', value: ['code' => 404, 'status' => 'error', 'message' => 'Album not found', 'data' => 'not_found'])])),
            new OA\Response(response: 409, description: 'User already reviewed this album', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'Conflict', value: ['code' => 409, 'status' => 'error', 'message' => 'You have already reviewed this album.', 'data' => 'conflict'])])),
            new OA\Response(response: 429, description: 'Rate limit exceeded', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'TooManyRequests', value: ['code' => 429, 'status' => 'error', 'message' => 'Too many requests. Please slow down.', 'data' => 'TooManyRequestsHttpException'])])),
            new OA\Response(response: 500, description: 'Unexpected server error', content: new OA\JsonContent(ref: '#/components/schemas/FredrichFail', examples: [new OA\Examples(summary: 'Error response example', example: 'ServerError', value: ['code' => 500, 'status' => 'fail', 'message' => 'An error occurred.', 'data' => 'RuntimeException'])])),
        ],
    )]
    #[Rest\Post('/api/v1/albums/{id}/reviews', name: 'api_album_reviews_create', requirements: ['id' => '\d+'])]
    #[RateLimiter(name: 'api_review_write')]
    public function createAlbumReview(
        int $id,
        Request $request,
        EntityManagerInterface $em,
        AlbumRepository $albumRepository,
        ReviewRepository $reviewRepository,
    ): Response {
        $album = $albumRepository->find($id);
        if (!$album) {
            return $this->apiClientError('Album not found', Response::HTTP_NOT_FOUND);
        }

        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return $this->apiClientError('Invalid JSON', Response::HTTP_BAD_REQUEST);
        }

        try {
            $user = $this->getUser();
            if (!$user instanceof User) {
                return $this->apiClientError('Unauthorised', Response::HTTP_UNAUTHORIZED);
            }

            $existing = $reviewRepository->findOneBy(['user' => $user, 'album' => $album]);
            if (null !== $existing) {
                return $this->apiClientError(
                    'You have already reviewed this album.',
                    Response::HTTP_CONFLICT,
                    'conflict',
                );
            }

            $review = new Review();
            $review->setUser($user);
            $review->setAlbum($album);

            $form = $this->createForm(ReviewApiType::class, $review);
            $form->submit([
                'rating' => $data['rating'] ?? null,
                'reviewText' => $data['reviewText'] ?? null,
            ]);

            if (!$form->isValid()) {
                $firstError = null;
                foreach ($form->getErrors(true) as $error) {
                    $firstError = $error->getMessage();
                    break;
                }

                return $this->apiClientError($firstError ?: 'Invalid input', Response::HTTP_BAD_REQUEST, 'validation_error');
            }

            $review->setCreatedAt(new \DateTimeImmutable());

            $em->persist($review);
            $em->flush();
        } catch (\InvalidArgumentException $e) {
            return $this->apiClientError($e->getMessage(), Response::HTTP_BAD_REQUEST);
        } catch (\RuntimeException $e) {
            return $this->apiClientError($e->getMessage(), Response::HTTP_BAD_REQUEST);
        } catch (\Throwable $e) {
            $this->logger->error('Unexpected error in createAlbumReview: '.$e->getMessage(), ['exception' => $e]);

            return $this->apiServerError('An unexpected error occurred', Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return $this->apiResponseFactory->created(
            $this->mapReviewCollectionItem($review),
            $this->generateUrl('api_review_show', ['id' => $review->getId()]),
        );
    }

    /**
     * Updates review text/rating for a review that belongs to the album in the path; owner-only OAuth. Returns `204` with no body on success.
     */
    #[OA\Put(
        path: '/api/v1/albums/{albumId}/reviews/{id}',
        summary: 'Update album review',
        description: 'Returns **204 No Content** on success (no response body).',
        tags: ['Reviews'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'albumId', in: 'path', required: true, description: 'Album identifier', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Review identifier', schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['rating', 'reviewText'],
                properties: [
                    new OA\Property(property: 'rating', type: 'number', format: 'float', minimum: 1, maximum: 5),
                    new OA\Property(property: 'reviewText', type: 'string'),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 406, description: 'Not acceptable (application/json required)', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'NotAcceptable', value: ['code' => 406, 'status' => 'error', 'message' => 'Not acceptable. This API only supports application/json.', 'data' => 'NotAcceptableHttpException'])])),
            new OA\Response(response: 204, description: 'Updated (no response body)'),
            new OA\Response(response: 400, description: 'Invalid JSON or validation error', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'BadRequest', value: ['code' => 400, 'status' => 'error', 'message' => 'Invalid JSON', 'data' => 'invalid_request'])])),
            new OA\Response(response: 401, description: 'Not authenticated', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'Unauthorised', value: ['code' => 401, 'status' => 'error', 'message' => 'Unauthorised', 'data' => 'Unauthorised'])])),
            new OA\Response(response: 403, description: 'Forbidden', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'Forbidden', value: ['code' => 403, 'status' => 'error', 'message' => 'Forbidden', 'data' => 'Forbidden'])])),
            new OA\Response(response: 404, description: 'Album or review not found', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'AlbumNotFound', value: ['code' => 404, 'status' => 'error', 'message' => 'Album not found', 'data' => 'not_found'])])),
            new OA\Response(response: 429, description: 'Rate limit exceeded', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'TooManyRequests', value: ['code' => 429, 'status' => 'error', 'message' => 'Too many requests. Please slow down.', 'data' => 'TooManyRequestsHttpException'])])),
            new OA\Response(response: 500, description: 'Unexpected server error', content: new OA\JsonContent(ref: '#/components/schemas/FredrichFail', examples: [new OA\Examples(summary: 'Error response example', example: 'ServerError', value: ['code' => 500, 'status' => 'fail', 'message' => 'An error occurred.', 'data' => 'RuntimeException'])])),
        ],
    )]
    #[Rest\Put('/api/v1/albums/{albumId}/reviews/{id}', name: 'api_album_reviews_update', requirements: ['albumId' => '\d+', 'id' => '\d+'])]
    #[RateLimiter(name: 'api_review_write')]
    public function updateAlbumReviewAction(
        int $albumId,
        int $id,
        Request $request,
        EntityManagerInterface $em,
        ReviewRepository $reviewRepository,
    ): Response {
        $album = $this->albumRepository->find($albumId);
        if (null === $album) {
            return $this->apiClientError('Album not found', Response::HTTP_NOT_FOUND);
        }

        $review = $reviewRepository->find($id);
        if (null === $review || $review->getAlbum()?->getId() !== $album->getId()) {
            return $this->apiClientError('Review not found', Response::HTTP_NOT_FOUND);
        }

        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return $this->apiClientError('Invalid JSON', Response::HTTP_BAD_REQUEST);
        }

        try {
            $user = $this->getUser();
            if (!$user instanceof User) {
                return $this->apiClientError('Unauthorised', Response::HTTP_UNAUTHORIZED);
            }

            if (!$this->authorizationService->canEditReview($review)) {
                return $this->apiClientError('Forbidden', Response::HTTP_FORBIDDEN);
            }

            $errorResponse = $this->applyReviewContentUpdateFromApiPayload($review, $data, $em);
            if (null !== $errorResponse) {
                return $errorResponse;
            }
        } catch (\InvalidArgumentException $e) {
            return $this->apiClientError($e->getMessage(), Response::HTTP_BAD_REQUEST);
        } catch (\RuntimeException $e) {
            return $this->apiClientError($e->getMessage(), Response::HTTP_BAD_REQUEST);
        } catch (\Throwable $e) {
            $this->logger->error('Unexpected error in updateAlbumReviewAction: '.$e->getMessage(), ['exception' => $e]);

            return $this->apiServerError('An unexpected error occurred', Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return $this->apiResponseFactory->noContent();
    }

    /** Lists reviews for one track. */
    #[OA\Get(
        path: '/api/v1/tracks/{id}/reviews',
        summary: 'List reviews for track',
        tags: ['Reviews'],
        security: [],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Track identifier', schema: new OA\Schema(type: 'integer')),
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
                description: 'Paginated reviews for track',
                content: new OA\JsonContent(ref: '#/components/schemas/ReviewListResponse'),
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
            new OA\Response(response: 404, description: 'Track not found', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'TrackNotFound', value: ['code' => 404, 'status' => 'error', 'message' => 'Track not found', 'data' => 'not_found'])])),
            new OA\Response(response: 429, description: 'Rate limit exceeded', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'TooManyRequests', value: ['code' => 429, 'status' => 'error', 'message' => 'Too many requests. Please slow down.', 'data' => 'TooManyRequestsHttpException'])])),
            new OA\Response(response: 500, description: 'Unexpected server error', content: new OA\JsonContent(ref: '#/components/schemas/FredrichFail', examples: [new OA\Examples(summary: 'Error response example', example: 'ServerError', value: ['code' => 500, 'status' => 'fail', 'message' => 'An error occurred.', 'data' => 'RuntimeException'])])),
        ],
    )]
    #[Rest\Get('/api/v1/tracks/{id}/reviews', name: 'api_track_reviews_list', requirements: ['id' => '\d+'])]
    #[RateLimiter(name: 'api_review_read')]
    public function listByTrackAction(
        TrackRepository $trackRepository,
        ReviewRepository $reviewRepository,
        Request $request,
        int $id,
    ): Response {
        $track = $trackRepository->find($id);

        if (!$track) {
            return $this->apiClientError('Track not found', Response::HTTP_NOT_FOUND);
        }

        try {
            ['page' => $page, 'limit' => $limit] = $this->parsePaginationParams($request);
        } catch (\InvalidArgumentException $e) {
            return $this->apiClientError($e->getMessage(), Response::HTTP_BAD_REQUEST, 'validation_error');
        }

        $offset = ($page - 1) * $limit;

        $reviews = $reviewRepository->findBy(['track' => $track], ['id' => 'DESC'], $limit, $offset);
        $total = $reviewRepository->count(['track' => $track]);

        $data = array_map(fn (Review $review) => $this->mapReviewCollectionItem($review), $reviews);

        $response = $this->apiResponseFactory->success([
            'data' => $data,
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'pages' => (int) ceil($total / $limit),
            ],
        ], Response::HTTP_OK);
        $this->applyPaginatedListHeaders($response, 'reviews', $offset, $limit, $total, $page, 'api_track_reviews_list', ['id' => $id]);
        $this->applyApiCollectionGetCache($response, $request);

        return $response;
    }

    /**
     * Canonical create for a track review; body is `rating` and `reviewText` only. Requires OAuth; one review per user per track (`409` on duplicate).
     */
    #[OA\Post(
        path: '/api/v1/tracks/{id}/reviews',
        summary: 'Create track review',
        tags: ['Reviews'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Track identifier', schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['rating', 'reviewText'],
                properties: [
                    new OA\Property(property: 'rating', type: 'integer', minimum: 1, maximum: 5, description: 'Star rating 1–5 (stored as float server-side)'),
                    new OA\Property(property: 'reviewText', type: 'string'),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 406, description: 'Not acceptable (application/json required)', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'NotAcceptable', value: ['code' => 406, 'status' => 'error', 'message' => 'Not acceptable. This API only supports application/json.', 'data' => 'NotAcceptableHttpException'])])),
            new OA\Response(
                response: 201,
                description: 'Created (Fredrich envelope + Location header)',
                content: new OA\JsonContent(ref: '#/components/schemas/CreatedReviewResponse'),
            ),
            new OA\Response(response: 400, description: 'Invalid JSON or validation error', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'BadRequest', value: ['code' => 400, 'status' => 'error', 'message' => 'Invalid JSON', 'data' => 'invalid_request'])])),
            new OA\Response(response: 401, description: 'Not authenticated', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'Unauthorised', value: ['code' => 401, 'status' => 'error', 'message' => 'Unauthorised', 'data' => 'Unauthorised'])])),
            new OA\Response(response: 404, description: 'Track not found', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'TrackNotFound', value: ['code' => 404, 'status' => 'error', 'message' => 'Track not found', 'data' => 'not_found'])])),
            new OA\Response(response: 409, description: 'User already reviewed this track', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'Conflict', value: ['code' => 409, 'status' => 'error', 'message' => 'You have already reviewed this track.', 'data' => 'conflict'])])),
            new OA\Response(response: 429, description: 'Rate limit exceeded', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'TooManyRequests', value: ['code' => 429, 'status' => 'error', 'message' => 'Too many requests. Please slow down.', 'data' => 'TooManyRequestsHttpException'])])),
            new OA\Response(response: 500, description: 'Unexpected server error', content: new OA\JsonContent(ref: '#/components/schemas/FredrichFail', examples: [new OA\Examples(summary: 'Error response example', example: 'ServerError', value: ['code' => 500, 'status' => 'fail', 'message' => 'An error occurred.', 'data' => 'RuntimeException'])])),
        ],
    )]
    #[Rest\Post('/api/v1/tracks/{id}/reviews', name: 'api_track_reviews_create', requirements: ['id' => '\d+'])]
    #[RateLimiter(name: 'api_review_write')]
    public function createTrackReview(
        int $id,
        Request $request,
        EntityManagerInterface $em,
        TrackRepository $trackRepository,
        ReviewRepository $reviewRepository,
    ): Response {
        $track = $trackRepository->find($id);
        if (!$track) {
            return $this->apiClientError('Track not found', Response::HTTP_NOT_FOUND);
        }

        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return $this->apiClientError('Invalid JSON', Response::HTTP_BAD_REQUEST);
        }

        try {
            $user = $this->getUser();
            if (!$user instanceof User) {
                return $this->apiClientError('Unauthorised', Response::HTTP_UNAUTHORIZED);
            }

            $existing = $reviewRepository->findOneBy(['user' => $user, 'track' => $track]);
            if (null !== $existing) {
                return $this->apiClientError(
                    'You have already reviewed this track.',
                    Response::HTTP_CONFLICT,
                    'conflict',
                );
            }

            $review = new Review();
            $review->setUser($user);
            $review->setTrack($track);

            $form = $this->createForm(ReviewApiType::class, $review);
            $form->submit([
                'rating' => $data['rating'] ?? null,
                'reviewText' => $data['reviewText'] ?? null,
            ]);

            if (!$form->isValid()) {
                $firstError = null;
                foreach ($form->getErrors(true) as $error) {
                    $firstError = $error->getMessage();
                    break;
                }

                return $this->apiClientError($firstError ?: 'Invalid input', Response::HTTP_BAD_REQUEST, 'validation_error');
            }

            $review->setCreatedAt(new \DateTimeImmutable());

            $em->persist($review);
            $em->flush();
        } catch (\InvalidArgumentException $e) {
            return $this->apiClientError($e->getMessage(), Response::HTTP_BAD_REQUEST);
        } catch (\RuntimeException $e) {
            return $this->apiClientError($e->getMessage(), Response::HTTP_BAD_REQUEST);
        } catch (\Throwable $e) {
            $this->logger->error('Unexpected error in createTrackReview: '.$e->getMessage(), ['exception' => $e]);

            return $this->apiServerError('An unexpected error occurred', Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return $this->apiResponseFactory->created(
            $this->mapReviewCollectionItem($review),
            $this->generateUrl('api_review_show', ['id' => $review->getId()]),
        );
    }

    /**
     * Updates review text/rating for a review that belongs to the track in the path; owner-only OAuth. Returns `204` with no body on success.
     */
    #[OA\Put(
        path: '/api/v1/tracks/{trackId}/reviews/{id}',
        summary: 'Update track review',
        description: 'Returns **204 No Content** on success (no response body).',
        tags: ['Reviews'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'trackId', in: 'path', required: true, description: 'Track identifier', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Review identifier', schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['rating', 'reviewText'],
                properties: [
                    new OA\Property(property: 'rating', type: 'number', format: 'float', minimum: 1, maximum: 5),
                    new OA\Property(property: 'reviewText', type: 'string'),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 406, description: 'Not acceptable (application/json required)', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'NotAcceptable', value: ['code' => 406, 'status' => 'error', 'message' => 'Not acceptable. This API only supports application/json.', 'data' => 'NotAcceptableHttpException'])])),
            new OA\Response(response: 204, description: 'Updated (no response body)'),
            new OA\Response(response: 400, description: 'Invalid JSON or validation error', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'BadRequest', value: ['code' => 400, 'status' => 'error', 'message' => 'Invalid JSON', 'data' => 'invalid_request'])])),
            new OA\Response(response: 401, description: 'Not authenticated', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'Unauthorised', value: ['code' => 401, 'status' => 'error', 'message' => 'Unauthorised', 'data' => 'Unauthorised'])])),
            new OA\Response(response: 403, description: 'Forbidden', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'Forbidden', value: ['code' => 403, 'status' => 'error', 'message' => 'Forbidden', 'data' => 'Forbidden'])])),
            new OA\Response(response: 404, description: 'Track or review not found', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'TrackNotFound', value: ['code' => 404, 'status' => 'error', 'message' => 'Track not found', 'data' => 'not_found'])])),
            new OA\Response(response: 429, description: 'Rate limit exceeded', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'TooManyRequests', value: ['code' => 429, 'status' => 'error', 'message' => 'Too many requests. Please slow down.', 'data' => 'TooManyRequestsHttpException'])])),
            new OA\Response(response: 500, description: 'Unexpected server error', content: new OA\JsonContent(ref: '#/components/schemas/FredrichFail', examples: [new OA\Examples(summary: 'Error response example', example: 'ServerError', value: ['code' => 500, 'status' => 'fail', 'message' => 'An error occurred.', 'data' => 'RuntimeException'])])),
        ],
    )]
    #[Rest\Put('/api/v1/tracks/{trackId}/reviews/{id}', name: 'api_track_reviews_update', requirements: ['trackId' => '\d+', 'id' => '\d+'])]
    #[RateLimiter(name: 'api_review_write')]
    public function updateTrackReviewAction(
        int $trackId,
        int $id,
        Request $request,
        EntityManagerInterface $em,
        ReviewRepository $reviewRepository,
    ): Response {
        $track = $this->trackRepository->find($trackId);
        if (null === $track) {
            return $this->apiClientError('Track not found', Response::HTTP_NOT_FOUND);
        }

        $review = $reviewRepository->find($id);
        if (null === $review || $review->getTrack()?->getId() !== $track->getId()) {
            return $this->apiClientError('Review not found', Response::HTTP_NOT_FOUND);
        }

        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return $this->apiClientError('Invalid JSON', Response::HTTP_BAD_REQUEST);
        }

        try {
            $user = $this->getUser();
            if (!$user instanceof User) {
                return $this->apiClientError('Unauthorised', Response::HTTP_UNAUTHORIZED);
            }

            if (!$this->authorizationService->canEditReview($review)) {
                return $this->apiClientError('Forbidden', Response::HTTP_FORBIDDEN);
            }

            $errorResponse = $this->applyReviewContentUpdateFromApiPayload($review, $data, $em);
            if (null !== $errorResponse) {
                return $errorResponse;
            }
        } catch (\InvalidArgumentException $e) {
            return $this->apiClientError($e->getMessage(), Response::HTTP_BAD_REQUEST);
        } catch (\RuntimeException $e) {
            return $this->apiClientError($e->getMessage(), Response::HTTP_BAD_REQUEST);
        } catch (\Throwable $e) {
            $this->logger->error('Unexpected error in updateTrackReviewAction: '.$e->getMessage(), ['exception' => $e]);

            return $this->apiServerError('An unexpected error occurred', Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return $this->apiResponseFactory->noContent();
    }
}
