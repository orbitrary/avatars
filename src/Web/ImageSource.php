<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Web;

/** Trusted catalogue output, validated user artwork, or a deliberately blank canvas. */
final readonly class ImageSource
{
    public const TYPES = ['svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg'];

    public function __construct(public string $format, public string $data)
    {
    }

    public function key(string $format, int $size): string
    {
        return hash('sha256', "image-v2\0$this->format\0$format\0$size\0" . $this->data);
    }

    public function svg(int $size): string
    {
        $sizeAttributes = 'width="' . $size . '" height="' . $size . '"';
        if ($this->format !== 'svg') {
            return '<svg xmlns="http://www.w3.org/2000/svg" ' . $sizeAttributes . '/>';
        }

        // All SVG producers use this exact square outer viewport. Preserve the inner coordinate system.
        return (string) preg_replace('/width="\d+" height="\d+"/', $sizeAttributes, $this->data, 1);
    }
}
