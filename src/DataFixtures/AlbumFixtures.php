<?php

namespace App\DataFixtures;

use App\Entity\Album;
use App\Entity\Genre;
use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Faker\Factory;

class AlbumFixtures extends Fixture implements DependentFixtureInterface
{
    private const ALBUM_COUNT = 10000;

    public function load(ObjectManager $manager): void
    {
        $faker = Factory::create();
        $batchSize = 500;
        $genreKeys = ['rock', 'pop', 'hip-hop', 'r-and-b', 'jazz', 'classical', 'electronic', 'metal', 'indie', 'country', 'reggae', 'funk', 'soul', 'house', 'techno', 'blues', 'folk', 'latin', 'k-pop', 'lo-fi'];

        for ($i = 0; $i < self::ALBUM_COUNT; $i++) {
            $album = new Album();

            $album->setTitle($faker->words(rand(2, 4), true));
            $album->setArtist($faker->randomElement([
                $faker->name(),
                $faker->firstName() . ' ' . $faker->lastName(),
                'The ' . $faker->word() . 's',
                $faker->firstName() . ' & ' . $faker->firstName()
            ]));
            
            $trackCount = rand(6, 15);
            $tracks = [];
            for ($j = 0; $j < $trackCount; $j++) {
                $tracks[] = $faker->words(rand(1, 3), true);
            }
            $album->setTrackList(implode(', ', $tracks));

            $album->setCoverImage('images/image' . $faker->numberBetween(1, 20) . '.jpg');
            $genreKey = $faker->randomElement($genreKeys);
            $album->setGenre($this->getReference($genreKey, Genre::class));
            
            $userChoice = $faker->numberBetween(1, 4);
            if ($userChoice <= 3) {
                $userKeys = ['user', 'moderator', 'admin'];
                $userKey = $userKeys[$userChoice - 1];
            } else {
                $userKey = 'user' . $faker->numberBetween(1, 49997);
            }
            $album->setUser($this->getReference($userKey, User::class));

            $manager->persist($album);
            $this->addReference('album_' . $i, $album);

            if (($i + 1) % $batchSize === 0) {
                $manager->flush();
                $manager->clear();
            }
        }

        $manager->flush();
    }

    public function getDependencies(): array
    {
        return [
            UserFixtures::class,
            GenreFixtures::class,
        ];
    }
}
