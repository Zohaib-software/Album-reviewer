<?php

namespace App\Tests\Controller;

use App\Entity\Album;
use App\Entity\Genre;
use App\Entity\User;
use App\Tests\TestHelperTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class RateLimitTest extends WebTestCase
{
    use TestHelperTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $manager;
    private UserPasswordHasherInterface $passwordHasher;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->manager = static::getContainer()->get('doctrine')->getManager();
        $this->passwordHasher = static::getContainer()->get(UserPasswordHasherInterface::class);
    }

    public function testReviewCreationRateLimit(): void
    {
        // Try to use existing data first
        $user = $this->manager->getRepository(User::class)->findOneBy(['email' => 'ratelimit@test.com']);
        if (!$user) {
            $user = new User();
            $user->setEmail('ratelimit@test.com');
            $user->setUsername('ratelimituser');
            $user->setPassword($this->passwordHasher->hashPassword($user, 'password123'));
            $this->manager->persist($user);
        }

        $genre = $this->manager->getRepository(Genre::class)->findOneBy(['slug' => 'test-genre']);
        if (!$genre) {
            $genre = $this->createTestGenre($this->manager, 'Test Genre', 'test-genre');
        }

        $album = $this->manager->getRepository(Album::class)->findOneBy(['title' => 'Rate Limit Test Album']);
        if (!$album) {
            $album = $this->createTestAlbum($this->manager, $user, $genre, 'Rate Limit Test Album');
        }

        $this->manager->flush();
        $albumId = $album->getId();

        $this->client->loginUser($user);

        // Make 5 requests (should succeed)
        for ($i = 1; $i <= 5; $i++) {
            $this->client->request('GET', '/review/new/album/' . $albumId);
            self::assertResponseIsSuccessful();
        }

        // 6th request should be rate limited
        $this->client->request('GET', '/review/new/album/' . $albumId);
        self::assertResponseStatusCodeSame(429);
    }
}

