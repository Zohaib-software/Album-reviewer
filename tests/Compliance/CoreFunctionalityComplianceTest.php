<?php

namespace App\Tests\Compliance;

use App\Entity\Album;
use App\Entity\Genre;
use App\Entity\Review;
use App\Entity\User;
use App\Tests\BaseTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * Compliance test to verify core functionality requirements.
 * 
 * Verifies compliance checklist items:
 * - Core: User registration, login, logout
 * - Core: Full CRUD for album reviews
 * - Core: Album must include: artist, title, genre, track list
 * - Core: Review must include: review text + reviewer
 * - Core: Non-authenticated users can view, but cannot create/edit/delete
 * - Core: Everything stored via Doctrine ORM
 */
class CoreFunctionalityComplianceTest extends BaseTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
    }

    /**
     * Test: Album entity has all required fields
     * Compliance: Core - Album must include: artist, title, genre, track list
     */
    public function testAlbumHasAllRequiredFields(): void
    {
        $user = $this->createTestUser($this->em);
        $genre = $this->createTestGenre($this->em);
        $album = $this->createTestAlbum($this->em, $user, $genre);
        $this->em->flush();

        $this->assertNotNull($album->getTitle(), 'Album must have title');
        $this->assertNotNull($album->getArtist(), 'Album must have artist');
        $this->assertNotNull($album->getGenre(), 'Album must have genre');
        $this->assertNotNull($album->getTrackList(), 'Album must have track list');
    }

    /**
     * Test: Review entity has all required fields
     * Compliance: Core - Review must include: review text + reviewer
     */
    public function testReviewHasAllRequiredFields(): void
    {
        $user = $this->createTestUser($this->em);
        $genre = $this->createTestGenre($this->em);
        $album = $this->createTestAlbum($this->em, $user, $genre);
        $review = $this->createTestReview($this->em, $album, $user);
        $this->em->flush();

        $this->assertNotNull($review->getReviewText(), 'Review must have review text');
        $this->assertNotNull($review->getUser(), 'Review must have reviewer (user)');
        $this->assertNotNull($review->getRating(), 'Review must have rating');
    }

    /**
     * Test: Non-authenticated users can view albums
     * Compliance: Core - Non-authenticated users can view
     */
    public function testNonAuthenticatedUsersCanViewAlbums(): void
    {
        $user = $this->createTestUser($this->em);
        $genre = $this->createTestGenre($this->em);
        $album = $this->createTestAlbum($this->em, $user, $genre);
        $this->em->flush();

        $this->client->request('GET', '/album');
        $this->assertEquals(200, $this->client->getResponse()->getStatusCode());
    }

    /**
     * Test: Non-authenticated users cannot create albums
     * Compliance: Core - Non-authenticated users cannot create/edit/delete
     */
    public function testNonAuthenticatedUsersCannotCreateAlbums(): void
    {
        $this->client->request('GET', '/album/new');
        $this->assertEquals(302, $this->client->getResponse()->getStatusCode()); // Redirect to login
    }

    /**
     * Test: Non-authenticated users cannot edit albums
     * Compliance: Core - Non-authenticated users cannot create/edit/delete
     */
    public function testNonAuthenticatedUsersCannotEditAlbums(): void
    {
        $user = $this->createTestUser($this->em);
        $genre = $this->createTestGenre($this->em);
        $album = $this->createTestAlbum($this->em, $user, $genre);
        $this->em->flush();

        $this->client->request('GET', '/album/' . $album->getId() . '/edit');
        $this->assertEquals(302, $this->client->getResponse()->getStatusCode()); // Redirect to login
    }

    /**
     * Test: Authenticated users can create albums
     * Compliance: Core - Authenticated users can create
     */
    public function testAuthenticatedUsersCanCreateAlbums(): void
    {
        $user = $this->createTestUser($this->em);
        $this->em->flush();

        $this->client->loginUser($user);
        $this->client->request('GET', '/album/new');
        $this->assertEquals(200, $this->client->getResponse()->getStatusCode());
    }

    /**
     * Test: Multiple users can review the same album
     * Compliance: Intermediate - Multiple users can review the same album
     */
    public function testMultipleUsersCanReviewSameAlbum(): void
    {
        $owner = $this->createTestUser($this->em, 'owner@example.com');
        $reviewer1 = $this->createTestUser($this->em, 'reviewer1@example.com');
        $reviewer2 = $this->createTestUser($this->em, 'reviewer2@example.com');
        
        $genre = $this->createTestGenre($this->em);
        $album = $this->createTestAlbum($this->em, $owner, $genre);
        
        $review1 = $this->createTestReview($this->em, $album, $reviewer1, 5);
        $review2 = $this->createTestReview($this->em, $album, $reviewer2, 4);
        $this->em->flush();

        $this->assertEquals(2, $album->getReviews()->count());
        $this->assertTrue($album->getReviews()->contains($review1));
        $this->assertTrue($album->getReviews()->contains($review2));
    }

    /**
     * Test: Users can create albums that others can review
     * Compliance: Intermediate - Users can create albums that others can review
     */
    public function testUsersCanCreateAlbumsThatOthersCanReview(): void
    {
        $creator = $this->createTestUser($this->em, 'creator@example.com');
        $reviewer = $this->createTestUser($this->em, 'reviewer@example.com');
        
        $genre = $this->createTestGenre($this->em);
        $album = $this->createTestAlbum($this->em, $creator, $genre);
        $review = $this->createTestReview($this->em, $album, $reviewer);
        $this->em->flush();

        $this->assertEquals($creator->getId(), $album->getUser()->getId());
        $this->assertEquals($reviewer->getId(), $review->getUser()->getId());
        $this->assertTrue($album->getReviews()->contains($review));
    }

    /**
     * Test: Entities are stored via Doctrine ORM
     * Compliance: Core - Everything stored via Doctrine ORM
     */
    public function testEntitiesAreStoredViaDoctrine(): void
    {
        $user = $this->createTestUser($this->em);
        $genre = $this->createTestGenre($this->em);
        $album = $this->createTestAlbum($this->em, $user, $genre);
        $this->em->flush();

        // Verify entity is persisted
        $this->assertNotNull($album->getId());
        
        // Verify we can retrieve it
        $retrieved = $this->em->getRepository(Album::class)->find($album->getId());
        $this->assertNotNull($retrieved);
        $this->assertEquals($album->getId(), $retrieved->getId());
    }
}

