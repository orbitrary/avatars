<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Style;

use DOMDocument;
use DOMElement;
use DOMNode;
use InvalidArgumentException;

/** Parse a deliberately small, static SVG dialect shared by uploads and style layers. */
final class SvgArtwork
{
    private const SHAPES = ['path', 'rect', 'circle', 'ellipse', 'line', 'polygon', 'polyline'];
    private const CONTAINERS = ['g', 'title', 'desc', 'defs', 'linearGradient', 'radialGradient', 'stop'];
    private const ATTRIBUTES = [
        'd', 'points', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'cx', 'cy', 'r', 'rx', 'ry', 'fx', 'fy',
        'width', 'height', 'transform', 'fill-rule', 'opacity', 'fill-opacity', 'stroke-opacity', 'stroke-width',
        'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit', 'stroke-dasharray', 'stroke-dashoffset',
        'gradientUnits', 'gradientTransform', 'offset', 'stop-opacity', 'vector-effect', 'data-part', 'data-pivot',
    ];
    public const VARIABLES = ['var(--color-1)', 'var(--color-2)'];

    public static function clean(string $source, bool $layer = false): string
    {
        if (
            trim($source) === '' || !mb_check_encoding($source, 'UTF-8')
            || str_contains($source, "\0") || preg_match('/<!(?:doctype|entity)|<\?(?!xml\s)/i', $source)
        ) {
            throw new InvalidArgumentException('error.svg');
        }
        $doc = new DOMDocument();
        if (!@$doc->loadXML($source, LIBXML_NONET | LIBXML_NOBLANKS) || $doc->doctype !== null) {
            throw new InvalidArgumentException('error.svg');
        }
        $root = $doc->documentElement;
        if (
            !$root || $root->tagName !== 'svg' || $root->namespaceURI !== 'http://www.w3.org/2000/svg'
            || $doc->getElementsByTagName('*')->length > 4096
            || $doc->getElementsByTagName('image')->length > 5
        ) {
            throw new InvalidArgumentException('error.svg');
        }

        $box = self::viewport($root, $layer);
        foreach (['viewBox', 'width', 'height', 'preserveAspectRatio', 'role', 'aria-label', 'version'] as $name) {
            $root->removeAttribute($name);
        }
        if (!self::check($root, $layer, 0)) {
            throw new InvalidArgumentException('error.svg');
        }

        // Recreate the viewport to keep output square even for a rectangular profile photo.
        $root->setAttribute('viewBox', $box);
        $root->setAttribute('preserveAspectRatio', 'xMidYMid slice');
        $xml = (string) $doc->saveXML($root);

        return (string) preg_replace('/^<svg /', '<svg width="1024" height="1024" ', $xml, 1);
    }

    private static function viewport(DOMElement $root, bool $layer): string
    {
        $box = trim($root->getAttribute('viewBox'));
        $width = self::pixels($root->getAttribute('width'));
        $height = self::pixels($root->getAttribute('height'));
        if ($box === '' && $width && $height) {
            $box = "0 0 $width $height";
        }
        $parts = preg_split('/[\s,]+/', $box);
        if (!$parts || count($parts) !== 4 || count(array_filter($parts, 'is_numeric')) !== 4) {
            throw new InvalidArgumentException('error.svg');
        }
        [$left, $top, $w, $h] = array_map('floatval', $parts);
        if (min($w, $h) <= 0 || max(abs($left), abs($top), $w, $h) > 100000 || ($layer && $w !== $h)) {
            throw new InvalidArgumentException('error.svg');
        }
        if (!$layer && max($width ?? $w, $height ?? $h) > 1024) {
            throw new InvalidArgumentException('error.picture_size');
        }

        return implode(' ', $parts);
    }

    private static function pixels(string $value): ?float
    {
        if ($value === '' || $value === '100%') {
            return null;
        }
        if (!preg_match('/^\d+(?:\.\d+)?(?:px)?$/D', $value) || (float) $value <= 0) {
            throw new InvalidArgumentException('error.svg');
        }

        return (float) $value;
    }

