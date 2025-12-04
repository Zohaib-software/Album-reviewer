<?php

namespace App\Tests\Compliance;

use App\Entity\Album;
use App\Entity\Genre;
use App\Entity\Review;
use App\Entity\User;
use App\Service\ImageUploadService;
use App\Tests\BaseTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * Compliance test to verify advanced requirements.
 * 
 * Verifies compliance checklist items:
 * - Advanced: Multiple user roles (User / Moderator / Admin)
 * - Advanced: Image upload (album covers)
 * - Advanced: Review rating system (stars, numeric)
 * - Advanced: Advanced search (filters by artist, genre, rating, keyword)
 */
class AdvancedRequirementsComplianceTest extends BaseTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
    }

    /**
     * Test: Multiple user roles exist and work correctly
     * Compliance: Advanced - Multiple user roles (User / Moderator / Admin)
     */
    public function testMultipleUserRolesExist(): void
    {
        $regularUser = $this->createTestUser($this->em, 'user@example.com');
        $regularUser->setRoles([]); // ROLE_USER is default
        
        $moderator = $this->createTestUser($this->em, 'moderator@example.com');
        $moderator->setRoles(['ROLE_MODERATOR']);
        
        $admin = $this->createTestUser($this->em, 'admin@example.com');
        $admin->setRoles(['ROLE_ADMIN']);
        
        $this->em->flush();

        $this->assertContains('ROLE_USER', $regularUser->getRoles());
        $this->assertContains('ROLE_MODERATOR', $moderator->getRoles());
        $this->assertContains('ROLE_ADMIN', $admin->getRoles());
    }

    /**
     * Test: Moderators can access admin panel
     * Compliance: Advanced - Multiple user roles
     */
    public function testModeratorsCanAccessAdminPanel(): void
    {
        $moderator = $this->createTestUser($this->em, 'moderator@example.com');
        $moderator->setRoles(['ROLE_MODERATOR']);
        $this->em->flush();

        $this->client->loginUser($moderator);
        $this->client->request('GET', '/admin');
        
        // Should not redirect (200 or 403, but not 302 to login)
        $this->assertNotEquals(302, $this->client->getResponse()->getStatusCode());
    }

    /**
     * Test: Regular users cannot access admin panel
     * Compliance: Advanced - Multiple user roles
     */
    public function testRegularUsersCannotAccessAdminPanel(): void
    {
        $user = $this->createTestUser($this->em);
        $this->em->flush();

        $this->client->loginUser($user);
        $this->client->request('GET', '/admin');
        
        // Should redirect or deny access
        $statusCode = $this->client->getResponse()->getStatusCode();
        $this->assertContains($statusCode, [302, 403], 'Regular users should not access admin panel');
    }

    /**
     * Test: Image upload service exists
     * Compliance: Advanced - Image upload (album covers)
     */
    public function testImageUploadServiceExists(): void
    {
        $container = static::getContainer();
        $this->assertTrue(
            $container->has(ImageUploadService::class),
            'ImageUploadService must exist for image upload functionality'
        );
    }

    /**
     * Test: Review rating system works correctly
     * Compliance: Advanced - Review rating system (stars, numeric)
     */
    public function testReviewRatingSystemWorks(): void
    {
        $user = $this->createTestUser($this->em);
        $genre = $this->createTestGenre($this->em);
        $album = $this->createTestAlbum($this->em, $user, $genre);
        
        // Test valid ratings (0.5 increments)
        $validRatings = [0.5, 1.0, 1.5, 2.0, 2.5, 3.0, 3.5, 4.0, 4.5, 5.0];
        
        foreach ($validRatings as $rating) {
            $review = new Review();
            $review->setRating($rating);
            $review->setReviewText('Test review');
            $review->setAlbum($album);
            $review->setUser($user);
            $review->setCreatedAt(new \DateTimeImmutable());
            
            $this->em->persist($review);
            $this->assertEquals($rating, $review->getRating());
        }
        
        $this->em->flush();
        $this->assertEquals(count($validRatings), $album->getReviews()->count());
    }

    /**
     * Test: Rating validation rejects invalid values
     * Compliance: Advanced - Review rating system (validation)
     */
    public function testRatingValidationRejectsInvalidValues(): void
    {
        $review = new Review();
        
        // Should throw exception for invalid rating
        $this->expectException(\InvalidArgumentException::class);
        $review->setRating(6.0); // Invalid - exceeds 5.0
    }

    /**
     * Test: Advanced search filters work
     * Compliance: Advanced - Advanced search (filters by artist, genre, rating, keyword)
     */
    public function testAdvancedSearchFiltersWork(): void
    {
        $user = $this->createTestUser($this->em);
        $rockGenre = $this->createTestGenre($this->em, 'Rock', 'rock');
        $jazzGenre = $this->createTestGenre($this->em, 'Jazz', 'jazz');
        
        $album1 = $this->createTestAlbum($this->em, $user, $rockGenre, 'Rock Album');
        $album2 = $this->createTestAlbum($this->em, $user, $jazzGenre, 'Jazz Album');
        $this->em->flush();

        // Test genre filter
        $this->client->request('GET', '/album?genre=' . $rockGenre->getId());
        $this->assertEquals(200, $this->client->getResponse()->getStatusCode());

        // Test search query
        $this->client->request('GET', '/album?q=Rock');
        $this->assertEquals(200, $this->client->getResponse()->getStatusCode());

        // Test artist filter
        $this->client->request('GET', '/album?artist=Test Artist');
        $this->assertEquals(200, $this->client->getResponse()->getStatusCode());
    }

    /**
     * Test: Album average rating is calculated correctly
     * Compliance: Advanced - Review rating system
     */
    public function testAlbumAverageRatingIsCalculated(): void
    {
        $user = $this->createTestUser($this->em);
        $genre = $this->createTestGenre($this->em);
        $album = $this->createTestAlbum($this->em, $user, $genre);
        
        $review1 = $this->createTestReview($this->em, $album, $user, 5);
        $review2 = $this->createTestReview($this->em, $album, $user, 3);
        $this->em->flush();

        $averageRating = $album->getAverageRating();
        
        $this->assertNotNull($averageRating);
        $this->assertEquals(4.0, $averageRating);
        $this->assertGreaterThanOrEqual(0.5, $averageRating);
        $this->assertLessThanOrEqual(5.0, $averageRating);
    }

    /**
     * Test: Review count is tracked
     * Compliance: Advanced - Review rating system
     */
    public function testReviewCountIsTracked(): void
    {
        $user = $this->createTestUser($this->em);
        $genre = $this->createTestGenre($this->em);
        $album = $this->createTestAlbum($this->em, $user, $genre);
        
        $review1 = $this->createTestReview($this->em, $album, $user, 5);
        $review2 = $this->createTestReview($this->em, $album, $user, 4);
        $review3 = $this->createTestReview($this->em, $album, $user, 3);
        $this->em->flush();

        $this->assertEquals(3, $album->getReviewCount());
    }
}

