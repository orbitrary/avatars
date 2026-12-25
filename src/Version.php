<?php

declare(strict_types=1);

namespace Orbitrary\Analemma;

/** Read the shipped build directly, even if vendor metadata belongs to an earlier checkout. */
final readonly class Version
{
    public string $number;

    public function __construct()
    {
        $manifest = file_get_contents(__DIR__ . '/../composer.json');
        $version = $manifest === false ? null : json_decode($manifest, flags: JSON_THROW_ON_ERROR)->version ?? null;
        if (!is_string($version)) {
            throw new \UnexpectedValueException('Missing build version in composer.json.');
        }

        $this->number = $version;
    }
}
