<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Account;

/** Session identity without password hashes or image bytes. */
final readonly class User
{
    /** @param array<string, string> $choices */
    public function __construct(
        public int $id,
        public string $email,
        public bool $verified,
        public bool $admin,
        public ?string $providerId,
        public bool $hasPassword,
        public string $language,
        public int $revision,
        public string $seed,
        public ?string $alias,
        public ?string $style,
        public array $choices,
        public ?string $pictureFormat,
    ) {
    }

    /** @param array<string, mixed> $record */
    public static function fromRow(array $record): self
    {
        $choices = json_decode($record['choices'], true, flags: JSON_THROW_ON_ERROR);

        return new self(
            $record['id'],
            $record['email'],
            (bool) $record['verified'],
            (bool) $record['admin'],
            $record['provider_id'],
            (bool) $record['has_password'],
            $record['language'],
            $record['revision'],
            $record['seed'],
            $record['alias'],
            $record['style'],
            $choices,
            $record['picture_format'],
        );
    }

    public function generatedSeed(string $customSeed): string
    {
        return $customSeed !== '' ? $customSeed : EmailAvatar::seed(EmailAvatar::authentikHash($this->email));
    }
}
