<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Configuration;

/** Remote services require HTTPS. Local installations may use HTTP on loopback. */
final class EndpointUrl
{
    public static function https(string $url): bool
    {
        return str_starts_with($url, 'https://') && self::valid($url);
    }

    /** Installation bases and OIDC callbacks must be free of query parameters. */
    public static function site(string $url): bool
    {
        if (str_contains($url, '?') || !self::valid($url)) {
            return false;
        }

        return str_starts_with($url, 'https://') || (str_starts_with($url, 'http://')
            && in_array(parse_url($url, PHP_URL_HOST), ['localhost', '127.0.0.1', '[::1]'], true));
    }

    private static function valid(string $url): bool
    {
        return strlen($url) <= 2048 && filter_var($url, FILTER_VALIDATE_URL)
            && null === parse_url($url, PHP_URL_USER) && 0 !== parse_url($url, PHP_URL_PORT)
            && !strpbrk($url, "\\#<>\"") && !preg_match('/%(?![0-9a-f]{2})/i', $url);
    }
}
