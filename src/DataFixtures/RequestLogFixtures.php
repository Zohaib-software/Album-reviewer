<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\RequestLog;
use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Faker\Factory;

class RequestLogFixtures extends Fixture implements DependentFixtureInterface
{
    private array $methods = ['GET', 'POST', 'PUT', 'DELETE', 'PATCH'];

    private array $endpoints = [
        '/albums',
        '/albums/new',
        '/albums/1',
        '/albums/1?mode=edit',
        '/tracks',
        '/tracks/new',
        '/tracks/1',
        '/tracks/1?mode=edit',
        '/genres',
        '/genres/new',
        '/genres/1',
        '/genres/1?mode=edit',
        '/reviews',
        '/reviews/suggestions',
        '/albums/1/reviews',
        '/tracks/1/reviews',
        '/reviews/1',
        '/reviews/1?mode=edit',
        '/admin',
        '/admin/logs',
        '/login',
        '/register',
        '/api/albums',
        '/api/tracks',
        '/api/reviews',
        '/search?q=test',
        '/profile',
        '/settings',
    ];

    private array $userAgents = [
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
        'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36',
        'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36',
        'Mozilla/5.0 (iPhone; CPU iPhone OS 14_0 like Mac OS X) AppleWebKit/605.1.15',
        'Mozilla/5.0 (Android 10; Mobile) AppleWebKit/537.36',
    ];

    public function load(ObjectManager $manager): void
    {
        $faker = Factory::create();
        
        $users = $manager->getRepository(User::class)->findAll();
        $userCount = count($users);

        $logsPerMethod = 20;

        $methodStatusCodes = [
            'GET' => [200, 200, 200, 301, 302, 304, 404, 404, 404, 404, 500, 500, 502, 503],
            'POST' => [200, 200, 201, 201, 201, 400, 400, 401, 403, 403, 422, 422, 500, 500, 503],
            'PUT' => [200, 200, 200, 204, 204, 400, 400, 404, 404, 404, 422, 500, 500, 502],
            'DELETE' => [200, 200, 204, 204, 204, 404, 404, 404, 403, 403, 500, 500, 502, 503],
            'PATCH' => [200, 200, 200, 204, 204, 400, 400, 404, 404, 422, 422, 500, 500, 503],
        ];

        $logCount = 0;
        $now = new \DateTimeImmutable();

        foreach ($this->methods as $method) {
            $statusCodesForMethod = $methodStatusCodes[$method];
            
            for ($i = 0; $i < $logsPerMethod; $i++) {
                $log = new RequestLog();
                
                $log->setMethod($method);
                
                $endpoint = $faker->randomElement($this->endpoints);
                if ($faker->boolean(30)) {
                    $endpoint .= $faker->randomElement(['?page=1', '?q=test', '?sort=date', '?filter=active', '']);
                }
                $log->setEndpoint($endpoint);
                
                $log->setIpAddress($faker->ipv4());
                
                $statusCode = $faker->randomElement($statusCodesForMethod);
                $log->setStatusCode($statusCode);
                
                if ($statusCode >= 200 && $statusCode < 300) {
                    $responseTime = $faker->numberBetween(50, 500);
                } elseif ($statusCode >= 400 && $statusCode < 500) {
                    $responseTime = $faker->numberBetween(10, 200);
                } else {
                    $responseTime = $faker->numberBetween(500, 3000);
                }
                $log->setResponseTime($responseTime);
                
                if ($userCount > 0 && $faker->boolean(70)) {
                    $user = $faker->randomElement($users);
                    $log->setUser($user);
                }
                
                $log->setUserAgent($faker->randomElement($this->userAgents));
                
                $daysAgo = $faker->numberBetween(0, 30);
                $hoursAgo = $faker->numberBetween(0, 23);
                $minutesAgo = $faker->numberBetween(0, 59);
                $secondsAgo = $faker->numberBetween(0, 59);
                $createdAt = $now->modify("-{$daysAgo} days -{$hoursAgo} hours -{$minutesAgo} minutes -{$secondsAgo} seconds");
                $log->setCreatedAt($createdAt);
                
                $manager->persist($log);
                $logCount++;
                
                if ($logCount % 50 === 0) {
                    $manager->flush();
                }
            }
        }

        $manager->flush();
    }

    public function getDependencies(): array
    {
        return [
            UserFixtures::class,
        ];
    }
}

