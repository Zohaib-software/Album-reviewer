<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\UserRepository;
use App\Service\Api\ApiResponseFactory;
use OpenApi\Attributes as OA;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\RateLimiter;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * JSON entry point for OAuth2 token requests. The body is parsed and forwarded as POST parameters to the
 * FOS OAuth token endpoint via an in-process HttpKernel sub-request (not an HTTP client loopback).
 *
 * A real HTTP call to the same host would deadlock single-worker servers (e.g. symfony server / PHP built-in)
 * because the worker handling /api/v1/auth/token cannot accept /oauth/v2/token until the first request finishes.
 *
 * Client id and secret are taken from application config; username/password appear in the body for the password grant.
 * Token persistence and validation is handled by FOSOAuthServerBundle, not this class.
 *
 * Successful token responses use HTTP 200 and the standard OAuth2 JSON body (RFC 6749): not wrapped in
 * {code,status,data}. Validation and proxy errors from this controller use the Fredrich JSON envelope instead.
 *
 * Note: HTTP 503 when the auth backend is unreachable extends beyond the Fredrich PDF's short status list (accepted).
 */
#[Route('/api/v1/auth')]
final class AuthTokenController extends AbstractController
{
    public function __construct(
        private readonly string $oauthClientId,
        private readonly string $oauthClientSecret,
        private readonly LoggerInterface $logger,
        private readonly ApiResponseFactory $apiResponseFactory,
        private readonly HttpKernelInterface $httpKernel,
        private readonly UserRepository $userRepository,
    ) {
    }

