<?php

namespace App\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

abstract class BaseTestCase extends WebTestCase
{
    use TestHelperTrait;

    protected ?EntityManagerInterface $em = null;

    protected function setUp(): void
    {
        parent::setUp();
        $container = static::getContainer();
        $this->em = $container->get('doctrine')->getManager();
    }

    protected function tearDown(): void
    {
        if ($this->em) {
            $this->cleanupTestData($this->em);
        }
        parent::tearDown();
    }
}

