<?php

declare(strict_types=1);

namespace Orbitrary\Comet\Account;

use PDO;
use RuntimeException;
use SensitiveParameter;

/** Persistent avatar selections. PNG contents and email addresses remain outside this store. */
final class AvatarPreferences
{
    private ?PDO $database = null;

    public function __construct(
        private readonly string $databasePath,
        #[SensitiveParameter]
        private readonly string $secret,
    ) {
    }

    /** @return array<string, string> */
    public function find(string $emailHash): array
    {
        if ($this->database === null && !is_file($this->databasePath)) {
            return [];
        }

        $statement = $this->database()->prepare('SELECT choices FROM avatar_preferences WHERE owner_key = ?');
        $statement->execute([$this->ownerKey($emailHash)]);
        $record = $statement->fetchColumn();

        if (!is_string($record)) {
            return [];
        }

        $choices = json_decode($record, true, flags: JSON_THROW_ON_ERROR);

        return is_array($choices) ? AvatarSelection::known($choices) : [];
    }

    /** @param array<string, string> $choices Validated catalog choices, omitting automatic options. */
    public function save(string $emailHash, array $choices): void
    {
        if ($choices === []) {
            $this->reset($emailHash);

            return;
        }

        $statement = $this->database()->prepare(
            'INSERT INTO avatar_preferences (owner_key, choices) VALUES (?, ?)
             ON CONFLICT (owner_key) DO UPDATE SET choices = excluded.choices',
        );
        $statement->execute([$this->ownerKey($emailHash), json_encode($choices, JSON_THROW_ON_ERROR)]);
    }

    public function reset(string $emailHash): void
    {
        if ($this->database === null && !is_file($this->databasePath)) {
            return;
        }

        $statement = $this->database()->prepare('DELETE FROM avatar_preferences WHERE owner_key = ?');
        $statement->execute([$this->ownerKey($emailHash)]);
    }

    private function ownerKey(string $emailHash): string
    {
        return hash_hmac('sha256', "avatar-preferences\0" . $emailHash, $this->secret);
    }

    private function database(): PDO
    {
        if ($this->database !== null) {
            return $this->database;
        }

        $directory = dirname($this->databasePath);
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Cannot create the avatar preferences directory.');
        }

        $database = new PDO('sqlite:' . $this->databasePath, options: [PDO::ATTR_TIMEOUT => 5]);
        $database->exec(
            'CREATE TABLE IF NOT EXISTS avatar_preferences (
                owner_key TEXT PRIMARY KEY NOT NULL, choices TEXT NOT NULL
            )',
        );

        return $this->database = $database;
    }
}
