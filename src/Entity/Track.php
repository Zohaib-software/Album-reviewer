<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\TrackRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use JMS\Serializer\Annotation\ExclusionPolicy;
use JMS\Serializer\Annotation\Expose;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: TrackRepository::class)]
#[ExclusionPolicy('all')]
class Track
{
    #[Expose]
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[Expose]
    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Track title is required.')]
    private ?string $title = null;

    #[ORM\Column(length: 10, nullable: true)]
    private ?string $duration = null;

    #[Expose]
    #[ORM\Column(length: 36, unique: true, nullable: true)]
    private ?string $musicbrainzRecordingId = null;

    #[Expose]
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $artistDisplay = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $coverImage = null;

    #[ORM\ManyToOne(inversedBy: 'tracks')]
    #[ORM\JoinColumn(nullable: true)]
    private ?Album $album = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Genre $genre = null;

    #[ORM\OneToMany(targetEntity: Review::class, mappedBy: 'track', cascade: ['remove'], orphanRemoval: true)]
    private Collection $reviews;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    public function __construct()
    {
        $this->reviews = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getDuration(): ?string
    {
        return $this->duration;
    }

    public function setDuration(?string $duration): static
    {
        $this->duration = $duration;

        return $this;
    }

    public function getMusicbrainzRecordingId(): ?string
    {
        return $this->musicbrainzRecordingId;
    }

    public function setMusicbrainzRecordingId(?string $musicbrainzRecordingId): static
    {
        $this->musicbrainzRecordingId = $musicbrainzRecordingId;

        return $this;
    }

    public function isLinkedToMusicBrainzRecording(): bool
    {
        $id = $this->musicbrainzRecordingId;

        return \is_string($id) && '' !== trim($id);
    }

    /**
     * Artist string used for iTunes / Last.fm: album artist, else standalone display name.
     */
    public function getArtistForItunesPreview(): ?string
    {
        if (null !== $this->album) {
            $a = trim((string) $this->album->getArtist());
            if ('' !== $a) {
                return $a;
            }
        }
        if (null !== $this->artistDisplay && '' !== trim($this->artistDisplay)) {
            return trim($this->artistDisplay);
        }

        return null;
    }

    /**
     * iTunes preview needs a non-empty title and a resolvable artist (MusicBrainz ID not required).
     */
    public function isEligibleForItunesPreview(): bool
    {
        $title = trim((string) $this->title);

        return '' !== $title && null !== $this->getArtistForItunesPreview();
    }

    public function getArtistDisplay(): ?string
    {
        return $this->artistDisplay;
    }

    public function setArtistDisplay(?string $artistDisplay): static
    {
        $this->artistDisplay = $artistDisplay;

        return $this;
    }

    public function getCoverImage(): ?string
    {
        return $this->coverImage;
    }

    public function setCoverImage(?string $coverImage): static
    {
        $this->coverImage = $coverImage;

        return $this;
    }

    public function getAlbum(): ?Album
    {
        return $this->album;
    }

    public function setAlbum(?Album $album): static
    {
        $this->album = $album;

        return $this;
    }

    public function getGenre(): ?Genre
    {
        return $this->genre;
    }

    public function setGenre(?Genre $genre): static
    {
        $this->genre = $genre;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function getReviews(): Collection
    {
        return $this->reviews;
    }

    public function addReview(Review $review): static
    {
        if (!$this->reviews->contains($review)) {
            $this->reviews->add($review);
            $review->setTrack($this);
        }

        return $this;
    }

    public function removeReview(Review $review): static
    {
        if ($this->reviews->removeElement($review)) {
            if ($review->getTrack() === $this) {
                $review->setTrack(null);
            }
        }

        return $this;
    }

    public function getAverageRating(): ?float
    {
        if ($this->reviews->isEmpty()) {
            return null;
        }

        $totalRating = 0;
        $count = 0;

        foreach ($this->reviews as $review) {
            $rating = $review->getRating();
            if (null !== $rating && $rating >= 1 && $rating <= 5) {
                $totalRating += $rating;
                ++$count;
            }
        }

        if (0 === $count) {
            return null;
        }

        $average = $totalRating / $count;
        $rounded = round($average);

        return min($rounded, 5.0);
    }

    public function getReviewCount(): int
    {
        return $this->reviews->count();
    }
}
