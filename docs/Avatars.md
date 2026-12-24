# Generating Comet avatars

Use the [command-line tool](../tools/avatars/avatar.php) to write SVGs to disk or call [Avatar::svg](../src/Avatar.php) directly in PHP. All commands below start at the repository root.

## Generate one portrait

Both commands produce the same SVG. Choose an output filename you can replace.

~~~sh
php tools/avatars/avatar.php person-0042 > profile.svg
printf '%s\n' 'person-0042' | php tools/avatars/avatar.php > from-stdin.svg
~~~

The first argument is passed through unchanged. Without an argument the program reads standard input until the stream ends, then removes trailing carriage returns and line feeds. To use the literal string `--batch` as an ID, pass it through standard input.

The renderer treats the input as a sequence of bytes. For example, `person-0042` and `Person-0042` can produce different pictures. Decide how to handle case, spaces and leading zeros in your application and use that rule consistently. Prefer an opaque internal ID. The renderer does not print the input in the SVG.

## Generate a sample set

~~~sh
php tools/avatars/avatar.php --batch ./profiles 12
~~~

This creates `profiles/comet-0001.svg` through `profiles/comet-0012.svg`. Choose a new or empty directory. The generator creates missing directories and stops at the first filename that already exists. Files written earlier in the run remain in place.

| Argument | Default | Behaviour |
| --- | --- | --- |
| Output directory | `./avatars` | Relative to the directory where you run PHP. |
| Count | `250` | Limited to 1–10,000 files. |

A batch uses the inputs `sample-0`, `sample-1` and so on. It skips duplicate SVGs and numbers the accepted images consecutively. A file number therefore describes its position in the batch. To reproduce the [example collection](../examples/), generate 250 files in a separate directory.

## Use the renderer in an application

The [PHP example](../README.md#use-it-in-php) calls `Avatar::svg()` and saves the returned SVG string. The renderer loads one of 13 [face drawings](../assets/avatar/) relative to the source file. Each portrait combines a face with a palette, scarf, background pattern, sky symbol, head angle and position. Its square canvas also supports a circular profile crop.

If you see `Comet artwork is missing.`, check that `assets/avatar/face-0.svg` through `face-12.svg` are readable and that `assets/` and `src/` share a parent directory. The CLI script only runs from the command line.

## Use the web catalog in PHP

The web service renders portraits from [AvatarCatalog](../src/AvatarCatalog.php). Its version 2 mapping includes 21 faces, 22 palettes, 12 background patterns, 12 sky symbols and 8 scarf designs. These give 532,224 combinations before head angle and placement. `Avatar::svg()` and the CLI keep using the version 1 mapping.

~~~php
<?php

require_once __DIR__ . '/src/AvatarCatalog.php';

use Orbitrary\Comet\AvatarCatalog;

$svg = AvatarCatalog::svg('person-0042', [
    'face' => 'face-19',
    'palette' => 'lagoon',
    'symbol' => 'satellite',
]);
~~~

`AvatarCatalog::options()` lists the available field and choice IDs with their English labels. The seed determines any omitted choice, along with the head angle and placement. The renderer rejects unknown IDs.

### Maintain the artwork

Keep the option IDs and the selection table order and lengths stable for each published mapping. A differently sized table would change the automatic assignments. Use a new mapping version when changing these tables.

Face drawings use the original 520 × 420 viewBox and preserve Comet's pivot, cool grey fur, cheek tufts, dark mask and ear marking. Patterns and scarves use a 768 × 768 canvas. Symbols use a 132 × 116 canvas. The renderer embeds the contents of these SVGs and supplies the pattern and symbol colors from the selected palette. Keep artwork self-contained and check small portraits in square and circular crops.

## Verify the examples

~~~sh
php tools/check.php
~~~

The check reads the face drawings, renders the sample sequence in memory and compares it with the 250 SVGs in `examples/`. It reports the first mismatch and leaves the files untouched.

[Back to Avatars](../README.md)
