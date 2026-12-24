<?php

declare(strict_types=1);

namespace Orbitrary\Comet\Web;

use InvalidArgumentException;
use Orbitrary\Comet\Account\EmailAvatar;

final readonly class AvatarQuery
{
    public const DEFAULT_SEED = 'comet-42';
    public const DEFAULT_SIZE = 256;
    public const MIN_SIZE = 32;
    public const MAX_SIZE = 768;

    private function __construct(
        public string $seed,
        public int $size,
        public ?string $emailHash = null,
    ) {
    }

    /** @param array<string, mixed> $query */
    public static function forImage(array $query): self
    {
        $hasSeed = array_key_exists('seed', $query);
        $hasEmailHash = array_key_exists('email_hash', $query);
        if ($hasSeed === $hasEmailHash) {
            throw new InvalidArgumentException('Use exactly one of seed and email_hash.');
        }

        $size = self::size($query['size'] ?? (string) self::DEFAULT_SIZE);
        if ($hasSeed) {
            return new self(self::seed($query['seed']), $size);
        }

        $hash = $query['email_hash'];
        if (!is_string($hash) || !EmailAvatar::isHash($hash)) {
            throw new InvalidArgumentException('Use a lowercase SHA-256 email hash with 64 hexadecimal characters.');
        }

        return new self(EmailAvatar::seed($hash), $size, $hash);
    }

    /**
     * Keeps a valid field when the other field needs a default for the preview.
     *
     * @param array<string, mixed> $query
     * @return array{self, list<string>}
     */
    public static function forPlayground(array $query): array
    {
        $errors = [];
        $seed = self::DEFAULT_SEED;
        $size = self::DEFAULT_SIZE;

        try {
            $seed = self::seed($query['seed'] ?? $seed);
        } catch (InvalidArgumentException $exception) {
            $errors[] = $exception->getMessage();
        }

        try {
            $size = self::size($query['size'] ?? (string) $size);
        } catch (InvalidArgumentException $exception) {
            $errors[] = $exception->getMessage();
        }

        return [new self($seed, $size), $errors];
    }

    private static function seed(mixed $value): string
    {
        if (
            !is_string($value) || $value === '' || strlen($value) > 256
            || preg_match('/[\x00-\x1f\x7f]/u', $value) !== 0
        ) {
            throw new InvalidArgumentException(
                'Use a nonempty seed of up to 256 UTF-8 bytes without control characters.',
            );
        }

        return $value;
    }

    private static function size(mixed $value): int
    {
        if (
            !is_string($value) || preg_match('/\A[0-9]{2,3}\z/', $value) !== 1
            || (int) $value < self::MIN_SIZE || (int) $value > self::MAX_SIZE
        ) {
            throw new InvalidArgumentException('Use a whole-number size from 32 to 768 pixels.');
        }

        return (int) $value;
    }
}
