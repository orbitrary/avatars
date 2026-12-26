<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Account;

use InvalidArgumentException;
use Orbitrary\Analemma\Database;

/** Small, shared limits for sign-in and outgoing confirmation messages. */
final readonly class Attempts
{
    public function __construct(private Database $db)
    {
    }

    public function limit(string $key, int $maximum): void
    {
        $now = time();
        $bucket = hash('sha256', $key);
        $this->db->run('DELETE FROM limits WHERE expires <= ?', [$now]);
        $this->db->run(
            'INSERT INTO limits(bucket, attempts, expires) VALUES (?, 1, ?)
             ON CONFLICT(bucket) DO UPDATE SET attempts = attempts + 1',
            [$bucket, $now + 600],
        );
        if ($this->db->run('SELECT attempts FROM limits WHERE bucket = ?', [$bucket])->fetchColumn() > $maximum) {
            throw new InvalidArgumentException('error.throttle');
        }
    }
}
