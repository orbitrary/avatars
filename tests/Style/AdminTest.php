<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests\Style;

use Orbitrary\Analemma\Style\StyleArchive;
use Orbitrary\Analemma\Tests\Account\BrowserCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class AdminTest extends BrowserCase
{
    public function testFullArchiveLifecycleAndBuiltInProtection(): void
    {
        $this->setupAdmin();
        $token = $this->client->getCrawler()->filter('form[action="/admin/styles"] input[name=_token]')->attr('value');
        $this->client->request('GET', '/admin/example.zip');
        self::assertResponseHeaderSame('Content-Type', 'application/zip');
        $archive = (string) $this->client->getResponse()->getContent();
        $this->publish('pilot', $archive);
        self::assertResponseRedirects('/admin', 303);
        $this->client->followRedirect();
        self::assertSelectorTextSame(
            '#authentik-pilot',
            'http://localhost/pilot/avatar.png?email_hash=%(mail_hash)s',
        );
        $original = $this->image('/pilot/avatar.svg?seed=style-test');
        self::assertNotSame($original, $this->image('/comet/avatar.svg?seed=style-test'));
        self::assertStringNotContainsString('var(--', $original);
        $this->image('/pilot/avatar.jpg?size=23&seed=star', 'image/jpeg');

        $this->publish('pilot', $archive);
        self::assertResponseStatusCodeSame(422);
        $this->publish('pilot', 'not-an-archive', 'pilot');
        self::assertResponseStatusCodeSame(422);
        self::assertSame($original, $this->image('/pilot/avatar.svg?seed=style-test'));

        $this->publish('comet', $archive);
        self::assertResponseStatusCodeSame(422);
        $this->publish('other', $archive, 'comet');
        self::assertResponseStatusCodeSame(422);
        $this->client->request('POST', '/admin/styles', [
            '_token' => $token, 'action' => 'delete', 'previous' => 'comet', 'confirm' => 'on',
        ]);
        self::assertResponseStatusCodeSame(422);
        $this->client->request('GET', '/admin/styles/comet/assets');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('POST', '/admin/styles', [
            '_token' => $token, 'name' => 'pilot-v2', 'previous' => 'pilot',
        ]);
        self::assertResponseRedirects('/admin', 303);
        self::assertSame($original, $this->image('/pilot-v2/avatar.svg?seed=style-test'));
        $this->client->request('GET', '/pilot/avatar.svg?seed=style-test');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/admin/styles/pilot-v2/download');
        self::assertResponseHeaderSame('Content-Type', 'application/zip');
        $this->client->request('POST', '/admin/styles', [
            '_token' => $token, 'action' => 'delete', 'previous' => 'pilot-v2', 'confirm' => 'on',
        ]);
        self::assertResponseRedirects('/admin', 303);
        $this->client->request('GET', '/pilot-v2/avatar.svg?seed=style-test');
        self::assertResponseStatusCodeSame(404);
    }

    public function testArchiveErrorNamesTheInvalidSvgBeforePublication(): void
    {
        $this->setupAdmin();
        $path = tempnam(sys_get_temp_dir(), 'style-');
        self::assertIsString($path);
        try {
            file_put_contents($path, StyleArchive::download(StyleArchive::sample()));
            $archive = new \ZipArchive();
            self::assertTrue($archive->open($path));
            self::assertTrue($archive->addFromString('faces/invalid.svg', '<invalid/>'));
            self::assertTrue($archive->close());
            $this->publish('pilot', (string) file_get_contents($path));
            self::assertResponseStatusCodeSame(422);
            self::assertSelectorTextContains('[role="alert"]', 'faces/invalid.svg');
            $this->client->request('GET', '/pilot/avatar.svg?seed=style-test');
            self::assertResponseStatusCodeSame(404);
        } finally {
            unlink($path);
        }
    }

    public function testSingleAssetsRespectTheMinimumAndCanBeAddedOrRemoved(): void
    {
        $this->setupAdmin();
        $this->client->request('GET', '/admin/example.zip');
        $this->publish('test', (string) $this->client->getResponse()->getContent());
        $path = '/admin/styles/test/assets';
        $page = $this->client->request('GET', $path);
        $token = $page->filter('.asset-form input[name=_token]')->attr('value');
        self::assertSelectorCount(31, '.asset');
        $this->client->request('POST', $path, [
            '_token' => $token, 'action' => 'remove', 'path' => 'bodies/pilot.svg',
        ]);
        self::assertResponseStatusCodeSame(422);
        $this->client->request('POST', $path, ['_token' => $token, 'group' => 'faces'], [
            'asset' => new UploadedFile(
                dirname(__DIR__, 2) . '/assets/starter/faces/beam.svg',
                'new-face.svg',
                test: true,
            ),
        ]);
        self::assertResponseRedirects($path, 303);
        $this->client->followRedirect();
        self::assertSelectorCount(32, '.asset');
        $this->client->request('POST', $path, [
            '_token' => $token, 'action' => 'remove', 'path' => 'faces/new-face.svg',
        ]);
        self::assertResponseRedirects($path, 303);
        $this->client->followRedirect();
        self::assertSelectorCount(31, '.asset');
    }

    private function publish(string $name, string $archive, string $previous = ''): void
    {
        $page = $this->client->request('GET', '/admin');
        $token = $page->filter('form[action="/admin/styles"] input[name=_token]')->first()->attr('value');
        $path = tempnam(sys_get_temp_dir(), 'style-');
        self::assertIsString($path);
        try {
            file_put_contents($path, $archive);
            $this->client->request('POST', '/admin/styles', [
                '_token' => $token, 'name' => $name, 'previous' => $previous,
            ], ['archive' => new UploadedFile($path, 'style.zip', test: true)]);
        } finally {
            unlink($path);
        }
    }
}
