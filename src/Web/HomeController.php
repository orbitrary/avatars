<?php

declare(strict_types=1);

namespace Orbitrary\Comet\Web;

use Orbitrary\Comet\Account\AccountSession;
use Orbitrary\Comet\Account\OidcProvider;
use Orbitrary\Comet\Update\UpdateFeed;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

#[AsController]
final readonly class HomeController
{
    public function __construct(
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private OidcProvider $oidc,
        private AccountSession $account,
        private string $publicUrl,
        private UpdateFeed $updates,
    ) {
    }

    #[Route('/', name: 'home', methods: ['GET', 'POST'])]
    public function __invoke(Request $request): Response
    {
        $manual = $request->isMethod('POST') && ($request->request->all()['check'] ?? null) === 'updates';
        $query = $request->query->all();
        if (($query['surprise'] ?? null) === '1') {
            return $this->randomAvatar($query['size'] ?? null);
        }

        [$avatar, $errors] = AvatarQuery::forPlayground($query);
        $imagePath = $this->urls->generate('avatar_png', ['seed' => $avatar->seed, 'size' => $avatar->size]);
        $session = $request->hasPreviousSession() ? $request->getSession() : null;
        $html = $this->twig->render('home.html.twig', [
            'updates' => $this->updates->enabled() ? $this->updates->check($manual) : null,
            'manual_check' => $manual,
            'seed' => $avatar->seed,
            'size' => $avatar->size,
            'image_url' => $imagePath,
            'embed_url' => rtrim($this->publicUrl, '/') . $imagePath,
            'errors' => $errors,
            'sso_enabled' => $this->oidc->enabled(),
            'signed_in' => $this->account->emailHash($request) !== null,
            'flashes' => $session instanceof FlashBagAwareSessionInterface ? $session->getFlashBag()->all() : [],
        ]);

        return new Response($html, $errors ? Response::HTTP_BAD_REQUEST : Response::HTTP_OK, [
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function randomAvatar(mixed $size): RedirectResponse
    {
        [$avatar] = AvatarQuery::forPlayground(['size' => $size]);

        return new RedirectResponse($this->urls->generate('home', [
            'seed' => 'comet-' . bin2hex(random_bytes(8)),
            'size' => $avatar->size,
        ]), headers: ['Cache-Control' => 'private, no-store']);
    }
}
