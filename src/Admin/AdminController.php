<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Admin;

use InvalidArgumentException;
use Orbitrary\Analemma\Account\AccountSession;
use Orbitrary\Analemma\Configuration\SettingsForm;
use Orbitrary\Analemma\Style\InvalidLayer;
use Orbitrary\Analemma\Style\StyleArchive;
use Orbitrary\Analemma\Style\StylePack;
use Orbitrary\Analemma\Style\Styles;
use Orbitrary\Analemma\Web\PublicUrls;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin')]
final class AdminController extends AbstractController
{
    public function __construct(
        private readonly AccountSession $session,
        private readonly SettingsForm $settings,
        private readonly Styles $styles,
        private readonly PublicUrls $urls,
    ) {
    }

    #[Route('', name: 'admin', methods: ['GET'])]
    public function index(): Response
    {
        if (!$this->session->current()) {
            return $this->redirectToRoute('account_login', status: 303);
        }

        return $this->page();
    }

    #[Route('/settings', name: 'admin_settings', methods: ['POST'])]
    public function settings(Request $request): Response
    {
        $this->authorize($request, 'settings');
        try {
            $this->settings->save($request->request->all());
        } catch (InvalidArgumentException $exception) {
            return $this->page($exception);
        }

        $this->addFlash('success', 'admin.saved');

        $section = $request->request->has('display') ? 'styles' : 'settings';

        return $this->redirectToRoute('admin', ['_fragment' => $section], 303);
    }

    #[Route('/styles', name: 'admin_styles', methods: ['POST'])]
    public function style(Request $request): Response
    {
        $this->authorize($request, 'styles');
        try {
            $previous = $request->request->getString('previous');
            if ($request->request->getString('action') === 'delete') {
                if (!$request->request->has('confirm')) {
                    throw new InvalidArgumentException('error.forbidden');
                }
                $this->styles->delete($previous);
                $this->addFlash('success', 'admin.deleted');
            } else {
                $name = $request->request->getString('name');
                Styles::editable($name);
                $pack = $this->pack($request, $previous);
                $this->styles->save($name, $pack, $previous === '' ? null : $previous);
                $this->addFlash('success', 'admin.published');
            }
        } catch (InvalidArgumentException $exception) {
            return $this->page($exception);
        }

        return $this->redirectToRoute('admin', status: 303);
    }

    #[Route(
        '/styles/{style}/assets',
        name: 'admin_assets',
        requirements: ['style' => Styles::NAME],
        methods: ['GET', 'POST'],
    )]
    public function assets(Request $request, string $style): Response
    {
        $this->session->requireUser(true);
        $pack = $this->editablePack($style);
        $error = null;
        if ($request->isMethod('POST')) {
            $this->authorize($request, 'assets/' . $style);
            try {
                $path = $request->request->getString('path');
                $source = null;
                if ($request->request->getString('action') !== 'remove') {
                    $file = $request->files->get('asset');
                    if (!$file instanceof UploadedFile || !$file->isValid()) {
                        throw new InvalidArgumentException('error.asset');
                    }
                    $path = $request->request->getString('group') . '/' . $file->getClientOriginalName();
                    StylePack::validatePath($path);
                    if ($file->getSize() > StylePack::maxFile($path)) {
                        throw new InvalidArgumentException('error.zip_size');
                    }
                    $source = $file->getContent();
                }
                $this->styles->save($style, $pack->update($path, $source), $style);
                $this->addFlash('success', 'admin.published');

                return $this->redirectToRoute('admin_assets', ['style' => $style], 303);
            } catch (InvalidArgumentException $exception) {
                $error = $exception->getMessage();
            }
        }

        return $this->render('admin_assets.html.twig', [
            'style' => $style,
            'pack' => $pack,
            'minimum' => $pack->minimum(),
            'error' => $error,
        ], new Response(status: $error ? 422 : 200));
    }

    #[Route(
        '/styles/{style}/preview',
        name: 'admin_style_preview',
        requirements: ['style' => Styles::NAME],
        methods: ['GET'],
    )]
    public function preview(string $style): Response
    {
        $this->session->requireUser(true);
        try {
            $svg = $this->styles->draw($style, 'style-preview');
        } catch (InvalidArgumentException) {
            throw $this->createNotFoundException();
        }

        return new Response($svg, headers: ['Content-Type' => 'image/svg+xml']);
    }

    #[Route(
        '/styles/{style}/download',
        name: 'admin_download',
        requirements: ['style' => Styles::NAME],
        methods: ['GET'],
    )]
    public function download(string $style): Response
    {
        $this->session->requireUser(true);
        try {
            $pack = $this->styles->load($style);
        } catch (InvalidArgumentException) {
            throw $this->createNotFoundException();
        }

        return new Response(StyleArchive::download($pack), headers: [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename="' . $style . '.zip"',
        ]);
    }

    private function editablePack(string $name): StylePack
    {
        try {
            Styles::editable($name);

            return $this->styles->load($name);
        } catch (InvalidArgumentException) {
            throw $this->createNotFoundException();
        }
    }

    private function pack(Request $request, string $previous): StylePack
    {
        $file = $request->files->get('archive');
        if ($file instanceof UploadedFile && $file->getError() === UPLOAD_ERR_INI_SIZE) {
            throw new InvalidArgumentException('error.upload_limit');
        }
        if ($previous !== '') {
            Styles::editable($previous);
            if ($file === null) {
                return $this->styles->load($previous);
            }
        }
        if (
            !$file instanceof UploadedFile || !$file->isValid()
            || strtolower($file->getClientOriginalExtension()) !== 'zip'
        ) {
            throw new InvalidArgumentException('error.zip');
        }

        return StyleArchive::read($file->getPathname());
    }

    private function authorize(Request $request, string $action): void
    {
        $this->session->requireUser(true);
        $this->session->check($request, 'admin_' . $action);
    }

    private function page(?InvalidArgumentException $error = null): Response
    {
        $this->session->requireUser(true);

        return $this->render('admin.html.twig', [
            'fields' => $this->settings->fields(),
            'missing_mail_url' => $this->settings->missingMailUrl(),
            'urls' => $this->urls,
            'policy' => $this->styles->visibility(),
            'upload_limit' => UploadedFile::getMaxFilesize() < StyleArchive::MAX_UPLOAD
                ? UploadedFile::getMaxFilesize() / 1_048_576 : null,
            'error' => $error?->getMessage(),
            'invalid_layer' => $error instanceof InvalidLayer ? $error->path : null,
        ], new Response(status: $error ? 422 : 200));
    }
}
