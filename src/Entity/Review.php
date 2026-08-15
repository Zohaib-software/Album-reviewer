<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ReviewRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use JMS\Serializer\Annotation\ExclusionPolicy;
use JMS\Serializer\Annotation\Expose;
use JMS\Serializer\Annotation\Type;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: ReviewRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[Assert\Callback('validateReviewTarget')]
#[ExclusionPolicy('all')]
class Review
{
    #[Expose]
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[Expose]
    #[ORM\Column(type: Types::FLOAT)]
    #[Assert\Range(
        min: 1,
        max: 5,
        notInRangeMessage: 'Rating must be between 1 and 5.'
    )]
    private ?float $rating = null;

    #[Expose]
    #[ORM\Column(type: Types::TEXT)]
    private ?string $reviewText = null;

    #[Expose]
    #[Type('DateTimeImmutable')]
    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\ManyToOne(inversedBy: 'reviews')]
    #[ORM\JoinColumn(nullable: true)]
    #[Expose]
    private ?Album $album = null;

    #[ORM\ManyToOne(inversedBy: 'reviews')]
    #[ORM\JoinColumn(nullable: true)]
    #[Expose]
    private ?Track $track = null;

    #[ORM\ManyToOne(inversedBy: 'reviews')]
    #[ORM\JoinColumn(nullable: false)]
    #[Expose]
    private ?User $user = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRating(): ?float
    {
        return $this->rating;
    }

    public function setRating(float $rating): static
    {
        $rating = (float) round($rating);
        $validRatings = [1.0, 2.0, 3.0, 4.0, 5.0];
        if (!in_array($rating, $validRatings, true)) {
            throw new \InvalidArgumentException('Rating must be between 1 and 5');
        }

        $this->rating = $rating;

        return $this;
    }

    public function getReviewText(): ?string
    {
        return $this->reviewText;
    }

    public function setReviewText(string $reviewText): static
    {
        $this->reviewText = $reviewText;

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

    public function getAlbum(): ?Album
    {
        return $this->album;
    }

    public function setAlbum(?Album $album): static
    {
        $this->album = $album;
        if (null !== $album) {
            $this->track = null;
        }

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

    public function getTrack(): ?Track
    {
        return $this->track;
    }

    public function setTrack(?Track $track): static
    {
        $this->track = $track;
        if (null !== $track) {
            $this->album = null;
        }

        return $this;
    }

    #[ORM\PrePersist]
    #[ORM\PreUpdate]
    public function enforceSingleTarget(): void
    {
        if (!$this->album && !$this->track) {
            throw new \RuntimeException('A review must be associated with either an album or a track.');
        }
        if ($this->album && $this->track) {
            throw new \RuntimeException('A review cannot be associated with both an album and a track.');
        }
    }

    public function validateReviewTarget(ExecutionContextInterface $context): void
    {
        if (!$this->album && !$this->track) {
            $context->buildViolation('A review must be associated with either an album or a track.')
                ->atPath('album')
                ->addViolation();
            $context->buildViolation('A review must be associated with either an album or a track.')
                ->atPath('track')
                ->addViolation();
        } elseif ($this->album && $this->track) {
            $context->buildViolation('A review cannot be associated with both an album and a track.')
                ->atPath('album')
                ->addViolation();
            $context->buildViolation('A review cannot be associated with both an album and a track.')
                ->atPath('track')
                ->addViolation();
        }
    }

    public function getReviewable(): Album|Track|null
    {
        return $this->album ?? $this->track;
    }
}
