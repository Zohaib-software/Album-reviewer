<?php

namespace App\Tests\Entity;

use App\Entity\Review;
use App\Entity\User;
use PHPUnit\Framework\TestCase;

class UserTest extends TestCase
{
    public function testUserAlwaysHasRoleUserEvenWhenRolesArrayIsEmpty(): void
    {
        $user = new User();
        $user->setRoles([]);
        
        $roles = $user->getRoles();
        $this->assertContains('ROLE_USER', $roles);
    }
}

