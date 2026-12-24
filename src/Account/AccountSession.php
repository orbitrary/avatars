<?php

declare(strict_types=1);

namespace Orbitrary\Comet\Account;

use RuntimeException;
use Symfony\Component\HttpFoundation\Request;

final class AccountSession
{
    private const AUTHORIZED = 'avatar.account';
    private const ATTEMPT = 'avatar.login';
    private const LIFETIME = 3600;

    public function emailHash(Request $request): ?string
    {
        if (!$request->hasPreviousSession()) {
            return null;
        }

        $account = $request->getSession()->get(self::AUTHORIZED);
        if (!is_array($account) || !is_string($account['hash'] ?? null) || !is_int($account['expires'] ?? null)) {
            return null;
        }

        if ($account['expires'] <= time()) {
            $request->getSession()->remove(self::AUTHORIZED);

            return null;
        }

        return $account['hash'];
    }

    public function startAttempt(Request $request, LoginAttempt $attempt): void
    {
        $request->getSession()->set(self::ATTEMPT, $attempt);
    }

    public function takeAttempt(Request $request): ?LoginAttempt
    {
        if (!$request->hasPreviousSession()) {
            return null;
        }

        $attempt = $request->getSession()->remove(self::ATTEMPT);

        return $attempt instanceof LoginAttempt ? $attempt : null;
    }

    public function signIn(Request $request, string $emailHash): void
    {
        $session = $request->getSession();
        if (!$session->invalidate()) {
            throw new RuntimeException('Cannot regenerate the avatar account session.');
        }

        $session->set(self::AUTHORIZED, ['hash' => $emailHash, 'expires' => time() + self::LIFETIME]);
    }
}
