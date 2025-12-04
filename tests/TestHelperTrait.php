<?php

namespace App\Tests;

use App\Entity\Album;
use App\Entity\Genre;
use App\Entity\Review;
use App\Entity\Track;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;

trait TestHelperTrait
{
    protected function createSchema(EntityManagerInterface $em): void
    {
        $schemaTool = new SchemaTool($em);
        $metadata = $em->getMetadataFactory()->getAllMetadata();
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);
    }

    /**
     * Clean up test data created during tests
     * This should be called in tearDown() methods
     * Removes data created by tests (identified by test patterns in names/emails)
     */
    protected function cleanupTestData(EntityManagerInterface $em): void
    {
        // Delete in reverse order of dependencies to avoid foreign key constraints
        $em->createQuery('DELETE FROM App\Entity\Review r WHERE r.reviewText LIKE :testPattern OR r.reviewText = :testText')
            ->setParameter('testPattern', 'Test%')
            ->setParameter('testText', 'Test review text')
            ->execute();

        $em->createQuery('DELETE FROM App\Entity\Track t WHERE t.title LIKE :testPattern OR t.title = :testTitle')
            ->setParameter('testPattern', 'Test%')
            ->setParameter('testTitle', 'Test Track')
            ->execute();

        $em->createQuery('DELETE FROM App\Entity\Album a WHERE a.title LIKE :testPattern OR a.title = :testTitle OR a.artist = :testArtist')
            ->setParameter('testPattern', 'Test%')
            ->setParameter('testTitle', 'Test Album')
            ->setParameter('testArtist', 'Test Artist')
            ->execute();

        // Only delete test genres that were created by tests (not the real ones)
        $em->createQuery('DELETE FROM App\Entity\Genre g WHERE g.slug LIKE :testPattern AND g.name LIKE :testName')
            ->setParameter('testPattern', 'test%')
            ->setParameter('testName', 'Test%')
            ->execute();

        // Delete test users (those with @example.com emails or usernames with timestamp pattern)
        // Pattern matches: username_timestamp_uniqid (has two underscores separating three parts)
        $em->createQuery('DELETE FROM App\Entity\User u WHERE u.email LIKE :testEmail OR u.username LIKE :userPattern')
            ->setParameter('testEmail', '%@example.com')
            ->setParameter('userPattern', '%_%_%')
            ->execute();

        $em->flush();
        $em->clear();
    }

    protected function createTestUser(EntityManagerInterface $em, string $email = 'test@example.com'): User
    {
        // Check if user already exists
        $existingUser = $em->getRepository(User::class)->findOneBy(['email' => $email]);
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
        $user->setPassword('$2y$13$test');
        $em->persist($user);
        return $user;
    }

    protected function createTestGenre(EntityManagerInterface $em, string $name = 'Rock', string $slug = 'rock'): Genre
    {
        // Check if genre already exists
        $existingGenre = $em->getRepository(Genre::class)->findOneBy(['slug' => $slug]);
        if ($existingGenre) {
            return $existingGenre;
        }

        $genre = new Genre();
        $genre->setName($name);
        $genre->setSlug($slug);
        $em->persist($genre);
        return $genre;
    }

    protected function createTestAlbum(EntityManagerInterface $em, User $user, Genre $genre, string $title = 'Test Album'): Album
    {
        $album = new Album();
        $album->setTitle($title);
        $album->setArtist('Test Artist');
        $album->setTrackList('Track 1, Track 2');
        $album->setCoverImage('images/test.jpg');
        $album->setUser($user);
        $album->setGenre($genre);
        $em->persist($album);
        return $album;
    }

    protected function createTestReview(EntityManagerInterface $em, Album $album, User $user, int $rating = 5): Review
    {
        $review = new Review();
        $review->setRating($rating);
        $review->setReviewText('Test review text');
        $review->setCreatedAt(new \DateTimeImmutable());
        $review->setAlbum($album);
        $review->setUser($user);
        $em->persist($review);
        return $review;
    }
}

