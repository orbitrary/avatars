<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Web;

use GdImage;
use RuntimeException;

final readonly class ImageRenderer
{
    public function __construct(private PngRenderer $png)
    {
    }

    public function render(ImageSource $source, string $format, int $size): string
    {
        if ($format === 'svg') {
            return $source->svg($size);
        }
        if ($source->format === 'svg') {
            // Downsample the complete composition to keep thin bitmap edges smooth at icon sizes.
            if ($size > 0 && $size < 512 && str_contains($source->data, '<image ')) {
                return self::raster($this->png->render($source->data, 512), $size, $format);
            }
            $png = $this->png->render($source->data, $size);
            if ($format === 'png') {
                return $png;
            }

            return self::raster($png, $size, $format);
        }

        return self::raster($source->format === $format ? $source->data : '', $size, $format);
    }

    /** Center crop uploaded bitmaps. Missing formats produce transparent PNG or white JPEG. */
    private static function raster(string $data, int $size, string $format): string
    {
        if ($size < 1 || $size > AvatarQuery::MAX_SIZE) {
            throw new \InvalidArgumentException('error.size');
        }
        $canvas = imagecreatetruecolor($size, $size);
        if (!$canvas) {
            throw new RuntimeException('Cannot create avatar canvas.');
        }

        if ($format === 'png') {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            imagefill($canvas, 0, 0, 0x7f000000);
        } else {
            imagefill($canvas, 0, 0, 0xffffff);
        }
        if ($data !== '') {
            $image = imagecreatefromstring($data);
            if (!$image) {
                throw new RuntimeException('Cannot read avatar.');
            }
            $side = min(imagesx($image), imagesy($image));
            $x = intdiv(imagesx($image) - $side, 2);
            $y = intdiv(imagesy($image) - $side, 2);
            imagecopyresampled($canvas, $image, 0, 0, $x, $y, $size, $size, $side, $side);
        }

        return self::encode($canvas, $format);
    }

    public static function encode(GdImage $image, string $format): string
    {
        ob_start();
        try {
            $success = $format === 'png' ? imagepng($image) : imagejpeg($image, null, 92);
            $result = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        if (!$success || !$result) {
            throw new RuntimeException('Cannot encode avatar.');
        }

        return $result;
    }
}
