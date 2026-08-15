<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Track;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Resolves Apple iTunes Search API ~30s preview URLs for tracks, with aggressive caching
 * to stay within Apple's fair-use guidance (~20 requests/minute).
 */
final class ItunesPreviewService
{
    private const ITUNES_SEARCH = 'https://itunes.apple.com/search';

    private const CACHE_TTL = 604800;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        #[Autowire(service: 'cache.itunes_preview')]
        private readonly CacheInterface $itunesPreviewCache,
        private readonly LoggerInterface $logger,
        private readonly string $defaultStoreCountry,
    ) {
    }

    /**
     * @param non-empty-string|null $country ISO 3166-1 alpha-2 storefront; null uses default
     */
    public function getPreviewUrlForTrack(Track $track, ?string $country = null): ?string
    {
        if (!$track->isEligibleForItunesPreview()) {
            return null;
        }

        $artist = $track->getArtistForItunesPreview();
        $title = trim((string) $track->getTitle());
        if (null === $artist || '' === $artist) {
            return null;
        }

        $countryCode = $this->normalizeCountry($country) ?? strtoupper($this->defaultStoreCountry);
        if (2 !== strlen($countryCode)) {
            $countryCode = 'GB';
        }

        $cacheKey = hash('sha256', strtolower($countryCode.'|'.$artist.'|'.$title));

        return $this->itunesPreviewCache->get($cacheKey, function (ItemInterface $item, bool &$save) use ($artist, $title, $countryCode): ?string {
            $item->expiresAfter(self::CACHE_TTL);

            return $this->fetchPreviewUrlFromItunes($artist, $title, $countryCode);
        });
    }

    private function normalizeCountry(?string $country): ?string
    {
        if (null === $country || '' === $country) {
            return null;
        }
        $c = strtoupper(trim($country));

        return 2 === strlen($c) ? $c : null;
    }

    private function fetchPreviewUrlFromItunes(string $artist, string $title, string $country): ?string
    {
        $term = $artist.' '.$title;
        $url = self::ITUNES_SEARCH.'?'.http_build_query([
            'term' => $term,
            'media' => 'music',
            'entity' => 'song',
            'limit' => 15,
            'country' => $country,
        ], '', '&', PHP_QUERY_RFC3986);

        try {
            $response = $this->httpClient->request('GET', $url, [
                'timeout' => 10,
                'headers' => [
                    'Accept' => 'application/json',
                    'User-Agent' => 'AlbumReviewer/1.0 ( Symfony HttpClient; educational project )',
                ],
            ]);
            if (200 !== $response->getStatusCode()) {
                $this->logger->notice('iTunes Search API non-200', ['status' => $response->getStatusCode()]);

                return null;
            }
            $data = $response->toArray(false);
        } catch (\Throwable $e) {
            $this->logger->warning('iTunes Search API request failed: '.$e->getMessage());

            return null;
        }

        $results = $data['results'] ?? [];
        if (!\is_array($results) || [] === $results) {
            return null;
        }

        $bestUrl = null;
        $bestScore = -1;
        foreach ($results as $row) {
            if (!\is_array($row)) {
                continue;
            }
            $previewUrl = $row['previewUrl'] ?? null;
            if (!\is_string($previewUrl) || '' === $previewUrl || !str_starts_with($previewUrl, 'http')) {
                continue;
            }
            $itArtist = (string) ($row['artistName'] ?? '');
            $itTrack = (string) ($row['trackName'] ?? '');
            $score = $this->scoreMatch($artist, $title, $itArtist, $itTrack);
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestUrl = $previewUrl;
            }
        }

        if (null !== $bestUrl && $bestScore >= 3) {
            return $bestUrl;
        }

        if (null !== $bestUrl && $bestScore >= 2) {
            return $bestUrl;
        }

        return null;
    }

    private function scoreMatch(string $ourArtist, string $ourTitle, string $theirArtist, string $theirTitle): int
    {
        $oa = $this->normalizeForMatch($ourArtist);
        $ot = $this->normalizeForMatch($ourTitle);
        $ta = $this->normalizeForMatch($theirArtist);
        $tt = $this->normalizeForMatch($theirTitle);
        if ('' === $oa || '' === $ot || '' === $ta || '' === $tt) {
            return 0;
        }

        $score = 0;
        if ($ot === $tt) {
            $score += 3;
        } elseif (str_contains($tt, $ot) || str_contains($ot, $tt)) {
            ++$score;
        }

        if ($oa === $ta) {
            $score += 3;
        } elseif (str_contains($ta, $oa) || str_contains($oa, $ta)) {
            ++$score;
        }

        return $score;
    }

    private function normalizeForMatch(string $s): string
    {
        $s = strtolower(trim($s));
        $s = preg_replace('/\s+/u', ' ', $s) ?? $s;
        $s = preg_replace('/[^\p{L}\p{N}\s]/u', '', $s) ?? $s;

        return trim($s);
    }
}
