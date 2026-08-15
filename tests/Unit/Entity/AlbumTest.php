<?php

namespace App\Tests\Unit\Entity;

use App\Entity\Album;
use App\Entity\Review;
use App\Entity\Track;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Album aggregate: computed average rating, review count, bidirectional track association.
 */
final class AlbumTest extends TestCase{
    /** getAverageRating() returns null when there are no reviews. */
    public function testGetAverageRatingReturnsNullWhenNoReviews(): void
    {
        $album = new Album();

        self::assertNull($album->getAverageRating());
    }

    /** getAverageRating() returns a whole-number rating using round() semantics. */
    #[DataProvider('averageRatingCases')]
    public function testGetAverageRatingRoundsToWholeNumber(array $ratings, float $expected): void
    {
        $album = new Album();

        foreach ($ratings as $rating) {
            $review = new Review();
            $review->setRating($rating);
            $album->addReview($review);
        }

        self::assertEqualsWithDelta($expected, $album->getAverageRating(), 0.001);
    }

    /** @return list<array{0: list<float>, 1: float}> */
    public static function averageRatingCases(): array
    {
        return [
            [[3.0, 5.0], 4.0],
            [[2.0, 4.0, 4.0], 3.0],
            [[1.0], 1.0],
            [[5.0, 5.0], 5.0],
        ];
    }

    /** getReviewCount() returns the collection count as an integer. */
    public function testGetReviewCountReturnsCorrectInteger(): void
    {
        $album = new Album();

        self::assertSame(0, $album->getReviewCount());

        $album->addReview(new Review());
        $album->addReview(new Review());

        self::assertSame(2, $album->getReviewCount());
    }

    /** addTrack() and removeTrack() update the tracks collection and reverse link. */
    public function testAddAndRemoveTrackUpdatesCollection(): void
    {
        $album = new Album();
        $track = new Track();

        $album->addTrack($track);
        self::assertCount(1, $album->getTracks());
        self::assertSame($album, $track->getAlbum());

        $album->removeTrack($track);
        self::assertCount(0, $album->getTracks());
    }
}

