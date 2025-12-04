<?php

namespace App\Tests\Repository;

use App\Entity\Album;
use App\Entity\Genre;
use App\Entity\Review;
use App\Entity\User;
use App\Repository\ReviewRepository;
use App\Tests\TestHelperTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class ReviewRepositoryTest extends KernelTestCase
{
    use TestHelperTrait;

    private EntityManagerInterface $entityManager;
    private ReviewRepository $repository;

    protected function setUp(): void
    {
        $kernel = self::bootKernel();
        $this->entityManager = $kernel->getContainer()
            ->get('doctrine')
            ->getManager();
        $this->repository = $this->entityManager->getRepository(Review::class);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->entityManager->close();
    }

    public function testReviewRepositorySearchByRatingReturnsReviewsWithThatRating(): void
    {
        $user = $this->createTestUser($this->entityManager);
        $genre = $this->createTestGenre($this->entityManager);
        $album = $this->createTestAlbum($this->entityManager, $user, $genre);
        $review1 = $this->createTestReview($this->entityManager, $album, $user, 5);
        $review2 = $this->createTestReview($this->entityManager, $album, $user, 3);

        $this->entityManager->flush();

        $results = $this->repository->search(null, null, 5)->getQuery()->getResult();
        $fiveStarReview = null;
        foreach ($results as $result) {
            if ($result->getRating() == 5 && $result->getAlbum()->getId() === $album->getId()) {
                $fiveStarReview = $result;
                break;
            }
        }
        self::assertNotNull($fiveStarReview, '5-star review should be found in search results');
        self::assertSame(5, $fiveStarReview->getRating());

        $this->entityManager->remove($review1);
        $this->entityManager->remove($review2);
        $this->entityManager->remove($album);
        $this->entityManager->remove($genre);
        $this->entityManager->remove($user);
        $this->entityManager->flush();
    }

    public function testReviewRepositorySearchByQueryReturnsMatchingReviews(): void
    {
        $user = $this->createTestUser($this->entityManager);
        $genre = $this->createTestGenre($this->entityManager);
        $album = $this->createTestAlbum($this->entityManager, $user, $genre);
        $review = $this->createTestReview($this->entityManager, $album, $user, 5);
        $review->setReviewText('Great album review');

        $this->entityManager->flush();

        $results = $this->repository->search('Great')->getQuery()->getResult();
        $greatReview = null;
        foreach ($results as $result) {
            if (str_contains($result->getReviewText(), 'Great')) {
                $greatReview = $result;
                break;
            }
        }
        self::assertNotNull($greatReview, 'Review containing "Great" should be found in search results');
        self::assertStringContainsString('Great', $greatReview->getReviewText());

        $this->entityManager->remove($review);
        $this->entityManager->remove($album);
        $this->entityManager->remove($genre);
        $this->entityManager->remove($user);
        $this->entityManager->flush();
    }

    public function testReviewRepositorySearchByAlbumReturnsReviewsForThatAlbum(): void
    {
        $user = $this->createTestUser($this->entityManager);
        $genre = $this->createTestGenre($this->entityManager);
        $album1 = $this->createTestAlbum($this->entityManager, $user, $genre, 'Album 1');
        $album2 = $this->createTestAlbum($this->entityManager, $user, $genre, 'Album 2');
        $review1 = $this->createTestReview($this->entityManager, $album1, $user, 5);
        $review2 = $this->createTestReview($this->entityManager, $album2, $user, 4);

        $this->entityManager->flush();

        $results = $this->repository->search(null, $album1->getId())->getQuery()->getResult();
        $album1Review = null;
        foreach ($results as $result) {
            if ($result->getAlbum()->getId() === $album1->getId() && $result->getRating() == 5) {
                $album1Review = $result;
                break;
            }
        }
        self::assertNotNull($album1Review, 'Review for Album 1 should be found in search results');
        self::assertSame($album1->getId(), $album1Review->getAlbum()->getId());

        $this->entityManager->remove($review1);
        $this->entityManager->remove($review2);
        $this->entityManager->remove($album1);
        $this->entityManager->remove($album2);
        $this->entityManager->remove($genre);
        $this->entityManager->remove($user);
        $this->entityManager->flush();
    }

    public function testReviewRepositorySearchByUserReturnsReviewsCreatedByThatUser(): void
    {
        $user1 = $this->createTestUser($this->entityManager, 'user1@example.com');
        $user2 = $this->createTestUser($this->entityManager, 'user2@example.com');
        $genre = $this->createTestGenre($this->entityManager);
        $album = $this->createTestAlbum($this->entityManager, $user1, $genre);
        $review1 = $this->createTestReview($this->entityManager, $album, $user1, 5);
        $review1->setReviewText('Review by user1');
        $review2 = $this->createTestReview($this->entityManager, $album, $user2, 4);
        $review2->setReviewText('Review by user2');

        $this->entityManager->flush();

        $results = $this->repository->search(null, null, null, $user1->getId())->getQuery()->getResult();
        $user1Review = null;
        foreach ($results as $result) {
            if ($result->getUser()->getId() === $user1->getId() && str_contains($result->getReviewText(), 'Review by user1')) {
                $user1Review = $result;
                break;
            }
        }
        self::assertNotNull($user1Review, 'Review by user1 should be found in search results');
        self::assertSame($user1->getId(), $user1Review->getUser()->getId());

        $this->entityManager->remove($review1);
        $this->entityManager->remove($review2);
        $this->entityManager->remove($album);
        $this->entityManager->remove($genre);
        $this->entityManager->remove($user1);
        $this->entityManager->remove($user2);
        $this->entityManager->flush();
    }
}

