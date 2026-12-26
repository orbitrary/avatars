<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests\Style;

use Orbitrary\Analemma\Style\StyleArchive;
use Orbitrary\Analemma\Style\StylePack;
use Orbitrary\Analemma\Style\Styles;
use Orbitrary\Analemma\Tests\Account\BrowserCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class AdminTest extends BrowserCase
{
    public function testOneSuitOrbitCopyCanBePublishedAndAcceptsPngEdits(): void
    {
        $this->setupAdmin();
        // A single suit and a clear visor also fit PHP installations with a 2 MiB upload limit.
        $orbit = self::service(Styles::class)->load('orbit');
        $files = ['visors/clear.svg' => $orbit->files['visors/clear.svg']];
        foreach ($orbit->minimum() as $group => $min) {
            if ($group !== 'visors') {
                $files += array_slice($orbit->group($group), 0, $min, true);
            }
        }
        $copy = new StylePack($files);
        $this->publish('crew', StyleArchive::download($copy));
        self::assertResponseRedirects('/admin', 303);
        $portrait = $this->image('/orbit/avatar.svg?seed=style-test');
        self::assertSame($copy->files, self::service(Styles::class)->load('crew')->files);
        $this->image('/crew/avatar.svg?seed=style-test');
        $path = '/admin/styles/crew/assets';
        $page = $this->client->request('GET', $path);
        self::assertSelectorCount(35, '.asset');
        self::assertSelectorCount(23, '.asset img[src^="data:image/png"]');
        self::assertSelectorExists('input[value="visors/clear.svg"] ~ button[disabled]');
        $token = $page->filter('.asset-form input[name=_token]')->attr('value');
        $this->client->request('POST', $path, [
            '_token' => $token, 'action' => 'remove', 'path' => array_key_first($copy->group('primary')),
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role=alert]', 'Each suit');
        $this->client->request('POST', $path, ['_token' => $token, 'group' => 'faces'], [
            'asset' => new UploadedFile(
                dirname(__DIR__, 2) . '/assets/orbit/faces/comet.png',
                'star-cat.png',
                test: true,
            ),
        ]);
        self::assertResponseRedirects($path, 303);
        $this->client->request('GET', '/account?style=crew');
        self::assertSelectorTextSame('select[name=face] option[value="star-cat"]', 'Star cat');
        self::assertSelectorTextSame('select[name=visor] option[value="bare"]', 'No helmet');
        self::assertSelectorTextContains('[data-orbit-note]', 'embed PNG');
        self::assertSame($portrait, $this->image('/orbit/avatar.svg?seed=style-test'));
    }

    public function testPhpUploadLimitIsReportedSeparatelyFromAnInvalidZip(): void
    {
        $this->setupAdmin();
        $token = $this->client->getCrawler()->filter('form[action="/admin/styles"] input[name=_token]')->attr('value');
        $this->client->request('POST', '/admin/styles', ['_token' => $token, 'name' => 'crew'], [
            'archive' => new UploadedFile('', 'crew.zip', error: UPLOAD_ERR_INI_SIZE, test: true),
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role=alert]', 'upload_max_filesize');
    }

    public function testSproutCanBeDownloadedAndPublishedAsACustomCopy(): void
    {
        $this->client->request('GET', '/?style=sprout');
        self::assertSelectorTextSame('#style option[value="sprout"][selected]', 'Sprout');
        $portrait = $this->image('/sprout/avatar.svg?seed=style-test');
        self::assertNotSame($portrait, $this->image('/pilot/avatar.svg?seed=style-test'));
        $this->image('/sprout/avatar.png?seed=style-test&size=100', 'image/png');
        $this->image('/sprout/avatar.jpg?size=23&seed=star', 'image/jpeg');

        $this->setupAdmin();
        self::assertSelectorExists('a[href="/admin/styles/sprout/download"]');
        $this->client->request('GET', '/admin/styles/sprout/assets');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/admin/styles/sprout/download');
        self::assertResponseHeaderSame('Content-Type', 'application/zip');
        self::assertResponseHeaderSame('Content-Disposition', 'attachment; filename="sprout.zip"');
        $this->publish('garden', (string) $this->client->getResponse()->getContent());
        self::assertResponseRedirects('/admin', 303);
        self::assertSame($portrait, $this->image('/garden/avatar.svg?seed=style-test'));
        $this->client->request('GET', '/admin/styles/garden/assets');
        self::assertSelectorCount(86, '.asset');
    }

    public function testFullArchiveLifecycleAndBuiltInProtection(): void
    {
        $this->client->request('GET', '/?style=pilot');
        self::assertSelectorTextSame('#style option[value="pilot"][selected]', 'Pilot');
        $this->image('/pilot/avatar.png?seed=style-test&size=100', 'image/png');
        $this->setupAdmin();
        $token = $this->client->getCrawler()->filter('form[action="/admin/styles"] input[name=_token]')->attr('value');
        $this->client->request('GET', '/admin/styles/pilot/download');
        self::assertResponseHeaderSame('Content-Type', 'application/zip');
        $archive = (string) $this->client->getResponse()->getContent();
        $this->client->request('GET', '/admin');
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
        $this->publish('pilot-copy', $archive);
        self::assertResponseRedirects('/admin', 303);
        $this->publish('pilot-copy', 'not-an-archive', 'pilot-copy');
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
            '_token' => $token, 'name' => 'pilot-v2', 'previous' => 'pilot-copy',
        ]);
        self::assertResponseRedirects('/admin', 303);
        self::assertSame($original, $this->image('/pilot-v2/avatar.svg?seed=style-test'));
        $this->client->request('GET', '/pilot-copy/avatar.svg?seed=style-test');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/admin/styles/pilot-v2/download');
        self::assertResponseHeaderSame('Content-Type', 'application/zip');
        $this->client->request('POST', '/admin/styles', [
            '_token' => $token, 'action' => 'delete', 'previous' => 'pilot-v2', 'confirm' => 'on',
        ]);
        self::assertResponseRedirects('/admin', 303);
        $this->client->request('GET', '/pilot-v2/avatar.svg?seed=style-test');
        self::assertResponseStatusCodeSame(404);

        self::assertSame($original, $this->image('/pilot/avatar.svg?seed=style-test'));
        $this->client->request('GET', '/admin/styles/pilot/assets');
        self::assertResponseStatusCodeSame(404);
    }

    public function testArchiveErrorNamesTheInvalidSvgBeforePublication(): void
    {
        $this->setupAdmin();
        $path = tempnam(sys_get_temp_dir(), 'style-');
        self::assertIsString($path);
        try {
            file_put_contents($path, StyleArchive::download(StyleArchive::bundled('pilot')));
            $archive = new \ZipArchive();
            self::assertTrue($archive->open($path));
            self::assertTrue($archive->addFromString('faces/invalid.svg', '<invalid/>'));
            self::assertTrue($archive->close());
            $this->publish('invalid', (string) file_get_contents($path));
            self::assertResponseStatusCodeSame(422);
            self::assertSelectorTextContains('[role="alert"]', 'faces/invalid.svg');
            $this->client->request('GET', '/invalid/avatar.svg?seed=style-test');
            self::assertResponseStatusCodeSame(404);
        } finally {
            unlink($path);
        }
    }

    public function testSingleAssetsRespectTheMinimumAndCanBeAddedOrRemoved(): void
    {
        $this->setupAdmin();
        $sample = StyleArchive::bundled('pilot');
        $minimum = [];
        foreach (StylePack::MINIMUM as $group => $count) {
            $minimum += array_slice($sample->group($group), 0, $count, true);
        }
        $this->publish('test', StyleArchive::download(new StylePack($minimum)));
        $path = '/admin/styles/test/assets';
        $page = $this->client->request('GET', $path);
        $token = $page->filter('.asset-form input[name=_token]')->attr('value');
        self::assertSelectorCount(31, '.asset');
        $this->client->request('POST', $path, [
            '_token' => $token, 'action' => 'remove', 'path' => array_key_first($minimum),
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
