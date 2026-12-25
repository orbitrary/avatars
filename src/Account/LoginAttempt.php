<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Account;

final readonly class LoginAttempt
{
    private const LIFETIME = 300;

    private function __construct(
        public string $state,
        public string $nonce,
        public string $verifier,
        private int $expires,
    ) {
    }

    public static function start(): self
    {
        return new self(
            bin2hex(random_bytes(32)),
            bin2hex(random_bytes(32)),
            bin2hex(random_bytes(32)),
            time() + self::LIFETIME,
        );
    }

    public function accepts(string $state): bool
    {
        return $this->expires > time() && hash_equals($this->state, $state);
    }

    public function challenge(): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $this->verifier, true)), '+/', '-_'), '=');
    }
}
