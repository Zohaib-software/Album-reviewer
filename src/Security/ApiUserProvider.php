<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use App\Repository\UserRepository;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * Loads {@see User} for OAuth2 password grant and related API flows.
 * Accepts account {@see User::getUsername()} or email, matching {@see LoginAuthenticator}.
 */
final class ApiUserProvider implements UserProviderInterface
{
    public function __construct(
        private readonly UserRepository $userRepository,
    ) {
    }

    public function refreshUser(UserInterface $user): UserInterface
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(sprintf('Invalid user class "%s".', $user::class));
        }

        $username = $user->getUsername();
        if (null === $username || '' === $username) {
            throw new UnsupportedUserException('Cannot refresh a user without a username.');
        }

        return $this->loadUserByIdentifier($username);
    }

    public function supportsClass(string $class): bool
    {
        return User::class === $class || is_subclass_of($class, User::class);
    }

    public function loadUserByIdentifier(string $identifier): UserInterface
    {
        $user = str_contains($identifier, '@')
            ? $this->userRepository->findOneBy(['email' => $identifier])
            : $this->userRepository->findOneByUsername($identifier);

        if (null === $user) {
            $user = str_contains($identifier, '@')
                ? $this->userRepository->findOneByUsername($identifier)
                : $this->userRepository->findOneBy(['email' => $identifier]);
        }

        if (null === $user) {
            throw new UserNotFoundException(sprintf('No user found for identifier "%s".', $identifier));
        }

        return $user;
    }
}
