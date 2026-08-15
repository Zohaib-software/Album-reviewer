<?php

declare(strict_types=1);

namespace App\Service;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Downloads cover art into public/images/covers with one file per MusicBrainz release MBID.
 * Reuses an existing file when present so previews and entities always reference local paths.
 */
final class CoverArtDownloadService
{
    private const MAX_BYTES = 10 * 1024 * 1024;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly ImageUploadService $imageUploadService,
        private readonly MusicApiService $musicApi,
        private readonly LoggerInterface $logger,
        private readonly string $userAgent,
    ) {
    }

    /**
     * Ensures cover art for this release exists under public/images/covers/ (deterministic name).
     * Returns the relative path (e.g. images/covers/mb_{releaseMbid}.jpg) or null on failure.
     *
     * @return non-empty-string|null
     */
    public function getOrDownloadForReleaseMbid(string $releaseMbid): ?string
    {
        $existing = $this->getExistingPathForReleaseMbidIfPresent($releaseMbid);
        if (null !== $existing) {
            return $existing;
        }

        $releaseMbid = trim($releaseMbid);
        if ('' === $releaseMbid || !$this->isValidMbid($releaseMbid)) {
            return null;
        }

        $relative = 'images/covers/mb_'.$releaseMbid.'.jpg';

        $url = $this->musicApi->resolveCoverArtFullImageUrl($releaseMbid);
        if (null === $url || '' === $url) {
            return null;
        }

        return $this->downloadUrlToNamedFile($url, $relative);
    }

    /**
     * Returns the relative path only if the cover file already exists under public/; does not download.
     *
     * @return non-empty-string|null
     */
    public function getExistingPathForReleaseMbidIfPresent(string $releaseMbid): ?string
    {
        $releaseMbid = trim($releaseMbid);
        if ('' === $releaseMbid || !$this->isValidMbid($releaseMbid)) {
            return null;
        }

        $relative = 'images/covers/mb_'.$releaseMbid.'.jpg';
        if ($this->imageUploadService->publicFileExists($relative)) {
            return $relative;
        }

        return null;
    }

    /**
     * @return non-empty-string|null Relative path under public/ (e.g. images/covers/cover_xxx.jpg)
     */
    public function downloadAndStore(?string $url): ?string
    {
        $url = null !== $url ? trim($url) : '';
        if ('' === $url || !preg_match('#^https?://#i', $url)) {
            return null;
        }

        $mbidFromUrl = self::extractReleaseMbidFromCoverArtArchiveUrl($url);
        if (null !== $mbidFromUrl) {
            return $this->getOrDownloadForReleaseMbid($mbidFromUrl);
        }

        $tmp = tempnam(sys_get_temp_dir(), 'caa_');
        if (false === $tmp) {
            return null;
        }

        try {
            if (!$this->fetchUrlToTempFile($url, $tmp)) {
                return null;
            }

            return $this->imageUploadService->importFromFilesystemPath($tmp);
        } catch (\Throwable $e) {
            $this->logger->warning('Cover art download failed: '.$e->getMessage(), ['url' => $url]);

            return null;
        } finally {
            @unlink($tmp);
        }
    }

    /**
     * @return non-empty-string|null
     */
    private function downloadUrlToNamedFile(string $url, string $relativePathUnderPublic): ?string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'caa_');
        if (false === $tmp) {
            return null;
        }

        try {
            if (!$this->fetchUrlToTempFile($url, $tmp)) {
                return null;
            }

            return $this->imageUploadService->importFromFilesystemPathToNamedFile($tmp, $relativePathUnderPublic);
        } catch (\Throwable $e) {
            $this->logger->warning('Cover art download failed: '.$e->getMessage(), ['url' => $url]);

            return null;
        } finally {
            @unlink($tmp);
        }
    }

    private function fetchUrlToTempFile(string $url, string $tmpPath): bool
    {
        try {
            $response = $this->httpClient->request('GET', $url, [
                'timeout' => 45,
                'max_duration' => 50,
                'headers' => [
                    'User-Agent' => $this->userAgent,
                    'Accept' => 'image/*,*/*;q=0.8',
                ],
                'max_redirects' => 5,
            ]);

            if (200 !== $response->getStatusCode()) {
                return false;
            }

            $body = $response->getContent();
            if (0 === \strlen($body) || \strlen($body) > self::MAX_BYTES) {
                return false;
            }

            return false !== file_put_contents($tmpPath, $body);
        } catch (\Throwable $e) {
            $this->logger->warning('Cover art fetch failed: '.$e->getMessage(), ['url' => $url]);

            return false;
        }
    }

    private function isValidMbid(string $id): bool
    {
        return (bool) preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/i', $id);
    }

    public static function extractReleaseMbidFromCoverArtArchiveUrl(string $url): ?string
    {
        if (preg_match('#coverartarchive\\.org/release/([a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12})#i', $url, $m)) {
            return $m[1];
        }

        return null;
    }
}
