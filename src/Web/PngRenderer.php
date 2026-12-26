<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Web;

use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\Process;

final readonly class PngRenderer
{
    public function __construct(private string $binary)
    {
    }

    /** Rasterize trusted square catalogue artwork through pipes. */
    public function render(string $svg, int $size): string
    {
        if ($size < AvatarQuery::MIN_SIZE || $size > AvatarQuery::MAX_SIZE) {
            throw new InvalidArgumentException('Avatar size is out of range.');
        }
        if ($this->binary === '') {
            throw self::unavailable();
        }

        try {
            $process = new Process(
                [$this->binary, '--skip-system-fonts', '--width', (string) $size, '-', '-c'],
                input: $svg,
                timeout: 5.0,
            );
            $png = $process->mustRun()->getOutput();
        } catch (ExceptionInterface $exception) {
            throw self::unavailable($exception);
        }

        $dimensions = @getimagesizefromstring($png);
        if (
            $dimensions === false || $dimensions[2] !== IMAGETYPE_PNG
            || $dimensions[0] !== $size || $dimensions[1] !== $size
        ) {
            throw self::unavailable();
        }

        return $png;
    }

    private static function unavailable(?ExceptionInterface $previous = null): ServiceUnavailableHttpException
    {
        return new ServiceUnavailableHttpException(
            30,
            'Avatar rendering is temporarily unavailable.',
            $previous,
            headers: ['Cache-Control' => 'no-store'],
        );
    }
}
