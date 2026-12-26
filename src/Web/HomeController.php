<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Web;

use Orbitrary\Analemma\Account\AccountSession;
use Orbitrary\Analemma\Style\Styles;
use Orbitrary\Analemma\Update\UpdateFeed;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    public function __construct(
        private readonly PublicUrls $urls,
        private readonly AccountSession $account,
        private readonly Styles $styles,
        private readonly UpdateFeed $updates,
    ) {
    }

    #[Route('/', name: 'home', methods: ['GET', 'POST'])]
    public function __invoke(Request $request): Response
    {
        $manual = $request->isMethod('POST') && ($request->request->all()['check'] ?? null) === 'updates';
        $query = $request->query->all();
        $user = $this->account->current();
        $query['seed'] ??= $user->alias ?? $user->email ?? 'nova@example.org';
        [$avatar, $errors] = AvatarQuery::forPlayground($query);
        $policy = $this->styles->visibility();
        $style = $query['style'] ?? '';
        $format = $query['format'] ?? $user->pictureFormat ?? 'png';
        if (
            !in_array($style, ['', ...$policy->visible], true)
            || !is_string($format) || !isset(ImageSource::TYPES[$format])
        ) {
            $errors[] = 'error.choice';
            $style = '';
            $format = 'png';
        }
        $params = ['style' => $style, 'format' => $format, 'seed' => $avatar->seed, 'size' => $avatar->size];
        $preview = $params;
        $roll = ($query['surprise'] ?? null) === '1';
        if ($roll || $avatar->seed === '') {
            // A download must reproduce the preview even when the embed deliberately stays random.
            $preview['seed'] = ($style ?: 'avatar') . '-' . bin2hex(random_bytes(8));
            if ($roll) {
                return $this->redirectToRoute('home', $preview);
            }
        }

        // A profile link can resolve to any published style, including a hidden one.
        $hybrids = array_filter($this->styles->hybrids(), $policy->published(...));

        return $this->render('home.html.twig', $params + [
            'updates' => $this->updates->enabled() ? $this->updates->check($manual) : null,
            'manual_check' => $manual,
            'styles' => $policy->visible,
            'hybrids' => $hybrids ? ['', ...$hybrids] : [],
            'formats' => array_keys(ImageSource::TYPES),
            'image_url' => $this->urls->image($preview, true),
            'urls' => $this->urls,
            'embed_url' => $this->urls->image($params),
            'errors' => $errors,
        ], new Response(status: $errors ? 400 : 200));
    }
}
