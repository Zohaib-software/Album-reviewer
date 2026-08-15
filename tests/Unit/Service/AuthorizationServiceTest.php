<?php

namespace App\Tests\Unit\Service;

use App\Entity\Album;
use App\Entity\Review;
use App\Entity\Track;
use App\Entity\User;
use App\Service\AuthorizationService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * AuthorizationService with {@see Security} mocked (unit scope; no container).
 */
class AuthorizationServiceTest extends TestCase
{
    /** AccessDeniedHttpException when getUser() is null. */
    public function testRequireAuthenticationThrowsWhenNoUser(): void
    {
        $security = $this->createMock(Security::class);
        $security->method('getUser')->willReturn(null);

        $this->expectException(AccessDeniedHttpException::class);
        $this->expectExceptionMessage('You must be logged in to perform this action.');

        $service = new AuthorizationService($security);
        $service->requireAuthentication();
    }

    /** Scenarios: unauthenticated, owner, moderator, non_owner. */
    #[DataProvider('albumEditCases')]
    public function testCanEditAlbumReturnsCorrectValueForEachScenario(string $scenario, bool $expected): void
    {
        $security = $this->createMock(Security::class);
        $album = $this->createMock(Album::class);

        if ($scenario === 'unauthenticated') {
            $security->method('getUser')->willReturn(null);
        } elseif ($scenario === 'owner') {
            $currentUser = $this->createMock(User::class);
            $currentUser->method('getId')->willReturn(42);
            $albumOwner = $this->createMock(User::class);
            $albumOwner->method('getId')->willReturn(42);
            $album->method('getUser')->willReturn($albumOwner);
            $security->method('getUser')->willReturn($currentUser);
            $security->method('isGranted')->with('ROLE_MODERATOR')->willReturn(false);
        } elseif ($scenario === 'moderator') {
            $currentUser = $this->createMock(User::class);
            $currentUser->method('getId')->willReturn(1);
            $albumOwner = $this->createMock(User::class);
            $albumOwner->method('getId')->willReturn(2);
            $album->method('getUser')->willReturn($albumOwner);
            $security->method('getUser')->willReturn($currentUser);
            $security->method('isGranted')->with('ROLE_MODERATOR')->willReturn(true);
        } else {
            $currentUser = $this->createMock(User::class);
            $currentUser->method('getId')->willReturn(1);
            $albumOwner = $this->createMock(User::class);
            $albumOwner->method('getId')->willReturn(2);
            $album->method('getUser')->willReturn($albumOwner);
            $security->method('getUser')->willReturn($currentUser);
            $security->method('isGranted')->with('ROLE_MODERATOR')->willReturn(false);
        }

        $service = new AuthorizationService($security);
        self::assertSame($expected, $service->canEditAlbum($album));
    }

    /** Standalone track: false for non-moderator (see AuthorizationService::canEditTrack). */
    public function testCanEditTrackReturnsFalseForStandaloneTrack(): void
    {
        $security = $this->createMock(Security::class);
        $user = $this->createMock(User::class);
        $security->method('getUser')->willReturn($user);
        $security->method('isGranted')->with('ROLE_MODERATOR')->willReturn(false);

        $track = $this->createMock(Track::class);
        $track->method('getAlbum')->willReturn(null);

        $service = new AuthorizationService($security);
        self::assertFalse($service->canEditTrack($track));
    }

    /** ROLE_MODERATOR short-circuits before album ownership check. */
    public function testCanEditTrackReturnsTrueForModeratorOnStandaloneTrack(): void
    {
        $security = $this->createMock(Security::class);
        $user = $this->createMock(User::class);
        $security->method('getUser')->willReturn($user);
        $security->method('isGranted')->with('ROLE_MODERATOR')->willReturn(true);

        $track = $this->createMock(Track::class);
        $track->method('getAlbum')->willReturn(null);

        $service = new AuthorizationService($security);
        self::assertTrue($service->canEditTrack($track));
    }

    /** Same scenario matrix as album edits (review author vs moderator). */
    #[DataProvider('reviewEditCases')]
    public function testCanEditReviewReturnsCorrectValueForEachScenario(string $scenario, bool $expected): void
    {
        $security = $this->createMock(Security::class);
        $review = $this->createMock(Review::class);

        if ($scenario === 'unauthenticated') {
            $security->method('getUser')->willReturn(null);
        } elseif ($scenario === 'owner') {
            $currentUser = $this->createMock(User::class);
            $currentUser->method('getId')->willReturn(42);
            $reviewOwner = $this->createMock(User::class);
            $reviewOwner->method('getId')->willReturn(42);
            $review->method('getUser')->willReturn($reviewOwner);
            $security->method('getUser')->willReturn($currentUser);
            $security->method('isGranted')->with('ROLE_MODERATOR')->willReturn(false);
        } elseif ($scenario === 'moderator') {
            $currentUser = $this->createMock(User::class);
            $currentUser->method('getId')->willReturn(1);
            $reviewOwner = $this->createMock(User::class);
            $reviewOwner->method('getId')->willReturn(2);
            $review->method('getUser')->willReturn($reviewOwner);
            $security->method('getUser')->willReturn($currentUser);
            $security->method('isGranted')->with('ROLE_MODERATOR')->willReturn(true);
        } else {
            $currentUser = $this->createMock(User::class);
            $currentUser->method('getId')->willReturn(1);
            $reviewOwner = $this->createMock(User::class);
            $reviewOwner->method('getId')->willReturn(2);
            $review->method('getUser')->willReturn($reviewOwner);
            $security->method('getUser')->willReturn($currentUser);
            $security->method('isGranted')->with('ROLE_MODERATOR')->willReturn(false);
        }

        $service = new AuthorizationService($security);
        self::assertSame($expected, $service->canEditReview($review));
    }

    /** requireModeratorRole / requireAdminRole when isGranted returns false. */
    #[DataProvider('roleCases')]
    public function testRequireRoleThrowsAccessDeniedForInsufficientRole(
        string $scenario,
        string $role,
        string $expectedMessage,
    ): void {
        $security = $this->createMock(Security::class);
        $security->expects(self::once())
            ->method('isGranted')
            ->with($role)
            ->willReturn(false);

        $this->expectException(AccessDeniedHttpException::class);
        $this->expectExceptionMessage($expectedMessage);

        $service = new AuthorizationService($security);

        match ($scenario) {
            'moderator' => $service->requireModeratorRole(),
            'admin' => $service->requireAdminRole(),
        };
    }

    /** @return list<array{0: string, 1: bool}> */
    public static function albumEditCases(): array
    {
        return [
            ['unauthenticated', false],
            ['owner', true],
            ['moderator', true],
            ['non_owner', false],
        ];
    }

    /** @return list<array{0: string, 1: bool}> */
    public static function reviewEditCases(): array
    {
        return [
            ['unauthenticated', false],
            ['owner', true],
            ['moderator', true],
            ['non_owner', false],
        ];
    }

    /** @return list<array{0: string, 1: string, 2: string}> */
    public static function roleCases(): array
    {
        return [
            ['moderator', 'ROLE_MODERATOR', 'Only Moderators or Admins can perform this action.'],
            ['admin', 'ROLE_ADMIN', 'Only Admins can perform this action.'],
        ];
    }
}
