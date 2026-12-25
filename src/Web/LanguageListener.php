<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Web;

use Orbitrary\Analemma\Account\AccountSession;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

final readonly class LanguageListener
{
    private const COOKIE = 'ANALEMMA_LANG';
    private const SWITCHABLE = [
        'home', 'account_editor', 'account_login', 'register', 'admin', 'profile', 'admin_assets', 'admin_setup',
    ];

    /** @param list<string> $locales */
    public function __construct(
        #[Autowire('%kernel.enabled_locales%')]
        private array $locales,
        private AccountSession $account,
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
        $route = $request->attributes->get('_route');
        $choice = $request->query->all()['lang'] ?? null;
        $user = $request->attributes->get('_stateless') ? null : $this->account->current();
        if (
            $request->isMethod('GET')
            && in_array($route, self::SWITCHABLE, true)
            && in_array($choice, $this->locales, true)
        ) {
            $request->attributes->set('_language_choice', $choice);
            if ($user) {
                $request->getSession()->set('analemma.language', $choice);
            }
        } elseif ($route !== 'confirm_email') {
            $choice = $user
                ? $request->getSession()->get('analemma.language', $user->language)
                : $request->cookies->get(self::COOKIE);
        }

        // An empty preference follows the browser again on every visit.
        $preference = in_array($choice, $this->locales, true) ? $choice : '';
        $request->attributes->set('_language_preference', $preference);
        $request->attributes->set('_locale', $preference ?: $request->getPreferredLanguage($this->locales));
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
