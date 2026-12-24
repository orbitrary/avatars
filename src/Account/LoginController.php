<?php

declare(strict_types=1);

namespace Orbitrary\Comet\Account;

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
    ) {
    }

    #[Route('/login', name: 'account_login', methods: ['GET'])]
    public function login(Request $request): Response
    {
        if (!$this->provider->enabled()) {
            return $this->unavailable();
        }
        if ($this->account->emailHash($request) !== null) {
            return $this->toEditor();
        }

        $attempt = LoginAttempt::start();
        try {
            $url = $this->provider->authorizationUrl($attempt);
        } catch (OidcException) {
            return $this->error('Sign-in is temporarily unavailable. Please try again later.', 502);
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
            return $this->error('The sign-in request expired or is invalid. Please try again.', 400);
        }

        return $this->finish($request, $attempt, $parameters);
    }

    /** @param array<array-key, mixed> $parameters */
    private function finish(Request $request, LoginAttempt $attempt, array $parameters): Response
    {
        if (isset($parameters['error'])) {
            return $this->error('Sign-in was cancelled or declined. You can try again.', 400);
        }

        $code = $parameters['code'] ?? null;
        $issuer = $parameters['iss'] ?? null;
        if (!is_string($code) || $code === '' || strlen($code) > 4096 || ($issuer !== null && !is_string($issuer))) {
            return $this->error('The provider did not return valid sign-in details. Please try again.', 400);
        }

        try {
            $hash = $this->provider->authenticatedEmailHash($code, $attempt, $issuer);
        } catch (OidcException) {
            return $this->error('Sign-in could not be completed. Check your account settings and try again.', 401);
        }

        $this->account->signIn($request, $hash);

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
        return $this->error('Account sign-in is currently unavailable.', 503);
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
