<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Genre;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

class GenreFixtures extends Fixture implements DependentFixtureInterface
{
    private const GENRES = [
        'Rock',
        'Pop',
        'Hip Hop',
        'R&B',
        'Jazz',
        'Classical',
        'Electronic',
        'Metal',
        'Indie',
        'Country',
        'Reggae',
        'Funk',
        'Soul',
        'House',
        'Techno',
        'Blues',
        'Folk',
        'Latin',
        'K-Pop',
        'Lo-Fi'
    ];

    public function getDependencies(): array
    {
        return [OAuthClientFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        foreach (self::GENRES as $genreName) {
            $genre = new Genre();
            $genre->setName($genreName);

            $slug = strtolower(str_replace([' ', '&'], ['-', '-and-'], $genreName));
            $slug = preg_replace('/-+/', '-', $slug);
            $slug = trim($slug, '-');
            $genre->setSlug($slug);

            $manager->persist($genre);
            $this->addReference($slug, $genre, Genre::class);
        }
        $manager->flush();
    }
}
