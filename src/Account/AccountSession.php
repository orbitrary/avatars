<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Account;

use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final readonly class AccountSession
{
    private const AUTHORIZED = 'analemma.account';
    private const ATTEMPT = 'analemma.login';
    private const SETUP = 'analemma.setup';

    public function __construct(
        private Accounts $accounts,
        private CsrfTokenManagerInterface $tokens,
        private RequestStack $requests,
    ) {
    }

    /** The account revision invalidates other sessions after credential changes. */
    public function current(): ?User
    {
        $request = $this->requests->getCurrentRequest();
        if (!$request || !$request->hasPreviousSession()) {
            return null;
        }
        $session = $request->getSession();
        $record = $session->get(self::AUTHORIZED);
        if (!is_array($record) || !is_int($record['id'] ?? null)) {
            return null;
        }

        $user = $this->accounts->find($record['id']);
        if (!$user || ($record['expires'] ?? 0) <= time() || $user->revision !== ($record['revision'] ?? null)) {
            $session->remove(self::AUTHORIZED);

            return null;
        }

        return $user;
    }

    public function requireUser(bool $admin = false): User
    {
        $user = $this->current();
        if (!$user || ($admin && !$user->admin)) {
            throw new AccessDeniedHttpException();
        }

        return $user;
    }

    public function check(Request $request, string $action): void
    {
        $token = $request->request->all()['_token'] ?? null;
        if (!is_string($token) || !$this->tokens->isTokenValid(new CsrfToken($action, $token))) {
            throw new AccessDeniedHttpException();
        }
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

    public function startSetup(Request $request, string $email): void
    {
        $this->renew($request);
        $request->getSession()->set(self::SETUP, ['email' => $email, 'expires' => time() + 600]);
    }

    public function setupEmail(Request $request): string
    {
        $record = $request->getSession()->get(self::SETUP);
        if (!is_array($record) || $record['expires'] <= time() || $this->accounts->hasAdmin()) {
            throw new AccessDeniedHttpException();
        }

        return $record['email'];
    }

    public function signIn(Request $request, User $user): void
    {
        $this->renew($request);
        $request->getSession()->set(self::AUTHORIZED, [
            'id' => $user->id,
            'revision' => $user->revision,
            'expires' => time() + 3600,
        ]);
    }

    private function renew(Request $request): void
    {
        if (!$request->getSession()->invalidate()) {
            throw new RuntimeException('Cannot regenerate the Analemma account session.');
        }
    }
}
