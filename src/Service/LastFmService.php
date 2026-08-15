<?php

declare(strict_types=1);

namespace App\Service;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Log\LoggerInterface;

/**
 * Client for Last.fm Web Services (`ws.audioscrobbler.com/2.0/`). All calls use GET with a `method`
 * query parameter (`artist.getinfo`, `artist.getsimilar`, etc.); the API key is supplied per request.
 *
 * Failures (non-200, invalid JSON, timeout) return an empty array and log when a logger is configured.
 *
 * @see https://www.last.fm/api
 */
final class LastFmService
{
    private const BASE_URI = 'https://ws.audioscrobbler.com/2.0/';

    private readonly Client $client;

    /**
     * @param string $apiKey Application key from `LASTFM_API_KEY` (or equivalent env binding)
     */
    public function __construct(
        private readonly string $apiKey,
        private readonly ?LoggerInterface $logger = null,
    ) {
        $this->client = new Client([
            'base_uri' => self::BASE_URI,
            'timeout' => 3,
            'connect_timeout' => 2,
            'http_errors' => false,
        ]);
    }

    /**
     * `artist.getinfo` — biography, stats, tags. Empty name or failure yields `[]`.
     *
     * @return array<string, mixed>
     */
    public function getArtistInfo(string $artistName): array
    {
        $artistName = trim($artistName);
        if ('' === $artistName) {
            return [];
        }

        try {
            $response = $this->client->get('', [
                'allow_redirects' => false,
                'headers' => [
                    'User-Agent' => 'Mozilla/5.0 (compatible; MyAlbumReviewer/1.0)',
                ],
                'query' => [
                    'method' => 'artist.getinfo',
                    'artist' => $artistName,
                    'api_key' => $this->apiKey,
                    'format' => 'json',
                ],
            ]);

            if (200 !== $response->getStatusCode()) {
                $this->logger?->warning('Last.fm artist.getinfo returned non-200', [
                    'status_code' => $response->getStatusCode(),
                    'artist' => $artistName,
                    'body' => (string) $response->getBody(),
                ]);

                return [];
            }

            $data = json_decode((string) $response->getBody(), true);
            if (!\is_array($data)) {
                return [];
            }

            return $data;
        } catch (ConnectException $e) {
            $this->logger?->warning('Last.fm artist.getinfo connection failed', [
                'exception' => $e->getMessage(),
                'artist' => $artistName,
            ]);

            return [];
        } catch (GuzzleException|\Throwable $e) {
            $this->logger?->warning('Last.fm artist.getinfo failed', [
                'exception' => $e->getMessage(),
                'artist' => $artistName,
            ]);

            return [];
        }
    }

    /**
     * Same as {@see getArtistInfo}, but guarantees a template-friendly shape when the artist name is
     * non-empty. Last.fm error JSON (e.g. invalid API key, artist not found) has no `artist` key;
     * without this, Twig checks like `lastFmArtist.artist is defined` hide the whole block.
     *
     * @return array<string, mixed> empty array only when $artistName is empty after trim
     */
    public function getArtistInfoForDisplay(string $artistName): array
    {
        $artistName = trim($artistName);
        if ('' === $artistName) {
            return [];
        }

        $raw = $this->getArtistInfo($artistName);
        if (isset($raw['artist']) && \is_array($raw['artist'])) {
            return $raw;
        }

        return [
            'artist' => [
                'name' => $artistName,
                'stats' => [
                    'listeners' => 'N/A',
                    'playcount' => 'N/A',
                ],
                'bio' => [
                    'summary' => 'Artist information currently unavailable. Visit Last.fm for more details.',
                ],
            ],
        ];
    }

    /**
     * `artist.getsimilar` with `limit=5`. Empty name or failure yields `[]`.
     *
     * @return array<string, mixed>
     */
    public function getSimilarArtists(string $artistName): array
    {
        $artistName = trim($artistName);
        if ('' === $artistName) {
            return [];
        }

        try {
            $response = $this->client->get('', [
                'query' => [
                    'method' => 'artist.getsimilar',
                    'artist' => $artistName,
                    'api_key' => $this->apiKey,
                    'format' => 'json',
                    'limit' => 5,
                ],
            ]);

            if (200 !== $response->getStatusCode()) {
                $this->logger?->warning('Last.fm artist.getsimilar returned non-200', [
                    'status_code' => $response->getStatusCode(),
                    'artist' => $artistName,
                    'body' => (string) $response->getBody(),
                ]);

                return [];
            }

            $data = json_decode((string) $response->getBody(), true);
            if (!\is_array($data)) {
                return [];
            }

            return $data;
        } catch (ConnectException $e) {
            $this->logger?->warning('Last.fm artist.getsimilar connection failed', [
                'exception' => $e->getMessage(),
                'artist' => $artistName,
            ]);

            return [];
        } catch (GuzzleException|\Throwable $e) {
            $this->logger?->warning('Last.fm artist.getsimilar failed', [
                'exception' => $e->getMessage(),
                'artist' => $artistName,
            ]);

            return [];
        }
    }
}
