<?php

declare(strict_types=1);

namespace App\Controller\Api;

use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Shared JSON envelope, pagination headers, cache headers, and form error helper for /api/v1 controllers.
 */
trait ApiCommonTrait
{
    private function apiClientError(string $message, int $code, mixed $cause = null): JsonResponse
    {
        return $this->apiResponseFactory->error($message, $cause ?? $message, $code);
    }

    private function apiServerError(string $message, int $code, mixed $cause = null): JsonResponse
    {
        return $this->apiResponseFactory->fail($message, $cause ?? 'server_error', $code);
    }

    /** Collection GET cache: short private cache with quoted ETag from body. */
    private function applyApiCollectionGetCache(Response $response, Request $request): void
    {
        $body = (string) $response->getContent();
        $response->headers->set('ETag', '"'.md5($body).'"');
        $response->headers->set('Cache-Control', 'private, max-age=10');
        $response->headers->set('Expires', (new \DateTimeImmutable('+10 seconds'))->format(\DateTimeInterface::RFC1123));
        $response->headers->remove('Pragma');
        $response->isNotModified($request);
    }

    /**
     * Single-resource GET cache: configurable private max-age, `Expires`, optional `Last-Modified`, quoted `ETag`.
     */
    private function applyApiResourceGetCache(
        Response $response,
        Request $request,
        ?\DateTimeInterface $lastModified = null,
        int $maxAge = 60,
    ): void
    {
        $maxAge = max(0, $maxAge);
        $body = (string) $response->getContent();
        $response->headers->set('ETag', '"'.md5($body).'"');
        $response->headers->set('Cache-Control', sprintf('private, max-age=%d', $maxAge));
        $response->headers->set('Expires', (new \DateTimeImmutable(sprintf('+%d seconds', $maxAge)))->format(\DateTimeInterface::RFC1123));
        if (null !== $lastModified) {
            $response->headers->set('Last-Modified', $lastModified->format(\DateTimeInterface::RFC1123));
        }
        $response->isNotModified($request);
    }

    /**
     * Adds `Content-Range` and `Link` relation headers for collection endpoints.
     * Duplicates information already present in the JSON `pagination` object for HTTP-centric clients.
     */
    private function applyPaginatedListHeaders(
        Response $response,
        string $contentRangeUnit,
        int $offset,
        int $limit,
        int $total,
        int $currentPage,
        string $linkRouteName,
        array $linkRouteParameters,
    ): void {
        if (0 === $total) {
            $response->headers->set('Content-Range', $contentRangeUnit.' */0');
            $this->appendPaginationLinkHeader($response, $linkRouteName, $linkRouteParameters, max(1, $currentPage), $limit, $total);

            return;
        }

        $lastIndex = min($offset + $limit - 1, $total - 1);
        $response->headers->set(
            'Content-Range',
            sprintf('%s %d-%d/%d', $contentRangeUnit, $offset, max(0, $lastIndex), $total)
        );
        $this->appendPaginationLinkHeader($response, $linkRouteName, $linkRouteParameters, $currentPage, $limit, $total);
    }

    /** Builds RFC 8288 `Link` with `first`, `last`, and optional `prev`/`next` query pairs. */
    private function appendPaginationLinkHeader(
        Response $response,
        string $route,
        array $routeParams,
        int $page,
        int $limit,
        int $total,
    ): void {
        if (0 === $total) {
            $base = $this->generateUrl($route, $routeParams, UrlGeneratorInterface::ABSOLUTE_URL);
            $sep = str_contains($base, '?') ? '&' : '?';
            $url = $base.$sep.http_build_query(['page' => 1, 'limit' => $limit]);
            $response->headers->set('Link', sprintf('<%s>; rel="first", <%s>; rel="last"', $url, $url));

            return;
        }

        $pages = (int) ceil($total / max(1, $limit));
        if ($pages < 1) {
            return;
        }

        $base = $this->generateUrl($route, $routeParams, UrlGeneratorInterface::ABSOLUTE_URL);
        $withPage = static function (int $p) use ($base, $limit): string {
            $sep = str_contains($base, '?') ? '&' : '?';

            return $base.$sep.http_build_query(['page' => $p, 'limit' => $limit]);
        };

        $parts = [
            sprintf('<%s>; rel="first"', $withPage(1)),
            sprintf('<%s>; rel="last"', $withPage($pages)),
        ];
        if ($page > 1) {
            $parts[] = sprintf('<%s>; rel="prev"', $withPage($page - 1));
        }
        if ($page < $pages) {
            $parts[] = sprintf('<%s>; rel="next"', $withPage($page + 1));
        }

        $response->headers->set('Link', implode(', ', $parts));
    }

    /**
     * Parses `page` and `limit` query parameters for collection list endpoints.
     * Omitted parameters use defaults page=1, limit=10. When present, values must be non-empty digit-only strings;
     * `page` must be at least 1. `limit` must be at least 1 and is clamped to 50 when greater than 50.
     *
     * @return array{page: int, limit: int}
     *
     * @throws \InvalidArgumentException with a client-safe message (mapped to HTTP 400 by callers)
     */
    private function parsePaginationParams(Request $request): array
    {
        if ($request->query->has('page')) {
            $pageRaw = $request->query->get('page');
            if (!\is_string($pageRaw) || '' === $pageRaw || !ctype_digit($pageRaw)) {
                throw new \InvalidArgumentException('page must be a positive integer');
            }
            $page = (int) $pageRaw;
            if ($page < 1) {
                throw new \InvalidArgumentException('page must be a positive integer');
            }
        } else {
            $page = 1;
        }

        if ($request->query->has('limit')) {
            $limitRaw = $request->query->get('limit');
            if (!\is_string($limitRaw) || '' === $limitRaw || !ctype_digit($limitRaw)) {
                throw new \InvalidArgumentException('limit must be a positive integer between 1 and 50');
            }
            $limit = (int) $limitRaw;
            if ($limit < 1) {
                throw new \InvalidArgumentException('limit must be a positive integer between 1 and 50');
            }
            if ($limit > 50) {
                $limit = 50;
            }
        } else {
            $limit = 10;
        }

        return ['page' => $page, 'limit' => $limit];
    }

    private function firstFormErrorJsonResponse(FormInterface $form): JsonResponse
    {
        $firstError = null;
        foreach ($form->getErrors(true) as $error) {
            $firstError = $error->getMessage();
            break;
        }

        return $this->apiClientError($firstError ?: 'Invalid input', Response::HTTP_BAD_REQUEST, 'validation_error');
    }
}
