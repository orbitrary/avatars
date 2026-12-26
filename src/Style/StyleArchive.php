<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Style;

use InvalidArgumentException;
use RuntimeException;
use ZipArchive;

/** Read individual bounded entries directly. No archive paths ever reach the filesystem. */
final class StyleArchive
{
    public const MAX_UPLOAD = 10_485_760;
    /** Public style name to bundled directory under assets/. */
    public const BUNDLED = ['pilot' => 'starter', 'sprout' => 'sprout', 'rover' => 'rover', 'orbit' => 'orbit'];

    public static function read(string $path): StylePack
    {
        $zip = new ZipArchive();
        if (filesize($path) > self::MAX_UPLOAD) {
            throw new InvalidArgumentException('error.zip_size');
        }
        if ($zip->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            throw new InvalidArgumentException('error.zip');
        }
        try {
            return self::entries($zip);
        } finally {
            $zip->close();
        }
    }

    private static function entries(ZipArchive $zip): StylePack
    {
        if ($zip->numFiles > StylePack::MAX_FILES * 2 + 20) {
            throw new InvalidArgumentException('error.zip_size');
        }

        $files = [];
        $wrapper = null;
        $remaining = StylePack::MAX_BYTES;
        for ($i = 0; $i < $zip->numFiles; ++$i) {
            $info = $zip->statIndex($i);
            if (!$info || $info['encryption_method'] !== 0 || !self::regular($zip, $i)) {
                throw new InvalidArgumentException('error.zip');
            }
            $name = self::relativeName($info['name'], $info['size'], $wrapper);
            if ($name === null) {
                continue;
            }
            StylePack::validatePath($name);
            $limit = StylePack::maxFile($name);
            if (isset($files[$name]) || $info['size'] > $limit || $info['size'] > $remaining) {
                throw new InvalidArgumentException('error.zip_size');
            }
            $source = $zip->getFromIndex($i, $limit + 1);
            if ($source === false || strlen($source) !== $info['size'] || crc32($source) !== $info['crc']) {
                throw new InvalidArgumentException('error.zip');
            }
            $remaining -= strlen($source);
            try {
                $files[$name] = StylePack::layer($source, $name);
            } catch (InvalidArgumentException $exception) {
                throw new InvalidLayer($name, $exception);
            }
        }

        return new StylePack($files);
    }

    /** Accept the directories at the root or inside one enclosing folder, as produced by Finder. */
    private static function relativeName(string $name, int $size, ?string &$wrapper): ?string
    {
        if (str_contains($name, '\\') || str_starts_with($name, '/') || preg_match('#(^|/)\.\.?(/|$)#', $name)) {
            throw new InvalidArgumentException('error.zip_path');
        }
        if (basename($name) === '.DS_Store' || str_starts_with($name, '__MACOSX/')) {
            return null;
        }
        if ($size === 0 && str_ends_with($name, '/')) {
            return null;
        }
        $parts = explode('/', $name);
        $folder = count($parts) === 3 ? array_shift($parts) : '';
        $wrapper ??= $folder;
        if ($wrapper !== $folder || strlen($folder) > 128) {
            throw new InvalidArgumentException('error.zip_path');
        }

        return implode('/', $parts);
    }

    private static function regular(ZipArchive $zip, int $index): bool
    {
        if (!$zip->getExternalAttributesIndex($index, $system, $attributes)) {
            return false;
        }
        $type = ($attributes >> 16) & 0170000;

        return $system !== ZipArchive::OPSYS_UNIX || in_array($type, [0, 0040000, 0100000], true);
    }

    public static function bundled(string $name): StylePack
    {
        $directory = self::BUNDLED[$name] ?? throw new InvalidArgumentException('error.style_missing');
        $root = dirname(__DIR__, 2) . '/assets/' . $directory;
        $files = [];
        foreach (glob($root . '/*/*') ?: [] as $file) {
            $path = basename(dirname($file)) . '/' . basename($file);
            StylePack::validatePath($path);
            $files[$path] = StylePack::layer((string) file_get_contents($file), $path);
        }

        return new StylePack($files);
    }

    public static function download(StylePack $pack): string
    {
        $path = tempnam(sys_get_temp_dir(), 'style-');
        if (!$path) {
            throw new RuntimeException('Cannot create a temporary archive.');
        }
        try {
            $zip = new ZipArchive();
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Cannot open archive.');
            }
            foreach ($pack->files as $name => $source) {
                if (str_ends_with($name, '.png')) {
                    $source = base64_decode($source);
                }
                if (!$zip->addFromString($name, $source)) {
                    throw new RuntimeException('Cannot add artwork.');
                }
            }
            if (!$zip->close() || !($data = file_get_contents($path))) {
                throw new RuntimeException('Cannot finish archive.');
            }

            return $data;
        } finally {
            unlink($path);
        }
    }
}
