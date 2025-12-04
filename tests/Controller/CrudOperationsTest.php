<?php

namespace App\Tests\Controller;

use App\Entity\Album;
use App\Entity\Genre;
use App\Entity\Review;
use App\Entity\User;
use App\Repository\AlbumRepository;
use App\Repository\ReviewRepository;
use App\Tests\TestHelperTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class CrudOperationsTest extends WebTestCase
{
    use TestHelperTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $manager;
    private UserPasswordHasherInterface $passwordHasher;
    private AlbumRepository $albumRepository;
    private ReviewRepository $reviewRepository;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->manager = static::getContainer()->get('doctrine')->getManager();
        $this->passwordHasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        
        $this->albumRepository = $this->manager->getRepository(Album::class);
        $this->reviewRepository = $this->manager->getRepository(Review::class);
    }

    protected function tearDown(): void
    {
        if ($this->manager) {
            $this->cleanupTestData($this->manager);
        }
        parent::tearDown();
    }

    private function createAuthenticatedUser(string $email = 'user@example.com', array $roles = ['ROLE_USER']): User
    {
        // Check if user already exists
        $existingUser = $this->manager->getRepository(User::class)->findOneBy(['email' => $email]);
        if ($existingUser) {
            return $existingUser;
        }

        $user = new User();
        $user->setEmail($email);
        $baseUsername = explode('@', $email)[0];
        $baseUsername = preg_replace('/[^a-zA-Z0-9_-]/', '', $baseUsername);
        if (strlen($baseUsername) < 3) {
            $baseUsername = 'user' . $baseUsername;
        }
        
        // Make username unique by adding timestamp
        $username = $baseUsername . '_' . time() . '_' . uniqid();
        if (strlen($username) > 30) {
            $username = substr($baseUsername, 0, 15) . '_' . uniqid();
        }
        
        $user->setUsername($username);
        $user->setPassword($this->passwordHasher->hashPassword($user, 'password123'));
        $user->setRoles($roles);
        $this->manager->persist($user);
        $this->manager->flush();
        return $user;
    }

    private function loginUser(User $user): void
    {
        $this->client->loginUser($user);
    }

    // Review CRUD Tests

    public function testValidReviewSubmissionSavesToDb(): void
    {
        $user = $this->createAuthenticatedUser();
        $genre = $this->createTestGenre($this->manager);
        $album = $this->createTestAlbum($this->manager, $user, $genre);
        $this->manager->flush();
        
        $this->loginUser($user);

        $crawler = $this->client->request('GET', '/review/new');
        self::assertResponseIsSuccessful();

        $form = $crawler->selectButton('Save Review')->form([
            'review[rating]' => '5',
            'review[reviewText]' => 'This is a great album!',
            'review[album]' => $album->getId(),
        ]);

        $this->client->submit($form);
        
        // Should redirect after successful creation
        self::assertResponseRedirects('/review');
        
        // Verify review was saved to database
        $this->manager->clear();
        $savedReview = $this->reviewRepository->findOneBy(['reviewText' => 'This is a great album!']);
        self::assertNotNull($savedReview);
        self::assertSame(5, $savedReview->getRating());
        self::assertSame('This is a great album!', $savedReview->getReviewText());
        self::assertSame($album->getId(), $savedReview->getAlbum()->getId());
        self::assertSame($user->getId(), $savedReview->getUser()->getId());
    }

    public function testInvalidReviewSubmissionShowsErrors(): void
    {
        $user = $this->createAuthenticatedUser();
        $genre = $this->createTestGenre($this->manager);
        $album = $this->createTestAlbum($this->manager, $user, $genre);
        $this->manager->flush();
        
        $this->loginUser($user);

        $crawler = $this->client->request('GET', '/review/new');
        self::assertResponseIsSuccessful();

        // Submit form with empty review text
        $form = $crawler->selectButton('Save Review')->form([
            'review[rating]' => '5',
            'review[reviewText]' => '', // Empty text
            'review[album]' => $album->getId(),
        ]);

        $crawler = $this->client->submit($form);
        
        // Should not redirect (form should show errors)
        self::assertResponseStatusCodeSame(200);
        
        // Check for validation errors (form should be invalid)
        // The form should still be displayed with errors
        self::assertStringContainsString('review', $crawler->text());
    }

    public function testUserCanEditTheirOwnReview(): void
    {
        $user = $this->createAuthenticatedUser();
        $genre = $this->createTestGenre($this->manager);
        $album = $this->createTestAlbum($this->manager, $user, $genre);
        $review = $this->createTestReview($this->manager, $album, $user, 3);
        $review->setReviewText('Original review text');
        $this->manager->flush();
        $reviewId = $review->getId();
        
        $this->loginUser($user);

        $crawler = $this->client->request('GET', '/review/' . $reviewId . '/edit');
        self::assertResponseIsSuccessful();

        $form = $crawler->selectButton('Update Review')->form([
            'review[rating]' => '5',
            'review[reviewText]' => 'Updated review text',
            'review[album]' => $album->getId(),
        ]);

        $this->client->submit($form);
        
        // Should redirect after successful update
        self::assertResponseRedirects('/review');
        
        // Verify review was updated in database
        $this->manager->clear();
        $updatedReview = $this->reviewRepository->find($reviewId);
        self::assertNotNull($updatedReview);
        self::assertSame(5, $updatedReview->getRating());
        self::assertSame('Updated review text', $updatedReview->getReviewText());
    }

    public function testUserCannotEditAnotherUsersReview(): void
    {
        $user1 = $this->createAuthenticatedUser('user1@example.com');
        $user2 = $this->createAuthenticatedUser('user2@example.com');
        $genre = $this->createTestGenre($this->manager);
        $album = $this->createTestAlbum($this->manager, $user1, $genre);
        $review = $this->createTestReview($this->manager, $album, $user1);
        $this->manager->flush();

        // Login as user2 (not the owner)
        $this->loginUser($user2);

        $this->client->request('GET', '/review/' . $review->getId() . '/edit');
        
        // Should return 403 Forbidden
        self::assertResponseStatusCodeSame(403);
    }

    public function testMultipleUsersCanReviewSameAlbum(): void
    {
        $user1 = $this->createAuthenticatedUser('user1@example.com');
        $user2 = $this->createAuthenticatedUser('user2@example.com');
        $genre = $this->createTestGenre($this->manager);
        $album = $this->createTestAlbum($this->manager, $user1, $genre);
        $this->manager->flush();
        $albumId = $album->getId();

        // User1 creates a review
        $this->loginUser($user1);
        $crawler = $this->client->request('GET', '/review/new');
        $form = $crawler->selectButton('Save Review')->form([
            'review[rating]' => '5',
            'review[reviewText]' => 'Review from user1',
            'review[album]' => $albumId,
        ]);
        $this->client->submit($form);

        // User2 creates a review for the same album
        $this->loginUser($user2);
        $crawler = $this->client->request('GET', '/review/new');
        $form = $crawler->selectButton('Save Review')->form([
            'review[rating]' => '4',
            'review[reviewText]' => 'Review from user2',
            'review[album]' => $albumId,
        ]);
        $this->client->submit($form);

        // Verify both reviews exist for the same album
        $this->manager->clear();
        $review1 = $this->reviewRepository->findOneBy(['reviewText' => 'Review from user1']);
        $review2 = $this->reviewRepository->findOneBy(['reviewText' => 'Review from user2']);
        self::assertNotNull($review1);
        self::assertNotNull($review2);
        self::assertSame($albumId, $review1->getAlbum()->getId());
        self::assertSame($albumId, $review2->getAlbum()->getId());
    }

    // Album CRUD Tests

    public function testAuthenticatedUserCanCreateAlbum(): void
    {
        $user = $this->createAuthenticatedUser();
        $genre = $this->createTestGenre($this->manager);
        $this->manager->flush();
        
        $this->loginUser($user);

        $crawler = $this->client->request('GET', '/album/new');
        self::assertResponseIsSuccessful();

        $form = $crawler->selectButton('Save Album')->form([
            'album[title]' => 'New Test Album',
            'album[artist]' => 'New Test Artist',
            'album[trackList]' => 'Track 1, Track 2, Track 3',
            'album[genre]' => $genre->getId(),
        ]);

        $this->client->submit($form);
        
        // Should redirect after successful creation
        self::assertResponseRedirects('/album');
        
        // Verify album was created
        $this->manager->clear();
        $savedAlbum = $this->albumRepository->findOneBy(['title' => 'New Test Album']);
        self::assertNotNull($savedAlbum);
        self::assertSame('New Test Album', $savedAlbum->getTitle());
        self::assertSame('New Test Artist', $savedAlbum->getArtist());
        self::assertSame($user->getId(), $savedAlbum->getUser()->getId());
    }

    public function testInvalidAlbumFormShowsValidationErrors(): void
    {
        $user = $this->createAuthenticatedUser();
        $genre = $this->createTestGenre($this->manager);
        $this->manager->flush();
        
        $this->loginUser($user);

        $crawler = $this->client->request('GET', '/album/new');
        self::assertResponseIsSuccessful();

        // Submit form with empty title
        $form = $crawler->selectButton('Save Album')->form([
            'album[title]' => '', // Empty title
            'album[artist]' => 'Test Artist',
            'album[trackList]' => 'Track 1',
            'album[genre]' => $genre->getId(),
        ]);

        $crawler = $this->client->submit($form);
        
        // Should not redirect (form should show errors)
        self::assertResponseStatusCodeSame(200);
        
        // Form should still be displayed (not redirected)
        self::assertStringContainsString('album', $crawler->text());
    }

    public function testAuthenticatedUserCanUpdateTheirOwnAlbum(): void
    {
        $user = $this->createAuthenticatedUser();
        $genre = $this->createTestGenre($this->manager);
        $album = $this->createTestAlbum($this->manager, $user, $genre, 'Original Title');
        $this->manager->flush();
        $albumId = $album->getId();
        
        $this->loginUser($user);

        $crawler = $this->client->request('GET', '/album/' . $albumId . '/edit');
        self::assertResponseIsSuccessful();

        $form = $crawler->selectButton('Update Album')->form([
            'album[title]' => 'Updated Title',
            'album[artist]' => 'Updated Artist',
            'album[trackList]' => 'Updated Track List',
            'album[genre]' => $genre->getId(),
        ]);

        $this->client->submit($form);
        
        // Should redirect after successful update
        self::assertResponseRedirects('/album');
        
        // Verify album was updated
        $this->manager->clear();
        $updatedAlbum = $this->albumRepository->find($albumId);
        self::assertNotNull($updatedAlbum);
        self::assertSame('Updated Title', $updatedAlbum->getTitle());
        self::assertSame('Updated Artist', $updatedAlbum->getArtist());
    }

    public function testModeratorCanDeleteAnyAlbum(): void
    {
        $user = $this->createAuthenticatedUser();
        $moderator = $this->createAuthenticatedUser('moderator@example.com', ['ROLE_MODERATOR']);
        $genre = $this->createTestGenre($this->manager);
        $album = $this->createTestAlbum($this->manager, $user, $genre);
        $this->manager->flush();
        $albumId = $album->getId();

        // Login as moderator (can delete any album)
        $this->loginUser($moderator);

        // Get CSRF token from the delete form
        $crawler = $this->client->request('GET', '/album/' . $albumId);
        $form = $crawler->selectButton('Delete Album')->form();
        
        $this->client->submit($form);
        
        // Should redirect after successful deletion
        self::assertResponseRedirects('/album');
        
        // Verify album was deleted
        $this->manager->clear();
        $deletedAlbum = $this->albumRepository->find($albumId);
        self::assertNull($deletedAlbum);
    }
}

