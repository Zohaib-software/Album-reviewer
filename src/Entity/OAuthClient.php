<?php

declare(strict_types=1);

namespace App\Entity;

use App\OAuth\OAuthClientSecretHasher;
use Doctrine\ORM\Mapping as ORM;
use FOS\OAuthServerBundle\Entity\Client as BaseClient;

/** ORM entity for OAuth2 registered clients (FOSOAuthServerBundle). */
#[ORM\Entity]
#[ORM\Table(name: 'oauth_client')]
class OAuthClient extends BaseClient
{
    #[ORM\Id]
    #[ORM\Column(type: 'integer')]
    #[ORM\GeneratedValue(strategy: 'AUTO')]
    protected $id;

    /**
     * Plain secrets are hashed before persistence; values that already look like password hashes are stored as-is.
     *
     * {@inheritdoc}
     */
    public function setSecret($secret): void
    {
        if (null === $secret || '' === $secret) {
            parent::setSecret($secret);

            return;
        }

        $value = (string) $secret;
        if (!OAuthClientSecretHasher::isHashed($value)) {
            $value = OAuthClientSecretHasher::hash($value);
        }

        parent::setSecret($value);
    }

    /**
     * Accepts the plaintext secret from the token request and verifies against the stored hash (or legacy plaintext).
     *
     * {@inheritdoc}
     */
    public function checkSecret(?string $secret): bool
    {
        $stored = $this->getSecret();
        if (null === $stored) {
            return true;
        }

        if (OAuthClientSecretHasher::isHashed($stored)) {
            return null !== $secret && '' !== $secret && password_verify($secret, $stored);
        }

        return $secret === $stored;
    }
}

