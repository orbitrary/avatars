<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Account;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class LoginController extends AbstractController
{
    public function __construct(
        private readonly OidcProvider $provider,
        private readonly AccountSession $account,
        private readonly Confirmations $confirmations,
        private readonly IdentityLinker $linker,
    ) {
    }

    #[Route('/login/sso', name: 'account_sso', methods: ['GET'])]
    public function login(Request $request): Response
    {
        if (!$this->provider->enabled()) {
            return $this->unavailable();
        }
        if ($this->account->current() !== null) {
            return $this->toEditor();
        }

        $attempt = LoginAttempt::start();
        try {
            $url = $this->provider->authorizationUrl($attempt);
        } catch (OidcException) {
            return $this->error('error.login_unavailable', 502);
        }

        $this->account->startAttempt($request, $attempt);

        return new RedirectResponse($url, 302, ['Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer']);
    }

    #[Route('/login/callback', name: 'account_callback', methods: ['GET'])]
    public function callback(Request $request): Response
    {
        if (!$this->provider->enabled()) {
            return $this->unavailable();
        }

        $attempt = $this->account->takeAttempt($request);
        $parameters = $request->query->all();
        $state = $parameters['state'] ?? null;
        if ($attempt === null || !is_string($state) || !$attempt->accepts($state)) {
            return $this->error('error.login_expired', 400);
        }

        return $this->finish($request, $attempt, $parameters);
    }

    /** @param array<array-key, mixed> $parameters */
    private function finish(Request $request, LoginAttempt $attempt, array $parameters): Response
    {
        if (isset($parameters['error'])) {
            return $this->error('error.login_cancelled', 400);
        }

        $code = $parameters['code'] ?? null;
        $issuer = $parameters['iss'] ?? null;
        if (!is_string($code) || $code === '' || strlen($code) > 4096 || ($issuer !== null && !is_string($issuer))) {
            return $this->error('error.login_invalid', 400);
        }

        try {
            $login = $this->provider->authenticate($code, $attempt, $issuer, $this->confirmations->enabled());
            $user = $this->linker->signIn($login, $request->attributes->getString('_language_preference'));
        } catch (OidcException) {
            return $this->error('error.login_failed', 401);
        } catch (\InvalidArgumentException $exception) {
            return $this->error($exception->getMessage(), 422);
        }

        if (!$user) {
            return $this->render('auth.html.twig', ['mode' => 'sent', 'error' => null]);
        }
        $this->account->signIn($request, $user);

        return $this->toEditor();
    }

    private function toEditor(): Response
    {
        return $this->redirectToRoute('account_editor', status: 303)
            ->setPrivate()
            ->setCache(['no_store' => true]);
    }

    private function unavailable(): Response
    {
        return $this->error('error.login_disabled', 503);
    }

    private function error(string $message, int $status): Response
    {
        return $this->render('account_login_error.html.twig', [
            'message' => $message,
            'sso_enabled' => $this->provider->enabled(),
        ], new Response(status: $status, headers: [
            'Cache-Control' => 'no-store',
            'Referrer-Policy' => 'no-referrer',
        ]));
    }
}
