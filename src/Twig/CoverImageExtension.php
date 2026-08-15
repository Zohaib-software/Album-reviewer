<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Track;
use App\Service\CoverArtDownloadService;
use Symfony\Component\Asset\Packages;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * Resolves album/track cover paths: Cover Art Archive URLs and legacy random cover files are
 * normalized to public/images/covers/mb_{release}.jpg when possible.
 */
final class CoverImageExtension extends AbstractExtension
{
    public function __construct(
        private readonly Packages $packages,
        private readonly CoverArtDownloadService $coverArtDownloadService,
    ) {
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('cover_src', $this->coverSrc(...)),
            new TwigFilter('track_cover_path', $this->trackCoverPath(...)),
        ];
    }

    /**
     * Prefer the track’s own cover; if missing, the parent album’s cover; otherwise null (use {@see coverSrc} for placeholder).
     */
    public function trackCoverPath(Track $track): ?string
    {
        $own = $track->getCoverImage();
        if (null !== $own && '' !== $own) {
            return $own;
        }
        $album = $track->getAlbum();
        if (null === $album) {
            return null;
        }
        $albumCover = $album->getCoverImage();

        return (null !== $albumCover && '' !== $albumCover) ? $albumCover : null;
    }

    public function coverSrc(?string $path, string $default = 'images/no-album-cover.svg'): string
    {
        $p = (null !== $path && '' !== $path) ? trim($path) : $default;

        $caaMbid = CoverArtDownloadService::extractReleaseMbidFromCoverArtArchiveUrl($p);
        if (null !== $caaMbid) {
            $local = $this->coverArtDownloadService->getOrDownloadForReleaseMbid($caaMbid);
            if (null !== $local) {
                return $this->packages->getUrl($local);
            }
        }

        if (1 === preg_match('#^https?://#i', $p)) {
            return $p;
        }

        return $this->packages->getUrl($p);
    }
}
