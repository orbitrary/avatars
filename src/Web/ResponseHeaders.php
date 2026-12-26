<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Web;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

#[AsEventListener]
final class ResponseHeaders
{
    public function __invoke(ResponseEvent $event): void
    {
        $headers = $event->getResponse()->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'no-referrer');
        if (!$event->getRequest()->attributes->get('_stateless')) {
            $headers->set('Cache-Control', 'private, no-store');
        }
        if ($headers->get('Content-Type') === 'image/svg+xml') {
            $headers->set(
                'Content-Security-Policy',
                "default-src 'none'; img-src data:; sandbox; frame-ancestors 'none'",
            );

            return;
        }

        $headers->set(
            'Content-Security-Policy',
            "default-src 'none'; script-src 'self'; style-src 'self'; font-src 'self'; "
            . "img-src 'self' data:; connect-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'",
        );
    }
}
