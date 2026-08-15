<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Cover Art Archive front images for a MusicBrainz **release** MBID (same IDs as in MusicBrainz).
 * Prefer URLs from the CAA index JSON ({@see https://coverartarchive.org/release/{mbid}/}) — the legacy
 * {@see releaseFrontUrl} pattern does not work for all releases.
 *
 * @see https://musicbrainz.org/doc/Cover_Art_Archive
 */
final class CoverArtArchiveUrl
{
    public const SIZE_PREVIEW = 250;

    public const SIZE_STANDARD = 500;

    /**
     * Legacy convenience URL; many releases only expose art via the index JSON (per-image filenames).
     *
     * @return non-empty-string|null
     */
    public static function releaseFrontUrl(string $releaseMbid, int $size = self::SIZE_STANDARD): ?string
    {
        $releaseMbid = trim($releaseMbid);
        if ('' === $releaseMbid) {
            return null;
        }

        return sprintf('https://coverartarchive.org/release/%s/front-%d', $releaseMbid, $size);
    }

    /**
     * @param array<string, mixed> $indexJson Response body from GET https://coverartarchive.org/release/{mbid}/
     *
     * @return non-empty-string|null
     */
    public static function frontThumbnailUrlFromIndexJson(array $indexJson, int $size = self::SIZE_PREVIEW): ?string
    {
        $key = (string) $size;
        foreach ($indexJson['images'] ?? [] as $img) {
            if (!\is_array($img) || empty($img['front'])) {
                continue;
            }
            $th = $img['thumbnails'] ?? [];
            if (\is_array($th)) {
                $url = $th[$key] ?? $th['500'] ?? $th['250'] ?? $th['1200'] ?? null;
                if (\is_string($url) && '' !== $url) {
                    return $url;
                }
            }
            if (isset($img['image']) && \is_string($img['image']) && '' !== $img['image']) {
                return $img['image'];
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $indexJson Response body from GET https://coverartarchive.org/release/{mbid}/
     *
     * @return non-empty-string|null
     */
    public static function fullFrontImageUrlFromIndexJson(array $indexJson): ?string
    {
        foreach ($indexJson['images'] ?? [] as $img) {
            if (!\is_array($img) || empty($img['front'])) {
                continue;
            }
            if (isset($img['image']) && \is_string($img['image']) && '' !== $img['image']) {
                return $img['image'];
            }
        }

        return null;
    }
}
