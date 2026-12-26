<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Style;

use DOMDocument;
use DOMElement;
use InvalidArgumentException;

/** Geometry shared by a suit, its unhelmeted crop and every reflection. Coordinates use the 1024 px canvas. */
final readonly class OrbitFrame
{
    private const COORDINATES = ['M' => 2, 'L' => 2, 'C' => 6, 'Q' => 4, 'A' => 7, 'H' => 1, 'V' => 1];

    /** @var array{int,int,int,int} */
    public array $port;
    /** @var array{int,int,int,int} */
    public array $head;
    /** @var array{int,int,int,int} */
    public array $bare;
    public string $glass;
    public string $collar;

    /** Only accepts frames already validated by SvgArtwork. */
    public function __construct(string $svg)
    {
        $doc = new DOMDocument();
        $doc->loadXML($svg, LIBXML_NONET);
        if ($doc->documentElement?->getAttribute('viewBox') !== '0 0 1024 1024') {
            throw new InvalidArgumentException('error.frame');
        }
        $guides = [];
        foreach ($doc->getElementsByTagName('*') as $node) {
            $id = $node->getAttribute('id');
            if ($id === '') {
                continue;
            }
            $guide = in_array($id, ['glass', 'collar', 'port', 'head', 'bare'], true);
            if (isset($guides[$id]) || ($guide && !self::onCanvas($node))) {
                throw new InvalidArgumentException('error.frame');
            }
            $guides[$id] = $node;
        }
        $this->glass = self::outline($guides['glass'] ?? null, true);
        $this->collar = self::outline($guides['collar'] ?? null, false);
        $this->port = self::box($guides['port'] ?? null, false);
        $this->head = self::box($guides['head'] ?? null, true);
        $this->bare = self::box($guides['bare'] ?? null, true);
    }

    /** Guides are copied into the composition without their parent groups. */
    private static function onCanvas(DOMElement $node): bool
    {
        for ($current = $node; $current instanceof DOMElement; $current = $current->parentNode) {
            if ($current->hasAttribute('transform')) {
                return false;
            }
        }

        return true;
    }

    private static function outline(?DOMElement $path, bool $closed): string
    {
        $d = trim($path?->getAttribute('d') ?? '');
        if (
            $path?->tagName !== 'path' || strlen($d) > 4096 || $closed !== str_ends_with($d, 'Z')
            || !preg_match('/\AM[\d.,\s-]+[LCQAHV][\d.,\sLCQAHV-]+Z?\z/', $d)
        ) {
            throw new InvalidArgumentException('error.frame');
        }

        // A truncated segment would silently open the visor or cut away the collar.
        foreach (preg_split('/(?=[LCQAHV])/', rtrim($d, 'Z')) ?: [] as $segment) {
            $values = preg_split('/\s*,\s*|\s+|(?<=\d)(?=-)/', trim(substr($segment, 1)));
            if (
                !$values || count($values) % self::COORDINATES[$segment[0]] !== 0
                || count(array_filter($values, 'is_numeric')) !== count($values)
            ) {
                throw new InvalidArgumentException('error.frame');
            }
        }

        return $d;
    }

    /** @return array{int,int,int,int} */
    private static function box(?DOMElement $rect, bool $square): array
    {
        if ($rect?->tagName !== 'rect') {
            throw new InvalidArgumentException('error.frame');
        }
        $parts = [];
        foreach (['x', 'y', 'width', 'height'] as $name) {
            $value = $rect->getAttribute($name);
            if (!preg_match('/\A\d{1,4}\z/', $value)) {
                throw new InvalidArgumentException('error.frame');
            }
            $parts[] = (int) $value;
        }
        [$x, $y, $w, $h] = $parts;
        if (!$w || !$h || $x + $w > 1024 || $y + $h > 1024 || ($square && $w !== $h)) {
            throw new InvalidArgumentException('error.frame');
        }

        return [$x, $y, $w, $h];
    }
}
