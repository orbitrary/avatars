<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Style;

use InvalidArgumentException;

/** A hybrid pack is identified by its files. Renaming or cloning it preserves its controls and seed mapping. */
final readonly class OrbitCatalog
{
    public const FORMATS = [
        'backgrounds' => 'svg', 'bodies' => 'png', 'faces' => 'png', 'props' => 'png',
        'primary' => 'png', 'secondary' => 'png', 'frames' => 'svg', 'visors' => 'svg', 'specials' => 'svg',
    ];
    public const EXTRA = ['primary' => 1, 'secondary' => 1, 'frames' => 1, 'visors' => 1, 'specials' => 0];

    /** @var array<string,list<string>> */
    public array $options;
    /** @var array<string,OrbitFrame> */
    private array $frames;

    /** @param array<string,string> $files */
    public function __construct(array $files)
    {
        $groups = array_fill_keys(array_keys(self::FORMATS), []);
        foreach ($files as $path => $layer) {
            $group = dirname($path);
            $format = pathinfo($path, PATHINFO_EXTENSION);
            if (
                (self::FORMATS[$group] ?? null) !== $format
                || ($format === 'svg' && str_contains($layer, 'data-pose='))
                || in_array($path, ['visors/bare.svg', 'props/none.png', 'specials/none.svg'], true)
            ) {
                throw new InvalidLayer($path, new InvalidArgumentException('error.orbit'));
            }
            $groups[$group][] = basename($path, '.' . $format);
        }
        foreach (['frames', 'primary', 'secondary'] as $group) {
            if ($groups[$group] !== $groups['bodies']) {
                throw new InvalidArgumentException('error.suit');
            }
        }
        if (!isset($files['visors/clear.svg'])) {
            throw new InvalidArgumentException('error.orbit');
        }

        // Sort by name without the extension so each base suit precedes its variants.
        sort($groups['bodies'], SORT_STRING);
        $frames = [];
        foreach ($groups['bodies'] as $body) {
            $path = "frames/$body.svg";
            try {
                $frames[$body] = new OrbitFrame($files[$path]);
            } catch (InvalidArgumentException $exception) {
                throw new InvalidLayer($path, $exception);
            }
        }
        $this->frames = $frames;
        $this->options = [
            'face' => $groups['faces'],
            'body' => $groups['bodies'],
            'visor' => ['clear', 'bare', ...array_diff($groups['visors'], ['clear'])],
            'prop' => ['none', ...$groups['props']],
            'special' => ['none', ...$groups['specials']],
            'background' => $groups['backgrounds'],
            'pose' => ['look-right', 'look-left'],
            'color1' => array_keys(StylePack::COLORS),
            'color2' => array_keys(StylePack::COLORS),
        ];
    }

    /**
     * @param array<string,string> $files
     * @param array<string,string> $choices
     */
    public function draw(array $files, string $seed, array $choices): string
    {
        $hash = hash('sha256', "orbit\0" . $seed, true);
        $selection = [];
        $index = 0;
        foreach ($this->options as $field => $ids) {
            $roll = ord($hash[$index++]);
            $pin = $choices[$field] ?? '';
            $selection[$field] = in_array($pin, $ids, true) ? $pin : match ($field) {
                // Favor clear glass, with about one reflection per five portraits.
                'visor' => match (true) {
                    ord($hash[9]) < 140 => 'clear',
                    ord($hash[9]) < 205 || count($ids) === 2 => 'bare',
                    default => $ids[2 + $roll % (count($ids) - 2)],
                },
                'prop' => ord($hash[10]) < 140 ? 'none' : $ids[1 + $roll % (count($ids) - 1)],
                'special' => ord($hash[11]) < 192 || count($ids) === 1 ? 'none' : $ids[1 + $roll % (count($ids) - 1)],
                default => $ids[$roll % count($ids)],
            };
        }

        return (new OrbitRenderer($files, $selection))->render($this->frames[$selection['body']]);
    }
}
