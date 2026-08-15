<?php

declare(strict_types=1);

namespace App\DataFixtures;

use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

class AppFixtures extends Fixture implements DependentFixtureInterface
{
    public function load(\Doctrine\Persistence\ObjectManager $manager): void
    {
    }

    public function getDependencies(): array
    {
        return [
            UserFixtures::class,
            GenreFixtures::class,
            AlbumFixtures::class,
            TrackFixtures::class,
            ReviewFixtures::class,
            RequestLogFixtures::class,
        ];
    }
}
