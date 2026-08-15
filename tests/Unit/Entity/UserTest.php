<?php

namespace App\Tests\Unit\Entity;

use App\Entity\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * User: implicit ROLE_USER, role list normalisation, display label mapping.
 */
final class UserTest extends TestCase
{
    /** Stored roles are merged with ROLE_USER; duplicate ROLE_USER entries are collapsed. */
    public function testGetRolesAppendsRoleUserAndDeduplicates(): void
    {
        $fresh = new User();
        self::assertContains('ROLE_USER', $fresh->getRoles());

        $admin = new User();
        $admin->setRoles(['ROLE_ADMIN']);
        $adminRoles = $admin->getRoles();
        self::assertContains('ROLE_ADMIN', $adminRoles);
        self::assertContains('ROLE_USER', $adminRoles);

        $explicitUser = new User();
        $explicitUser->setRoles(['ROLE_USER']);
        self::assertSame(
            1,
            count(array_filter(
                $explicitUser->getRoles(),
                static fn ($r) => $r === 'ROLE_USER'
            ))
        );
    }

    /** getRoleDisplay() returns the exact label for each role set. */
    #[DataProvider('roleDisplayCases')]
    public function testGetRoleDisplayReturnsCorrectLabelForEachRole(array $roles, string $expected): void
    {
        $user = new User();

        $user->setRoles($roles);

        self::assertSame($expected, $user->getRoleDisplay());
    }

    /** @return list<array{0: list<string>, 1: string}> */
    public static function roleDisplayCases(): array
    {
        return [
            [['ROLE_ADMIN'], 'Admin'],
            [['ROLE_MODERATOR'], 'Moderator'],
            [[], 'User'],
        ];
    }
}

