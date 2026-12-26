<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests\Configuration;

use InvalidArgumentException;
use Orbitrary\Analemma\Account\Accounts;
use Orbitrary\Analemma\Configuration\Settings;
use Orbitrary\Analemma\Configuration\SettingsForm;
use Orbitrary\Analemma\Database;
use Orbitrary\Analemma\Style\Styles;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class SettingsTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/settings-' . bin2hex(random_bytes(6));
        mkdir($this->directory, 0700);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->directory);
    }

    private function form(Settings $settings): SettingsForm
    {
        $database = new Database(':memory:');

        $styles = new Styles($database, $settings, new ArrayAdapter());

        return new SettingsForm($settings, $database, dirname(__DIR__, 2), $styles);
    }

    public function testTheDefaultMustBeAPublishedStyle(): void
    {
        $settings = new Settings($this->directory);
        $form = $this->form($settings);
        $form->save(['ANALEMMA_DEFAULT_STYLE' => 'rover']);
        self::assertSame('rover', $settings->get('ANALEMMA_DEFAULT_STYLE'));
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('error.config');
        $form->save(['ANALEMMA_DEFAULT_STYLE' => 'hidden']);
    }

    public function testStyleVisibilityUpdatesKeepTheOtherStylesAndRequireAVisibleDefault(): void
    {
        $settings = new Settings($this->directory);
        $form = $this->form($settings);
        $form->save(['ANALEMMA_STYLE_VISIBILITY' => ['pilot' => 'hidden']]);
        $form->save(['ANALEMMA_STYLE_VISIBILITY' => ['rover' => 'disabled']]);
        $expected = 'pilot:hidden,rover:disabled';
        self::assertSame($expected, $settings->get('ANALEMMA_STYLE_VISIBILITY'));
        $invalid = [
            ['ANALEMMA_STYLE_VISIBILITY' => ['comet' => 'hidden']],
            ['ANALEMMA_STYLE_VISIBILITY' => ['rover' => 'invalid']],
            ['ANALEMMA_STYLE_VISIBILITY' => ['unknown' => 'hidden']],
            ['ANALEMMA_STYLE_VISIBILITY' => ['comet' => 'disabled', 'sprout' => 'hidden']],
            ['ANALEMMA_DEFAULT_STYLE' => 'rover'],
        ];
        foreach ($invalid as $values) {
            try {
                $form->save($values);
                self::fail('Invalid style configuration was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertContains($exception->getMessage(), ['error.config', 'error.default_style']);
            }
            self::assertSame('comet', $settings->get('ANALEMMA_DEFAULT_STYLE'));
            self::assertSame($expected, $settings->get('ANALEMMA_STYLE_VISIBILITY'));
        }
    }

    public function testGeneratedSecretSurvivesFirstRunAndExplicitEnvironmentWins(): void
    {
        $original = $_ENV;
        try {
            $_ENV['APP_SECRET'] = '';
            $settings = new Settings($this->directory);
            $other = new Settings($this->directory);
            $secret = $settings->get('APP_SECRET');
            self::assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $secret);
            self::assertSame($secret, $other->get('APP_SECRET'));
            self::assertSame(0600, fileperms($this->directory . '/settings.json') & 0777);
            $settings->save(['ANALEMMA_REGISTRATION' => '0', 'OIDC_CLIENT_SECRET' => 'test-only']);
            $reloaded = new Settings($this->directory);
            self::assertSame($secret, $reloaded->get('APP_SECRET'));
            self::assertSame('0', $reloaded->get('ANALEMMA_REGISTRATION'));

            $_ENV['ANALEMMA_REGISTRATION'] = '1';
            $_ENV['OIDC_CLIENT_SECRET'] = 'different-external-credential';
            $settings = new Settings($this->directory);
            $form = $this->form($settings);
            self::assertSame('', $form->fields()['OIDC_CLIENT_SECRET']['value']);
            self::assertTrue($form->fields()['ANALEMMA_REGISTRATION']['locked']);
            $form->save(['ANALEMMA_REGISTRATION' => '0', 'OIDC_CLIENT_SECRET' => 'spoofed', 'APP_SECRET' => '']);
            self::assertSame('1', $settings->get('ANALEMMA_REGISTRATION'));
            self::assertSame('different-external-credential', $settings->get('OIDC_CLIENT_SECRET'));
            self::assertSame($secret, $settings->get('APP_SECRET'));
            unset($_ENV['OIDC_CLIENT_SECRET']);
            self::assertSame('test-only', (new Settings($this->directory))->get('OIDC_CLIENT_SECRET'));
        } finally {
            $_ENV = $original;
        }
    }

    public function testInvalidSettingsDoNotPartiallyApplyAndSecretsAreNotEchoed(): void
    {
        $settings = new Settings($this->directory);
        $form = $this->form($settings);
        $form->save([
            'ANALEMMA_PUBLIC_URL' => 'https://portraits.example.test',
            'MAILER_DSN' => 'smtp://example.test',
            'ANALEMMA_REGISTRATION' => '0',
        ]);
        self::assertSame('', $form->fields()['MAILER_DSN']['value']);
        self::assertTrue($form->fields()['MAILER_DSN']['set']);
        try {
            $form->save(['ANALEMMA_REGISTRATION' => '1', 'MAILER_DSN' => 'invalid']);
            self::fail('Invalid mail transport.');
        } catch (InvalidArgumentException) {
            self::assertSame('0', $settings->get('ANALEMMA_REGISTRATION'));
            self::assertSame('smtp://example.test', $settings->get('MAILER_DSN'));
        }
        $form->save(['MAILER_DSN' => '', 'clear_MAILER_DSN' => '1']);
        self::assertSame('', $settings->get('MAILER_DSN'));
    }

    public function testMailSettingsNeedAnExplicitBaseAndCanBeClearedTogether(): void
    {
        $settings = new Settings($this->directory);
        $form = $this->form($settings);
        self::assertSame('', $settings->get('ANALEMMA_PUBLIC_URL'));
        try {
            $form->save(['MAILER_DSN' => 'smtp://example.test']);
            self::fail('Mail without a public URL would trust the incoming host.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('error.mail_base', $exception->getMessage());
            self::assertSame('', $settings->get('MAILER_DSN'));
        }
        $form->save(['MAILER_DSN' => 'smtp://example.test', 'ANALEMMA_PUBLIC_URL' => 'http://127.0.0.1:8080/']);
        $form->save(['MAILER_DSN' => '', 'clear_MAILER_DSN' => '1', 'ANALEMMA_PUBLIC_URL' => '']);
        self::assertSame('', $settings->get('ANALEMMA_PUBLIC_URL'));
    }

    public function testDatabaseSnapshotKeepsAdminAndCannotOverwriteAnExistingFile(): void
    {
        $db = new Database(':memory:');
        $accounts = new Accounts($db);
        $accounts->bootstrap('admin@example.test', 'de', 'test-hash');
        $target = $this->directory . '/copy.sqlite';
        $db->snapshot($target);
        self::assertTrue((new Accounts(new Database($target)))->hasAdmin());
        $this->expectException(InvalidArgumentException::class);
        $db->snapshot($target);
    }
}
