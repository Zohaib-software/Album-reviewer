<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Album;
use App\Entity\Track;
use App\Service\CoverArtDownloadService;
use App\Service\MusicApiService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:covers:normalize-musicbrainz',
    description: 'Point album/track cover_image at images/covers/mb_{release}.jpg for MusicBrainz-linked rows (skips manual uploads)',
)]
final class NormalizeMusicBrainzCoversCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MusicApiService $musicApi,
        private readonly CoverArtDownloadService $coverArtDownloadService,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $albumRepo = $this->entityManager->getRepository(Album::class);
        $trackRepo = $this->entityManager->getRepository(Track::class);

        $updated = 0;

        foreach ($albumRepo->findAll() as $album) {
            $rg = $album->getMusicbrainzReleaseGroupId();
            if (null === $rg || '' === trim($rg)) {
                continue;
            }
            $cover = $album->getCoverImage() ?? '';
            if ($this->isManualUploadPath($cover) || $this->isNormalizedMbCover($cover)) {
                continue;
            }
            $releaseId = $this->musicApi->getPreferredReleaseIdForReleaseGroup(trim($rg));
            if (null === $releaseId) {
                continue;
            }
            $local = $this->coverArtDownloadService->getOrDownloadForReleaseMbid($releaseId);
            if (null !== $local && $local !== $cover) {
                $album->setCoverImage($local);
                ++$updated;
            }
            usleep(50_000);
        }

        foreach ($trackRepo->findAll() as $track) {
            $rec = $track->getMusicbrainzRecordingId();
            if (null === $rec || '' === trim($rec)) {
                continue;
            }
            $cover = $track->getCoverImage() ?? '';
            if ($this->isManualUploadPath($cover) || $this->isNormalizedMbCover($cover)) {
                continue;
            }
            $releaseId = $this->musicApi->getPreferredReleaseIdForRecording(trim($rec));
            if (null === $releaseId) {
                continue;
            }
            $local = $this->coverArtDownloadService->getOrDownloadForReleaseMbid($releaseId);
            if (null !== $local && $local !== $cover) {
                $track->setCoverImage($local);
                ++$updated;
            }
            usleep(50_000);
        }

        $this->entityManager->flush();
        $io->success(\sprintf('Updated %d album/track cover path(s) to local mb_* files.', $updated));

        return Command::SUCCESS;
    }

    private function isManualUploadPath(string $path): bool
    {
        return str_starts_with($path, 'images/upload_')
            || str_starts_with($path, 'images/image');
    }

    private function isNormalizedMbCover(string $path): bool
    {
        return (bool) preg_match(
            '#^images/covers/mb_[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}\.jpg$#i',
            $path
        );
    }
}
