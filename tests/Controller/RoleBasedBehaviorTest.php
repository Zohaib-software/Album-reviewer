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

final class RoleBasedBehaviorTest extends WebTestCase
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

    // Test 1: Regular user cannot access admin dashboard
    public function testRegularUserCannotAccessAdminDashboard(): void
    {
        $user = $this->createAuthenticatedUser('user@example.com', ['ROLE_USER']);
        $this->loginUser($user);

        $this->client->request('GET', '/admin');
        
        // Should return 403 Forbidden or redirect
        self::assertTrue(
            $this->client->getResponse()->isForbidden() || 
            $this->client->getResponse()->isRedirect()
        );
    }

    // Test 2: Moderator can remove problematic reviews
    public function testModeratorCanRemoveProblematicReviews(): void
    {
        $user1 = $this->createAuthenticatedUser('user1@example.com', ['ROLE_USER']);
        $moderator = $this->createAuthenticatedUser('moderator@example.com', ['ROLE_MODERATOR']);
        $genre = $this->createTestGenre($this->manager);
        $album = $this->createTestAlbum($this->manager, $user1, $genre);
        $review = $this->createTestReview($this->manager, $album, $user1);
        $review->setReviewText('Problematic review content');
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

    // Test 3: Admin can delete albums
    public function testAdminCanDeleteAlbums(): void
    {
        $user1 = $this->createAuthenticatedUser('user1@example.com', ['ROLE_USER']);
        $admin = $this->createAuthenticatedUser('admin@example.com', ['ROLE_ADMIN']);
        $genre = $this->createTestGenre($this->manager);
        $album = $this->createTestAlbum($this->manager, $user1, $genre);
        $this->manager->flush();
        $albumId = $album->getId();

        // Login as admin
        $this->loginUser($admin);

        // Get CSRF token from the delete form
        $crawler = $this->client->request('GET', '/album/' . $albumId);
        $form = $crawler->selectButton('Delete')->form();
        
        $this->client->submit($form);
        
        // Should redirect after successful deletion
        self::assertResponseRedirects('/album');
        
        // Verify album was deleted
        $this->manager->clear();
        $deletedAlbum = $this->albumRepository->find($albumId);
        self::assertNull($deletedAlbum);
    }

    // Test 4: Regular user cannot access genre management
    public function testRegularUserCannotAccessGenreManagement(): void
    {
        $user = $this->createAuthenticatedUser('user@example.com', ['ROLE_USER']);
        $this->loginUser($user);

        // Try to access genre creation (moderator+ only)
        $this->client->request('GET', '/genre/new');
        
        // Should return 403 Forbidden
        self::assertResponseStatusCodeSame(403);
    }

    // Test 5: Moderator can access genre management
    public function testModeratorCanAccessGenreManagement(): void
    {
        $moderator = $this->createAuthenticatedUser('moderator@example.com', ['ROLE_MODERATOR']);
        $this->loginUser($moderator);

        // Access genre creation
        $this->client->request('GET', '/genre/new');
        
        // Should be successful
        self::assertResponseIsSuccessful();
    }

    // Test 6: Regular user cannot edit someone else's album
    public function testRegularUserCannotEditSomeoneElsesAlbum(): void
    {
        $user1 = $this->createAuthenticatedUser('user1@example.com', ['ROLE_USER']);
        $user2 = $this->createAuthenticatedUser('user2@example.com', ['ROLE_USER']);
        $genre = $this->createTestGenre($this->manager);
        $album = $this->createTestAlbum($this->manager, $user1, $genre);
        $this->manager->flush();

        // Login as user2 (not the owner)
        $this->loginUser($user2);

        $this->client->request('GET', '/album/' . $album->getId() . '/edit');
        
        // Should return 403 Forbidden
        self::assertResponseStatusCodeSame(403);
    }

    // Test 7: Moderator can edit any album
    public function testModeratorCanEditAnyAlbum(): void
    {
        $user1 = $this->createAuthenticatedUser('user1@example.com', ['ROLE_USER']);
        $moderator = $this->createAuthenticatedUser('moderator@example.com', ['ROLE_MODERATOR']);
        $genre = $this->createTestGenre($this->manager);
        $album = $this->createTestAlbum($this->manager, $user1, $genre);
        $this->manager->flush();

        // Login as moderator
        $this->loginUser($moderator);

        $this->client->request('GET', '/album/' . $album->getId() . '/edit');
        
        // Should be successful
        self::assertResponseIsSuccessful();
    }
}

