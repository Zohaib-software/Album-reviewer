<?php

namespace App\Tests\Controller;

use App\Entity\Genre;
use App\Repository\AlbumRepository;
use App\Repository\ReviewRepository;
use App\Repository\UserRepository;
use App\Tests\TestHelperTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * End-to-End User Journey Test
 * 
 * This test covers the complete user journey:
 * 1. Register
 * 2. Log in
 * 3. Create album
 * 4. Create review
 * 5. Edit review
 * 6. Delete review
 * 7. Logout
 */
final class EndToEndUserJourneyTest extends WebTestCase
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
        
        $this->userRepository = $this->manager->getRepository(\App\Entity\User::class);
        $this->albumRepository = $this->manager->getRepository(\App\Entity\Album::class);
        $this->reviewRepository = $this->manager->getRepository(\App\Entity\Review::class);
    }

    public function testCompleteUserJourney(): void
    {
        // Step 1: Register
        $this->client->request('GET', '/register');
        self::assertResponseIsSuccessful();
        self::assertPageTitleContains('Register');

        $crawler = $this->client->getCrawler();
        $form = $crawler->selectButton('Register')->form([
            'registration_form[email]' => 'journey@example.com',
            'registration_form[plainPassword]' => 'password123',
            'registration_form[agreeTerms]' => true,
        ]);

        $this->client->submit($form);
        
        // Verify user was created and logged in, then redirected to home
        self::assertResponseRedirects('/');
        
        // Follow redirect to verify we're logged in
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        
        // Verify user was created
        $this->manager->clear();
        $user = $this->userRepository->findOneBy(['email' => 'journey@example.com']);
        self::assertNotNull($user);
        self::assertSame('journey@example.com', $user->getEmail());

        // Step 2: Log in
        $this->client->request('GET', '/login');
        self::assertResponseIsSuccessful();

        $crawler = $this->client->getCrawler();
        $form = $crawler->selectButton('Sign in')->form([
            'email' => 'journey@example.com',
            'password' => 'password123',
        ]);

        $this->client->submit($form);
        
        // Should redirect after successful login
        self::assertResponseRedirects();
        
        // Follow redirect to verify we're logged in
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();

        // Step 3: Create album
        // First, create a genre (if needed) - in real scenario, genres might be pre-populated
        $genre = $this->createTestGenre($this->manager, 'Rock', 'rock');
        $this->manager->flush();

        $this->client->request('GET', '/album/new');
        self::assertResponseIsSuccessful();

        $crawler = $this->client->getCrawler();
        $form = $crawler->selectButton('Save')->form([
            'album[title]' => 'Journey Test Album',
            'album[artist]' => 'Journey Test Artist',
            'album[trackList]' => 'Track 1, Track 2, Track 3',
            'album[genre]' => $genre->getId(),
        ]);

        $this->client->submit($form);
        
        // Should redirect after successful creation
        self::assertResponseRedirects('/album');
        
        // Verify album was created
        $this->manager->clear();
        $album = $this->albumRepository->findOneBy(['title' => 'Journey Test Album']);
        self::assertNotNull($album);
        self::assertSame('Journey Test Album', $album->getTitle());
        self::assertSame($user->getId(), $album->getUser()->getId());
        $albumId = $album->getId();

        // Step 4: Create review
        $this->client->request('GET', '/review/new');
        self::assertResponseIsSuccessful();

        $crawler = $this->client->getCrawler();
        $form = $crawler->selectButton('Save')->form([
            'review[rating]' => '5',
            'review[reviewText]' => 'This is a great album from my journey test!',
            'review[album]' => $albumId,
            'review[createdAt]' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);

        $this->client->submit($form);
        
        // Should redirect after successful creation
        self::assertResponseRedirects('/review');
        
        // Verify review was created
        $this->manager->clear();
        $review = $this->reviewRepository->findOneBy(['reviewText' => 'This is a great album from my journey test!']);
        self::assertNotNull($review);
        self::assertSame(5, $review->getRating());
        self::assertSame('This is a great album from my journey test!', $review->getReviewText());
        self::assertSame($albumId, $review->getAlbum()->getId());
        self::assertSame($user->getId(), $review->getUser()->getId());
        $reviewId = $review->getId();

        // Step 5: Edit review
        $this->client->request('GET', '/review/' . $reviewId . '/edit');
        self::assertResponseIsSuccessful();

        $crawler = $this->client->getCrawler();
        $form = $crawler->selectButton('Update')->form([
            'review[rating]' => '4',
            'review[reviewText]' => 'Updated review text from journey test',
            'review[album]' => $albumId,
            'review[createdAt]' => $review->getCreatedAt()->format('Y-m-d H:i:s'),
        ]);

        $this->client->submit($form);
        
        // Should redirect after successful update
        self::assertResponseRedirects('/review');
        
        // Verify review was updated
        $this->manager->clear();
        $updatedReview = $this->reviewRepository->find($reviewId);
        self::assertNotNull($updatedReview);
        self::assertSame(4, $updatedReview->getRating());
        self::assertSame('Updated review text from journey test', $updatedReview->getReviewText());

        // Step 6: Delete review
        $crawler = $this->client->request('GET', '/review/' . $reviewId);
        self::assertResponseIsSuccessful();
        
        $form = $crawler->selectButton('Delete')->form();
        $this->client->submit($form);
        
        // Should redirect after successful deletion
        self::assertResponseRedirects('/review');
        
        // Verify review was deleted
        $this->manager->clear();
        $deletedReview = $this->reviewRepository->find($reviewId);
        self::assertNull($deletedReview);

        // Step 7: Logout
        $this->client->request('GET', '/logout');
        
        // Logout should redirect (handled by security component)
        // After logout, try accessing a protected page
        $this->client->request('GET', '/album/new');
        
        // Should redirect to login (user is no longer authenticated)
        self::assertResponseRedirects();
        $location = $this->client->getResponse()->headers->get('Location');
        self::assertStringContainsString('/login', $location);
    }
}

