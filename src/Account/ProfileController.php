<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Account;

use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ProfileController extends AbstractController
{
    public function __construct(
        private readonly AccountSession $session,
        private readonly Accounts $accounts,
        private readonly Passwords $passwords,
        private readonly Confirmations $confirmations,
        private readonly Attempts $attempts,
    ) {
    }

    #[Route('/profile', name: 'profile', methods: ['GET', 'POST'])]
    public function profile(Request $request): Response
    {
        $user = $this->session->current();
        if (!$user) {
            return $this->redirectToRoute('account_login', status: 303);
        }
        $error = null;
        if ($request->isMethod('POST')) {
            $this->session->check($request, 'profile');
            try {
                $message = match ($request->request->getString('action')) {
                    'language' => $this->language($request, $user),
                    'email' => $this->email($request, $user),
                    'password' => $this->password($request, $user),
                    default => throw new InvalidArgumentException('error.forbidden'),
                };
                $this->addFlash('success', $message);

                return $this->redirectToRoute('profile', status: 303);
            } catch (InvalidArgumentException $exception) {
                $error = $exception->getMessage();
            }
        }

        return $this->render('profile.html.twig', [
            'user' => $user,
            'error' => $error,
            'confirmation' => $this->confirmations->enabled(),
        ], new Response(status: $error ? 422 : 200));
    }

    private function language(Request $request, User $user): string
    {
        $language = $request->request->getString('language');
        if ($language !== '' && !in_array($language, (array) $this->getParameter('kernel.enabled_locales'), true)) {
            throw new InvalidArgumentException('error.language');
        }
        $this->accounts->language($user, $language);
        $request->getSession()->remove('analemma.language');

        return 'profile.saved';
    }

    private function email(Request $request, User $user): string
    {
        if ($user->providerId !== null) {
            throw new InvalidArgumentException('error.sso_email');
        }
        $this->verify($request, $user);
        $address = EmailAvatar::normalize($request->request->getString('email'));
        if ($this->accounts->email($address)) {
            throw new InvalidArgumentException('error.email_taken');
        }

        if ($this->confirmations->enabled()) {
            $this->confirmations->send('change', $address, $user->language ?: $request->getLocale(), $user);

            return 'auth.sent_hint';
        }
        $this->session->signIn($request, $this->accounts->changeEmail($user, $address, false));

        return 'profile.saved';
    }

    private function password(Request $request, User $user): string
    {
        if ($user->hasPassword) {
            $this->verify($request, $user);
        }
        $hash = $this->passwords->hash(
            $request->request->getString('password'),
            $request->request->getString('repeat'),
        );
        $this->session->signIn($request, $this->accounts->password($user, $hash));

        return 'profile.password_saved';
    }

    private function verify(Request $request, User $user): void
    {
        $this->attempts->limit('verify/' . $user->id, 15);
        if (!$this->accounts->accepts($user, $request->request->getString('current'))) {
            throw new InvalidArgumentException('error.credentials');
        }
    }
}
