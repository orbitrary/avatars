<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Account;

use InvalidArgumentException;
use Orbitrary\Analemma\Style\Styles;

/** Resolve the same style and layer IDs for editing, previewing and saving. */
final readonly class AvatarSelection
{
    /** @var list<string> */
    public array $styles;
    public string $default;
    public string $style;
    public string $catalog;
    public bool $unavailable;
    /** @var array<string, list<string>> */
    public array $options;
    /** @var array<string, string> */
    public array $choices;

    /**
     * @param array<array-key, mixed> $values
     * @param bool $submitted Reject unknown inputs on save and preview. Ignore removed layers when opening the editor.
     */
    public function __construct(Styles $styles, User $user, array $values, bool $submitted = false)
    {
        $policy = $styles->visibility();
        $this->styles = $policy->choices($user->style);
        $this->default = $policy->default;
        $this->unavailable = $user->style !== null && !$policy->published($user->style);
        $style = $values['style'] ?? ($this->unavailable ? '' : ($user->style ?? ''));
        if ($style !== '' && !in_array($style, $this->styles, true)) {
            if ($submitted) {
                throw new InvalidArgumentException('error.style_missing');
            }
            $style = '';
        }
        $this->style = $style;
        $this->catalog = $style ?: $this->default;
        $this->options = $styles->options($this->catalog);

        $matches = ($values['catalog'] ?? $this->catalog) === $this->catalog;
        if ($submitted && !$matches) {
            throw new InvalidArgumentException('error.style_changed');
        }
        if (!$submitted && (!$matches || !isset($values['catalog']))) {
            $values = $style === $user->style ? $user->choices : [];
        }
        $this->choices = $this->filter($values, $submitted);
    }

    /**
     * @param array<array-key, mixed> $values
     * @return array<string,string>
     */
    private function filter(array $values, bool $strict): array
    {
        $choices = [];
        foreach ($this->options as $name => $ids) {
            $id = $values[$name] ?? '';
            if ($id === '') {
                continue;
            }
            if (in_array($id, $ids, true)) {
                $choices[$name] = $id;
            } elseif ($strict) {
                throw new InvalidArgumentException('error.choice');
            }
        }

        return $choices;
    }
}
