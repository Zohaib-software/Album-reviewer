<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\OAuthClient;
use App\OAuth\OAuthClientSecretHasher;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * One-time or maintenance: rewrites oauth_client.secret to a password_hash() when it was stored in plaintext.
 * Uses OAUTH_CLIENT_ID / OAUTH_CLIENT_SECRET from the environment (same as AuthTokenController).
 */
#[AsCommand(
    name: 'app:oauth-client:hash-secret',
    description: 'Hash the OAuth client secret in the database (plaintext in .env; bcrypt/argon in oauth_client)',
)]
final class HashOAuthClientSecretCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly string $oauthClientId,
        private readonly string $oauthClientSecret,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $parts = explode('_', $this->oauthClientId, 2);
        if (2 !== \count($parts) || !ctype_digit($parts[0])) {
            $io->error('OAUTH_CLIENT_ID must be {numericId}_{randomId}.');

            return Command::FAILURE;
        }

        $expectedId = (int) $parts[0];
        $randomId = $parts[1];

        $client = $this->entityManager->find(OAuthClient::class, $expectedId);
        if (null === $client) {
            $io->error(sprintf('No oauth_client with id %d. Load fixtures (oauth group) or create a client first.', $expectedId));

            return Command::FAILURE;
        }

        if ($client->getRandomId() !== $randomId) {
            $io->error('OAUTH_CLIENT_ID random part does not match the client row.');

            return Command::FAILURE;
        }

        if (!$client->checkSecret($this->oauthClientSecret)) {
            $io->error('OAUTH_CLIENT_SECRET does not match the current client (plaintext or hash).');

            return Command::FAILURE;
        }

        $stored = (string) $client->getSecret();
        if ('' === $stored) {
            $io->warning('Client has an empty secret; nothing to hash.');

            return Command::SUCCESS;
        }

        if (OAuthClientSecretHasher::isHashed($stored)) {
            $io->success('Client secret is already stored as a password hash.');

            return Command::SUCCESS;
        }

        $client->setSecret($this->oauthClientSecret);
        $this->entityManager->flush();

        $io->success('Client secret updated to a password hash in the database. Plaintext remains only in server env for token requests.');

        return Command::SUCCESS;
    }
}
