<?php

declare(strict_types=1);

namespace App\Tests\Unit\OAuth;

use App\Entity\OAuthClient;
use App\OAuth\OAuthClientSecretHasher;
use PHPUnit\Framework\TestCase;

final class OAuthClientSecretTest extends TestCase
{
    public function testSetSecretHashesPlaintext(): void
    {
        $client = new OAuthClient();
        $client->setRandomId('testrandom');
        $plain = 'my-plain-secret-123';
        $client->setSecret($plain);

        $stored = $client->getSecret();
        self::assertNotSame($plain, $stored);
        self::assertTrue(OAuthClientSecretHasher::isHashed((string) $stored));
        self::assertTrue($client->checkSecret($plain));
        self::assertFalse($client->checkSecret('wrong'));
    }

    public function testCheckSecretLegacyPlaintextInDatabase(): void
    {
        $client = new OAuthClient();
        $client->setRandomId('x');
        // Simulate legacy row loaded from DB without going through setSecret
        $ref = new \ReflectionObject($client);
        $prop = null;
        for ($c = $ref; null !== $c; $c = $c->getParentClass()) {
            if ($c->hasProperty('secret')) {
                $prop = $c->getProperty('secret');
                break;
            }
        }
        self::assertNotNull($prop);
        $prop->setAccessible(true);
        $prop->setValue($client, 'legacy-plain');

        self::assertTrue($client->checkSecret('legacy-plain'));
        self::assertFalse($client->checkSecret('other'));
    }
}
