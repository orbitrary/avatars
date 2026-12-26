<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Web;

use InvalidArgumentException;
use Orbitrary\Analemma\Account\Portraits;
use Orbitrary\Analemma\Style\Styles;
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
        private Portraits $portraits,
        private Styles $styles,
        private ImageRenderer $renderer,
        private CacheInterface $imageCache,
        private TranslatorInterface $translator,
    ) {
    }

    #[Route(
        '/{style}/avatar.{format}',
        name: 'analemma_image',
        requirements: ['style' => Styles::NAME, 'format' => 'svg|png|jpg'],
        methods: ['GET', 'HEAD'],
        stateless: true,
    )]
    #[Route(
        '/avatar.{format}',
        name: 'analemma_default',
        defaults: ['style' => null],
        requirements: ['format' => 'svg|png|jpg'],
        methods: ['GET', 'HEAD'],
        stateless: true,
    )]
    public function __invoke(Request $request, ?string $style, string $format): Response
    {
        try {
            $image = AvatarQuery::forImage($request->query->all());
            $source = $this->source($style, $image);
        } catch (InvalidArgumentException $exception) {
            $reason = $exception->getMessage();

            $status = $reason === 'error.style_missing' ? 404 : 400;

            return new Response($this->translator->trans($reason) . "\n", $status, [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Cache-Control' => 'no-store',
            ]);
        }

        $response = new Response('', 200, [
            'Content-Type' => ImageSource::TYPES[$format],
            'Access-Control-Allow-Origin' => '*',
            'Cross-Origin-Resource-Policy' => 'cross-origin',
        ]);
        $render = fn (): string => $this->renderer->render($source, $format, $image->size);
        if ($image->random) {
            $response->headers->set('Cache-Control', 'no-store');

            return $request->isMethod('HEAD') ? $response : $response->setContent($render());
        }

        // Any string may become an account alias between requests. Revalidate against the current content.
        $key = $source->key($format, $image->size);
        $response->setPublic()->setMaxAge(0)->setEtag($key, weak: true);
        $response->headers->addCacheControlDirective('must-revalidate');
        if (!$response->isNotModified($request) && !$request->isMethod('HEAD')) {
            $response->setContent($this->imageCache->get($key, $render));
        }

        return $response;
    }

    private function source(?string $style, AvatarQuery $image): ImageSource
    {
        $policy = $this->styles->visibility();
        if ($style !== null && !$policy->published($style)) {
            throw new InvalidArgumentException('error.style_missing');
        }
        $user = $this->portraits->resolve($image);
        if ($user !== null && ($upload = $this->portraits->uploaded($user)) !== null) {
            return $upload;
        }
        $style ??= $user?->style !== null && $policy->published($user->style) ? $user->style : $policy->default;
        $choices = $style === $user?->style ? $user->choices : [];
        $seed = $user?->generatedSeed($user->seed) ?? $image->seed;

        return new ImageSource('svg', $this->styles->draw($style, $seed, $choices));
    }
}
