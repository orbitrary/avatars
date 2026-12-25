<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Style;

use InvalidArgumentException;

/** Preserve the translation key and the offending relative path for the administrator. */
final class InvalidLayer extends InvalidArgumentException
{
    public function __construct(public readonly string $path, InvalidArgumentException $reason)
    {
        parent::__construct($reason->getMessage(), previous: $reason);
    }
}
