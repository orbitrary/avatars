<?php

declare(strict_types=1);

use Orbitrary\Comet\Avatar;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
require_once $root . '/src/Avatar.php';

$portrait = Avatar::svg('sample-0');
if (
    !str_starts_with($portrait, '<svg ')
    || !str_contains($portrait, 'viewBox="0 0 768 768"')
    || !str_ends_with($portrait, '</svg>')
    || $portrait !== Avatar::svg('sample-0')
    || $portrait === Avatar::svg('sample-1')
) {
    fwrite(STDERR, 'The standalone renderer did not produce distinct, reproducible square portraits.' . PHP_EOL);
    exit(1);
}

echo 'OK · Standalone renderer produces distinct, reproducible square SVGs', PHP_EOL;
