<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Web;

use InvalidArgumentException;
use Orbitrary\Analemma\Account\EmailAvatar;

final readonly class AvatarQuery
{
    public const DEFAULT_SEED = 'comet-42';
    public const DEFAULT_SIZE = 512;
    public const MIN_SIZE = 1;
    public const MAX_SIZE = 1024;

    private function __construct(
        public string $seed,
        public int $size,
        public ?string $emailHash = null,
        public bool $random = false,
    ) {
    }

    /** @param array<string, mixed> $query */
    public static function forImage(array $query): self
    {
        $size = self::size($query['size'] ?? (string) self::DEFAULT_SIZE);
        if (array_key_exists('email_hash', $query)) {
            if (array_key_exists('seed', $query)) {
                throw new InvalidArgumentException('error.identifier');
            }
            $hash = $query['email_hash'];
            if (!is_string($hash) || !EmailAvatar::isHash($hash)) {
                throw new InvalidArgumentException('error.email_hash');
            }

            return new self(EmailAvatar::seed($hash), $size, $hash);
        }

        $seed = self::seed($query['seed'] ?? '');
        if ($seed === '') {
            return new self(bin2hex(random_bytes(16)), $size, random: true);
        }
        if (filter_var(trim($seed), FILTER_VALIDATE_EMAIL) && strlen(trim($seed)) <= 254) {
            $hash = EmailAvatar::authentikHash($seed);

            return new self(EmailAvatar::seed($hash), $size, $hash);
        }

        return new self($seed, $size);
    }

    /**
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

    public static function seed(mixed $value): string
    {
        if (!is_string($value) || strlen($value) > 4096 || preg_match('/[\x00-\x1f\x7f]/u', $value) !== 0) {
            throw new InvalidArgumentException('error.seed');
        }

        return $value;
    }

    private static function size(mixed $value): int
    {
        if (
            !is_string($value) || preg_match('/\A[0-9]{1,4}\z/', $value) !== 1
            || (int) $value < self::MIN_SIZE || (int) $value > self::MAX_SIZE
        ) {
            throw new InvalidArgumentException('error.size');
        }

        return (int) $value;
    }
}
