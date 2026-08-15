<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Genre;
use App\Entity\User;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

trait GenreApiTrait
{
    /**
     * @return array<string, mixed>
     */
    private function mapGenreCollectionItem(Genre $genre): array
    {
        return [
            'id' => $genre->getId(),
            'name' => $genre->getName(),
            'slug' => $genre->getSlug(),
            '_links' => [
                'self' => $this->generateUrl(
                    'api_v1_genres_show',
                    ['id' => $genre->getId()],
                    UrlGeneratorInterface::ABSOLUTE_URL
                ),
            ],
        ];
    }

    /**
     * JSON guard for genre mutations: 401 if no user, 403 if not moderator/admin via {@see AuthorizationService::isModerator()}.
     * Controllers using this trait must inject {@see AuthorizationService}.
     */
    private function jsonModeratorOrDeny(): ?JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->apiClientError('Unauthorised', Response::HTTP_UNAUTHORIZED);
        }

        if (!$this->authorizationService->isModerator()) {
            return $this->apiClientError('Forbidden', Response::HTTP_FORBIDDEN);
        }

        return null;
    }
}
