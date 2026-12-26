<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Account;

use InvalidArgumentException;
use Orbitrary\Analemma\Configuration\Settings;
use SensitiveParameter;

final readonly class Passwords
{
    public function __construct(private Settings $settings)
    {
    }

    public function isBootstrap(#[SensitiveParameter] string $password): bool
    {
        return $password !== '' && hash_equals($this->settings->get('APP_SECRET'), $password);
    }

    public function hash(#[SensitiveParameter] string $password, #[SensitiveParameter] string $repeat): string
    {
        if (
            mb_strlen($password, 'UTF-8') < 10 || strlen($password) > 72 || str_contains($password, "\0")
            || $this->isBootstrap($password)
        ) {
            throw new InvalidArgumentException('error.password');
        }
        if ($password !== $repeat) {
            throw new InvalidArgumentException('error.repeat');
        }

        return password_hash($password, PASSWORD_DEFAULT);
    }
}
