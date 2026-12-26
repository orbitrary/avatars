<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Style;

/** Compose one self-contained SVG for browser downloads and the PNG/JPEG rasterizer. */
final readonly class OrbitRenderer
{
    /** @var list<string> */
    private array $colors;

    /**
     * @param array<string,string> $files
     * @param array<string,string> $selection Validated IDs from OrbitCatalog.
     */
    public function __construct(private array $files, private array $selection)
    {
        $this->colors = [StylePack::COLORS[$selection['color1']], StylePack::COLORS[$selection['color2']]];
    }

    public function render(OrbitFrame $frame): string
    {
        $pick = $this->selection;
        $scene = $this->vector('backgrounds', $pick['background']);
        $scene .= $pick['visor'] === 'bare' ? $this->bare($frame) : $this->helmet($frame);
        if ($pick['special'] !== 'none') {
            $scene .= $this->vector('specials', $pick['special']);
        }
        if ($pick['prop'] !== 'none') {
            $scene .= $this->bitmap('props/' . $pick['prop'], 551, 515, 509, 509);
        }
        if ($pick['pose'] === 'look-left') {
            $scene = '<g transform="translate(1024 0) scale(-1 1)">' . $scene . '</g>';
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"'
            . ' width="1024" height="1024" viewBox="0 0 1024 1024">' . $scene . '</svg>';
    }

    private function vector(string $group, string $id): string
    {
        $layer = StylePack::scope($this->files["$group/$id.svg"], "$group-$id");

        return str_replace(SvgArtwork::VARIABLES, $this->colors, $layer);
    }

    private function bitmap(string $name, int $x = 0, int $y = 0, int $w = 1024, int $h = 1024): string
    {
        $source = PngArtwork::PREFIX . $this->files[$name . '.png'];

        return '<image x="' . $x . '" y="' . $y . '" width="' . $w . '" height="' . $h . '"'
            . ' xlink:href="' . $source . '"/>';
    }

    private function suit(): string
    {
        $id = $this->selection['body'];
        $suit = '';
        foreach (['primary', 'secondary'] as $index => $mask) {
            $suit .= '<defs><mask id="' . $mask . '" maskUnits="userSpaceOnUse" x="0" y="0" width="1024" height="1024">'
                . $this->bitmap("$mask/$id") . '</mask></defs>';
            $suit .= '<rect width="1024" height="1024" fill="' . $this->colors[$index] . '" mask="url(#'
                . $mask . ')"/>';
        }

        return $suit . $this->bitmap("bodies/$id");
    }

    private function bare(OrbitFrame $frame): string
    {
        $edge = $frame->collar;

        return '<defs><clipPath id="torso"><path d="' . $edge . ' L1024 830V1024H0V826L145 739Z"/></clipPath></defs>'
            . '<ellipse cx="474" cy="676" rx="283" ry="76" transform="rotate(12 474 676)"'
            . ' fill="#081120" stroke="#101526" stroke-width="15"/>'
            . $this->bitmap('faces/' . $this->selection['face'], ...$frame->bare)
            . '<g clip-path="url(#torso)">' . $this->suit() . '</g>'
            . '<path d="' . $edge . '" fill="none" stroke="#080f21" stroke-width="16" stroke-linecap="round"/>'
            . '<path d="' . $edge . '" fill="none" stroke="#aeacb6" stroke-width="5"/>';
    }

    private function helmet(OrbitFrame $frame): string
    {
        $glass = $frame->glass;

        return '<defs><clipPath id="frame"><path clip-rule="evenodd" fill-rule="evenodd" d="M0 0H1024V1024H0Z '
            . $glass . '"/></clipPath></defs><g clip-path="url(#frame)">' . $this->suit() . '</g>'
            . '<defs><clipPath id="cut"><path d="' . $glass . '"/></clipPath>'
            . '<radialGradient id="depth" cx=".62" cy=".35" r=".7">'
            . '<stop stop-color="#304a77" stop-opacity=".12"/>'
            . '<stop offset=".64" stop-color="#142d50" stop-opacity=".24"/>'
            . '<stop offset="1" stop-color="#030a17" stop-opacity=".65"/></radialGradient></defs>'
            . '<path d="' . $glass . '" fill="url(#depth)"/><g clip-path="url(#cut)">'
            . $this->visor($frame) . '</g>'
            . '<defs><linearGradient id="tangent" x1="0" x2="1" y1="0" y2="0">'
            . '<stop offset=".69" stop-color="#f6f7ff" stop-opacity="0"/>'
            . '<stop offset=".82" stop-color="#fff5ec" stop-opacity=".85"/>'
            . '<stop offset=".92" stop-color="#e9ebfb" stop-opacity=".62"/>'
            . '<stop offset="1" stop-color="#fff6e2"/></linearGradient></defs>'
            . '<path d="' . $glass . '" fill="none" stroke="#11172a" stroke-linejoin="round" stroke-width="9"/>'
            . '<path d="' . $glass . '" fill="none" stroke="url(#tangent)" stroke-linejoin="round" stroke-width="5"/>';
    }

    private function visor(OrbitFrame $frame): string
    {
        [$x, $y, $width, $height] = $frame->port;
        $transform = 'translate(' . $x . ' ' . $y . ') scale(' . ($width / 1024) . ' ' . ($height / 1024) . ')';
        $inside = $this->vector('frames', $this->selection['body'])
            . $this->bitmap('faces/' . $this->selection['face'], ...$frame->head);
        $visor = $this->selection['visor'];
        $reflection = $visor === 'clear' ? '' : $this->vector('visors', $visor);

        return $inside . '<g transform="' . $transform . '">' . $reflection . $this->vector('visors', 'clear') . '</g>';
    }
}
