<?php

namespace App\Tests\Controller;

use App\Entity\Album;
use App\Entity\Genre;
use App\Entity\Review;
use App\Entity\User;
use App\Repository\AlbumRepository;
use App\Repository\ReviewRepository;
use App\Repository\UserRepository;
use App\Tests\TestHelperTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AuthenticationAccessControlTest extends WebTestCase
{
    use TestHelperTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $manager;
    private UserPasswordHasherInterface $passwordHasher;
    private UserRepository $userRepository;
    private AlbumRepository $albumRepository;
    private ReviewRepository $reviewRepository;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->manager = static::getContainer()->get('doctrine')->getManager();
        $this->passwordHasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        
        $this->userRepository = $this->manager->getRepository(User::class);
        $this->albumRepository = $this->manager->getRepository(Album::class);
        $this->reviewRepository = $this->manager->getRepository(Review::class);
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

    // Test 1: Unauthenticated user cannot create a review
    public function testUnauthenticatedUserCannotCreateReview(): void
    {
        $this->client->request('GET', '/review/new');
        
        // Should redirect to login page
        self::assertResponseRedirects();
        $location = $this->client->getResponse()->headers->get('Location');
        self::assertStringContainsString('/login', $location);
    }

    // Test 2: Unauthenticated user cannot edit a review
    public function testUnauthenticatedUserCannotEditReview(): void
    {
        $user = $this->createAuthenticatedUser();
        $genre = $this->createTestGenre($this->manager);
        $album = $this->createTestAlbum($this->manager, $user, $genre);
        $review = $this->createTestReview($this->manager, $album, $user);
        $this->manager->flush();

        $this->client->request('GET', '/review/' . $review->getId() . '/edit');
        
        // Should redirect to login page
        self::assertResponseRedirects();
        $location = $this->client->getResponse()->headers->get('Location');
        self::assertStringContainsString('/login', $location);
    }

    // Test 3: Unauthenticated user cannot delete a review
    public function testUnauthenticatedUserCannotDeleteReview(): void
    {
        $user = $this->createAuthenticatedUser();
        $genre = $this->createTestGenre($this->manager);
        $album = $this->createTestAlbum($this->manager, $user, $genre);
        $review = $this->createTestReview($this->manager, $album, $user);
        $this->manager->flush();

        $this->client->request('POST', '/review/' . $review->getId(), [
            '_token' => 'test-token'
        ]);
        
        // Should redirect to login page
        self::assertResponseRedirects();
    }

    // Test 4: Authenticated user can create a review
    public function testAuthenticatedUserCanCreateReview(): void
    {
        $user = $this->createAuthenticatedUser();
        $genre = $this->createTestGenre($this->manager);
        $album = $this->createTestAlbum($this->manager, $user, $genre);
        $this->manager->flush();
        
        $this->loginUser($user);

        $crawler = $this->client->request('GET', '/review/new');
        self::assertResponseIsSuccessful();

        $form = $crawler->selectButton('Save')->form([
            'review[rating]' => '5',
            'review[reviewText]' => 'Great album!',
            'review[album]' => $album->getId(),
            'review[createdAt]' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);

        $this->client->submit($form);
        
        // Should redirect after successful creation
        self::assertResponseRedirects('/review');
        
        // Verify review was created
        $savedReview = $this->reviewRepository->findOneBy(['reviewText' => 'Great album!']);
        self::assertNotNull($savedReview);
        self::assertSame('Great album!', $savedReview->getReviewText());
    }

    // Test 5: Authenticated user can create an album
    public function testAuthenticatedUserCanCreateAlbum(): void
    {
        $user = $this->createAuthenticatedUser();
        $genre = $this->createTestGenre($this->manager);
        $this->manager->flush();
        
        $this->loginUser($user);

        $crawler = $this->client->request('GET', '/album/new');
        self::assertResponseIsSuccessful();

        $form = $crawler->selectButton('Save')->form([
            'album[title]' => 'Test Album',
            'album[artist]' => 'Test Artist',
            'album[trackList]' => 'Track 1, Track 2',
            'album[genre]' => $genre->getId(),
        ]);

        $this->client->submit($form);
        
        // Should redirect after successful creation
        self::assertResponseRedirects('/album');
        
        // Verify album was created
        $savedAlbum = $this->albumRepository->findOneBy(['title' => 'Test Album']);
        self::assertNotNull($savedAlbum);
        self::assertSame('Test Album', $savedAlbum->getTitle());
    }

    // Test 6: User cannot edit someone else's review
    public function testUserCannotEditSomeoneElsesReview(): void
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

    // Test 7: User cannot delete someone else's review
    public function testUserCannotDeleteSomeoneElsesReview(): void
    {
        $user1 = $this->createAuthenticatedUser('user1@example.com');
        $user2 = $this->createAuthenticatedUser('user2@example.com');
        $genre = $this->createTestGenre($this->manager);
        $album = $this->createTestAlbum($this->manager, $user1, $genre);
        $review = $this->createTestReview($this->manager, $album, $user1);
        $this->manager->flush();

        // Login as user2 (not the owner)
        $this->loginUser($user2);

        $this->client->request('POST', '/review/' . $review->getId(), [
            '_token' => 'test-token'
        ]);
        
        // Should return 403 Forbidden
        self::assertResponseStatusCodeSame(403);
    }

    // Test 8: Moderator/admin can delete a review
    public function testModeratorCanDeleteReview(): void
    {
        $user1 = $this->createAuthenticatedUser('user1@example.com');
        $moderator = $this->createAuthenticatedUser('moderator@example.com', ['ROLE_MODERATOR']);
        $genre = $this->createTestGenre($this->manager);
        $album = $this->createTestAlbum($this->manager, $user1, $genre);
        $review = $this->createTestReview($this->manager, $album, $user1);
        $this->manager->flush();
        $reviewId = $review->getId();

        // Login as moderator
        $this->loginUser($moderator);

        // Get CSRF token from the delete form
        $crawler = $this->client->request('GET', '/review/' . $reviewId);
        $form = $crawler->selectButton('Delete')->form();
        
        $this->client->submit($form);
        
        // Should redirect after successful deletion
        self::assertResponseRedirects('/review');
        
        // Verify review was deleted
        $this->manager->clear();
        $deletedReview = $this->reviewRepository->find($reviewId);
        self::assertNull($deletedReview);
    }

    // Test 9: Admin-only pages reject normal users
    public function testAdminPagesRejectNormalUsers(): void
    {
        $user = $this->createAuthenticatedUser();
        $this->loginUser($user);

        $this->client->request('GET', '/admin');
        
        // Should return 403 Forbidden or redirect
        self::assertTrue(
            $this->client->getResponse()->isForbidden() || 
            $this->client->getResponse()->isRedirect()
        );
    }

    // Test 10: Admin can access admin pages
    public function testAdminCanAccessAdminPages(): void
    {
        $admin = $this->createAuthenticatedUser('admin@example.com', ['ROLE_ADMIN']);
        $this->loginUser($admin);

        $this->client->request('GET', '/admin');
        
        // Should be successful (200 or redirect to dashboard)
        self::assertTrue(
            $this->client->getResponse()->isSuccessful() || 
            $this->client->getResponse()->isRedirect()
        );
    }
}

