<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests;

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
