<?php

declare(strict_types=1);

namespace App\OAuth;

/**
 * Stores OAuth2 client secrets with password_hash() and verifies via password_verify().
 * Client IDs stay public/plain; only the secret is hashed at rest.
 */
final class OAuthClientSecretHasher
{
    public static function hash(string $plainTextSecret): string
    {
        return password_hash($plainTextSecret, PASSWORD_DEFAULT);
    }

    /**
     * True when the stored value is a hash produced by {@see password_hash()} (or compatible).
     * Unknown/plain strings yield algo null (PHP 8+) or 0 — those are not treated as hashes.
     */
    public static function isHashed(string $stored): bool
    {
        $algo = password_get_info($stored)['algo'];

        return null !== $algo && 0 !== $algo;
    }
}
