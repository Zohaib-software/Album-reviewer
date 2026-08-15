<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Review;
use App\Form\ReviewApiType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

trait ReviewApiTrait
{
    /**
     * Applies `rating` / `reviewText` from JSON to an existing review; flushes on success.
     *
     * @param array<string, mixed> $data
     */
    private function applyReviewContentUpdateFromApiPayload(Review $review, array $data, EntityManagerInterface $em): ?JsonResponse
    {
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

        $em->flush();

        return null;
    }

    /** ISO 8601 UTC with milliseconds and `Z` suffix (Fredrich PDF). */
    private function formatApiDateTimeUtcMillisZ(?\DateTimeImmutable $dt): ?string
    {
        if (null === $dt) {
            return null;
        }

        return $dt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }

    /**
     * Stable review projection for the API (no nested album/track entities).
     *
     * @return array<string, mixed>
     */
    private function mapReviewCollectionItem(Review $review): array
    {
        $user = $review->getUser();
        $userPayload = null;
        if (null !== $user) {
            $userPayload = [
                'id' => $user->getId(),
                'username' => $user->getUsername(),
            ];
        }

        return [
            'id' => $review->getId(),
            'rating' => $review->getRating(),
            'reviewText' => $review->getReviewText(),
            'createdAt' => $this->formatApiDateTimeUtcMillisZ($review->getCreatedAt()),
            'user' => $userPayload,
            'albumId' => $review->getAlbum()?->getId(),
            'trackId' => $review->getTrack()?->getId(),
            '_links' => [
                'self' => $this->generateUrl(
                    'api_review_show',
                    ['id' => $review->getId()],
                    UrlGeneratorInterface::ABSOLUTE_URL
                ),
            ],
        ];
    }
}
