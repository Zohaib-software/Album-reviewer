<?php

namespace App\Tests\Service;

use App\Entity\Album;
use App\Entity\Review;
use App\Service\RatingService;
use App\Tests\BaseTestCase;

/**
 * Tests for RatingService to ensure compliance with rating system requirements.
 * 
 * Verifies:
 * - Advanced: Review rating system (stars, numeric)
 * - Quality: DRY design (no duplication)
 */
class RatingServiceTest extends BaseTestCase
{
    private RatingService $ratingService;

    protected function setUp(): void
    {
        parent::setUp();
        $container = static::getContainer();
        // Use TestContainer to get services
        if ($container->has('test.' . RatingService::class)) {
            $this->ratingService = $container->get('test.' . RatingService::class);
        } else {
            $this->ratingService = $container->get(RatingService::class);
        }
    }

    /**
     * Test: calculateAverageRating() returns null for empty collection
     * Compliance: Advanced - Rating system handles edge cases
     */
    public function testCalculateAverageRatingReturnsNullForEmptyCollection(): void
    {
        $user = $this->createTestUser($this->em);
        $genre = $this->createTestGenre($this->em);
        $album = $this->createTestAlbum($this->em, $user, $genre);
        $this->em->flush();

        $result = $this->ratingService->calculateAverageRating($album->getReviews());
        
        $this->assertNull($result);
    }

    /**
     * Test: calculateAverageRating() calculates correct average
     * Compliance: Advanced - Rating system works correctly
     */
    public function testCalculateAverageRatingCalculatesCorrectAverage(): void
    {
        $user = $this->createTestUser($this->em);
        $genre = $this->createTestGenre($this->em);
        $album = $this->createTestAlbum($this->em, $user, $genre);
        
        // Create reviews with ratings: 5.0, 4.0, 3.0 = average 4.0
        $review1 = $this->createTestReview($this->em, $album, $user, 5);
        $review2 = $this->createTestReview($this->em, $album, $user, 4);
        $review3 = $this->createTestReview($this->em, $album, $user, 3);
        $this->em->flush();

        $result = $this->ratingService->calculateAverageRating($album->getReviews());
        
        $this->assertEquals(4.0, $result);
    }

    /**
     * Test: calculateAverageRating() rounds to nearest 0.5
     * Compliance: Advanced - Rating system (0.5 increments)
     */
    public function testCalculateAverageRatingRoundsToNearestHalf(): void
    {
        $user = $this->createTestUser($this->em);
        $genre = $this->createTestGenre($this->em);
        $album = $this->createTestAlbum($this->em, $user, $genre);
        
        // Ratings: 5.0, 4.0, 3.5 = average 4.166... should round to 4.0
        $review1 = $this->createTestReview($this->em, $album, $user, 5);
        $review2 = $this->createTestReview($this->em, $album, $user, 4);
        $review3 = new Review();
        $review3->setRating(3.5);
        $review3->setReviewText('Test');
        $review3->setAlbum($album);
        $review3->setUser($user);
        $this->em->persist($review3);
        $this->em->flush();

        $result = $this->ratingService->calculateAverageRating($album->getReviews());
        
        // Should round to nearest 0.5 (4.166 -> 4.0)
        $this->assertEquals(4.0, $result);
    }

    /**
     * Test: calculateAverageRating() caps at 5.0
     * Compliance: Advanced - Rating system (max 5.0)
     */
    public function testCalculateAverageRatingCapsAtFive(): void
    {
        $user = $this->createTestUser($this->em);
        $genre = $this->createTestGenre($this->em);
        $album = $this->createTestAlbum($this->em, $user, $genre);
        
        // All 5.0 ratings
        $review1 = $this->createTestReview($this->em, $album, $user, 5);
        $review2 = $this->createTestReview($this->em, $album, $user, 5);
        $this->em->flush();

        $result = $this->ratingService->calculateAverageRating($album->getReviews());
        
        $this->assertEquals(5.0, $result);
        $this->assertLessThanOrEqual(5.0, $result);
    }

    /**
     * Test: getAlbumAverageRating() works correctly
     * Compliance: Quality - DRY design (service used for albums)
     */
    public function testGetAlbumAverageRatingWorksCorrectly(): void
    {
        $user = $this->createTestUser($this->em);
        $genre = $this->createTestGenre($this->em);
        $album = $this->createTestAlbum($this->em, $user, $genre);
        
        $review1 = $this->createTestReview($this->em, $album, $user, 5);
        $review2 = $this->createTestReview($this->em, $album, $user, 3);
        $this->em->flush();

        $result = $this->ratingService->getAlbumAverageRating($album);
        
        $this->assertEquals(4.0, $result);
    }

    /**
     * Test: getReviewCount() returns correct count
     * Compliance: Advanced - Rating system includes review count
     */
    public function testGetReviewCountReturnsCorrectCount(): void
    {
        $user = $this->createTestUser($this->em);
        $genre = $this->createTestGenre($this->em);
        $album = $this->createTestAlbum($this->em, $user, $genre);
        
        $review1 = $this->createTestReview($this->em, $album, $user, 5);
        $review2 = $this->createTestReview($this->em, $album, $user, 4);
        $review3 = $this->createTestReview($this->em, $album, $user, 3);
        $this->em->flush();

        $result = $this->ratingService->getReviewCount($album->getReviews());
        
        $this->assertEquals(3, $result);
    }

    /**
     * Test: calculateAverageRating() filters invalid ratings
     * Compliance: Quality - Sensible error handling
     */
    public function testCalculateAverageRatingFiltersInvalidRatings(): void
    {
        $user = $this->createTestUser($this->em);
        $genre = $this->createTestGenre($this->em);
        $album = $this->createTestAlbum($this->em, $user, $genre);
        
        // Valid ratings
        $review1 = $this->createTestReview($this->em, $album, $user, 5);
        $review2 = $this->createTestReview($this->em, $album, $user, 4);
        
        // Invalid rating (should be filtered out)
        $review3 = new Review();
        $review3->setRating(10.0); // Invalid - exceeds 5.0
        $review3->setReviewText('Test');
        $review3->setAlbum($album);
        $review3->setUser($user);
        $this->em->persist($review3);
        $this->em->flush();

        $result = $this->ratingService->calculateAverageRating($album->getReviews());
        
        // Should only calculate from valid ratings (5.0 and 4.0 = 4.5)
        $this->assertEquals(4.5, $result);
    }
}

