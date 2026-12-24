<?php

declare(strict_types=1);

namespace Orbitrary\Comet;

/** Standalone entry point for rendering a portrait from an opaque seed. */
final class Avatar
{
    public static function svg(string $seed): string
    {
        require_once __DIR__ . '/AvatarCatalog.php';

        return AvatarCatalog::svg($seed);
    }
}
