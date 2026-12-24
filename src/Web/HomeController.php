<?php

declare(strict_types=1);

namespace Orbitrary\Comet\Web;

use Orbitrary\Comet\Account\AccountSession;
use Orbitrary\Comet\Account\OidcProvider;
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
    ) {
    }

    #[Route('/', name: 'home', methods: ['GET'])]
    public function __invoke(Request $request): Response
    {
        [$avatar, $errors] = AvatarQuery::forPlayground($request->query->all());
        $imagePath = $this->urls->generate('avatar_png', ['seed' => $avatar->seed, 'size' => $avatar->size]);
        $session = $request->hasPreviousSession() ? $request->getSession() : null;
        $html = $this->twig->render('home.html.twig', [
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
}