    #[OA\Post(
        path: '/api/v1/auth/token',
        summary: 'OAuth2 token (password or refresh)',
        description: 'Issues access tokens via FOS OAuth Server. Successful responses follow RFC 6749 (not the Fredrich envelope). Validation errors from this proxy use the Fredrich envelope.',
        tags: ['Authentication'],
        security: [],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(
                        property: 'grant_type',
                        type: 'string',
                        enum: ['password', 'refresh_token'],
                        default: 'password',
                        description: 'Password grant (default) or refresh_token grant',
                    ),
                    new OA\Property(property: 'username', type: 'string', description: 'Required for password grant: account username (not email)'),
                    new OA\Property(property: 'password', type: 'string', description: 'Required for password grant'),
                    new OA\Property(property: 'refresh_token', type: 'string', description: 'Required for refresh_token grant'),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 406, description: 'Not acceptable (application/json required)', content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'NotAcceptable', value: ['code' => 406, 'status' => 'error', 'message' => 'Not acceptable. This API only supports application/json.', 'data' => 'NotAcceptableHttpException'])])),
            new OA\Response(
                response: 200,
                description: 'OAuth2 token payload (RFC 6749 JSON, not Fredrich-wrapped)',
                content: new OA\JsonContent(ref: '#/components/schemas/TokenResponse'),
            ),
            new OA\Response(
                response: 400,
                description: 'Invalid JSON or grant parameters (Fredrich envelope)',
                content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'BadRequest', value: ['code' => 400, 'status' => 'error', 'message' => 'Unsupported grant_type', 'data' => 'unsupported_grant_type'])]),
            ),
            new OA\Response(
                response: 401,
                description: 'Invalid credentials — returned by the OAuth2 server. Note: this response follows RFC 6749 format, not the standard API envelope.',
                content: new OA\JsonContent(
                    example: [
                        'error' => 'invalid_grant',
                        'error_description' => 'Invalid username and password combination',
                    ],
                ),
            ),
            new OA\Response(
                response: 429,
                description: 'Rate limit exceeded (Fredrich envelope)',
                content: new OA\JsonContent(ref: '#/components/schemas/FredrichError', examples: [new OA\Examples(summary: 'Error response example', example: 'TooManyRequests', value: ['code' => 429, 'status' => 'error', 'message' => 'Too many requests. Please slow down.', 'data' => 'TooManyRequestsHttpException'])]),
            ),
            new OA\Response(
                response: 500,
                description: 'Invalid upstream auth response (Fredrich fail envelope)',
                content: new OA\JsonContent(ref: '#/components/schemas/FredrichFail', examples: [new OA\Examples(summary: 'Error response example', example: 'ServerError', value: ['code' => 500, 'status' => 'fail', 'message' => 'An error occurred.', 'data' => 'RuntimeException'])]),
            ),
            new OA\Response(
                response: 503,
                description: 'Authentication service unavailable (Fredrich fail envelope)',
                content: new OA\JsonContent(ref: '#/components/schemas/FredrichFail', examples: [new OA\Examples(summary: 'Error response example', example: 'ServiceUnavailable', value: ['code' => 503, 'status' => 'fail', 'message' => 'Authentication service unavailable', 'data' => 'service_unavailable'])]),
            ),
        ],
    )]
    #[Route('/token', name: 'api_v1_auth_token', methods: ['POST'])]
    #[RateLimiter(name: 'api_token')]
    public function token(Request $request): JsonResponse
    {
        $decoded = json_decode($request->getContent(), true);
        $data = \is_array($decoded) ? $decoded : $request->request->all();

        $grantType = isset($data['grant_type']) && '' !== trim((string) $data['grant_type'])
            ? trim((string) $data['grant_type'])
            : 'password';

        $formParams = [
            'client_id' => $this->oauthClientId,
            'client_secret' => $this->oauthClientSecret,
        ];

        if ('password' === $grantType) {
            $username = isset($data['username']) ? trim((string) $data['username']) : '';
            $password = isset($data['password']) ? (string) $data['password'] : '';

            if ('' === $username || '' === $password) {
                return $this->apiResponseFactory->error(
                    'username and password are required',
                    'invalid_request',
                    JsonResponse::HTTP_BAD_REQUEST,
                );
            }

            $formParams['grant_type'] = 'password';
            $formParams['username'] = $username;
            $formParams['password'] = $password;
        } elseif ('refresh_token' === $grantType) {
            $refreshToken = isset($data['refresh_token']) ? trim((string) $data['refresh_token']) : '';
            if ('' === $refreshToken) {
                return $this->apiResponseFactory->error(
                    'refresh_token is required',
                    'invalid_request',
                    JsonResponse::HTTP_BAD_REQUEST,
                );
            }

            $formParams['grant_type'] = 'refresh_token';
            $formParams['refresh_token'] = $refreshToken;
        } else {
            return $this->apiResponseFactory->error(
                'Unsupported grant_type',
                'unsupported_grant_type',
                JsonResponse::HTTP_BAD_REQUEST,
            );
        }

        $tokenPath = $this->generateUrl('fos_oauth_server_token', [], UrlGeneratorInterface::ABSOLUTE_PATH);
        $server = array_replace($request->server->all(), [
            'REQUEST_URI' => $tokenPath,
            'REQUEST_METHOD' => 'POST',
            'QUERY_STRING' => '',
        ]);
        unset($server['CONTENT_LENGTH'], $server['HTTP_CONTENT_LENGTH']);

        // Fresh attributes so the router matches the token route; a plain duplicate would keep the parent API route.
        $subRequest = $request->duplicate(null, $formParams, [], null, null, $server);

        try {
            $response = $this->httpKernel->handle($subRequest, HttpKernelInterface::SUB_REQUEST);
        } catch (\Throwable $e) {
            $this->logger->error('Unexpected error in AuthTokenController::token: '.$e->getMessage(), ['exception' => $e]);

            return $this->apiResponseFactory->fail(
                'Authentication service unavailable',
                'service_unavailable',
                JsonResponse::HTTP_SERVICE_UNAVAILABLE,
            );
        }

        $body = $response->getContent();
        $payload = json_decode($body, true);

        if (!\is_array($payload)) {
            return $this->apiResponseFactory->fail(
                'Invalid response from auth server',
                'invalid_upstream',
                JsonResponse::HTTP_INTERNAL_SERVER_ERROR,
            );
        }

        // OAuth2 token response intentionally not wrapped per RFC 6749.
        // The token payload format is mandated by the OAuth2 specification and must not be modified.
        return new JsonResponse($payload, $response->getStatusCode());
    }
}
