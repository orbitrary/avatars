<?php
declare(strict_types=1);

use Orbitrary\Comet\Avatar;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
require_once $root . '/src/Avatar.php';

function failCheck(string $message): void
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

for ($face = 0; $face < 13; $face++) {
    $file = "assets/avatar/face-$face.svg";
    if (!is_readable("$root/$file")) {
        failCheck("Missing or unreadable face: $file");
    }
}

// Mirror the CLI's duplicate filtering without writing a batch to disk.
$seen = [];
for ($seed = 0; count($seen) < 250; $seed++) {
    if ($seed >= 10000) {
        failCheck('The renderer did not produce 250 distinct portraits.');
    }
    $id = 'sample-' . $seed;
    $svg = Avatar::svg($id);
    $digest = hash('sha256', $svg);
    if (isset($seen[$digest])) {
        continue;
    }
    $seen[$digest] = true;
    $file = sprintf('examples/comet-%04d.svg', count($seen));
    if (!is_readable("$root/$file")) {
        failCheck("Missing or unreadable example: $file");
    }
    if ($svg !== file_get_contents("$root/$file")) {
        failCheck("Portrait mismatch for $id in $file. Check the renderer and face artwork.");
    }
}

echo "OK · 13 face files and 250 matching example portraits", PHP_EOL;
