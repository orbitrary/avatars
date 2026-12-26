<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Style;

use InvalidArgumentException;

/** Preserve indexed colours and alpha exactly through repeated ZIP exports. */
final class PngArtwork
{
    public const MAX_BYTES = 1_048_576;
    public const PREFIX = 'data:image/png;base64,';

    public static function clean(string $source): string
    {
        $size = strlen($source);
        if ($size > self::MAX_BYTES || !str_starts_with($source, "\x89PNG\r\n\x1a\n\0\0\0\rIHDR")) {
            throw new InvalidArgumentException('error.png');
        }
        $info = @getimagesizefromstring($source);
        if (!$info || $info[2] !== IMAGETYPE_PNG || $info[0] !== $info[1] || $info[0] < 1 || $info[0] > 1024) {
            throw new InvalidArgumentException('error.png');
        }

        // Keep only the static pixel stream, palette and transparency. Drop metadata and trailing data.
        $png = substr($source, 0, 8);
        for ($pos = 8; $pos + 12 <= $size; $pos += 12 + $length) {
            $length = unpack('N', $source, $pos)[1] ?? $size;
            $type = substr($source, $pos + 4, 4);
            if ($pos + 12 + $length > $size || $type === 'acTL') {
                break;
            }
            if (in_array($type, ['IHDR', 'PLTE', 'tRNS', 'IDAT', 'IEND'], true)) {
                $crc = unpack('N', $source, $pos + 8 + $length)[1] ?? null;
                if ($crc !== crc32(substr($source, $pos + 4, $length + 4))) {
                    break;
                }
                $png .= substr($source, $pos, $length + 12);
            }
            if ($type === 'IEND') {
                if ($length === 0 && @imagecreatefromstring($png)) {
                    return $png;
                }
                break;
            }
        }

        throw new InvalidArgumentException('error.png');
    }

    /** Profile SVGs may embed a self-contained PNG. Style SVGs never accept image references. */
    public static function inline(string $uri): string
    {
        if (str_starts_with($uri, self::PREFIX)) {
            $bytes = base64_decode(substr($uri, strlen(self::PREFIX)), true);
            if ($bytes !== false) {
                return self::PREFIX . base64_encode(self::clean($bytes));
            }
        }

        throw new InvalidArgumentException('error.svg');
    }
}
