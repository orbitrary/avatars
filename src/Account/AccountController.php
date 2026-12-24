<?php

declare(strict_types=1);

namespace Orbitrary\Comet\Account;

use InvalidArgumentException;
use Orbitrary\Comet\AvatarCatalog;
use Orbitrary\Comet\Web\PngRenderer;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final class AccountController extends AbstractController
{
    public function __construct(
        private readonly AvatarPreferences $preferences,
        private readonly AccountSession $account,
        private readonly CsrfTokenManagerInterface $tokens,
        private readonly PngRenderer $renderer,
        private readonly string $publicUrl,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/account', name: 'account_editor', methods: ['GET'])]
    public function editor(Request $request): Response
    {
        $emailHash = $this->account->emailHash($request);
        if ($emailHash === null) {
            return $this->redirectToRoute('account_login', status: 303)->setCache(['no_store' => true]);
        }

        $status = $request->query->get('status');

        return $this->page($emailHash, is_string($status) ? $status : '');
    }

    #[Route('/account', name: 'account_save', methods: ['POST'])]
    public function save(Request $request): Response
    {
        $emailHash = $this->authorized($request, 'account_save');
        if ($emailHash === null) {
            return $this->forbidden();
        }

        try {
            $choices = AvatarSelection::fromForm($request->request->all());
        } catch (InvalidArgumentException $exception) {
            return $this->page($emailHash, error: $exception->getMessage());
        }

        $this->preferences->save($emailHash, $choices);

        return $this->redirectToRoute('account_editor', ['status' => 'saved'], 303)->setCache(['no_store' => true]);
    }

    #[Route('/account/reset', name: 'account_reset', methods: ['POST'])]
    public function reset(Request $request): Response
    {
        $emailHash = $this->authorized($request, 'account_reset');
        if ($emailHash === null) {
            return $this->forbidden();
        }

        $this->preferences->reset($emailHash);

        return $this->redirectToRoute('account_editor', ['status' => 'reset'], 303)->setCache(['no_store' => true]);
    }

    #[Route('/logout', name: 'account_logout', methods: ['POST'])]
    public function logout(Request $request): Response
    {
        if ($this->authorized($request, 'account_logout') === null) {
            return $this->forbidden();
        }

        $request->getSession()->invalidate();

        return $this->redirectToRoute('home', status: 303)->setCache(['no_store' => true]);
    }

    #[Route('/account/preview', name: 'account_preview', methods: ['GET'])]
    public function preview(Request $request): Response
    {
        $emailHash = $this->account->emailHash($request);
        if ($emailHash === null) {
            return $this->forbidden();
        }

        try {
            $choices = AvatarSelection::fromForm($request->query->all());
        } catch (InvalidArgumentException) {
            return new Response($this->translator->trans('error.choice'), 400, ['Cache-Control' => 'no-store']);
        }

        $svg = AvatarCatalog::svg(EmailAvatar::seed($emailHash), $choices);

        return new Response($this->renderer->render($svg, 256), headers: [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'no-store',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function page(string $emailHash, string $status = '', ?string $error = null): Response
    {
        $imagePath = $this->generateUrl('avatar_png', ['email_hash' => $emailHash, 'size' => 256]);

        return $this->render('account.html.twig', [
            'emailHash' => $emailHash,
            'share_url' => rtrim($this->publicUrl, '/') . $imagePath,
            'options' => AvatarCatalog::options(),
            'choices' => $this->preferences->find($emailHash),
            'csrfSave' => $this->tokens->getToken('account_save')->getValue(),
            'csrfReset' => $this->tokens->getToken('account_reset')->getValue(),
            'csrfLogout' => $this->tokens->getToken('account_logout')->getValue(),
            'status' => in_array($status, ['saved', 'reset'], true) ? $status : '',
            'error' => $error,
        ], new Response(status: $error === null ? 200 : 422, headers: [
            'Cache-Control' => 'no-store',
            'Referrer-Policy' => 'no-referrer',
        ]));
    }

    private function authorized(Request $request, string $action): ?string
    {
        $emailHash = $this->account->emailHash($request);
        $token = $request->request->all()['_token'] ?? null;
        if ($emailHash === null || !is_string($token) || !$this->tokens->isTokenValid(new CsrfToken($action, $token))) {
            return null;
        }

        return $emailHash;
    }

    private function forbidden(): Response
    {
        return new Response($this->translator->trans('error.forbidden'), 403, [
            'Cache-Control' => 'no-store',
        ]);
    }
}
