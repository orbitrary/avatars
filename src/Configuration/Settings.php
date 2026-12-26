<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Configuration;

use RuntimeException;
use Symfony\Component\DependencyInjection\EnvVarLoaderInterface;

/** Supply application defaults to Symfony without writing into the deployment's dotenv files. */
final class Settings implements EnvVarLoaderInterface
{
    public const DEFAULTS = [
        'APP_ENV' => 'dev',
        'APP_DEBUG' => '0',
        'ANALEMMA_PUBLIC_URL' => '',
        'ANALEMMA_DEFAULT_STYLE' => 'comet',
        'ANALEMMA_STYLE_VISIBILITY' => '',
        'ANALEMMA_REGISTRATION' => '1',
        'MAILER_DSN' => '',
        'MAILER_FROM' => '',
        'OIDC_ISSUER' => '',
        'OIDC_CLIENT_ID' => '',
        'OIDC_CLIENT_SECRET' => '',
        'OIDC_REDIRECT_URI' => '',
        'OIDC_REQUIRE_VERIFIED_EMAIL' => '1',
        'ANALEMMA_UPDATE_CHANNEL' => 'dev',
        'ANALEMMA_UPDATE_URL' => 'https://docs.aavion.dev/versions.json',
        'ANALEMMA_RESVG_BINARY' => 'resvg',
        'ANALEMMA_CACHE_DIR' => '%kernel.share_dir%/pools/app',
        'ANALEMMA_DB_PATH' => '%kernel.project_dir%/var/storage/analemma.sqlite',
        'APP_SECRET' => '',
    ];

    public const PRIVATE_FIELDS = ['APP_SECRET', 'MAILER_DSN', 'OIDC_CLIENT_SECRET'];

    /** @var array<string, string> */
    private array $environment = [];

    /** @var array<string, string>|null */
    private ?array $values = null;

    public function __construct(private readonly string $directory)
    {
        foreach (array_keys(self::DEFAULTS) as $key) {
            $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
            if (is_string($value) && ($key !== 'APP_SECRET' || $value !== '')) {
                $this->environment[$key] = $value;
            }
        }
    }

    /** @return array<string, string> */
    public function loadEnvVars(): array
    {
        if ($this->values === null) {
            $this->values = $this->environment + $this->read() + self::DEFAULTS;
            if ($this->values['APP_SECRET'] === '') {
                $this->save([]);
            }
        }

        return $this->values;
    }

    public function get(string $key): string
    {
        return $this->loadEnvVars()[$key];
    }

    public function locked(string $key): bool
    {
        return isset($this->environment[$key]);
    }

    /** @param array<string, string> $changes Validated settings only. */
    public function save(array $changes): void
    {
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new RuntimeException('Cannot create private storage.');
        }

        $lock = fopen($this->directory . '/settings.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX)) {
            throw new RuntimeException('Cannot lock settings.');
        }

        try {
            $allowed = array_diff_key(array_intersect_key($changes, self::DEFAULTS), $this->environment);
            $saved = $allowed + $this->read();
            if (!$this->locked('APP_SECRET') && ($saved['APP_SECRET'] ?? '') === '') {
                $saved['APP_SECRET'] = bin2hex(random_bytes(32));
            }
            $this->write($saved);
            $this->values = $this->environment + $saved + self::DEFAULTS;
        } finally {
            fclose($lock);
        }
    }

    /** @return array<string, string> */
    private function read(): array
    {
        $path = $this->directory . '/settings.json';
        if (!is_file($path)) {
            return [];
        }
        $items = json_decode((string) file_get_contents($path), true, 4, JSON_THROW_ON_ERROR);
        if (!is_array($items) || count(array_filter($items, 'is_string')) !== count($items)) {
            throw new RuntimeException('Invalid settings file.');
        }

        return array_intersect_key($items, self::DEFAULTS);
    }

    /** @param array<string, string> $settings */
    private function write(array $settings): void
    {
        $path = tempnam($this->directory, 'settings-');
        if (!$path) {
            throw new RuntimeException('Cannot open settings file.');
        }
        try {
            $json = json_encode($settings, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            $target = $this->directory . '/settings.json';
            if (file_put_contents($path, $json) !== strlen($json) || !rename($path, $target)) {
                throw new RuntimeException('Cannot save settings.');
            }
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
