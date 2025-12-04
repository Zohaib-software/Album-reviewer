<?php

namespace App\Tests\Entity;

use App\Entity\Album;
use App\Entity\Genre;
use App\Entity\Review;
use App\Entity\User;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

class EntityValidationTest extends TestCase
{
    private $validator;

    protected function setUp(): void
    {
        $this->validator = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->getValidator();
    }

    public function testReviewRatingMustBeBetweenOneAndFive(): void
    {
        $review = new Review();
        $review->setRating(0);
        $violations = $this->validator->validate($review);
        $this->assertGreaterThan(0, count($violations));

        $review->setRating(6);
        $violations = $this->validator->validate($review);
        $this->assertGreaterThan(0, count($violations));

        $review->setRating(3);
        $violations = $this->validator->validate($review);
        $this->assertCount(0, $violations);
    }
}

