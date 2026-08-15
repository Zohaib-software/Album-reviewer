<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\OAuthClient;
use App\OAuth\OAuthClientSecretHasher;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ObjectManager;
use OAuth2\OAuth2;

/**
 * Seeds {@see OAuthClient} from OAUTH_CLIENT_ID / OAUTH_CLIENT_SECRET (.env).
 * The secret is stored hashed (bcrypt/argon) in the oauth_client table; .env keeps the plaintext for token requests.
 *
 * Full load: runs before {@see UserFixtures} / {@see GenreFixtures} via fixture dependencies.
 * Targeted load (existing DB): {@code php bin/console doctrine:fixtures:load --append --group=oauth}
 */
final class OAuthClientFixtures extends Fixture implements FixtureGroupInterface
{
    public function __construct(
        private readonly string $oauthClientId,
        private readonly string $oauthClientSecret,
    ) {
    }

    public static function getGroups(): array
    {
        return ['oauth'];
    }

    public function load(ObjectManager $manager): void
    {
        if (!$manager instanceof EntityManagerInterface) {
            throw new \LogicException(sprintf('%s requires Doctrine ORM.', self::class));
        }

        $parts = explode('_', $this->oauthClientId, 2);
        if (2 !== count($parts) || !ctype_digit($parts[0])) {
            throw new \InvalidArgumentException('OAUTH_CLIENT_ID must be {numericId}_{randomId}.');
        }

        $expectedId = (int) $parts[0];
        $randomId = $parts[1];

        $existing = $manager->find(OAuthClient::class, $expectedId);
        if (null !== $existing
            && $existing->getRandomId() === $randomId
            && $existing->checkSecret($this->oauthClientSecret)
            && \in_array(OAuth2::GRANT_TYPE_USER_CREDENTIALS, $existing->getAllowedGrantTypes(), true)
        ) {
            $stored = (string) $existing->getSecret();
            if ('' !== $stored && !OAuthClientSecretHasher::isHashed($stored)) {
                $existing->setSecret($this->oauthClientSecret);
                $manager->flush();
            }

            return;
        }

        $connection = $manager->getConnection();
        $connection->executeStatement('DELETE FROM oauth_access_token');
        $connection->executeStatement('DELETE FROM oauth_auth_code');
        $connection->executeStatement('DELETE FROM oauth_refresh_token');
        $connection->executeStatement('DELETE FROM oauth_client');

        if ($connection->getDatabasePlatform() instanceof SQLitePlatform) {
            $connection->executeStatement("DELETE FROM sqlite_sequence WHERE name='oauth_client'");
        }

        $client = new OAuthClient();
        $client->setRandomId($randomId);
        $client->setSecret($this->oauthClientSecret);
        $client->setRedirectUris([]);
        $client->setAllowedGrantTypes([
            OAuth2::GRANT_TYPE_USER_CREDENTIALS,
            OAuth2::GRANT_TYPE_REFRESH_TOKEN,
        ]);

        $manager->persist($client);
        $manager->flush();
    }
}
