<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Style;

use InvalidArgumentException;
use Orbitrary\Analemma\Database;
use Orbitrary\Comet\AvatarCatalog;

/** The built-in Comet catalogue never goes through the editable style store. */
final readonly class Styles
{
    public const NAME = '[a-z][a-z0-9_-]{0,47}';

    public function __construct(private Database $db)
    {
    }

    /** @return list<string> */
    public function names(): array
    {
        $styles = $this->db->run('SELECT name FROM styles ORDER BY name')->fetchAll(\PDO::FETCH_COLUMN);

        return ['comet', ...array_values($styles)];
    }

    /** @param array<string, string> $choices */
    public function draw(string $name, string $seed, array $choices = []): string
    {
        if ($name === 'comet') {
            return AvatarCatalog::svg($seed, $choices);
        }

        return $this->load($name)->draw($seed);
    }

    public function load(string $name): StylePack
    {
        $record = $this->db->run('SELECT assets FROM styles WHERE name = ?', [$name])->fetchColumn();
        if (!is_string($record)) {
            throw new InvalidArgumentException('error.style_missing');
        }

        return new StylePack(json_decode($record, true, flags: JSON_THROW_ON_ERROR));
    }

    public function save(string $name, StylePack $pack, ?string $previous = null): void
    {
        self::editable($name);
        $json = json_encode($pack->files, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        if ($previous === null) {
            $result = $this->db->run('INSERT OR IGNORE INTO styles(name, assets) VALUES (?, ?)', [$name, $json]);
        } else {
            self::editable($previous);
            $result = $this->db->run(
                'UPDATE OR IGNORE styles SET name = ?, assets = ? WHERE name = ?',
                [$name, $json, $previous],
            );
        }
        if ($result->rowCount() !== 1) {
            throw new InvalidArgumentException('error.style_conflict');
        }
    }

    public function delete(string $name): void
    {
        self::editable($name);
        if (!$this->db->run('DELETE FROM styles WHERE name = ?', [$name])->rowCount()) {
            throw new InvalidArgumentException('error.style_missing');
        }
    }

    public static function editable(string $name): void
    {
        if ($name === 'comet' || !preg_match('/\A' . self::NAME . '\z/', $name)) {
            throw new InvalidArgumentException('error.style_name');
        }
    }
}
