# Generating Comet avatars

Use the [command-line tool](../bin/analemma) to write SVGs to disk or call [Avatar::svg](../src/Avatar.php) directly in PHP. All commands below start at the repository root.

## Generate one portrait

Both commands produce the same SVG. Choose an output filename you can replace.

~~~sh
php bin/analemma person-0042 > profile.svg
printf '%s\n' 'person-0042' | php bin/analemma > from-stdin.svg
~~~

The first argument is passed through unchanged. Without an argument the program reads standard input until the stream ends, then removes trailing carriage returns and line feeds. To use the literal string `--batch` as an ID, pass it through standard input.

The renderer treats the input as a sequence of bytes. For example, `person-0042` and `Person-0042` can produce different pictures. Decide how to handle case, spaces and leading zeros in your application and use that rule consistently. Prefer an opaque internal ID. The renderer does not print the input in the SVG.

## Generate a sample set

~~~sh
php bin/analemma --batch ./profiles 12
~~~

This creates `profiles/comet-0001.svg` through `profiles/comet-0012.svg`. Choose a new or empty directory. The generator creates missing directories and stops at the first filename that already exists. Files written earlier in the run remain in place.

| Argument | Default | Behaviour |
| --- | --- | --- |
| Output directory | `./avatars` | Relative to the directory where you run PHP. |
| Count | `250` | Limited to 1–10,000 files. |

A batch uses the inputs `sample-0`, `sample-1` and so on. It skips duplicate SVGs and numbers the accepted images consecutively. A file number describes its position in the batch. The [example collection](../examples/) shows portraits from the original catalogue.

## Use the renderer in an application

The [PHP example](../README.md#use-it-in-php) calls `Avatar::svg()` and saves the returned SVG string. PHP, the CLI and the web service's built-in `comet` style use the same [catalogue](../src/AvatarCatalog.php). Each portrait combines a face with a palette, accessory, background pattern, sky symbol, head angle and position. Its square canvas also supports a circular profile crop.

If you see `Avatar artwork is missing.`, check that the files under `assets/avatar/` are readable and that `assets/` and `src/` share a parent directory. The CLI script only runs from the command line.

## Customize Comet in PHP

Catalogue v3 includes 30 faces, 22 palettes, 30 background patterns, 12 sky symbols and 20 accessories. These give 4,752,000 combinations before head angle and placement. The existing `scarf` option selects one of eight scarves or twelve objects held over the classic scarf. Call `AvatarCatalog::svg()` directly to control individual features.

~~~php
<?php

require_once __DIR__ . '/src/AvatarCatalog.php';

use Orbitrary\Comet\AvatarCatalog;

$svg = AvatarCatalog::svg('person-0042', [
    'face' => 'face-19',
    'palette' => 'lagoon',
    'pattern' => 'peaks',
    'symbol' => 'satellite',
    'scarf' => 'camera',
    'pose' => 'soft-left',
]);
~~~

`AvatarCatalog::options()` lists the available field and choice IDs with their English labels. For `pose`, choose `far-left`, `left`, `soft-left`, `straight`, `soft-right`, `right`, `far-right` or `playful`. The seed determines placement, mirroring and any omitted choice. The renderer rejects unknown IDs.

### Maintain the artwork

Keep option IDs and automatic assignments stable once a catalogue is published. A different table size or order changes the seed mapping. Publish [alternative styles](Styles.md) under a new name. The [web service](Web-service.md#image-api) handles email addresses, aliases, random requests and uploads before calling the appropriate renderer.

Face drawings use the original 520 × 420 viewBox and preserve Comet's pivot, cool grey fur, cheek tufts, dark mask and ear marking. Patterns and scarves use a 768 × 768 canvas. Symbols use a 132 × 116 canvas. The renderer embeds the contents of these SVGs and supplies the pattern and symbol colors from the selected palette. Keep artwork self-contained and check small portraits in square and circular crops.

## Check the standalone renderer

~~~sh
php tools/check.php
~~~

The check renders two seeds in memory and confirms that they yield distinct square SVGs and that repeating a seed yields the same SVG. Run `composer check` for the catalogue and web tests.

[Back to Analemma](../README.md)
