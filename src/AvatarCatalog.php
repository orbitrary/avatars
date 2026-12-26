<?php

declare(strict_types=1);

namespace Orbitrary\Comet;

use InvalidArgumentException;
use RuntimeException;

/** Renders the versioned portrait catalog used by the web service. */
final class AvatarCatalog
{
    public const VERSION = 'v3';

    private const TILTS = [
        'far-left' => -18, 'left' => -11, 'soft-left' => -6, 'straight' => 0,
        'soft-right' => 6, 'right' => 12, 'far-right' => 17, 'playful' => 21,
    ];

    private const PROPS = [
        'camera' => 'Camera', 'chart' => 'Star chart', 'cocoa' => 'Hot cocoa', 'heart' => 'Heart',
        'gamepad' => 'Gamepad', 'mail' => 'Letter', 'lantern' => 'Lantern', 'scope' => 'Telescope',
        'pencil' => 'Pencil', 'wrench' => 'Wrench', 'shuttle' => 'Model rocket', 'crystal' => 'Crystal',
    ];

    /**
     * The order of each list determines the automatic selection. Keep the lists stable within this version.
     *
     * @var array<string, array<string, string>>
     */
    private const OPTIONS = [
        'face' => [
            'face-0' => 'Wink', 'face-1' => 'Surprised', 'face-2' => 'Alert', 'face-3' => 'Side glance',
            'face-4' => 'Delighted', 'face-5' => 'Unamused', 'face-6' => 'Wide-eyed', 'face-7' => 'Laughing',
            'face-8' => 'Starry', 'face-9' => 'Determined', 'face-10' => 'Quiet', 'face-11' => 'Content',
            'face-12' => 'Smitten', 'face-13' => 'Curious', 'face-14' => 'Sleepy', 'face-15' => 'Stargazer',
            'face-16' => 'Fierce', 'face-17' => 'Quizzical', 'face-18' => 'Dazzled',
            'face-19' => 'Navigator', 'face-20' => 'Daydreamer',
            'face-21' => 'Spellbound', 'face-22' => 'Dizzy', 'face-23' => 'Night vision',
            'face-24' => 'Mischievous', 'face-25' => 'Sunglasses', 'face-26' => 'Moved',
            'face-27' => 'Pixel eyes', 'face-28' => 'Thunderstruck', 'face-29' => 'Scout',
        ],
        'palette' => [
            'peach' => 'Peach', 'sky' => 'Sky blue', 'aqua' => 'Aqua', 'lilac' => 'Lilac',
            'rose' => 'Rose', 'apple' => 'Apple green', 'coral' => 'Coral', 'honey' => 'Honey',
            'periwinkle' => 'Periwinkle', 'apricot' => 'Apricot', 'mist' => 'Mist', 'ice' => 'Ice',
            'sea' => 'Sea blue', 'petal' => 'Petal', 'paper' => 'Paper', 'sand' => 'Sand',
            'glacier' => 'Glacier', 'orchid' => 'Orchid', 'ember' => 'Ember', 'lagoon' => 'Lagoon',
            'slate' => 'Slate', 'midnight' => 'Midnight',
        ],
        'pattern' => [
            'halo' => 'Halo', 'slope' => 'Slope', 'beam' => 'Beam', 'horizon' => 'Horizon',
            'split' => 'Split', 'ring' => 'Ring', 'eclipse' => 'Eclipse', 'orbits' => 'Orbits',
            'aurora' => 'Aurora', 'constellation' => 'Constellation', 'dunes' => 'Dunes', 'rays' => 'Rays',
            'peaks' => 'Peaks', 'clouds' => 'Clouds', 'rain' => 'Rain', 'tide' => 'Tide',
            'signal' => 'Signal', 'streaks' => 'Speed lines', 'honeycomb' => 'Honeycomb',
            'diamonds' => 'Diamonds', 'canopy' => 'Canopy', 'snow' => 'Snowfall', 'city' => 'Skyline',
            'checker' => 'Checkerboard', 'arches' => 'Arches', 'sparks' => 'Sparkles',
            'ripples' => 'Ripples', 'pines' => 'Pine forest', 'ribbon' => 'Streamers',
            'phases' => 'Moon phases',
        ],
        'symbol' => [
            'spark' => 'Spark', 'moon' => 'Moon', 'planet' => 'Planet', 'arrow' => 'Arrow',
            'star' => 'Star', 'moons' => 'Twin moons', 'comet' => 'Comet trail', 'satellite' => 'Satellite',
            'nova' => 'Nova', 'compass' => 'Compass', 'rocket' => 'Rocket', 'eclipse' => 'Eclipse',
        ],
        'scarf' => [
            'classic' => 'Classic', 'short' => 'Short', 'knotted' => 'Knotted', 'trailing' => 'Trailing',
            'flight' => 'Flight', 'striped' => 'Striped', 'patched' => 'Patched', 'ribbon' => 'Ribbon',
        ] + self::PROPS,
        'pose' => [
            'far-left' => 'Far left', 'left' => 'Left', 'soft-left' => 'Slightly left', 'straight' => 'Upright',
            'soft-right' => 'Slightly right', 'right' => 'Right', 'far-right' => 'Far right', 'playful' => 'Playful',
        ],
    ];

