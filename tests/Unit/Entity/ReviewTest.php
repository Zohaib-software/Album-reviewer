<?php

namespace App\Tests\Unit\Entity;

use App\Entity\Album;
use App\Entity\Review;
use App\Entity\Track;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Review: rating clamp/round rules, album XOR track target.
 */
final class ReviewTest extends TestCase{
    /** setRating() rounds inputs to whole-number valid ratings. */
    #[DataProvider('ratingRoundingCases')]
    public function testSetRatingStoresCorrectRoundedValue(float $input, float $expected): void
    {
        $review = new Review();

        $review->setRating($input);

        self::assertSame($expected, $review->getRating());
    }

    /** @return list<array{0: float, 1: float}> */
    public static function ratingRoundingCases(): array
    {
        return [
            [3.6, 4.0],
            [3.4, 3.0],
            [1.0, 1.0],
            [5.0, 5.0],
            [2.5, 3.0],
        ];
    }

    /** setRating() throws when rounding yields a value outside the valid set. */
    #[DataProvider('invalidRatingCases')]
    public function testSetRatingThrowsForValueThatRoundsOutOfRange(float $input): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $review = new Review();

        $review->setRating($input);
    }

    /** @return list<array{0: float}> */
    public static function invalidRatingCases(): array
    {
        return [
            [0.4],
            [5.5],
            [-1.0],
        ];
    }

    /** setAlbum() clears the track when album is set. */
    public function testSettingAlbumNullsOutTrack(): void
    {
        $review = new Review();
        $track = new Track();
        $album = new Album();

        $review->setTrack($track);
        $review->setAlbum($album);

        self::assertNull($review->getTrack());
        self::assertSame($album, $review->getAlbum());
    }

    /** setTrack() clears the album when track is set. */
    public function testSettingTrackNullsOutAlbum(): void
    {
        $review = new Review();
        $album = new Album();
        $track = new Track();

        $review->setAlbum($album);
        $review->setTrack($track);

        self::assertNull($review->getAlbum());
        self::assertSame($track, $review->getTrack());
    }
}

