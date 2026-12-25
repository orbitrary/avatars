<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Account;

use InvalidArgumentException;
use Orbitrary\Analemma\Configuration\Settings;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class LocalController extends AbstractController
{
    public function __construct(
        private readonly Accounts $accounts,
        private readonly AccountSession $session,
        private readonly Passwords $passwords,
        private readonly Confirmations $confirmations,
        private readonly Settings $settings,
        private readonly Attempts $attempts,
        private readonly OidcProvider $provider,
    ) {
    }

    #[Route('/login', name: 'account_login', methods: ['GET', 'POST'])]
    public function login(Request $request): Response
    {
        if ($this->session->current()) {
            return $this->redirectToRoute('account_editor', status: 303);
        }

        if ($request->isMethod('POST')) {
            $this->session->check($request, 'login');
            try {
                $this->attempts->limit('login/' . $request->getClientIp(), 30);
                $email = EmailAvatar::normalize($request->request->getString('email'));
                $password = $request->request->getString('password');
                if (!$this->accounts->hasAdmin() && $this->passwords->isBootstrap($password)) {
                    $this->session->startSetup($request, $email);

                    return $this->redirectToRoute('admin_setup', status: 303);
                }

                $user = $this->accounts->email($email);
                if (!$user || !$this->accounts->accepts($user, $password)) {
                    throw new InvalidArgumentException('error.credentials');
                }
                $this->session->signIn($request, $user);

                return $this->redirectToRoute($user->admin ? 'admin' : 'account_editor', status: 303);
            } catch (InvalidArgumentException $exception) {
                return $this->form('login', $exception->getMessage());
            }
        }

        return $this->form('login');
    }

    #[Route('/admin/setup', name: 'admin_setup', methods: ['GET', 'POST'])]
    public function setup(Request $request): Response
    {
        $email = $this->session->setupEmail($request);
        if ($request->isMethod('POST')) {
            $this->session->check($request, 'setup');
            try {
                $preference = $request->attributes->getString('_language_preference');
                $user = $this->accounts->bootstrap($email, $preference, $this->newPassword($request));
                $this->session->signIn($request, $user);

                return $this->redirectToRoute('admin', status: 303);
            } catch (InvalidArgumentException $exception) {
                return $this->form('setup', $exception->getMessage(), $email);
            }
        }

        return $this->form('setup', email: $email);
    }

    #[Route('/register', name: 'register', methods: ['GET', 'POST'])]
    public function register(Request $request): Response
    {
        if ($this->settings->get('ANALEMMA_REGISTRATION') !== '1') {
            throw $this->createNotFoundException();
        }
        if ($this->session->current()) {
            return $this->redirectToRoute('account_editor', status: 303);
        }

        if ($request->isMethod('POST')) {
            $this->session->check($request, 'register');
            try {
                $this->attempts->limit('register/' . $request->getClientIp(), 15);
                $user = $this->registerAccount($request);
                if (!$user) {
                    return $this->form('sent');
                }
                $this->session->signIn($request, $user);

                return $this->redirectToRoute('account_editor', status: 303);
            } catch (InvalidArgumentException $exception) {
                return $this->form('register', $exception->getMessage());
            }
        }

        return $this->form('register');
    }

    /** A signed-out visitor must prove mailbox access before adding a password to an SSO account. */
    private function registerAccount(Request $request): ?User
    {
        $email = EmailAvatar::normalize($request->request->getString('email'));
        $locale = $request->request->getString('language');
        if ($locale !== '' && !in_array($locale, (array) $this->getParameter('kernel.enabled_locales'), true)) {
            throw new InvalidArgumentException('error.language');
        }
        $user = $this->accounts->email($email);
        $confirm = $this->confirmations->enabled();
        if ($user && (!$confirm || !$user->verified || $user->hasPassword || !$user->providerId || $user->admin)) {
            throw new InvalidArgumentException('error.email_taken');
        }

        $hash = $this->newPassword($request);
        if ($confirm) {
            $this->confirmations->send('register', $email, $locale, $user, $hash);

            return null;
        }

        return $this->accounts->create($email, $locale, $hash, false);
    }

    #[Route('/confirm', name: 'confirm_email', methods: ['GET', 'POST'])]
    public function confirm(Request $request): Response
    {
        $token = $request->query->getString('token');
        try {
            $pending = $this->confirmations->pending($token);
            if ($pending['purpose'] === 'register' && $this->settings->get('ANALEMMA_REGISTRATION') !== '1') {
                throw new InvalidArgumentException('error.expired');
            }
            if ($request->isMethod('POST')) {
                $this->session->check($request, 'confirm');
                $this->attempts->limit('confirm/' . $request->getClientIp(), 30);
                $this->confirmations->confirm($token, $request->request->getString('password'));
                $request->getSession()->invalidate();
                $this->addFlash('success', 'auth.confirmed');

                return $this->redirectToRoute('account_login', status: 303);
            }

            return $this->render('auth.html.twig', [
                'mode' => 'confirm',
                'purpose' => $pending['purpose'],
                'email' => $pending['email'],
                'error' => null,
            ]);
        } catch (InvalidArgumentException $exception) {
            return $this->form('invalid', $exception->getMessage());
        }
    }

    private function newPassword(Request $request): string
    {
        return $this->passwords->hash($request->request->getString('password'), $request->request->getString('repeat'));
    }

    private function form(string $mode, ?string $error = null, ?string $email = null): Response
    {
        return $this->render('auth.html.twig', [
            'mode' => $mode,
            'error' => $error,
            'email' => $email,
            'register' => $this->settings->get('ANALEMMA_REGISTRATION') === '1',
            'sso_enabled' => $this->provider->enabled(),
            'setup' => !$this->accounts->hasAdmin(),
            'confirmation' => $this->confirmations->enabled(),
        ], new Response(status: $error ? 422 : 200));
    }
}
