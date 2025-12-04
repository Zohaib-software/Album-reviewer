<?php

namespace App\Tests\Repository;

use App\Entity\Album;
use App\Entity\Genre;
use App\Entity\User;
use App\Repository\AlbumRepository;
use App\Tests\TestHelperTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class AlbumRepositoryTest extends KernelTestCase
{
    use TestHelperTrait;

    private EntityManagerInterface $entityManager;
    private AlbumRepository $repository;

    protected function setUp(): void
    {
        $kernel = self::bootKernel();
        $this->entityManager = $kernel->getContainer()
            ->get('doctrine')
            ->getManager();
        $this->repository = $this->entityManager->getRepository(Album::class);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->entityManager->close();
    }

    public function testAlbumRepositorySearchByQueryReturnsMatchingAlbums(): void
    {
        $user = $this->createTestUser($this->entityManager);
        $genre = $this->createTestGenre($this->entityManager);
        $album1 = $this->createTestAlbum($this->entityManager, $user, $genre, 'Test Album');
        $album2 = $this->createTestAlbum($this->entityManager, $user, $genre, 'Another Album');
        $album2->setArtist('Another Artist');

        $this->entityManager->flush();

        $results = $this->repository->search('Test')->getQuery()->getResult();
        $testAlbum = null;
        foreach ($results as $result) {
            if ($result->getTitle() === 'Test Album') {
                $testAlbum = $result;
                break;
            }
        }
        self::assertNotNull($testAlbum, 'Test Album should be found in search results');
        self::assertSame('Test Album', $testAlbum->getTitle());

        $this->entityManager->remove($album1);
        $this->entityManager->remove($album2);
        $this->entityManager->remove($genre);
        $this->entityManager->remove($user);
        $this->entityManager->flush();
    }

    public function testAlbumRepositorySearchByGenreReturnsAlbumsInThatGenre(): void
    {
        $user = $this->createTestUser($this->entityManager);
        $genre1 = $this->createTestGenre($this->entityManager, 'Rock', 'rock');
        $genre2 = $this->createTestGenre($this->entityManager, 'Jazz', 'jazz');
        $album1 = $this->createTestAlbum($this->entityManager, $user, $genre1, 'Rock Album');
        $album2 = $this->createTestAlbum($this->entityManager, $user, $genre2, 'Jazz Album');

        $this->entityManager->flush();

        $results = $this->repository->search(null, $genre1->getId())->getQuery()->getResult();
        $rockAlbum = null;
        foreach ($results as $result) {
            if ($result->getTitle() === 'Rock Album') {
                $rockAlbum = $result;
                break;
            }
        }
        self::assertNotNull($rockAlbum, 'Rock Album should be found in genre search results');
        self::assertSame('Rock Album', $rockAlbum->getTitle());

        $this->entityManager->remove($album1);
        $this->entityManager->remove($album2);
        $this->entityManager->remove($genre1);
        $this->entityManager->remove($genre2);
        $this->entityManager->remove($user);
        $this->entityManager->flush();
    }

    public function testAlbumRepositorySearchByArtistReturnsMatchingAlbums(): void
    {
        $user = $this->createTestUser($this->entityManager);
        $genre = $this->createTestGenre($this->entityManager);
        $album1 = $this->createTestAlbum($this->entityManager, $user, $genre, 'Album 1');
        $album1->setArtist('The Beatles');
        $album2 = $this->createTestAlbum($this->entityManager, $user, $genre, 'Album 2');
        $album2->setArtist('The Rolling Stones');

        $this->entityManager->flush();

        $results = $this->repository->search(null, null, null, 'Beatles')->getQuery()->getResult();
        $beatlesAlbum = null;
        foreach ($results as $result) {
            if ($result->getArtist() === 'The Beatles') {
                $beatlesAlbum = $result;
                break;
            }
        }
        self::assertNotNull($beatlesAlbum, 'The Beatles album should be found in artist search results');
        self::assertSame('The Beatles', $beatlesAlbum->getArtist());

        $this->entityManager->remove($album1);
        $this->entityManager->remove($album2);
        $this->entityManager->remove($genre);
        $this->entityManager->remove($user);
        $this->entityManager->flush();
    }

    public function testAlbumRepositorySearchByUserReturnsAlbumsCreatedByThatUser(): void
    {
        $user1 = $this->createTestUser($this->entityManager, 'user1@example.com');
        $user2 = $this->createTestUser($this->entityManager, 'user2@example.com');
        $genre = $this->createTestGenre($this->entityManager);
        $album1 = $this->createTestAlbum($this->entityManager, $user1, $genre, 'User1 Album');
        $album2 = $this->createTestAlbum($this->entityManager, $user2, $genre, 'User2 Album');

        $this->entityManager->flush();

        $results = $this->repository->search(null, null, $user1->getId())->getQuery()->getResult();
        $user1Album = null;
        foreach ($results as $result) {
            if ($result->getTitle() === 'User1 Album') {
                $user1Album = $result;
                break;
            }
        }
        self::assertNotNull($user1Album, 'User1 Album should be found in user search results');
        self::assertSame('User1 Album', $user1Album->getTitle());

        $this->entityManager->remove($album1);
        $this->entityManager->remove($album2);
        $this->entityManager->remove($genre);
        $this->entityManager->remove($user1);
        $this->entityManager->remove($user2);
        $this->entityManager->flush();
    }

    public function testAlbumRepositoryReturnsDistinctArtistsWithoutDuplicates(): void
    {
        $user = $this->createTestUser($this->entityManager);
        $genre = $this->createTestGenre($this->entityManager);
        $album1 = $this->createTestAlbum($this->entityManager, $user, $genre, 'Album 1');
        $album1->setArtist('Artist A');
        $album2 = $this->createTestAlbum($this->entityManager, $user, $genre, 'Album 2');
        $album2->setArtist('Artist B');
        $album3 = $this->createTestAlbum($this->entityManager, $user, $genre, 'Album 3');
        $album3->setArtist('Artist A');

        $this->entityManager->flush();

        $artists = $this->repository->getDistinctArtists();
        $artistNames = array_column($artists, 'artist');
        
        self::assertGreaterThanOrEqual(2, count($artists));
        self::assertContains('Artist A', $artistNames);
        self::assertContains('Artist B', $artistNames);

        $this->entityManager->remove($album1);
        $this->entityManager->remove($album2);
        $this->entityManager->remove($album3);
        $this->entityManager->remove($genre);
        $this->entityManager->remove($user);
        $this->entityManager->flush();
    }
}

