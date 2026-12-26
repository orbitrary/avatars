<?php

declare(strict_types=1);

use Orbitrary\Analemma\Style\StyleArchive;
use Orbitrary\Analemma\Web\ImageRenderer;
use Orbitrary\Analemma\Web\ImageSource;
use Orbitrary\Analemma\Web\PngRenderer;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$seed = $argv[1] ?? 'starlight-8';
$format = $argv[2] ?? 'svg';
if (!isset(ImageSource::TYPES[$format])) {
    fwrite(STDERR, "Usage: php docs/examples/orbit.php [seed] [svg|png|jpg]\n");
    exit(1);
}

$pack = StyleArchive::bundled('orbit');
// Omit any choice to let the seed select it, or use an empty array for a fully automatic portrait.
$choices = [
    'face' => 'comet',
    'body' => 'lynx',
    'visor' => 'clear',
    'special' => 'scarf',
    'prop' => 'none',
];
$source = new ImageSource('svg', $pack->draw($seed, $choices));
$renderer = new ImageRenderer(new PngRenderer(getenv('ANALEMMA_RESVG_BINARY') ?: 'resvg'));
echo $renderer->render($source, $format, 512);
