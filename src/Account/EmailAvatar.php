<?php

declare(strict_types=1);

namespace Orbitrary\Comet\Account;

use InvalidArgumentException;

final class EmailAvatar
{
    /**
     * Returns the public identifier for a verified email with ASCII syntax.
     * The caller must obtain the email from a trusted identity provider.
     */
    public static function hash(string $email): string
    {
        $email = strtolower(trim($email));
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('A valid email address is required.');
        }

        return hash('sha256', $email);
    }

    public static function isHash(string $emailHash): bool
    {
        return preg_match('/\A[0-9a-f]{64}\z/', $emailHash) === 1;
    }

    public static function seed(string $emailHash): string
    {
        return 'email-sha256:' . $emailHash;
    }
}
