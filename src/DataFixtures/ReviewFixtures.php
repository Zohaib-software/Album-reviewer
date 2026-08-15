<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Album;
use App\Entity\Review;
use App\Entity\Track;
use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Faker\Factory;

class ReviewFixtures extends Fixture implements DependentFixtureInterface
{
    private const ALBUM_REVIEW_COUNT = 30000;
    private const TRACK_REVIEW_COUNT = 30000;

    public function load(ObjectManager $manager): void
    {
        $faker = Factory::create();
        $batchSize = 500;
        $totalAlbums = 10000;

        for ($albumIndex = 0; $albumIndex < $totalAlbums; $albumIndex++) {
            $manager->persist($this->createAlbumReview($faker, $totalAlbums, $albumIndex));
            
            if (($albumIndex + 1) % $batchSize === 0) {
                $manager->flush();
                $manager->clear();
            }
        }

        $remainingAlbumReviews = self::ALBUM_REVIEW_COUNT - $totalAlbums;
        for ($i = 0; $i < $remainingAlbumReviews; $i++) {
            $manager->persist($this->createAlbumReview($faker, $totalAlbums));
            
            if (($i + 1) % $batchSize === 0) {
                $manager->flush();
                $manager->clear();
            }
        }

        $manager->flush();
        $manager->clear();

        $trackRepository = $manager->getRepository(Track::class);
        $userRepository = $manager->getRepository(User::class);
        $totalTracks = $trackRepository->count([]);
        $totalUsers = $userRepository->count([]);

        if ($totalTracks > 0 && $totalUsers > 0) {
            $userIds = $userRepository->createQueryBuilder('u')
                ->select('u.id')
                ->getQuery()
                ->getArrayResult();
            $userIds = array_column($userIds, 'id');
            $userCount = count($userIds);

            for ($i = 0; $i < self::TRACK_REVIEW_COUNT; $i++) {
                $randomOffset = $faker->numberBetween(0, $totalTracks - 1);
                $track = $trackRepository->createQueryBuilder('t')
                    ->setFirstResult($randomOffset)
                    ->setMaxResults(1)
                    ->getQuery()
                    ->getOneOrNullResult();
                
                if ($track) {
                    $review = new Review();
                    $review->setRating($this->getRandomHalfStarRating($faker));
                    $review->setReviewText($faker->paragraph($faker->numberBetween(2, 5)));
                    $review->setCreatedAt(\DateTimeImmutable::createFromMutable($faker->dateTimeBetween('-90 days', 'now')));
                    
                    $randomUserId = $userIds[$faker->numberBetween(0, $userCount - 1)];
                    $user = $userRepository->find($randomUserId);
                    $review->setUser($user);
                    $review->setTrack($track);
                    
                    $manager->persist($review);

                    if (($i + 1) % $batchSize === 0) {
                        $manager->flush();
                        $manager->clear();
                    }
                }
            }
        }
        
        $manager->flush();
        $manager->clear();
    }

    private function createAlbumReview($faker, int $totalAlbums, ?int $albumIndex = null): Review
    {
        $review = new Review();
        $rating = $this->getRandomHalfStarRating($faker);
        $review->setRating($rating);

        $sentenceCount = $faker->numberBetween(2, 5);
        $review->setReviewText($faker->paragraph($sentenceCount));
        $review->setCreatedAt(\DateTimeImmutable::createFromMutable($faker->dateTimeBetween('-90 days', 'now')));
        
        $userChoice = $faker->numberBetween(1, 4);
        if ($userChoice <= 3) {
            $userKeys = ['user', 'moderator', 'admin'];
            $userKey = $userKeys[$userChoice - 1];
        } else {
            $userKey = 'user' . $faker->numberBetween(1, 49997);
        }
        $review->setUser($this->getReference($userKey, User::class));
        $review->setAlbum($this->getReference('album_' . ($albumIndex ?? $faker->numberBetween(0, $totalAlbums - 1)), Album::class));
        
        return $review;
    }

    private function getRandomHalfStarRating($faker): float
    {
        return (float) $faker->numberBetween(1, 5);
    }

    public function getDependencies(): array
    {
        return [
            UserFixtures::class,
            AlbumFixtures::class,
            TrackFixtures::class,
        ];
    }
}
