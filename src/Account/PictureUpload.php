<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Account;

use InvalidArgumentException;
use Orbitrary\Analemma\Style\SvgArtwork;
use Orbitrary\Analemma\Web\ImageRenderer;
use Orbitrary\Analemma\Web\ImageSource;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class PictureUpload
{
    public const MAX_BYTES = 1_048_576;

    public static function read(mixed $file): ImageSource
    {
        if (!$file instanceof UploadedFile || !$file->isValid() || $file->getSize() > self::MAX_BYTES) {
            throw new InvalidArgumentException('error.picture_size');
        }
        $data = $file->getContent();
        $format = strtolower($file->getClientOriginalExtension());
        if ($format === 'svg') {
            return new ImageSource('svg', SvgArtwork::clean($data));
        }

        $format = $format === 'jpeg' ? 'jpg' : $format;
        $info = @getimagesizefromstring($data);
        $type = ['jpg' => IMAGETYPE_JPEG, 'png' => IMAGETYPE_PNG][$format] ?? null;
        if (!$info || $info[2] !== $type || min($info[0], $info[1]) < 1) {
            throw new InvalidArgumentException('error.picture_type');
        }
        if (max($info[0], $info[1]) > 1024) {
            throw new InvalidArgumentException('error.picture_size');
        }

        $image = @imagecreatefromstring($data);
        if (!$image) {
            throw new InvalidArgumentException('error.picture_type');
        }
        imagesavealpha($image, true);

        // Discard metadata and any trailing data before persisting a user's image.
        return new ImageSource($format, ImageRenderer::encode($image, $format));
    }
}
