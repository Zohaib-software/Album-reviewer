<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\AlbumRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use JMS\Serializer\Annotation\ExclusionPolicy;
use JMS\Serializer\Annotation\Expose;
use JMS\Serializer\Annotation\MaxDepth;
use Symfony\Component\HttpFoundation\File\UploadedFile;

#[ORM\Entity(repositoryClass: AlbumRepository::class)]
#[ExclusionPolicy('all')]
class Album
{
    #[Expose]
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[Expose]
    #[ORM\Column(length: 255)]
    private ?string $title = null;

    #[Expose]
    #[ORM\Column(length: 255)]
    private ?string $artist = null;

    #[ORM\Column(length: 36, nullable: true)]
    private ?string $musicbrainzReleaseGroupId = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $musicbrainzFirstReleaseDate = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $coverImage = null;

    #[ORM\ManyToOne(inversedBy: 'albums')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Genre $genre = null;

    #[ORM\ManyToOne(inversedBy: 'albums')]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $user = null;

    #[ORM\OneToMany(targetEntity: Review::class, mappedBy: 'album', cascade: ['remove'], orphanRemoval: true)]
    private Collection $reviews;

    #[ORM\OneToMany(targetEntity: Track::class, mappedBy: 'album', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['title' => 'ASC'])]
    #[Expose]
    #[MaxDepth(1)]
    private Collection $tracks;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    private ?UploadedFile $imageFile = null;

    public function __construct()
    {
        $this->reviews = new ArrayCollection();
        $this->tracks = new ArrayCollection();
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

    public function getArtist(): ?string
    {
        return $this->artist;
    }

    public function setArtist(string $artist): static
    {
        $this->artist = $artist;

        return $this;
    }

    public function getMusicbrainzReleaseGroupId(): ?string
    {
        return $this->musicbrainzReleaseGroupId;
    }

    public function setMusicbrainzReleaseGroupId(?string $musicbrainzReleaseGroupId): static
    {
        $this->musicbrainzReleaseGroupId = $musicbrainzReleaseGroupId;

        return $this;
    }

    public function getMusicbrainzFirstReleaseDate(): ?string
    {
        return $this->musicbrainzFirstReleaseDate;
    }

    public function setMusicbrainzFirstReleaseDate(?string $musicbrainzFirstReleaseDate): static
    {
        $this->musicbrainzFirstReleaseDate = $musicbrainzFirstReleaseDate;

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

    public function getGenre(): ?Genre
    {
        return $this->genre;
    }

    public function setGenre(?Genre $genre): static
    {
        $this->genre = $genre;

        return $this;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): static
    {
        $this->user = $user;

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
            $review->setAlbum($this);
        }

        return $this;
    }

    public function removeReview(Review $review): static
    {
        if ($this->reviews->removeElement($review)) {
            if ($review->getAlbum() === $this) {
                $review->setAlbum(null);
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

    public function getImageFile(): ?UploadedFile
    {
        return $this->imageFile;
    }

    public function setImageFile(?UploadedFile $imageFile): void
    {
        $this->imageFile = $imageFile;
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

    public function getTracks(): Collection
    {
        return $this->tracks;
    }

    public function addTrack(Track $track): static
    {
        if (!$this->tracks->contains($track)) {
            $this->tracks->add($track);
            $track->setAlbum($this);
        }

        return $this;
    }

    public function removeTrack(Track $track): static
    {
        if ($this->tracks->removeElement($track)) {
            if ($track->getAlbum() === $this) {
                $track->setAlbum(null);
            }
        }

        return $this;
    }
}
