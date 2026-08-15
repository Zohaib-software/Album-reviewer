<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Album;
use App\Entity\Track;
use Doctrine\Common\Collections\Collection;

/**
 * Service for handling rating calculations.
 *
 * This service extracts rating calculation logic from entities to follow
 * the Single Responsibility Principle and eliminate code duplication.
 */
class RatingService
{
    /**
     * Calculates the average rating from a collection of reviews.
     *
     * @param Collection $reviews Collection of Review entities
     *
     * @return float|null The average rating rounded to nearest integer, or null if no valid reviews
     */
    public function calculateAverageRating(Collection $reviews): ?float
    {
        if ($reviews->isEmpty()) {
            return null;
        }

        $totalRating = 0;
        $count = 0;

        foreach ($reviews as $review) {
            $rating = $review->getRating();
            if (null !== $rating && $rating >= 1 && $rating <= 5) {
                $totalRating += $rating;
                ++$count;
            }
        }

        if (0 === $count) {
            return null;
        }

        $average = $totalRating / $count;
        // Round to nearest integer
        $rounded = round($average);

        return min($rounded, 5.0);
    }

    /**
     * Gets the average rating for an album.
     *
     * @param Album $album The album to calculate rating for
     *
     * @return float|null The average rating or null if no reviews
     */
    public function getAlbumAverageRating(Album $album): ?float
    {
        return $this->calculateAverageRating($album->getReviews());
    }

    /**
     * Gets the average rating for a track.
     *
     * @param Track $track The track to calculate rating for
     *
     * @return float|null The average rating or null if no reviews
     */
    public function getTrackAverageRating(Track $track): ?float
    {
        return $this->calculateAverageRating($track->getReviews());
    }

    /**
     * Gets the review count for a collection of reviews.
     *
     * @param Collection $reviews Collection of Review entities
     *
     * @return int The number of reviews
     */
    public function getReviewCount(Collection $reviews): int
    {
        return $reviews->count();
    }
}
