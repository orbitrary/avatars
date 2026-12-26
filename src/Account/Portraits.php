<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Account;

use InvalidArgumentException;
use Orbitrary\Analemma\Database;
use Orbitrary\Analemma\Web\AvatarQuery;
use Orbitrary\Analemma\Web\ImageSource;

final readonly class Portraits
{
    public function __construct(private Database $db, private Accounts $accounts)
    {
    }

    /** @param array<string,string> $choices */
    public function save(User $user, string $seed, string $alias, array $choices, ?string $style = null): void
    {
        $alias = mb_strtolower(trim($alias), 'UTF-8');
        if (strlen($alias) > 128 || preg_match('/[@\x00-\x1f\x7f]/u', $alias) !== 0) {
            throw new InvalidArgumentException('error.alias');
        }
        $result = $this->db->run(
            'UPDATE OR IGNORE accounts SET seed = ?, alias = ?, style = ?, choices = ? WHERE id = ?',
            [
                AvatarQuery::seed($seed),
                $alias === '' ? null : $alias,
                $style,
                json_encode($choices, JSON_THROW_ON_ERROR),
                $user->id,
            ],
        );
        if ($result->rowCount() !== 1) {
            throw new InvalidArgumentException('error.alias_taken');
        }
    }

    public function picture(User $user, ?ImageSource $picture): void
    {
        $this->db->run(
            'UPDATE accounts SET picture_format = ?, picture = ? WHERE id = ?',
            [$picture?->format, $picture?->data, $user->id],
        );
    }

    /** Resolve at most once. A custom seed that resembles another alias is still an opaque string. */
    public function resolve(AvatarQuery $query): ?User
    {
        if ($query->random) {
            return null;
        }
        return $this->accounts->portrait($query->emailHash, $query->seed);
    }

    public function uploaded(User $user): ?ImageSource
    {
        if ($user->pictureFormat === null) {
            return null;
        }
        $data = $this->db->run(
            'SELECT picture FROM accounts WHERE id = ? AND picture_format = ?',
            [$user->id, $user->pictureFormat],
        )->fetchColumn();

        return is_string($data) ? new ImageSource($user->pictureFormat, $data) : null;
    }
}
