<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Faker\Factory;

class UserFixtures extends Fixture implements DependentFixtureInterface
{
    public function __construct(private UserPasswordHasherInterface $passwordHasher){}

    public function getDependencies(): array
    {
        return [OAuthClientFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        $faker = Factory::create();
        $batchSize = 500;
        $hashedPassword = $this->passwordHasher->hashPassword(new User(), 'password123');

        $user = new User();
        $user->setEmail('user@test.com');
        $user->setUsername('testuser');
        $user->setPassword(
            $this->passwordHasher->hashPassword($user, 'user123')
        );
        $manager->persist($user);
        $this->addReference('user', $user, User::class);

        $moderator = new User();
        $moderator->setEmail('moderator@test.com');
        $moderator->setUsername('moderator');
        $moderator->setRoles(['ROLE_MODERATOR']);
        $moderator->setPassword(
            $this->passwordHasher->hashPassword($moderator, 'moderator123')
        );
        $manager->persist($moderator);
        $this->addReference('moderator', $moderator, User::class);

        $admin = new User();
        $admin->setEmail('admin@test.com');
        $admin->setUsername('admin');
        $admin->setRoles(['ROLE_ADMIN']);
        $admin->setPassword(
            $this->passwordHasher->hashPassword($admin, 'admin123')
        );
        $manager->persist($admin);
        $this->addReference('admin', $admin, User::class);

        $manager->flush();
        $manager->clear();

        for ($i = 1; $i <= 49997; $i++) {
            $testUser = new User();
            $testUser->setEmail("user{$i}@test.com");
            $testUser->setUsername("user{$i}");
            $testUser->setPassword($hashedPassword);
            
            $manager->persist($testUser);
            $this->addReference("user{$i}", $testUser, User::class);

            if ($i % $batchSize === 0) {
                $manager->flush();
                $manager->clear();
            }
        }

        $manager->flush();
    }
}
