<?php

namespace App\Tests\Repository;

use App\Entity\Genre;
use App\Repository\GenreRepository;
use App\Tests\TestHelperTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class GenreRepositoryTest extends KernelTestCase
{
    use TestHelperTrait;

    private EntityManagerInterface $entityManager;
    private GenreRepository $repository;

    protected function setUp(): void
    {
        $kernel = self::bootKernel();
        $this->entityManager = $kernel->getContainer()
            ->get('doctrine')
            ->getManager();
        $this->repository = $this->entityManager->getRepository(Genre::class);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->entityManager->close();
    }

    public function testGenreRepositorySearchByQueryReturnsMatchingGenres(): void
    {
        $genre1 = new Genre();
        $genre1->setName('Rock');
        $genre1->setSlug('rock');
        $this->entityManager->persist($genre1);

        $genre2 = new Genre();
        $genre2->setName('Jazz');
        $genre2->setSlug('jazz');
        $this->entityManager->persist($genre2);

        $this->entityManager->flush();

        $results = $this->repository->search('Rock')->getQuery()->getResult();
        $rockGenre = null;
        foreach ($results as $result) {
            if ($result->getName() === 'Rock') {
                $rockGenre = $result;
                break;
            }
        }
        self::assertNotNull($rockGenre, 'Rock genre should be found in search results');
        self::assertSame('Rock', $rockGenre->getName());

        $this->entityManager->remove($genre1);
        $this->entityManager->remove($genre2);
        $this->entityManager->flush();
    }

}

