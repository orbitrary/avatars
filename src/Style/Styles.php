<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Style;

use InvalidArgumentException;
use Orbitrary\Analemma\Configuration\Settings;
use Orbitrary\Analemma\Database;
use Orbitrary\Comet\AvatarCatalog;
use Symfony\Contracts\Cache\CacheInterface;

/** Bundled art belongs to the release. Only operator-created packs can change in SQLite. */
final readonly class Styles
{
    public const NAME = '[a-z][a-z0-9_-]{0,47}';

    public function __construct(private Database $db, private Settings $settings, private CacheInterface $cache)
    {
    }

    /** @return list<string> */
    public function names(): array
    {
        $styles = $this->db->run('SELECT name FROM styles ORDER BY name')->fetchAll(\PDO::FETCH_COLUMN);

        return array_values(array_unique(['comet', ...array_keys(StyleArchive::BUNDLED), ...$styles]));
    }

    public static function bundled(string $name): bool
    {
        return $name === 'comet' || isset(StyleArchive::BUNDLED[$name]);
    }

    /** @return list<string> Names only, to avoid reading the artwork when building the format selector. */
    public function hybrids(): array
    {
        $custom = $this->db->run('SELECT name FROM styles WHERE hybrid = 1')->fetchAll(\PDO::FETCH_COLUMN);

        return array_values(['orbit', ...$custom]);
    }

    public function visibility(): StyleVisibility
    {
        return new StyleVisibility(
            $this->names(),
            $this->settings->get('ANALEMMA_DEFAULT_STYLE'),
            $this->settings->get('ANALEMMA_STYLE_VISIBILITY'),
        );
    }

    /** @param array<string, string> $choices */
    public function draw(string $name, string $seed, array $choices = []): string
    {
        if ($name === 'comet') {
            return AvatarCatalog::svg($seed, $choices);
        }

        return $this->load($name)->draw($seed, $choices);
    }

    /** @return array<string, list<string>> */
    public function options(string $name): array
    {
        return $name === 'comet'
            ? array_map('array_keys', AvatarCatalog::options())
            : $this->load($name)->options();
    }

    public function load(string $name): StylePack
    {
        if ($name === 'comet') {
            throw new InvalidArgumentException('error.style_missing');
        }
        if (isset(StyleArchive::BUNDLED[$name])) {
            return $this->cache->get('analemma.style.v3.' . $name, static fn () => StyleArchive::bundled($name));
        }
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
        $values = [$name, (int) $pack->hybrid(), $json];
        if ($previous === null) {
            $result = $this->db->run('INSERT OR IGNORE INTO styles(name, hybrid, assets) VALUES (?, ?, ?)', $values);
        } else {
            self::editable($previous);
            $result = $this->db->run(
                'UPDATE OR IGNORE styles SET name = ?, hybrid = ?, assets = ? WHERE name = ?',
                [...$values, $previous],
            );
        }
        if ($result->rowCount() !== 1) {
            throw new InvalidArgumentException('error.style_conflict');
        }
        if ($previous !== null && $name !== $previous) {
            $this->updateReferences($previous, $name);
        }
    }

    public function delete(string $name): void
    {
        self::editable($name);
        if (!$this->db->run('DELETE FROM styles WHERE name = ?', [$name])->rowCount()) {
            throw new InvalidArgumentException('error.style_missing');
        }
        $this->updateReferences($name, null);
    }

    /** Admin settings follow the pack. Environment overrides always refer to literal names. */
    private function updateReferences(string $previous, ?string $name): void
    {
        $current = $this->visibility();
        $changes = [];
        $default = 'ANALEMMA_DEFAULT_STYLE';
        if (!$this->settings->locked($default) && $this->settings->get($default) === $previous) {
            $changes[$default] = $name ?? $current->default;
        }
        $key = 'ANALEMMA_STYLE_VISIBILITY';
        $config = $this->settings->get($key);
        if (!$this->settings->locked($key) && $config !== '') {
            $mode = StyleVisibility::overrides($config)[$previous] ?? 'visible';
            $updated = $current->encode($name === null ? [] : [$name => $mode]);
            if ($config !== $updated) {
                $changes[$key] = $updated;
            }
        }
        if ($changes !== []) {
            $this->settings->save($changes);
        }
    }

    public static function editable(string $name): void
    {
        if (self::bundled($name) || !preg_match('/\A' . self::NAME . '\z/', $name)) {
            throw new InvalidArgumentException('error.style_name');
        }
    }
}
