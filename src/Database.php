<?php

declare(strict_types=1);

namespace Orbitrary\Analemma;

use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

/** One connection for users, confirmation challenges, styles and sign-in limits. */
final class Database
{
    private const VERSION = 3;

    private PDO $connection;

    public function __construct(string $databasePath)
    {
        $directory = dirname($databasePath);
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Cannot create private storage.');
        }

        $create = $databasePath !== ':memory:' && !file_exists($databasePath);
        $this->connection = new PDO('sqlite:' . $databasePath, options: [
            PDO::ATTR_TIMEOUT => 5,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        if ($create) {
            chmod($databasePath, 0600);
        }
        $this->connection->exec('PRAGMA foreign_keys = ON');
        if ($this->run('PRAGMA user_version')->fetchColumn() < self::VERSION) {
            $this->write($this->upgrade(...));
        }
    }

    private function upgrade(): void
    {
        $version = (int) $this->run('PRAGMA user_version')->fetchColumn();
        if ($version >= self::VERSION) {
            return;
        }
        if ($version === 1) {
            $this->connection->exec('ALTER TABLE accounts ADD COLUMN style TEXT');
        }
        if (in_array($version, [1, 2], true)) {
            $this->connection->exec('ALTER TABLE styles ADD COLUMN hybrid INTEGER NOT NULL DEFAULT 0');
            // Only hybrid archives contain this required layer. Check existing packs once during the upgrade.
            $this->run('UPDATE styles SET hybrid = 1 WHERE instr(assets, ?) > 0', ['"visors/clear.svg":']);
        }
        $this->connection->exec((string) file_get_contents(dirname(__DIR__) . '/config/database.sql'));
        $this->connection->exec('PRAGMA user_version = ' . self::VERSION);
    }

    /** An administrator can switch to a new path only by copying this complete database. */
    public function snapshot(string $destination): void
    {
        if (file_exists($destination) || is_link($destination)) {
            throw new \InvalidArgumentException('error.config');
        }
        try {
            $this->run('VACUUM INTO ?', [$destination]);
            chmod($destination, 0600);
        } catch (\PDOException) {
            throw new \InvalidArgumentException('error.config');
        }
    }

    /** @param list<string|int|null> $params */
    public function run(string $sql, array $params = []): PDOStatement
    {
        $statement = $this->connection->prepare($sql);
        $statement->execute($params);

        return $statement;
    }

    /**
     * Lock before reading to serialize claims for the first admin, a link or an email address.
     *
     * @template T
     * @param callable(): T $operation
     * @return T
     */
    public function write(callable $operation): mixed
    {
        $this->connection->exec('BEGIN IMMEDIATE');
        try {
            $result = $operation();
            $this->connection->exec('COMMIT');

            return $result;
        } catch (Throwable $error) {
            $this->connection->exec('ROLLBACK');
            throw $error;
        }
    }
}
