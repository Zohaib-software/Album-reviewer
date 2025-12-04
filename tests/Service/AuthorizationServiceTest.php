<?php

namespace App\Tests\Service;

use App\Entity\Album;
use App\Entity\Review;
use App\Entity\Track;
use App\Entity\User;
use App\Service\AuthorizationService;
use App\Tests\BaseTestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Tests for AuthorizationService to ensure compliance with authorization requirements.
 * 
 * Verifies:
 * - Core: Non-authenticated users cannot create/edit/delete
 * - Advanced: Multiple user roles (User/Moderator/Admin)
 * - Quality: Air-tight authentication & authorization
 */
class AuthorizationServiceTest extends BaseTestCase
{
    private AuthorizationService $authorizationService;
    private Security $security;

    protected function setUp(): void
    {
        parent::setUp();
        $this->authorizationService = static::getContainer()->get(AuthorizationService::class);
        $this->security = static::getContainer()->get(Security::class);
    }

    /**
     * Test: requireAuthentication() throws exception when user is not authenticated
     * Compliance: Core - Non-authenticated users cannot create/edit/delete
     */
    public function testRequireAuthenticationThrowsWhenNotAuthenticated(): void
    {
        // Ensure no user is logged in
        $this->security->logout(false);

        $this->expectException(AccessDeniedHttpException::class);
        $this->expectExceptionMessage('You must be logged in to perform this action.');

        $this->authorizationService->requireAuthentication();
    }

    /**
     * Test: requireAuthentication() passes when user is authenticated
     * Compliance: Core - Authenticated users can perform actions
     */
    public function testRequireAuthenticationPassesWhenAuthenticated(): void
    {
        $user = $this->createTestUser($this->em);
        $this->em->flush();

        $client = static::createClient();
        $client->loginUser($user);

        // Should not throw
        $this->authorizationService->requireAuthentication();
        $this->assertTrue(true); // If we get here, test passes
    }

    /**
     * Test: canEditAlbum() returns false for non-authenticated user
     * Compliance: Core - Non-authenticated users cannot edit
     */
    public function testCanEditAlbumReturnsFalseForNonAuthenticated(): void
    {
        $user = $this->createTestUser($this->em);
        $genre = $this->createTestGenre($this->em);
        $album = $this->createTestAlbum($this->em, $user, $genre);
        $this->em->flush();

        // No user logged in
        $this->security->logout(false);

        $this->assertFalse($this->authorizationService->canEditAlbum($album));
    }

    /**
     * Test: canEditAlbum() returns true for album owner
     * Compliance: Core - Users can edit their own albums
     */
    public function testCanEditAlbumReturnsTrueForOwner(): void
    {
        $user = $this->createTestUser($this->em);
        $genre = $this->createTestGenre($this->em);
        $album = $this->createTestAlbum($this->em, $user, $genre);
        $this->em->flush();

        $client = static::createClient();
        $client->loginUser($user);

        $this->assertTrue($this->authorizationService->canEditAlbum($album));
    }

    /**
     * Test: canEditAlbum() returns true for moderator
     * Compliance: Advanced - Multiple user roles (Moderator can edit)
     */
    public function testCanEditAlbumReturnsTrueForModerator(): void
    {
        $owner = $this->createTestUser($this->em, 'owner@example.com');
        $moderator = $this->createTestUser($this->em, 'moderator@example.com');
        $moderator->setRoles(['ROLE_MODERATOR']);
        
        $genre = $this->createTestGenre($this->em);
        $album = $this->createTestAlbum($this->em, $owner, $genre);
        $this->em->flush();

        $client = static::createClient();
        $client->loginUser($moderator);

        $this->assertTrue($this->authorizationService->canEditAlbum($album));
    }

    /**
     * Test: requireAlbumEditPermission() throws when album user is null
     * Compliance: Quality - Sensible error handling
     */
    public function testRequireAlbumEditPermissionThrowsWhenAlbumUserIsNull(): void
    {
        $user = $this->createTestUser($this->em);
        $genre = $this->createTestGenre($this->em);
        $album = $this->createTestAlbum($this->em, $user, $genre);
        $album->setUser(null);
        $this->em->flush();

        $client = static::createClient();
        $client->loginUser($user);

        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessage('Album user not found');

        $this->authorizationService->requireAlbumEditPermission($album);
    }

