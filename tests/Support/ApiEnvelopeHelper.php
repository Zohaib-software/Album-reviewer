<?php

declare(strict_types=1);

namespace App\Tests\Support;

use PHPUnit\Framework\Assert;

final class ApiEnvelopeHelper
{
    /**
     * @return mixed Contents of the envelope `data` field (object/array/scalar).
     */
    public static function successData(string $json): mixed
    {
        $decoded = json_decode($json, true);
        Assert::assertIsArray($decoded);
        Assert::assertSame('success', $decoded['status'] ?? null, $json);
        Assert::assertArrayHasKey('data', $decoded);

        return $decoded['data'];
    }

    /** @return array<string, mixed> */
    public static function assertClientOrServerError(string $json, int $expectedHttpCode): array
    {
        $decoded = json_decode($json, true);
        Assert::assertIsArray($decoded);
        $status = $decoded['status'] ?? '';
        Assert::assertContains($status, ['error', 'fail'], 'envelope status: '.$status);
        Assert::assertSame($expectedHttpCode, $decoded['code'] ?? 0);
        Assert::assertArrayHasKey('message', $decoded);
        Assert::assertArrayHasKey('data', $decoded);

        return $decoded;
    }
}
