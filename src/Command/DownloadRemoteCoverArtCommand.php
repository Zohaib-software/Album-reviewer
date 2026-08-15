<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Album;
use App\Entity\Track;
use App\Service\CoverArtDownloadService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:cover-art:persist-remote',
    description: 'Download remote cover URLs (e.g. coverartarchive.org) and replace them with files under public/images/covers',
)]
final class DownloadRemoteCoverArtCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CoverArtDownloadService $coverArtDownloadService,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $albumRepo = $this->entityManager->getRepository(Album::class);
        $trackRepo = $this->entityManager->getRepository(Track::class);

        $albums = $albumRepo->createQueryBuilder('a')
            ->where('a.coverImage LIKE :h')
            ->setParameter('h', 'http%')
            ->getQuery()
            ->getResult();

        $updated = 0;
        foreach ($albums as $album) {
            $url = $album->getCoverImage();
            if (null === $url || '' === $url || !str_starts_with($url, 'http')) {
                continue;
            }
            $local = $this->resolveLocalFromRemoteCoverUrl($url);
            if (null !== $local) {
                $album->setCoverImage($local);
                ++$updated;
            }
        }

        $tracks = $trackRepo->createQueryBuilder('t')
            ->where('t.coverImage LIKE :h')
            ->setParameter('h', 'http%')
            ->getQuery()
            ->getResult();

        foreach ($tracks as $track) {
            $url = $track->getCoverImage();
            if (null === $url || '' === $url || !str_starts_with($url, 'http')) {
                continue;
            }
            $local = $this->resolveLocalFromRemoteCoverUrl($url);
            if (null !== $local) {
                $track->setCoverImage($local);
                ++$updated;
            }
        }

        $this->entityManager->flush();
        $io->success(\sprintf('Updated %d cover(s) with local files.', $updated));

        return Command::SUCCESS;
    }

    /**
     * Prefer deterministic mb_{release}.jpg when the URL is a Cover Art Archive release URL.
     *
     * @return non-empty-string|null
     */
    private function resolveLocalFromRemoteCoverUrl(string $url): ?string
    {
        if (preg_match('#coverartarchive\\.org/release/([a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12})/#i', $url, $m)) {
            return $this->coverArtDownloadService->getOrDownloadForReleaseMbid($m[1]);
        }

        return $this->coverArtDownloadService->downloadAndStore($url);
    }
}
