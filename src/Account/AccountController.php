<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Account;

use InvalidArgumentException;
use Orbitrary\Analemma\Style\Styles;
use Orbitrary\Analemma\Web\AvatarQuery;
use Orbitrary\Analemma\Web\ImageRenderer;
use Orbitrary\Analemma\Web\ImageSource;
use Orbitrary\Analemma\Web\PublicUrls;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class AccountController extends AbstractController
{
    public function __construct(
        private readonly Portraits $portraits,
        private readonly AccountSession $account,
        private readonly Styles $styles,
        private readonly ImageRenderer $renderer,
        private readonly PublicUrls $urls,
    ) {
    }

    #[Route('/account', name: 'account_editor', methods: ['GET'])]
    public function editor(Request $request): Response
    {
        $user = $this->account->current();
        if (!$user) {
            return $this->redirectToRoute('account_login', status: 303);
        }

        return $this->page($user, $request);
    }

    #[Route('/account', name: 'account_save', methods: ['POST'])]
    public function save(Request $request): Response
    {
        $user = $this->account->requireUser();
        $this->account->check($request, 'account_save');
        if ($request->request->getString('action') === 'preview') {
            return $this->page($user, $request);
        }
        try {
            $selection = new AvatarSelection($this->styles, $user, $request->request->all(), true);
            $custom = $selection->style !== '' || $selection->choices !== [];
            $keep = !$custom && $selection->unavailable;
            $this->portraits->save(
                $user,
                $request->request->getString('seed'),
                $request->request->getString('alias'),
                $keep ? $user->choices : $selection->choices,
                $custom ? $selection->catalog : ($keep ? $user->style : null),
            );
        } catch (InvalidArgumentException $exception) {
            return $this->page($user, $request, $exception->getMessage());
        }

        return $this->redirectToRoute('account_editor', ['status' => 'saved'], 303);
    }

    #[Route('/account/reset', name: 'account_reset', methods: ['POST'])]
    public function reset(Request $request): Response
    {
        $user = $this->account->requireUser();
        $this->account->check($request, 'account_reset');
        $this->portraits->save($user, '', $user->alias ?? '', []);

        return $this->redirectToRoute('account_editor', ['status' => 'reset'], 303);
    }

    #[Route('/account/picture', name: 'account_picture', methods: ['POST'])]
    public function picture(Request $request): Response
    {
        $user = $this->account->requireUser();
        $this->account->check($request, 'account_picture');
        try {
            $remove = $request->request->getString('action') === 'remove';
            $source = $remove ? null : PictureUpload::read($request->files->get('picture'));
            $this->portraits->picture($user, $source);
        } catch (InvalidArgumentException $exception) {
            return $this->page($user, $request, $exception->getMessage());
        }
        $this->addFlash('success', $remove ? 'picture.removed' : 'picture.uploaded');

        return $this->redirectToRoute('account_editor', status: 303);
    }

    #[Route('/logout', name: 'account_logout', methods: ['POST'])]
    public function logout(Request $request): Response
    {
        $this->account->requireUser();
        $this->account->check($request, 'account_logout');
        $request->getSession()->invalidate();

        return $this->redirectToRoute('home', status: 303);
    }

    #[Route('/account/preview', name: 'account_preview', methods: ['GET'])]
    public function preview(Request $request): Response
    {
        $user = $this->account->requireUser();
        $format = $user->pictureFormat ?? 'png';
        $source = $this->portraits->uploaded($user);
        if (!$source) {
            try {
                $selection = new AvatarSelection($this->styles, $user, $request->query->all(), true);
                $seed = $user->generatedSeed(AvatarQuery::seed($request->query->getString('seed')));
                $source = new ImageSource('svg', $this->styles->draw($selection->catalog, $seed, $selection->choices));
            } catch (InvalidArgumentException) {
                return new Response(status: 400);
            }
        }

        return new Response($this->renderer->render($source, $format, AvatarQuery::DEFAULT_SIZE), headers: [
            'Content-Type' => ImageSource::TYPES[$format],
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ]);
    }

    #[Route('/account/options', name: 'account_options', methods: ['GET'])]
    public function options(Request $request): Response
    {
        $user = $this->account->requireUser();
        $style = $request->query->getString('style');
        $selection = new AvatarSelection($this->styles, $user, ['style' => $style]);
        if ($style !== $selection->style) {
            throw $this->createNotFoundException();
        }

        return $this->render('_appearance.html.twig', ['selection' => $selection]);
    }

    private function page(User $user, Request $request, ?string $error = null): Response
    {
        $values = $request->isMethod('POST') ? $request->request->all() : ['style' => $request->query->get('style')];
        $selection = new AvatarSelection($this->styles, $user, $values);
        $format = $user->pictureFormat ?? 'png';
        $shareUrl = $this->urls->image([
            'format' => $format,
            'seed' => $user->alias ?? $user->email,
        ]);

        return $this->render('account.html.twig', [
            'user' => $user,
            'style' => $selection->style,
            'selection' => $selection,
            'share_url' => $shareUrl,
            'status' => $request->query->getString('status'),
            'error' => $error,
        ], new Response(status: $error ? 422 : 200));
    }
}
