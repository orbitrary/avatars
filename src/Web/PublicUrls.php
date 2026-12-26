<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Web;

use InvalidArgumentException;
use Orbitrary\Analemma\Configuration\EndpointUrl;
use Orbitrary\Analemma\Configuration\Settings;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** Public links can use a different host and mount point from the local preview. */
final readonly class PublicUrls
{
    public function __construct(private Settings $settings, private UrlGeneratorInterface $urls)
    {
    }

    /** @param array{style?:string, format:string, seed?:string, size?:int} $parameters */
    public function image(array $parameters, bool $local = false): string
    {
        $route = 'analemma_image';
        if (($parameters['style'] ?? '') === '') {
            $route = 'analemma_default';
            unset($parameters['style']);
        }
        if ($local) {
            return $this->urls->generate($route, $parameters);
        }
        $base = $this->settings->get('ANALEMMA_PUBLIC_URL');
        if (!EndpointUrl::site($base)) {
            return $this->urls->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
        }

        return $this->atBase($base, $route, $parameters);
    }

    /** Never use the incoming Host header for a link containing an account token. */
    public function confirmation(string $token, string $language): string
    {
        $base = $this->settings->get('ANALEMMA_PUBLIC_URL');
        if (!EndpointUrl::site($base)) {
            throw new InvalidArgumentException('error.mail_failed');
        }

        return $this->atBase($base, 'confirm_email', ['token' => $token, 'lang' => $language]);
    }

    /** @param array<string, string|int> $parameters */
    private function atBase(string $base, string $route, array $parameters): string
    {
        // The configured base replaces the local mount point, even when both paths match.
        $path = $this->urls->generate($route, $parameters);
        $mount = $this->urls->getContext()->getBaseUrl();

        return rtrim($base, '/') . substr($path, strlen($mount));
    }
}
