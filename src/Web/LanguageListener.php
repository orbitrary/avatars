<?php

declare(strict_types=1);

namespace Orbitrary\Comet\Web;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

final readonly class LanguageListener
{
    private const COOKIE = 'AVATAR_LANG';

    /** @param list<string> $locales */
    public function __construct(
        #[Autowire('%kernel.enabled_locales%')]
        private array $locales,
    ) {
    }

    /** Runs after routing and before Symfony sets the translator's locale. */
    #[AsEventListener(priority: 20)]
    public function select(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $choice = $request->query->all()['lang'] ?? null;
        if (
            $request->isMethod('GET')
            && in_array($request->attributes->get('_route'), ['home', 'account_editor'], true)
            && in_array($choice, $this->locales, true)
        ) {
            $request->attributes->set('_language_choice', $choice);
        } else {
            $choice = $request->cookies->get(self::COOKIE);
        }

        $request->attributes->set(
            '_locale',
            in_array($choice, $this->locales, true) ? $choice : $request->getPreferredLanguage($this->locales),
        );
    }

    #[AsEventListener(priority: -10)]
    public function remember(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $headers = $event->getResponse()->headers;
        if (str_starts_with($headers->get('Content-Type') ?? '', 'text/')) {
            $headers->set('Content-Language', str_replace('_', '-', $request->getLocale()));
        }

        $choice = $request->attributes->get('_language_choice');
        if (is_string($choice) && $request->cookies->get(self::COOKIE) !== $choice) {
            $headers->setCookie(Cookie::create(self::COOKIE, $choice, '+1 year', secure: $request->isSecure()));
        }
    }
}
