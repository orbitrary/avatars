<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Configuration;

use InvalidArgumentException;
use Orbitrary\Analemma\Database;
use Orbitrary\Analemma\Style\Styles;
use Orbitrary\Analemma\Style\StyleVisibility;
use Orbitrary\Analemma\Update\UpdateCheck;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Transport;

final readonly class SettingsForm
{
    private const FLAGS = ['ANALEMMA_REGISTRATION', 'OIDC_REQUIRE_VERIFIED_EMAIL'];

    public function __construct(
        private Settings $settings,
        private Database $database,
        #[Autowire('%kernel.project_dir%')]
        private string $root,
        private Styles $styles,
    ) {
    }

    /** @return array<string,array{value:string, locked:bool, private:bool, set:bool, flag:bool}> */
    public function fields(): array
    {
        $fields = [];
        foreach ($this->settings->loadEnvVars() as $key => $value) {
            $private = in_array($key, Settings::PRIVATE_FIELDS, true);
            $fields[$key] = [
                'value' => $private ? '' : $value,
                'locked' => $this->settings->locked($key),
                'private' => $private,
                'set' => $value !== '',
                'flag' => in_array($key, self::FLAGS, true),
            ];
        }

        return $fields;
    }

    /** @param array<array-key, mixed> $inputs */
    public function save(array $inputs): void
    {
        $changes = [];
        $visibility = 'ANALEMMA_STYLE_VISIBILITY';
        if (isset($inputs[$visibility]) && !$this->settings->locked($visibility)) {
            if (!is_array($inputs[$visibility])) {
                throw new InvalidArgumentException('error.config');
            }
            $inputs[$visibility] = $this->styles->visibility()->encode($inputs[$visibility]);
        }
        foreach ($this->fields() as $key => $field) {
            if ($field['locked'] || !isset($inputs[$key])) {
                continue;
            }
            if (!is_string($inputs[$key]) || strlen($inputs[$key]) > 4096) {
                throw new InvalidArgumentException('error.config');
            }
            $value = trim($inputs[$key]);
            if ($field['private'] && !$value && ($inputs['clear_' . $key] ?? '') !== '1') {
                continue;
            }
            if ($value === $field['value'] && !$field['private']) {
                continue;
            }
            if (!$this->valid($key, $value)) {
                throw new InvalidArgumentException('error.config');
            }
            $changes[$key] = $value;
        }

        if (
            (isset($changes['MAILER_DSN']) || isset($changes['ANALEMMA_PUBLIC_URL']))
            && $this->missingMailUrl($changes)
        ) {
            throw new InvalidArgumentException('error.mail_base');
        }

        if (isset($changes[$visibility]) || isset($changes['ANALEMMA_DEFAULT_STYLE'])) {
            $values = $changes + $this->settings->loadEnvVars();
            $default = $values['ANALEMMA_DEFAULT_STYLE'];
            $policy = new StyleVisibility($this->styles->names(), $default, $values[$visibility]);
            if ($policy->default !== $default) {
                throw new InvalidArgumentException('error.default_style');
            }
        }
        if (isset($changes['ANALEMMA_DB_PATH'])) {
            $this->database->snapshot($changes['ANALEMMA_DB_PATH']);
        }
        $this->settings->save($changes);
    }

    /** @param array<string,string> $changes */
    public function missingMailUrl(array $changes = []): bool
    {
        $values = $changes + $this->settings->loadEnvVars();

        return $values['MAILER_DSN'] !== '' && !EndpointUrl::site($values['ANALEMMA_PUBLIC_URL']);
    }

    private function valid(string $key, string $value): bool
    {
        if (preg_match('/[\x00-\x1f\x7f]/', $value)) {
            return false;
        }

        return match ($key) {
            'APP_SECRET' => strlen($value) >= 32,
            'ANALEMMA_REGISTRATION', 'OIDC_REQUIRE_VERIFIED_EMAIL' => in_array($value, ['0', '1'], true),
            'MAILER_FROM' => $value === '' || filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
            'MAILER_DSN' => $value === '' || self::smtp($value),
            'ANALEMMA_PUBLIC_URL', 'OIDC_REDIRECT_URI' => $value === '' || EndpointUrl::site($value),
            'ANALEMMA_DEFAULT_STYLE' => in_array($value, $this->styles->names(), true),
            'OIDC_ISSUER' => $value === '' || (EndpointUrl::https($value) && !str_contains($value, '?')),
            'ANALEMMA_UPDATE_URL' => $value === '' || EndpointUrl::https($value),
            'ANALEMMA_UPDATE_CHANNEL' => UpdateCheck::forBuild('1.0.0', $value) !== null,
            'ANALEMMA_RESVG_BINARY' => $value === 'resvg' || (str_starts_with($value, '/')
                && basename($value) === 'resvg' && is_executable($value) && is_file($value)),
            'ANALEMMA_DB_PATH' => $this->privatePath($value)
                && str_ends_with($value, '.sqlite') && !file_exists($value),
            'ANALEMMA_CACHE_DIR' => $this->privatePath($value) && is_dir($value) && is_writable($value),
            default => true,
        };
    }

    private function privatePath(string $path): bool
    {
        $parent = realpath(is_dir($path) ? $path : dirname($path));

        return str_starts_with($path, '/') && !str_contains($path, '%') && $parent !== false
            && is_writable($parent) && !str_starts_with($parent . '/', $this->root . '/public/');
    }

    private static function smtp(string $dsn): bool
    {
        if (!preg_match('#\Asmtps?://[^\s]+$#', $dsn)) {
            return false;
        }
        try {
            Transport::fromDsn($dsn);

            return true;
        } catch (\Exception) {
            return false;
        }
    }
}
