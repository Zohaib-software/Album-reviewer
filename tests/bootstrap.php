<?php

declare(strict_types=1);

/**
 * PHPUnit entry: require Composer autoload. Exits non-zero if vendor/ is absent (e.g. CI without composer install).
 */

$autoload = dirname(__DIR__).'/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "Missing Composer autoload at {$autoload}. Install dependencies (vendor/) before running PHPUnit.\n");
    exit(1);
}

require $autoload;

require_once __DIR__.'/Support/OAuthClientTestBootstrap.php';
App\Tests\Support\OAuthClientTestBootstrap::ensureClient();

