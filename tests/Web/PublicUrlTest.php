<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests\Web;

use Orbitrary\Analemma\Account\Accounts;
use Orbitrary\Analemma\Database;
use Orbitrary\Analemma\Tests\Account\BrowserCase;
use PHPUnit\Framework\Attributes\TestWith;

final class PublicUrlTest extends BrowserCase
{
    /** @var array<string, mixed> */
    private array $environment;

    protected function setUp(): void
    {
        $this->environment = $_ENV;
    }

    private function start(string $base, string $mailer = ''): void
    {
        $_ENV['ANALEMMA_PUBLIC_URL'] = $base;
        $_ENV['MAILER_DSN'] = $mailer;
        parent::setUp();
    }

    protected function tearDown(): void
    {
        $_ENV = $this->environment;
        parent::tearDown();
    }

    #[TestWith(['', 'https://local.example.test:8443/gallery'])]
    #[TestWith(['https://public.example.test/gallery/', 'https://public.example.test/gallery'])]
    #[TestWith(['https://public.example.test/images', 'https://public.example.test/images'])]
    public function testShareLinksRespectTheMountPointAndOptionalExternalBase(string $override, string $base): void
    {
        $this->start($override);
        $page = $this->client->request('GET', 'https://local.example.test:8443/gallery/?seed=orbit&lang=de', server: [
            'SCRIPT_NAME' => '/gallery/index.php',
            'SCRIPT_FILENAME' => '/srv/public/index.php',
        ]);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('title', 'Analemma · Orbitrary');
        self::assertSelectorExists(
            'header .brand[href="/gallery/"] img[alt="Analemma"][src="/gallery/assets/analemma-light.svg"]',
        );
        self::assertSelectorExists('header .brand source[srcset="/gallery/assets/analemma-dark.svg"]');
        self::assertSelectorExists('link[rel="icon"][href="/gallery/assets/favicon.svg"]');
        self::assertSelectorExists('footer .footer-brand img[alt="Orbitrary"]');
        self::assertSelectorExists('script[src="/gallery/assets/analemma.js"]');
        self::assertSelectorExists('link[href="/gallery/assets/analemma.css"]');
        $path = '/comet/avatar.png?seed=orbit&size=512';
        self::assertSame('/gallery' . $path, $page->filter('[data-generated-image]')->attr('src'));
        self::assertSelectorTextSame('#image-url', $base . $path);
        self::assertSelectorExists('#image-url[readonly][aria-label="Bild-URL"]');
        self::assertSelectorTextSame('[data-copy="image-url"]', 'Link kopieren');
        self::assertSelectorTextContains('#embed-code', $base . str_replace('&', '&amp;', $path));
    }

    public function testExternalBaseAppliesToAccountAndAdminAndIsLockedByTheEnvironment(): void
    {
        $this->start('https://public.example.test/photos/');
        $this->setupAdmin();
        self::assertSelectorExists('#ANALEMMA_PUBLIC_URL[disabled]');
        self::assertSelectorTextSame(
            '#authentik-comet',
            'https://public.example.test/photos/comet/avatar.png?email_hash=%(mail_hash)s',
        );
        $this->client->request('GET', '/account');
        self::assertSelectorTextSame(
            '#account-url',
            'https://public.example.test/photos/comet/avatar.png?seed=' . self::EMAIL,
        );
    }

    public function testAdminCanSeeMissingMailConfigurationFromTheEnvironment(): void
    {
        $this->start('', 'null://null');
        $this->setupAdmin();
        self::assertSelectorTextContains('#settings [role=alert]', 'ANALEMMA_PUBLIC_URL');
    }

    #[TestWith([''])]
    #[TestWith(['http://public.example.test'])]
    public function testInvalidMailBaseNeverSendsToAnIncomingHostOrSkipsConfirmation(string $base): void
    {
        $this->start($base, 'null://null');
        $this->client->setServerParameter('HTTP_HOST', 'unrelated.example.test');
        $this->register();
        self::assertResponseStatusCodeSame(422);
        self::assertEmailCount(0);
        self::assertNull(self::service(Accounts::class)->email(self::EMAIL));
        self::assertSame(0, self::service(Database::class)->run('SELECT count(*) FROM confirmations')->fetchColumn());
    }
}
