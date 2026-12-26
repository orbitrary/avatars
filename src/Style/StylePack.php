<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Style;

use InvalidArgumentException;

/** Validated SVGs sorted by relative filename, independent of ZIP order or timestamps. */
final readonly class StylePack
{
    public const MINIMUM = ['backgrounds' => 10, 'bodies' => 1, 'faces' => 10, 'props' => 10];
    public const MAX_BYTES = 8_388_608;
    public const MAX_FILE = 262_144;
    public const MAX_FILES = 256;
    private const COLORS = [
        '#f05b4f', '#607bea', '#18ab94', '#f7ac39', '#a079de', '#f684ab', '#41abdb', '#ef7d39',
        '#5ebf79', '#9c589b', '#4962a4', '#01a2ae', '#df547c', '#839852', '#aa7450', '#3267c5',
    ];

    /** @var array<string, string> */
    public array $files;

    /** @param array<string, string> $files Only sanitized layers from SvgArtwork::clean(). */
    public function __construct(array $files)
    {
        if (count($files) > self::MAX_FILES || array_sum(array_map('strlen', $files)) > self::MAX_BYTES) {
            throw new InvalidArgumentException('error.zip_size');
        }
        ksort($files, SORT_STRING);
        $this->files = $files;
        foreach (self::MINIMUM as $group => $min) {
            if (count($this->group($group)) < $min) {
                throw new InvalidArgumentException('error.minimum_' . $group);
            }
        }
    }

    public static function validatePath(string $path): void
    {
        if (!preg_match('/\A(backgrounds|bodies|faces|props)\/[a-zA-Z0-9][a-zA-Z0-9_-]{0,79}\.svg\z/', $path)) {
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
            $files[$path] = self::layer($source);
        }

        return new self($files);
    }

    public static function layer(string $source): string
    {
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

    public function draw(string $seed): string
    {
        $hash = hash('sha256', "style\0" . $seed, true);
        $count = count(self::COLORS);
        $colors = [self::COLORS[ord($hash[4]) % $count], self::COLORS[ord($hash[5]) % $count]];
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="1024" height="1024" viewBox="0 0 1024 1024">';
        foreach (array_keys(self::MINIMUM) as $index => $group) {
            $layers = array_values($this->group($group));
            $layer = $layers[ord($hash[$index]) % count($layers)];
            // Local paint IDs from different layers must never shadow one another.
            $svg .= str_replace([' id="', 'url(#'], [' id="' . $group . '-', 'url(#' . $group . '-'], $layer);
        }

        return str_replace(SvgArtwork::VARIABLES, $colors, $svg) . '</svg>';
    }
}
