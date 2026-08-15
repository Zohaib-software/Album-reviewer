<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\OAuthClient;
use App\Kernel;
use App\OAuth\OAuthClientSecretHasher;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use OAuth2\OAuth2;

/**
 * Ensures the test SQLite DB has an oauth_client row matching OAUTH_CLIENT_ID / OAUTH_CLIENT_SECRET
 * from phpunit.dist.xml so ReviewApiTest can obtain password-grant tokens.
 */
final class OAuthClientTestBootstrap
{
    public static function ensureClient(): void
    {
        $publicId = $_ENV['OAUTH_CLIENT_ID'] ?? getenv('OAUTH_CLIENT_ID');
        $secret = $_ENV['OAUTH_CLIENT_SECRET'] ?? getenv('OAUTH_CLIENT_SECRET');
        if (!\is_string($publicId) || $publicId === '' || !\is_string($secret) || $secret === '') {
            return;
        }

        $parts = explode('_', $publicId, 2);
        if (count($parts) !== 2 || !ctype_digit($parts[0])) {
            fwrite(STDERR, "OAUTH_CLIENT_ID must be {numericId}_{randomId}.\n");

            return;
        }

        $expectedId = (int) $parts[0];
        $randomId = $parts[1];

        $_SERVER['APP_ENV'] ??= 'test';
        $_ENV['APP_ENV'] = $_SERVER['APP_ENV'];

        (new \Symfony\Component\Dotenv\Dotenv())->bootEnv(dirname(__DIR__, 2).'/.env');

        $kernel = new Kernel('test', true);
        $kernel->boot();

        try {
            $container = $kernel->getContainer();
            if ($container === null) {
                return;
            }

            /** @var ManagerRegistry $doctrine */
            $doctrine = $container->get('doctrine');
            $em = $doctrine->getManager();
            if (!$em instanceof EntityManagerInterface) {
                throw new \RuntimeException('Expected Doctrine EntityManager.');
            }

            $existing = $em->find(OAuthClient::class, $expectedId);
            if ($existing !== null
                && $existing->getRandomId() === $randomId
                && $existing->checkSecret($secret)
                && \in_array(OAuth2::GRANT_TYPE_USER_CREDENTIALS, $existing->getAllowedGrantTypes(), true)
            ) {
                $stored = (string) $existing->getSecret();
                if ($stored !== '' && !OAuthClientSecretHasher::isHashed($stored)) {
                    $existing->setSecret($secret);
                    $em->flush();
                }

                return;
            }

            $connection = $em->getConnection();
            $connection->executeStatement('DELETE FROM oauth_access_token');
            $connection->executeStatement('DELETE FROM oauth_auth_code');
            $connection->executeStatement('DELETE FROM oauth_refresh_token');
            $connection->executeStatement('DELETE FROM oauth_client');

            if ($connection->getDatabasePlatform() instanceof SQLitePlatform) {
                $connection->executeStatement("DELETE FROM sqlite_sequence WHERE name='oauth_client'");
            }

            $client = new OAuthClient();
            $client->setRandomId($randomId);
            $client->setSecret($secret);
            $client->setRedirectUris([]);
            $client->setAllowedGrantTypes([
                OAuth2::GRANT_TYPE_USER_CREDENTIALS,
                OAuth2::GRANT_TYPE_REFRESH_TOKEN,
            ]);

            $em->persist($client);
            $em->flush();
        } finally {
            $kernel->shutdown();
        }
    }
}
