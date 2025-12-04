<?php

namespace App\Tests\Entity;

use App\Entity\Album;
use App\Entity\Genre;
use App\Entity\Review;
use App\Entity\User;
use PHPUnit\Framework\TestCase;

class AlbumTest extends TestCase
{
    public function testAlbumAverageRatingReturnsNullWhenNoReviewsExist(): void
    {
        $album = new Album();
        $this->assertNull($album->getAverageRating());
    }

    public function testAlbumAverageRatingReturnsRatingValueWhenSingleReviewExists(): void
    {
        $album = new Album();
        $review = new Review();
        $review->setRating(5);
        $album->addReview($review);

        $this->assertSame(5.0, $album->getAverageRating());
    }

    public function testAlbumAverageRatingCalculatesCorrectAverageFromMultipleReviews(): void
    {
        $album = new Album();
        
        $review1 = new Review();
        $review1->setRating(5);
        $album->addReview($review1);

        $review2 = new Review();
        $review2->setRating(3);
        $album->addReview($review2);

        $review3 = new Review();
        $review3->setRating(4);
        $album->addReview($review3);

        $this->assertSame(4.0, $album->getAverageRating());
    }

    public function testAlbumAverageRatingRoundsToSingleDecimalPlace(): void
    {
        $album = new Album();
        
        $review1 = new Review();
        $review1->setRating(5);
        $album->addReview($review1);

        $review2 = new Review();
        $review2->setRating(4);
        $album->addReview($review2);

        $average = $album->getAverageRating();
        $this->assertSame(4.5, $average);
    }

    public function testAlbumReviewCountIncrementsWhenReviewsAreAdded(): void
    {
        $album = new Album();
        $this->assertSame(0, $album->getReviewCount());

        $review1 = new Review();
        $album->addReview($review1);
        $this->assertSame(1, $album->getReviewCount());

        $review2 = new Review();
        $album->addReview($review2);
        $this->assertSame(2, $album->getReviewCount());
    }
}

