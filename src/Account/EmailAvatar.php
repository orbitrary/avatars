<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Account;

use InvalidArgumentException;

final class EmailAvatar
{
    public static function hash(string $email): string
    {
        return hash('sha256', self::normalize($email));
    }

    /** Public picture identifier used by Authentik's %(mail_hash)s, never a proof of identity. */
    public static function authentikHash(string $email): string
    {
        return hash('md5', self::normalize($email));
    }

    /** @return array{string,string,string} Address and both public lookup keys, always updated together. */
    public static function identifiers(string $email): array
    {
        return [self::normalize($email), self::hash($email), self::authentikHash($email)];
    }

    public static function normalize(string $email): string
    {
        $email = strtolower(trim($email));
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('error.email');
        }

        return $email;
    }

    public static function isHash(string $emailHash): bool
    {
        return preg_match('/\A(?:[0-9a-f]{32}){1,2}\z/', $emailHash) === 1;
    }

    public static function seed(string $emailHash): string
    {
        return (strlen($emailHash) === 32 ? 'email-md5:' : 'email-sha256:') . $emailHash;
    }
}
