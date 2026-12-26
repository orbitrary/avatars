<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests;

use Orbitrary\Analemma\Style\StyleArchive;
use Orbitrary\Comet\AvatarCatalog;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\YamlFileLoader;

final class TranslationCatalogTest extends TestCase
{
    public function testAllCataloguesCoverTheSameMessagesAndPlaceholders(): void
    {
        $directory = dirname(__DIR__) . '/translations';
        $english = self::placeholdersByMessage($directory . '/messages.en.yaml');
        self::assertArrayHasKey('language.name', $english);
        foreach (AvatarCatalog::options() as $field => $choices) {
            self::assertArrayHasKey("catalog.$field.label", $english);
            foreach (array_keys($choices) as $id) {
                self::assertArrayHasKey("catalog.$field.$id", $english);
            }
        }

        $catalogues = glob($directory . '/messages.*.yaml');
        self::assertIsArray($catalogues);
        foreach ($catalogues as $file) {
            self::assertSame($english, self::placeholdersByMessage($file), basename($file));
        }
    }

    public function testTheEditorHasLabelsForAllBundledFilesAndControls(): void
    {
        $english = self::placeholdersByMessage(dirname(__DIR__) . '/translations/messages.en.yaml');
        foreach (array_keys(StyleArchive::BUNDLED) as $style) {
            foreach (StyleArchive::bundled($style)->options() as $field => $ids) {
                self::assertArrayHasKey("parts.$field.label", $english);
                $group = "sets.$style.$field";
                if (!str_starts_with($field, 'color')) {
                    self::assertArrayHasKey("$group.label", $english);
                }
                $prefix = match ($field) {
                    'pose' => 'parts.pose',
                    'color1', 'color2' => 'parts.colors',
                    default => $group,
                };
                foreach ($ids as $id) {
                    self::assertArrayHasKey("$prefix.$id", $english);
                }
            }
        }
    }

    /** @return array<string, list<string>> */
    private static function placeholdersByMessage(string $file): array
    {
        $locale = substr(basename($file, '.yaml'), strlen('messages.'));
        $messages = (new YamlFileLoader())->load($file, $locale)->all('messages');
        $result = [];
        foreach ($messages as $key => $message) {
            if (!is_string($message) || trim($message) === '') {
                self::fail("Missing text for $key in $file");
            }
            preg_match_all('/%[a-zA-Z0-9_]+%/', $message, $matches);
            $parameters = array_unique($matches[0]);
            sort($parameters);
            $result[$key] = $parameters;
        }
        ksort($result);

        return $result;
    }
}
