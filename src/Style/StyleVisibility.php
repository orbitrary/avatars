<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Style;

use InvalidArgumentException;

/** Hidden styles keep their public links. Disabled styles are available only in administration. */
final readonly class StyleVisibility
{
    /** @var array<string, string> */
    public array $modes;

    /** @var list<string> */
    public array $visible;

    public string $default;

    /** @param list<string> $names Published names, starting with Comet. */
    public function __construct(array $names, string $default, string $config)
    {
        $modes = array_fill_keys($names, 'visible');
        foreach (self::overrides($config) as $name => $mode) {
            if (isset($modes[$name])) {
                $modes[$name] = $mode;
            }
        }

        // A stale environment override or a deleted custom default must not break the root URL.
        if (!in_array('visible', $modes, true)) {
            $modes['comet'] = 'visible';
        }
        $this->modes = $modes;
        $this->visible = array_keys($modes, 'visible', true);
        $this->default = in_array($default, $this->visible, true) ? $default : $this->visible[0];
    }

    /** @return array<string,string> */
    public static function overrides(string $config): array
    {
        $rules = [];
        foreach (explode(',', $config) as $entry) {
            [$name, $mode] = array_pad(explode(':', trim($entry), 2), 2, '');
            if (in_array($mode, ['hidden', 'disabled'], true)) {
                $rules[$name] = $mode;
            }
        }

        return $rules;
    }

    /** @param array<array-key, mixed> $inputs */
    public function encode(array $inputs): string
    {
        $entries = [];
        foreach (array_replace($this->modes, $inputs) as $name => $mode) {
            if (!isset($this->modes[$name]) || !in_array($mode, ['visible', 'hidden', 'disabled'], true)) {
                throw new InvalidArgumentException('error.config');
            }
            if ($mode !== 'visible') {
                $entries[] = $name . ':' . $mode;
            }
        }
        if (count($entries) === count($this->modes)) {
            throw new InvalidArgumentException('error.default_style');
        }

        return implode(',', $entries);
    }

    public function published(?string $style): bool
    {
        return $style !== null && isset($this->modes[$style]) && $this->modes[$style] !== 'disabled';
    }

    /** @return list<string> Only the owner may continue editing a previously chosen hidden style. */
    public function choices(?string $personal): array
    {
        if ($personal !== null && ($this->modes[$personal] ?? '') === 'hidden') {
            return [...$this->visible, $personal];
        }

        return $this->visible;
    }
}
