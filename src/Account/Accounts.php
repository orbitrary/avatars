<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Account;

use InvalidArgumentException;
use Orbitrary\Analemma\Database;
use SensitiveParameter;

final readonly class Accounts
{
    private const SELECT = 'SELECT id, email, verified, admin, provider_id, password IS NOT NULL AS has_password,
                                    language, revision, seed, alias, style, choices, picture_format
                             FROM accounts WHERE ';

    public function __construct(private Database $db)
    {
    }

    public function find(int $id): ?User
    {
        return $this->lookup('id', $id);
    }

    /** @phpstan-impure The address can change while a request is being handled. */
    public function email(string $email): ?User
    {
        return $this->lookup('email', EmailAvatar::normalize($email));
    }

    public function portrait(?string $hash, string $seed): ?User
    {
        return $hash !== null
            ? $this->lookup(strlen($hash) === 32 ? 'authentik_hash' : 'email_hash', $hash)
            : $this->lookup('alias', mb_strtolower($seed, 'UTF-8'));
    }

    public function provider(string $key): ?User
    {
        return $this->lookup('provider_id', $key);
    }

    public function hasAdmin(): bool
    {
        return (bool) $this->db->run('SELECT 1 FROM accounts WHERE admin = 1')->fetchColumn();
    }

    /** The unique partial index is the final arbiter when two setup sessions finish concurrently. */
    public function bootstrap(string $email, string $locale, #[SensitiveParameter] string $hash): User
    {
        return $this->db->write(function () use ($email, $locale, $hash): User {
            if ($this->hasAdmin()) {
                throw new InvalidArgumentException('error.forbidden');
            }
            $existing = $this->email($email);
            if (!$existing) {
                return $this->create($email, $locale, $hash, false, admin: true);
            }

            // Prior registration cannot grant its password, sessions or provider any admin rights.
            return $this->revise($existing, 'admin = 1, password = ?, provider_id = NULL', [$hash]);
        });
    }

    public function create(
        string $email,
        string $language,
        #[SensitiveParameter] ?string $password,
        bool $verified,
        ?string $identity = null,
        bool $admin = false,
    ): User {
        $insert = $this->db->run(
            'INSERT OR IGNORE INTO accounts
             (email, email_hash, authentik_hash, language, password, verified, provider_id, admin)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [...EmailAvatar::identifiers($email), $language, $password, (int) $verified, $identity, (int) $admin],
        );

        if ($insert->rowCount() !== 1) {
            throw new InvalidArgumentException('error.email_taken');
        }

        return $this->email($email) ?? throw new InvalidArgumentException('error.email');
    }

    public function accepts(User $user, #[SensitiveParameter] string $password): bool
    {
        $hash = $this->db->run('SELECT password FROM accounts WHERE id = ?', [$user->id])->fetchColumn();

        return is_string($hash) && strlen($password) <= 72 && password_verify($password, $hash);
    }

    public function password(User $user, #[SensitiveParameter] string $hash): User
    {
        return $this->revise($user, 'password = ?', [$hash]);
    }

    public function changeEmail(User $user, string $address, bool $verified): User
    {
        if ($user->providerId !== null) {
            throw new InvalidArgumentException('error.sso_email');
        }

        return $this->revise(
            $user,
            'email = ?, email_hash = ?, authentik_hash = ?, verified = ?',
            [...EmailAvatar::identifiers($address), (int) $verified],
        );
    }

    /** A verified external identity must not inherit a password set by an unverified registrant. */
    public function link(User $user, string $identity, string $email): User
    {
        $fields = 'provider_id = ?, email = ?, email_hash = ?, authentik_hash = ?, verified = 1';
        if (!$user->verified && !$user->admin && $user->providerId === null) {
            $fields .= ', password = NULL';
        }

        return $this->revise($user, $fields, [$identity, ...EmailAvatar::identifiers($email)]);
    }

    public function language(User $user, string $language): void
    {
        $this->db->run('UPDATE accounts SET language = ? WHERE id = ?', [$language, $user->id]);
    }

    private function lookup(string $field, int|string $value): ?User
    {
        $row = $this->db->run(self::SELECT . $field . ' = ?', [$value])->fetch();

        return is_array($row) ? User::fromRow($row) : null;
    }

    /** @param list<string|int> $values */
    private function revise(User $user, string $fields, array $values): User
    {
        $result = $this->db->run(
            "UPDATE OR IGNORE accounts SET $fields, revision = revision + 1 WHERE id = ? AND revision = ?",
            [...$values, $user->id, $user->revision],
        );
        if ($result->rowCount() !== 1) {
            throw new InvalidArgumentException('error.email_taken');
        }

        return $this->find($user->id) ?? throw new InvalidArgumentException('error.email');
    }
}
