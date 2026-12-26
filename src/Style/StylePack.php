<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Style;

use InvalidArgumentException;

/** Validated layers sorted by relative filename, independent of ZIP order or timestamps. */
final readonly class StylePack
{
    public const MINIMUM = ['backgrounds' => 10, 'bodies' => 1, 'faces' => 10, 'props' => 10];
    public const MAX_BYTES = 12_582_912;
    public const MAX_FILE = 262_144;
    public const MAX_FILES = 256;
    private const FIELDS = ['backgrounds' => 'background', 'bodies' => 'body', 'faces' => 'face', 'props' => 'prop'];
    public const COLORS = [
        'coral' => '#f05b4f', 'iris' => '#607bea', 'mint' => '#18ab94', 'gold' => '#f7ac39',
        'lavender' => '#a079de', 'pink' => '#f684ab', 'sky' => '#41abdb', 'orange' => '#ef7d39',
        'green' => '#5ebf79', 'plum' => '#9c589b', 'indigo' => '#4962a4', 'turquoise' => '#01a2ae',
        'raspberry' => '#df547c', 'olive' => '#839852', 'caramel' => '#aa7450', 'blue' => '#3267c5',
    ];
    /** Head tilt in degrees and the local offset of the features inside the head, on a 512 × 512 canvas. */
    private const POSES = [
        'straight' => [0, 0, 0], 'left' => [-16, 6, -3], 'right' => [15, -7, 0], 'lean-left' => [-10, -9, 3],
        'lean-right' => [9, 9, 2], 'look-right' => [-5, 10, -4], 'look-left' => [5, -10, -4], 'down' => [0, 0, 7],
    ];

    /** @var array<string, string> */
    public array $files;
    private ?OrbitCatalog $orbit;

    /** @param array<string, string> $files Sanitized SVGs and base64 PNGs from self::layer(). */
    public function __construct(array $files)
    {
        $bytes = 0;
        $hybrid = false;
        foreach ($files as $path => $layer) {
            $png = str_ends_with($path, '.png');
            $hybrid = $hybrid || $png || !isset(self::MINIMUM[dirname($path)]);
            $bytes += $png ? intdiv(strlen($layer) * 3, 4) - substr_count($layer, '=') : strlen($layer);
        }
        if (count($files) > self::MAX_FILES || $bytes > self::MAX_BYTES) {
            throw new InvalidArgumentException('error.zip_size');
        }
        ksort($files, SORT_STRING);
        $this->files = $files;
        foreach (self::MINIMUM as $group => $min) {
            if (count($this->group($group)) < $min) {
                throw new InvalidArgumentException('error.minimum_' . $group);
            }
        }
        $this->orbit = $hybrid ? new OrbitCatalog($files) : null;
    }

    /** @return array<string,int> */
    public function minimum(): array
    {
        return self::MINIMUM + ($this->orbit ? OrbitCatalog::EXTRA : []);
    }

    public function hybrid(): bool
    {
        return $this->orbit !== null;
    }

    public static function validatePath(string $path): void
    {
        if (!preg_match('/\A([a-z]+)\/[a-zA-Z0-9][a-zA-Z0-9_-]{0,79}\.(svg|png)\z/', $path, $parts)) {
            throw new InvalidArgumentException('error.zip_path');
        }
        [, $group, $format] = $parts;
        $vector = $format === 'svg' && isset(self::MINIMUM[$group]);
        if (!$vector && (OrbitCatalog::FORMATS[$group] ?? null) !== $format) {
            throw new InvalidArgumentException('error.zip_path');
        }
    }

    public function update(string $path, ?string $source): self
    {
        self::validatePath($path);
        $files = $this->files;
        if ($source === null) {
            unset($files[$path]);
        } else {
            $files[$path] = self::layer($source, $path);
        }

        return new self($files);
    }

    public static function maxFile(string $path): int
    {
        return str_ends_with($path, '.png') ? PngArtwork::MAX_BYTES : self::MAX_FILE;
    }

    public static function layer(string $source, string $path = ''): string
    {
        if (str_ends_with($path, '.png')) {
            return base64_encode(PngArtwork::clean($source));
        }
        $clean = SvgArtwork::clean($source, true);
        if (max(strlen($clean), strlen($source)) > self::MAX_FILE) {
            throw new InvalidArgumentException('error.zip_size');
        }

        return $clean;
    }

    /** @return array<string,string> */
    public function group(string $group): array
    {
        return array_filter($this->files, fn ($path) => str_starts_with($path, $group . '/'), ARRAY_FILTER_USE_KEY);
    }

    /** @return array<string, list<string>> File stems, pose names and palette IDs accepted by this pack. */
    public function options(): array
    {
        if ($this->orbit) {
            return $this->orbit->options;
        }
        $options = array_fill_keys(['body', 'face', 'prop', 'background', 'pose', 'color1', 'color2'], []);
        foreach ($this->files as $path => $layer) {
            $options[self::FIELDS[dirname($path)]][] = basename($path, '.svg');
            if (str_contains($layer, 'data-pose=')) {
                $options['pose'] = array_keys(self::POSES);
            }
            foreach (SvgArtwork::VARIABLES as $index => $variable) {
                if (str_contains($layer, $variable)) {
                    $options['color' . ($index + 1)] = array_keys(self::COLORS);
                }
            }
        }

        return array_filter($options);
    }

    /**
     * A removed choice falls back to its own seed draw without disturbing the other selections.
     * @param array<string,string> $choices
     */
    public function draw(string $seed, array $choices = []): string
    {
        if ($this->orbit) {
            return $this->orbit->draw($this->files, $seed, $choices);
        }
        $hash = hash('sha256', "style\0" . $seed, true);
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="1024" height="1024" viewBox="0 0 1024 1024">';
        foreach (array_keys(self::MINIMUM) as $index => $group) {
            $id = $choices[self::FIELDS[$group]] ?? '';
            $layer = $this->files["$group/$id.svg"] ?? self::pick($this->group($group), $hash[$index]);
            $svg .= self::scope($layer, $group);
        }

        $svg = str_replace(SvgArtwork::VARIABLES, [
            self::COLORS[$choices['color1'] ?? ''] ?? self::pick(self::COLORS, $hash[4]),
            self::COLORS[$choices['color2'] ?? ''] ?? self::pick(self::COLORS, $hash[5]),
        ], $svg);
        $pose = self::POSES[$choices['pose'] ?? ''] ?? self::pick(self::POSES, $hash[6]);

        return self::pose($svg, ...$pose) . '</svg>';
    }

    /** Local paint IDs from different layers must never shadow one another. */
    public static function scope(string $layer, string $prefix): string
    {
        return str_replace([' id="', 'url(#'], [' id="' . $prefix . '-', 'url(#' . $prefix . '-'], $layer);
    }

    /**
     * @template T
     * @param array<string,T> $values
     * @return T
     */
    private static function pick(array $values, string $byte): mixed
    {
        return array_values($values)[ord($byte) % count($values)];
    }

    private static function pose(string $svg, int $angle, int $x, int $y): string
    {
        if (!str_contains($svg, 'data-pose=')) {
            return $svg;
        }
        $head = "rotate($angle 256 304)";
        $face = "$head translate($x $y)";

        return str_replace(
            ['data-pose="head"', 'data-pose="face"'],
            ['transform="' . $head . '"', 'transform="' . $face . '"'],
            $svg,
        );
    }
}