    /**
     * Test: requireModeratorRole() throws for regular user
     * Compliance: Advanced - Multiple user roles
     */
    public function testRequireModeratorRoleThrowsForRegularUser(): void
    {
        $user = $this->createTestUser($this->em);
        $this->em->flush();

        $client = static::createClient();
        $client->loginUser($user);

        $this->expectException(AccessDeniedHttpException::class);
        $this->expectExceptionMessage('Only Moderators or Admins can perform this action.');

        $this->authorizationService->requireModeratorRole();
    }

    /**
     * Test: requireModeratorRole() passes for moderator
     * Compliance: Advanced - Multiple user roles
     */
    public function testRequireModeratorRolePassesForModerator(): void
    {
        $moderator = $this->createTestUser($this->em, 'moderator@example.com');
        $moderator->setRoles(['ROLE_MODERATOR']);
        $this->em->flush();

        $client = static::createClient();
        $client->loginUser($moderator);

        // Should not throw
        $this->authorizationService->requireModeratorRole();
        $this->assertTrue(true);
    }

    /**
     * Test: requireAdminRole() throws for moderator
     * Compliance: Advanced - Multiple user roles (Admin vs Moderator)
     */
    public function testRequireAdminRoleThrowsForModerator(): void
    {
        $moderator = $this->createTestUser($this->em, 'moderator@example.com');
        $moderator->setRoles(['ROLE_MODERATOR']);
        $this->em->flush();

        $client = static::createClient();
        $client->loginUser($moderator);

        $this->expectException(AccessDeniedHttpException::class);
        $this->expectExceptionMessage('Only Admins can perform this action.');

        $this->authorizationService->requireAdminRole();
    }

    /**
     * Test: requireAdminRole() passes for admin
     * Compliance: Advanced - Multiple user roles
     */
    public function testRequireAdminRolePassesForAdmin(): void
    {
        $admin = $this->createTestUser($this->em, 'admin@example.com');
        $admin->setRoles(['ROLE_ADMIN']);
        $this->em->flush();

        $client = static::createClient();
        $client->loginUser($admin);

        // Should not throw
        $this->authorizationService->requireAdminRole();
        $this->assertTrue(true);
    }

    /**
     * Test: canEditReview() returns true for review owner
     * Compliance: Core - Users can edit their own reviews
     */
    public function testCanEditReviewReturnsTrueForOwner(): void
    {
        $user = $this->createTestUser($this->em);
        $genre = $this->createTestGenre($this->em);
        $album = $this->createTestAlbum($this->em, $user, $genre);
        $review = $this->createTestReview($this->em, $album, $user);
        $this->em->flush();

        $client = static::createClient();
        $client->loginUser($user);

        $this->assertTrue($this->authorizationService->canEditReview($review));
    }

    /**
     * Test: canEditTrack() returns true for album owner
     * Compliance: Core - Users can edit tracks in their albums
     */
    public function testCanEditTrackReturnsTrueForAlbumOwner(): void
    {
        $user = $this->createTestUser($this->em);
        $genre = $this->createTestGenre($this->em);
        $album = $this->createTestAlbum($this->em, $user, $genre);
        
        $track = new \App\Entity\Track();
        $track->setTitle('Test Track');
        $track->setAlbum($album);
        $track->setGenre($genre);
        $this->em->persist($track);
        $this->em->flush();

        $client = static::createClient();
        $client->loginUser($user);

        $this->assertTrue($this->authorizationService->canEditTrack($track));
    }

    /**
     * Test: getCurrentUser() returns null when not authenticated
     * Compliance: Quality - Proper null handling
     */
    public function testGetCurrentUserReturnsNullWhenNotAuthenticated(): void
    {
        $this->security->logout(false);
        
        $this->assertNull($this->authorizationService->getCurrentUser());
    }

    /**
     * Test: getCurrentUser() returns user when authenticated
     * Compliance: Core - Authentication works correctly
     */
    public function testGetCurrentUserReturnsUserWhenAuthenticated(): void
    {
        $user = $this->createTestUser($this->em);
        $this->em->flush();

        $client = static::createClient();
        $client->loginUser($user);

        $currentUser = $this->authorizationService->getCurrentUser();
        $this->assertInstanceOf(User::class, $currentUser);
        $this->assertEquals($user->getId(), $currentUser->getId());
    }
}

