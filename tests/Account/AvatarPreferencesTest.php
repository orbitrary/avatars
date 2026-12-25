<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests\Account;

use InvalidArgumentException;
use Orbitrary\Analemma\Account\Accounts;
use Orbitrary\Analemma\Account\Portraits;
use Orbitrary\Analemma\Database;
use Orbitrary\Analemma\Web\AvatarQuery;
use PHPUnit\Framework\TestCase;

final class AvatarPreferencesTest extends TestCase
{
    public function testPreferencesSurviveReopeningAndAreIsolatedByEmail(): void
    {
        $path = sys_get_temp_dir() . '/analemma-' . bin2hex(random_bytes(8)) . '.sqlite';
        try {
            $db = new Database($path);
            $accounts = new Accounts($db);
            $portraits = new Portraits($db, $accounts);
            $user = $accounts->create('quasar@example.test', 'en', null, true);
            $other = $accounts->create('other@example.test', 'de', null, false);
            $portraits->save($user, 'star', 'Nova', ['face' => 'face-20', 'palette' => 'midnight']);
            unset($accounts, $portraits, $db);

            $db = new Database($path);
            $accounts = new Accounts($db);
            $portraits = new Portraits($db, $accounts);
            $byAddress = $portraits->resolve(AvatarQuery::forImage(['seed' => 'Quasar@example.test']));
            self::assertNotNull($byAddress);
            self::assertSame(['face' => 'face-20', 'palette' => 'midnight'], $byAddress->choices);
            self::assertSame('star', $portraits->resolve(AvatarQuery::forImage(['seed' => 'NOVA']))?->seed);
            self::assertSame([], $accounts->find($other->id)?->choices);

            $this->expectException(InvalidArgumentException::class);
            $this->expectExceptionMessage('error.alias_taken');
            $portraits->save($other, 'different', 'nova', []);
        } finally {
            unset($accounts, $portraits, $db);
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
