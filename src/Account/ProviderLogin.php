<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Account;

final readonly class ProviderLogin
{
    public function __construct(
        public string $key,
        public string $email,
        public bool $verified,
    ) {
    }
}
