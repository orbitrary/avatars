<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests\Account;

use Orbitrary\Analemma\Mail\MailTemplate;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

final class MailTemplateTest extends KernelTestCase
{
    public function testSampleMatchesBuiltInAndIsNeverReadAtRuntime(): void
    {
        self::assertSame(
            MailTemplate::DEFAULT_HTML,
            trim((string) file_get_contents(dirname(__DIR__, 2) . '/mail-template.html.sample')),
        );
        $root = sys_get_temp_dir() . '/mail-' . bin2hex(random_bytes(6));
        mkdir($root, 0700);
        $translator = self::getContainer()->get(TranslatorInterface::class);
        self::assertInstanceOf(TranslatorInterface::class, $translator);
        $template = new MailTemplate($translator, $root);
        $render = static fn (): string => $template->render(
            'register',
            'fixture@example.test',
            'https://example.test/confirm?a=1&b=2',
            'de',
        )['html'];

        try {
            file_put_contents($root . '/mail-template.html.sample', 'Never read');
            self::assertStringContainsString('Bestätige deine E-Mail-Adresse', $render());
            file_put_contents($root . '/mail-template.html', 'Fallback {{email}}');
            self::assertSame('Fallback fixture@example.test', $render());
            file_put_contents($root . '/mail-template.de.html', 'Deutsch {{url}}');
            self::assertSame('Deutsch https://example.test/confirm?a=1&amp;b=2', $render());
        } finally {
            foreach (glob($root . '/mail-template*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($root);
        }
    }
}
