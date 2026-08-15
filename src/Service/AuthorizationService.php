<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Album;
use App\Entity\Review;
use App\Entity\Track;
use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Service for handling authorization and access control logic.
 *
 * This service centralizes all authorization checks to ensure DRY principles
 * and consistent access control across the application.
 */
class AuthorizationService
{
    public function __construct(
        private readonly Security $security,
    ) {
    }

    /**
     * Ensures the current user is authenticated.
     *
     * @throws AccessDeniedHttpException if user is not authenticated
     */
    public function requireAuthentication(): void
    {
        if (!$this->security->getUser()) {
            throw new AccessDeniedHttpException('You must be logged in to perform this action.');
        }
    }

    /**
     * Checks if the current user can edit an album.
     *
     * @param Album $album The album to check
     *
     * @return bool True if user can edit, false otherwise
     */
    public function canEditAlbum(Album $album): bool
    {
        $user = $this->security->getUser();
        if (!$user) {
            return false;
        }

        $albumUser = $album->getUser();
        if (!$albumUser) {
            return false;
        }

        return $albumUser->getId() === $user->getId() || $this->security->isGranted('ROLE_MODERATOR');
    }

    /**
     * Ensures the current user can edit an album.
     *
     * @param Album $album The album to check
     *
     * @throws NotFoundHttpException     if album user is not found
     * @throws AccessDeniedHttpException if user cannot edit
     */
    public function requireAlbumEditPermission(Album $album): void
    {
        $this->requireAuthentication();

        $albumUser = $album->getUser();
        if (!$albumUser) {
            throw new NotFoundHttpException('Album user not found');
        }

        if (!$this->canEditAlbum($album)) {
            throw new AccessDeniedHttpException('You cannot edit this album.');
        }
    }

    /**
     * Checks if the current user can edit a track.
     *
     * @param Track $track The track to check
     *
     * @return bool True if user can edit, false otherwise
     */
    public function canEditTrack(Track $track): bool
    {
        $user = $this->security->getUser();
        if (!$user) {
            return false;
        }

        if ($this->security->isGranted('ROLE_MODERATOR')) {
            return true;
        }

        $album = $track->getAlbum();
        if ($album) {
            $albumUser = $album->getUser();
            if (!$albumUser) {
                return false;
            }

            return $albumUser->getId() === $user->getId();
        }

        // Standalone track (e.g. MusicBrainz import): only moderators may edit metadata
        return false;
    }

    /**
     * Ensures the current user can edit a track.
     *
     * @param Track $track The track to check
     *
     * @throws NotFoundHttpException     if album user is not found
     * @throws AccessDeniedHttpException if user cannot edit
     */
    public function requireTrackEditPermission(Track $track): void
    {
        $this->requireAuthentication();

        $album = $track->getAlbum();
        if ($album) {
            $albumUser = $album->getUser();
            if (!$albumUser) {
                throw new NotFoundHttpException('Album user not found');
            }
        }

        if (!$this->canEditTrack($track)) {
            throw new AccessDeniedHttpException('You cannot edit this track.');
        }
    }

    /**
     * Whether the current user may perform moderator-only actions (ROLE_ADMIN implies ROLE_MODERATOR).
     */
    public function isModerator(): bool
    {
        return $this->security->isGranted('ROLE_MODERATOR');
    }

    /**
     * Checks if the current user can edit a review.
     *
     * @param Review $review The review to check
     *
     * @return bool True if user can edit, false otherwise
     */
    public function canEditReview(Review $review): bool
    {
        $user = $this->security->getUser();
        if (!$user) {
            return false;
        }

        $reviewUser = $review->getUser();
        if (!$reviewUser) {
            return false;
        }

        return $reviewUser->getId() === $user->getId() || $this->security->isGranted('ROLE_MODERATOR');
    }

    /**
     * Ensures the current user can edit a review.
     *
     * @param Review $review The review to check
     *
     * @throws AccessDeniedHttpException if user cannot edit
     */
    public function requireReviewEditPermission(Review $review): void
    {
        $this->requireAuthentication();

        if (!$this->canEditReview($review)) {
            throw new AccessDeniedHttpException('You cannot edit this review.');
        }
    }

    /**
     * Ensures the current user has moderator role.
     *
     * @throws AccessDeniedHttpException if user is not a moderator
     */
    public function requireModeratorRole(): void
    {
        if (!$this->security->isGranted('ROLE_MODERATOR')) {
            throw new AccessDeniedHttpException('Only Moderators or Admins can perform this action.');
        }
    }

    /**
     * Ensures the current user has admin role.
     *
     * @throws AccessDeniedHttpException if user is not an admin
     */
    public function requireAdminRole(): void
    {
        if (!$this->security->isGranted('ROLE_ADMIN')) {
            throw new AccessDeniedHttpException('Only Admins can perform this action.');
        }
    }

    /**
     * Gets the current authenticated user.
     *
     * @return User|null The current user or null if not authenticated
     */
    public function getCurrentUser(): ?User
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $user : null;
    }
}
