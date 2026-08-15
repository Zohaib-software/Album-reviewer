<?php

declare(strict_types=1);

namespace App\Service\Api;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fredrich-style JSON envelope for /api/v1 resources (OAuth token success is excluded per RFC 6749).
 */
final class ApiResponseFactory
{
    public function success(mixed $data, int $code = Response::HTTP_OK): JsonResponse
    {
        return new JsonResponse([
            'code' => $code,
            'status' => 'success',
            'data' => $data,
        ], $code, ['Content-Type' => 'application/json']);
    }

    /**
     * Client / validation errors (HTTP 400–499).
     */
    public function error(string $message, mixed $cause, int $code): JsonResponse
    {
        if ($code < 400 || $code > 499) {
            throw new \InvalidArgumentException(sprintf('ApiResponseFactory::error() expects status 400–499, got %d.', $code));
        }

        return new JsonResponse([
            'code' => $code,
            'status' => 'error',
            'message' => $message,
            'data' => $cause,
        ], $code, ['Content-Type' => 'application/json']);
    }

    /**
     * Server errors (HTTP 500–599).
     */
    public function fail(string $message, mixed $cause, int $code): JsonResponse
    {
        if ($code < 500 || $code > 599) {
            throw new \InvalidArgumentException(sprintf('ApiResponseFactory::fail() expects status 500–599, got %d.', $code));
        }

        return new JsonResponse([
            'code' => $code,
            'status' => 'fail',
            'message' => $message,
            'data' => $cause,
        ], $code, ['Content-Type' => 'application/json']);
    }

    public function created(mixed $data, string $location): JsonResponse
    {
        $response = new JsonResponse([
            'code' => Response::HTTP_CREATED,
            'status' => 'success',
            'data' => $data,
        ], Response::HTTP_CREATED, ['Content-Type' => 'application/json']);
        $response->headers->set('Location', $location);

        return $response;
    }

    /**
     * RFC 9110: 204 must have no payload — not wrapped.
     */
    public function noContent(): JsonResponse
    {
        $response = new JsonResponse(null, Response::HTTP_NO_CONTENT);
        $response->headers->remove('Content-Type');

        return $response;
    }
}