    private static function check(DOMElement $element, bool $layer, int $depth): bool
    {
        $name = $element->tagName;
        if ($depth > 32 || $element->namespaceURI !== 'http://www.w3.org/2000/svg') {
            throw new InvalidArgumentException('error.svg');
        }
        // A downloaded portrait can contain nested vector layers and up to five local bitmaps.
        if (!$layer && $name === 'image') {
            self::bitmap($element);

            return true;
        }
        $nested = !$layer && $depth > 0 && $name === 'svg';
        if ($nested) {
            self::viewport($element, true);
            $element->setAttribute('preserveAspectRatio', 'xMidYMid slice');
        }
        $shape = in_array($name, self::SHAPES, true);
        $clip = !$layer && in_array($name, ['mask', 'clipPath'], true);
        if ($depth && !$shape && !$nested && !$clip && !in_array($name, self::CONTAINERS, true)) {
            throw new InvalidArgumentException('error.svg');
        }
        foreach ($element->attributes as $attribute) {
            if (!$layer && self::composite($name, $attribute->nodeName, $attribute->value)) {
                continue;
            }
            if ($nested && in_array($attribute->nodeName, ['viewBox', 'preserveAspectRatio'], true)) {
                continue;
            }
            if ($attribute->nodeName === 'data-pose') {
                if (
                    !$layer || $element->tagName !== 'g' || $element->hasAttribute('transform')
                    || !in_array($attribute->value, ['head', 'face'], true)
                ) {
                    throw new InvalidArgumentException('error.svg');
                }
                continue;
            }
            if (!self::allowed($attribute->nodeName, trim($attribute->value), $layer)) {
                throw new InvalidArgumentException('error.svg');
            }
        }

        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement) {
                if ($clip && $child->tagName !== ($name === 'mask' ? 'image' : 'path')) {
                    throw new InvalidArgumentException('error.svg');
                }
                $shape = self::check($child, $layer, $depth + 1) || $shape;
            } elseif (!self::annotation($child, $element)) {
                throw new InvalidArgumentException('error.svg');
            }
        }

        return $shape;
    }

    private static function bitmap(DOMElement $element): void
    {
        $namespace = 'http://www.w3.org/1999/xlink';
        if ($element->hasChildNodes() || !$element->hasAttributeNS($namespace, 'href')) {
            throw new InvalidArgumentException('error.svg');
        }
        foreach ($element->attributes as $attribute) {
            if ($attribute->nodeName === 'xlink:href' && $attribute->namespaceURI === $namespace) {
                continue;
            }
            if (
                !in_array($attribute->nodeName, ['x', 'y', 'width', 'height'], true)
                || !preg_match('/\A\d{1,4}\z/', $attribute->value) || (int) $attribute->value > 1024
            ) {
                throw new InvalidArgumentException('error.svg');
            }
        }
        $uri = PngArtwork::inline($element->getAttributeNS($namespace, 'href'));
        $element->setAttributeNS($namespace, 'xlink:href', $uri);
    }

    private static function composite(string $tag, string $attribute, string $value): bool
    {
        return match ($attribute) {
            'maskUnits' => $tag === 'mask' && $value === 'userSpaceOnUse',
            'clip-rule' => $tag === 'path' && $value === 'evenodd',
            'mask', 'clip-path' => $tag === ($attribute === 'mask' ? 'rect' : 'g')
                && preg_match('/\Aurl\(#[a-z_][\w.-]*\)\z/i', $value) === 1,
            default => false,
        };
    }

    private static function annotation(DOMNode $node, DOMElement $parent): bool
    {
        return $node->nodeType === XML_COMMENT_NODE || ($node->nodeType === XML_TEXT_NODE
            && (trim($node->textContent) === '' || in_array($parent->tagName, ['title', 'desc'], true)));
    }

    private static function allowed(string $name, string $value, bool $layer): bool
    {
        if (in_array($name, ['fill', 'stroke', 'color', 'stop-color'], true)) {
            return ($layer && in_array($value, self::VARIABLES, true))
                || (bool) preg_match('/^(?:#[a-f\d]{3,4}|#[a-f\d]{6}|#[a-f\d]{8}|[a-z]+|'
                    . 'rgba?\([\d.,% \t]+\)|url\(#[a-z_][\w.-]*\))$/iD', $value);
        }
        if ($name === 'id') {
            return (bool) preg_match('/^[a-z_][\w.-]*$/iD', $value);
        }

        return in_array($name, self::ATTRIBUTES, true)
            && preg_match('/^[\w.,%+() \r\n\t-]+$/D', $value) && !preg_match('/url|var\s*\(/i', $value);
    }
}
