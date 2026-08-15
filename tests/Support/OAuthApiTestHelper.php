<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;

final class OAuthApiTestHelper
{
    /** Symfony server bag key for the HTTP Accept header (FOSRest format_listener requires JSON on /api when fallback_format is false). */
    public const HTTP_ACCEPT_JSON = 'HTTP_ACCEPT';

    public const ACCEPT_APPLICATION_JSON = 'application/json';
    /**
     * Resource-owner password grant to /oauth/v2/token (form body).
     * Uses OAUTH_CLIENT_ID and OAUTH_CLIENT_SECRET from the environment.
     * The `username` parameter must be the account username (User::username), not email.
     */
    public static function requestPasswordGrantToken(KernelBrowser $client, string $username, string $password): string
    {
        $clientId = $_ENV['OAUTH_CLIENT_ID'] ?? getenv('OAUTH_CLIENT_ID');
        $clientSecret = $_ENV['OAUTH_CLIENT_SECRET'] ?? getenv('OAUTH_CLIENT_SECRET');

        if (!\is_string($clientId) || $clientId === '' || !\is_string($clientSecret) || $clientSecret === '') {
            throw new \RuntimeException('OAUTH_CLIENT_ID and OAUTH_CLIENT_SECRET must be set for password-grant API tests.');
        }

        $client->request(
            'POST',
            '/oauth/v2/token',
            parameters: [
                'grant_type' => 'password',
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'username' => $username,
                'password' => $password,
            ],
            server: [
                'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
                self::HTTP_ACCEPT_JSON => self::ACCEPT_APPLICATION_JSON,
            ],
        );

        $raw = $client->getResponse()->getContent();
        $decoded = json_decode($raw, true);

        if (\is_array($decoded) && isset($decoded['access_token']) && \is_string($decoded['access_token'])) {
            return $decoded['access_token'];
        }

        throw new \RuntimeException('Failed to obtain OAuth token: '.$raw);
    }

    /**
     * HTTP request with optional JSON body and optional Bearer token.
     * When $body is null, no request body is sent (e.g. DELETE with auth only).
     */
    public static function jsonRequest(
        KernelBrowser $client,
        string $method,
        string $uri,
        ?array $body = null,
        ?string $bearerToken = null,
        array $server = [],
    ): void {
        $mergedServer = array_merge(
            [self::HTTP_ACCEPT_JSON => self::ACCEPT_APPLICATION_JSON],
            $server,
        );
        if ($bearerToken !== null) {
            $mergedServer['HTTP_AUTHORIZATION'] = 'Bearer '.$bearerToken;
        }

        $content = null;
        if ($body !== null) {
            $mergedServer['CONTENT_TYPE'] = $mergedServer['CONTENT_TYPE'] ?? 'application/json';
            $content = json_encode($body, JSON_THROW_ON_ERROR);
        }

        $client->request($method, $uri, server: $mergedServer, content: $content);
    }
}
