<?php

declare(strict_types=1);

namespace Orbitrary\Comet\Tests\Account;

use Orbitrary\Comet\Account\AvatarPreferences;
use Orbitrary\Comet\Account\EmailAvatar;
use PDO;
use PHPUnit\Framework\TestCase;

final class AvatarPreferencesTest extends TestCase
{
    public function testPreferencesSurviveReopeningAndAreIsolatedByEmail(): void
    {
        $path = sys_get_temp_dir() . '/avatars-' . bin2hex(random_bytes(8)) . '.sqlite';
        $emailHash = EmailAvatar::hash('quasar@example.test');
        $otherHash = EmailAvatar::hash('other@example.test');
        try {
            $preferences = new AvatarPreferences($path, 'synthetic-app-secret');
            self::assertSame([], $preferences->find($emailHash));
            self::assertFileDoesNotExist($path);
            $preferences->save($emailHash, ['face' => 'face-20', 'palette' => 'midnight']);
            unset($preferences);

            $preferences = new AvatarPreferences($path, 'synthetic-app-secret');
            self::assertSame(['face' => 'face-20', 'palette' => 'midnight'], $preferences->find($emailHash));
            self::assertSame([], $preferences->find($otherHash));
            $preferences->save($emailHash, ['face' => 'face-1']);
            self::assertSame(['face' => 'face-1'], $preferences->find($emailHash));

            $database = new PDO('sqlite:' . $path);
            $statement = $database->query('SELECT owner_key FROM avatar_preferences');
            self::assertNotFalse($statement);
            $key = $statement->fetchColumn();
            $statement->closeCursor();
            self::assertIsString($key);
            self::assertNotSame($emailHash, $key);
            self::assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $key);

            $preferences->reset($emailHash);
            self::assertSame([], $preferences->find($emailHash));
        } finally {
            unset($preferences, $database);
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
