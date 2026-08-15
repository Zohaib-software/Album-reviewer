<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Track;
use App\Entity\Album;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Faker\Factory;

class TrackFixtures extends Fixture implements DependentFixtureInterface
{
    private const TARGET_TRACK_COUNT = 50000;

    public function load(ObjectManager $manager): void
    {
        $faker = Factory::create();
        $batchSize = 500;
        
        $albumRepository = $manager->getRepository(Album::class);
        $albums = $albumRepository->createQueryBuilder('a')
            ->getQuery()
            ->toIterable();
        
        $albumsCount = $albumRepository->count([]);
        if ($albumsCount === 0) {
            return;
        }

        $tracksPerAlbum = (int) floor(self::TARGET_TRACK_COUNT / $albumsCount);
        $remainingTracks = self::TARGET_TRACK_COUNT % $albumsCount;
        $totalTracksCreated = 0;
        $albumIndex = 0;

        foreach ($albums as $album) {
            $trackCount = $tracksPerAlbum + ($albumIndex < $remainingTracks ? 1 : 0);
            
            for ($i = 1; $i <= $trackCount; $i++) {
                $track = new Track();
                $track->setTitle($faker->words(rand(1, 3), true));
                $track->setDuration(sprintf('%d:%02d', $faker->numberBetween(2, 6), $faker->numberBetween(0, 59)));
                $track->setAlbum($album);
                $track->setGenre($album->getGenre());
                
                $manager->persist($track);
                $totalTracksCreated++;

                if ($totalTracksCreated % $batchSize === 0) {
                    $manager->flush();
                    $manager->clear();
                }
            }
            
            $albumIndex++;
        }

        $manager->flush();
    }

    public function getDependencies(): array
    {
        return [
            AlbumFixtures::class,
        ];
    }
}

