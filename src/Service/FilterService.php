<?php

declare(strict_types=1);

namespace App\Service;

use App\Repository\AlbumRepository;
use App\Repository\GenreRepository;
use App\Repository\TrackRepository;
use App\Repository\UserRepository;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Service for handling filter data retrieval and caching.
 *
 * This service centralizes filter dropdown data fetching and caching logic
 * to eliminate duplication across controllers.
 */
class FilterService
{
    private const CACHE_TTL = 3600; // 1 hour

    public function __construct(
        private readonly CacheItemPoolInterface $cache,
        private readonly AlbumRepository $albumRepository,
        private readonly TrackRepository $trackRepository,
        private readonly GenreRepository $genreRepository,
        private readonly UserRepository $userRepository,
    ) {
    }

    /**
     * Gets filter data for album index page.
     *
     * @param Request $request The current request
     *
     * @return array{genres: array, artists: array, users: array}
     */
    public function getAlbumFilterData(Request $request): array
    {
        if ($request->isXmlHttpRequest()) {
            return ['genres' => [], 'artists' => [], 'users' => []];
        }

        return [
            'genres' => $this->getCachedGenres('albums_genres_list'),
            'artists' => $this->getCachedArtists('albums_artists_list', 'album'),
            'users' => $this->getUsersWithAlbums(),
        ];
    }

    /**
     * Gets filter data for track index page.
     *
     * @param Request $request The current request
     *
     * @return array{albums: array, artists: array, genres: array}
     */
    public function getTrackFilterData(Request $request): array
    {
        if ($request->isXmlHttpRequest()) {
            return ['albums' => [], 'artists' => [], 'genres' => [], 'users' => []];
        }

        return [
            'albums' => $this->getCachedAlbums('tracks_albums_list'),
            'artists' => $this->getCachedArtists('tracks_artists_list', 'track'),
            'genres' => $this->getCachedGenres('tracks_genres_list'),
            'users' => $this->getUsersWithTracks(),
        ];
    }

    /**
     * Gets filter data for review index page.
     *
     * @param Request $request The current request
     *
     * @return array{albums: array, tracks: array, users: array}
     */
    public function getReviewFilterData(Request $request): array
    {
        if ($request->isXmlHttpRequest()) {
            return ['albums' => [], 'tracks' => [], 'users' => []];
        }

        return [
            'albums' => $this->getCachedAlbums('reviews_albums_list'),
            'tracks' => $this->getCachedTracks('reviews_tracks_list'),
            'users' => $this->getCachedUsers('reviews_users_list'),
        ];
    }

    /**
     * Gets cached genres or fetches and caches them.
     *
     * @param string $cacheKey The cache key to use
     *
     * @return array Array of Genre entities
     */
    private function getCachedGenres(string $cacheKey): array
    {
        $cacheItem = $this->cache->getItem($cacheKey);
        if ($cacheItem->isHit()) {
            return $cacheItem->get();
        }

        $genres = $this->genreRepository->findAll();
        $cacheItem->set($genres)->expiresAfter(self::CACHE_TTL);
        $this->cache->save($cacheItem);

        return $genres;
    }

    /**
     * Gets cached albums or fetches and caches them.
     *
     * @param string $cacheKey The cache key to use
     *
     * @return array Array of Album entities
     */
    private function getCachedAlbums(string $cacheKey): array
    {
        $cacheItem = $this->cache->getItem($cacheKey);
        if ($cacheItem->isHit()) {
            return $cacheItem->get();
        }

        $albums = $this->albumRepository->createQueryBuilder('a')
            ->select('a')
            ->orderBy('a.title', 'ASC')
            ->getQuery()
            ->getResult();

        $cacheItem->set($albums)->expiresAfter(self::CACHE_TTL);
        $this->cache->save($cacheItem);

        return $albums;
    }

    /**
     * Gets cached tracks or fetches and caches them.
     *
     * @param string $cacheKey The cache key to use
     *
     * @return array Array of Track entities
     */
    private function getCachedTracks(string $cacheKey): array
    {
        $cacheItem = $this->cache->getItem($cacheKey);
        if ($cacheItem->isHit()) {
            return $cacheItem->get();
        }

        $tracks = $this->trackRepository->createQueryBuilder('t')
            ->select('t')
            ->orderBy('t.title', 'ASC')
            ->getQuery()
            ->getResult();

        $cacheItem->set($tracks)->expiresAfter(self::CACHE_TTL);
        $this->cache->save($cacheItem);

        return $tracks;
    }

    /**
     * Gets cached artists or fetches and caches them.
     *
     * @param string $cacheKey The cache key to use
     * @param string $type     Either 'album' or 'track'
     *
     * @return array Array of artist names
     */
    private function getCachedArtists(string $cacheKey, string $type): array
    {
        $cacheItem = $this->cache->getItem($cacheKey);
        if ($cacheItem->isHit()) {
            return $cacheItem->get();
        }

        $artists = match ($type) {
            'album' => array_column($this->albumRepository->getDistinctArtists(), 'artist'),
            'track' => array_column($this->trackRepository->getDistinctArtists(), 'artist'),
            default => [],
        };

        $cacheItem->set($artists)->expiresAfter(self::CACHE_TTL);
        $this->cache->save($cacheItem);

        return $artists;
    }

    /**
     * Gets cached users or fetches and caches them.
     *
     * @param string $cacheKey The cache key to use
     *
     * @return array Array of User entities
     */
    private function getCachedUsers(string $cacheKey): array
    {
        $cacheItem = $this->cache->getItem($cacheKey);
        if ($cacheItem->isHit()) {
            return $cacheItem->get();
        }

        $users = $this->userRepository->createQueryBuilder('u')
            ->select('u')
            ->orderBy('u.username', 'ASC')
            ->getQuery()
            ->getResult();

        $cacheItem->set($users)->expiresAfter(self::CACHE_TTL);
        $this->cache->save($cacheItem);

        return $users;
    }

    /**
     * Gets users who have created albums.
     *
     * @return array Array of User entities
     */
    private function getUsersWithAlbums(): array
    {
        return $this->userRepository->createQueryBuilder('u')
            ->innerJoin('u.albums', 'a')
            ->select('u')
            ->groupBy('u.id')
            ->orderBy('u.username', 'ASC')
            ->getQuery()
            ->getResult();
    }

    private function getUsersWithTracks(): array
    {
        return $this->userRepository->createQueryBuilder('u')
            ->innerJoin('u.albums', 'a')
            ->innerJoin('a.tracks', 't')
            ->select('u')
            ->groupBy('u.id')
            ->orderBy('u.username', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