    /** @var array<string, array{string, string}> */
    private const PALETTES = [
        'peach' => ['#FFEBCE', '#EB463C'], 'sky' => ['#BFE2FF', '#185CE9'],
        'aqua' => ['#C7F8F3', '#067C83'], 'lilac' => ['#D6C9FF', '#6846C8'],
        'rose' => ['#FFCBDD', '#CE3866'], 'apple' => ['#D3F2B1', '#41773E'],
        'coral' => ['#FFCAB6', '#B44014'], 'honey' => ['#FFE698', '#99560A'],
        'periwinkle' => ['#B8CAF7', '#323999'], 'apricot' => ['#FFC8A4', '#B6313D'],
        'mist' => ['#D9DBE7', '#495974'], 'ice' => ['#E6F3FA', '#006594'],
        'sea' => ['#B3E5ED', '#3066B4'], 'petal' => ['#FFDFEC', '#9A4284'],
        'paper' => ['#FFFEFA', '#F33E2E'], 'sand' => ['#EFE8D6', '#725142'],
        'glacier' => ['#DCEBFF', '#1559E9'], 'orchid' => ['#ECD5F3', '#874098'],
        'ember' => ['#F6A988', '#9B2A31'], 'lagoon' => ['#AADED0', '#00664F'],
        'slate' => ['#465873', '#C4DBFF'], 'midnight' => ['#243451', '#76B8FF'],
    ];

    /** @return array<string, array<string, string>> Option IDs and their English labels, grouped by field. */
    public static function options(): array
    {
        return self::OPTIONS;
    }

    /**
     * Returns a square SVG composed of trusted, local drawings. The seed is an opaque byte string.
     *
     * @param array<string, string> $choices Any subset of the option IDs. Omit a field to select it from the seed.
     * @throws InvalidArgumentException When a choice is absent from the catalog.
     */
    public static function svg(string $seed, array $choices = []): string
    {
        $selection = self::select($seed, $choices);
        [$background, $accent] = self::PALETTES[$selection['palette']];
        $face = self::artwork($selection['face']);
        $pattern = self::artwork('patterns/' . $selection['pattern']);
        $symbol = self::artwork('symbols/' . $selection['symbol']);
        // Held objects sit in front of the mask, with the classic scarf behind it.
        $accessory = $selection['scarf'];
        $held = isset(self::PROPS[$accessory]);
        $scarf = self::artwork('scarves/' . ($held ? 'classic' : $accessory));
        $pose = hash('sha256', "comet/avatar/" . self::VERSION . "/pose\0" . $seed, true);
        $tilt = self::TILTS[$choices['pose'] ?? ''] ?? array_values(self::TILTS)[ord($pose[0]) % count(self::TILTS)];
        $flip = ord($pose[1]) % 2 === 0 ? 1 : -1;
        $symbolPosition = ord($pose[2]) % 2 === 0 ? '105 125' : '531 125';
        $x = 384 + ord($pose[3]) % 41 - 20;
        $y = 363 + ord($pose[4]) % 43;
        $scarfOffset = $y - 334;
        $foreground = $held
            ? '<g transform="translate(0 ' . $scarfOffset . ')">' . self::artwork('props/' . $accessory) . '</g>'
            : '';

        return <<<SVG
        <svg xmlns="http://www.w3.org/2000/svg" width="768" height="768" viewBox="0 0 768 768"
             role="img" aria-label="Comet">
        <rect width="768" height="768" fill="$background"/>
        <g fill="$accent" color="$accent">
        <g opacity=".23">$pattern</g>
        <g transform="translate($symbolPosition)">$symbol</g>
        </g>
        <g stroke="#101D33" stroke-linecap="round" stroke-linejoin="round" stroke-width="15">
        <path fill="#101D33" d="M128 813Q175 519 384 517Q625 517 652 813Z"/>
        <g transform="translate(0 $scarfOffset)">$scarf</g>
        </g>
        <g stroke-linecap="round" stroke-linejoin="round"
           transform="translate($x $y) rotate($tilt) scale($flip 1) scale(1.38) translate(-260 -220)">$face</g>
        $foreground
        </svg>
        SVG;
    }

    /**
     * @param array<string, string> $choices
     * @return array{face: string, palette: string, pattern: string, symbol: string, scarf: string}
     */
    private static function select(string $seed, array $choices): array
    {
        foreach ($choices as $field => $id) {
            if (!isset(self::OPTIONS[$field][$id])) {
                throw new InvalidArgumentException('Unknown avatar choice.');
            }
        }

        return [
            'face' => $choices['face'] ?? self::pick('face', $seed),
            'palette' => $choices['palette'] ?? self::pick('palette', $seed),
            'pattern' => $choices['pattern'] ?? self::pick('pattern', $seed),
            'symbol' => $choices['symbol'] ?? self::pick('symbol', $seed),
            'scarf' => $choices['scarf'] ?? self::pick('scarf', $seed),
        ];
    }

    private static function pick(string $field, string $seed): string
    {
        $ids = array_keys(self::OPTIONS[$field]);
        $digest = hash('sha256', "comet/avatar/" . self::VERSION . "/$field\0" . $seed, true);
        $index = ord($digest[0]) * 256 + ord($digest[1]);

        return $ids[$index % count($ids)];
    }

    private static function artwork(string $path): string
    {
        $drawing = file_get_contents(__DIR__ . '/../assets/avatar/' . $path . '.svg');
        if ($drawing === false) {
            throw new RuntimeException('Avatar artwork is missing.');
        }

        $start = strpos($drawing, '>');
        $end = strrpos($drawing, '</svg>');
        if ($start === false || $end === false || $end <= $start) {
            throw new RuntimeException('Avatar artwork is invalid.');
        }

        return trim(substr($drawing, $start + 1, $end - $start - 1));
    }
}
