<?php

declare(strict_types=1);

namespace Orbitrary\Comet\Web;

use InvalidArgumentException;
use Orbitrary\Comet\Account\AvatarPreferences;
use Orbitrary\Comet\AvatarCatalog;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsController]
final readonly class AvatarController
{
    public function __construct(
        private AvatarPreferences $preferences,
        private PngRenderer $renderer,
        private CacheInterface $pngCache,
        private TranslatorInterface $translator,
    ) {
    }

    #[Route('/avatar.png', name: 'avatar_png', methods: ['GET', 'HEAD'], stateless: true)]
    public function __invoke(Request $request): Response
    {
        try {
            $image = AvatarQuery::forImage($request->query->all());
        } catch (InvalidArgumentException $exception) {
            return new Response($this->translator->trans($exception->getMessage()) . "\n", Response::HTTP_BAD_REQUEST, [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Cache-Control' => 'no-store',
            ]);
        }

        $choices = $image->emailHash === null ? [] : $this->preferences->find($image->emailHash);
        $svg = AvatarCatalog::svg($image->seed, $choices);
        $key = hash('sha256', "resvg-v1\0" . $image->size . "\0" . $svg);
        $response = new Response('', Response::HTTP_OK, [
            'Content-Type' => 'image/png',
            'Access-Control-Allow-Origin' => '*',
            'Cross-Origin-Resource-Policy' => 'cross-origin',
        ]);
        $response->setPublic()->setMaxAge($image->emailHash === null ? 86400 : 60);
        $response->headers->addCacheControlDirective('must-revalidate');
        $response->setEtag($key, weak: true);

        if (!$response->isNotModified($request) && !$request->isMethod('HEAD')) {
            $png = $this->pngCache->get($key, fn (): string => $this->renderer->render($svg, $image->size));
            $response->setContent($png);
        }

        return $response;
    }
}
