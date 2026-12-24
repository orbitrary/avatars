<?php

declare(strict_types=1);

namespace Orbitrary\Comet\Account;

use InvalidArgumentException;
use Orbitrary\Comet\AvatarCatalog;

final class AvatarSelection
{
    /**
     * @param array<array-key, mixed> $values
     * @return array<string, string>
     */
    public static function fromForm(array $values): array
    {
        $options = AvatarCatalog::options();
        $selection = [];
        foreach ($options as $name => $labels) {
            $value = $values[$name] ?? '';
            if ($value === '') {
                continue;
            }
            if (!is_string($value) || !isset($labels[$value])) {
                throw new InvalidArgumentException('Choose an available option for each feature.');
            }
            $selection[$name] = $value;
        }

        return $selection;
    }

    /**
     * Keeps choices that still exist in the current catalog.
     *
     * @param array<array-key, mixed> $values
     * @return array<string, string>
     */
    public static function known(array $values): array
    {
        $selection = [];
        foreach (AvatarCatalog::options() as $name => $labels) {
            $value = $values[$name] ?? null;
            if (is_string($value) && isset($labels[$value])) {
                $selection[$name] = $value;
            }
        }

        return $selection;
    }
}
