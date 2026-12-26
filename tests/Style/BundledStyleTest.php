<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests\Style;

use Orbitrary\Analemma\Database;
use Orbitrary\Analemma\Style\StyleArchive;
use Orbitrary\Analemma\Style\Styles;
use Orbitrary\Analemma\Tests\Account\BrowserCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class BundledStyleTest extends BrowserCase
{
    /** @return iterable<array{string}> */
    public static function names(): iterable
    {
        foreach (['comet', ...array_keys(StyleArchive::BUNDLED)] as $name) {
            yield [$name];
        }
    }

    #[DataProvider('names')]
    public function testTheAdminCanOnlyDownloadBundledLayersAndCannotEditThem(string $style): void
    {
        $this->setupAdmin();
        self::assertSelectorNotExists('a[href="/admin/styles/' . $style . '/assets"]');
        self::assertSelectorNotExists('input[name=previous][value="' . $style . '"]');
        $page = $this->client->getCrawler();
        $token = $page->filter('form[action="/admin/styles"] input[name=_token]')->attr('value');
        $original = $this->image("/$style/avatar.svg?seed=unmodified");
        $invalid = [
            ['previous' => $style, 'action' => 'delete', 'confirm' => 'on'],
            ['previous' => $style, 'name' => 'replacement'],
            ['name' => $style],
        ];
        foreach ($invalid as $values) {
            $this->client->request('POST', '/admin/styles', ['_token' => $token] + $values);
            self::assertResponseStatusCodeSame(422);
            self::assertSelectorTextContains('[role=alert]', 'read only');
        }
        foreach (['GET', 'POST'] as $method) {
            $this->client->request($method, "/admin/styles/$style/assets");
            self::assertResponseStatusCodeSame(404);
        }
        self::assertSame($original, $this->image("/$style/avatar.svg?seed=unmodified"));
        self::assertSame(0, self::service(Database::class)->run('SELECT count(*) FROM styles')->fetchColumn());

        $this->client->request('GET', "/admin/styles/$style/download");
        if ($style === 'comet') {
            self::assertResponseStatusCodeSame(404);
        } else {
            self::assertResponseHeaderSame('Content-Type', 'application/zip');
            self::assertResponseHeaderSame('Content-Disposition', 'attachment; filename="' . $style . '.zip"');
        }
    }

    public function testCopiesUseFileNamesAndSurviveRenamingWithTheSamePersonalLink(): void
    {
        $styles = self::service(Styles::class);
        $original = $styles->load('sprout');
        $pack = $original->update('faces/Friendly-smile.svg', $original->files['faces/glow.svg'])
            ->update('faces/label.svg', $original->files['faces/glow.svg']);
        $styles->save('plants', $pack);
        $this->register();
        $page = $this->client->request('GET', '/account?style=plants');
        self::assertSelectorTextSame('select[name=face] option[value="Friendly-smile"]', 'Friendly smile');
        self::assertSelectorTextSame('select[name=face] option[value=label]', 'Label');
        $this->client->submit($page->selectButton('Save avatar')->form(), [
            'face' => 'Friendly-smile', 'body' => 'berry', 'color1' => 'mint', 'color2' => 'mint',
        ]);
        self::assertResponseRedirects('/account?status=saved', 303);
        $url = '/avatar.svg?seed=' . self::EMAIL;
        $original = $this->image($url);
        $styles->save('garden', $pack, 'plants');
        self::assertSame($original, $this->image($url));
        self::assertSame($original, $this->image('/garden' . $url));

        $styles->save('garden', $pack->update('faces/Friendly-smile.svg', null), 'garden');
        $this->client->request('GET', '/account');
        self::assertSelectorNotExists('select[name=face] option[selected]');
        self::assertSelectorExists('select[name=body] option[value=berry][selected]');
        $styles->delete('garden');
        self::assertSame($this->image('/comet' . $url), $this->image($url));
        $styles->save('garden', $pack);
        self::assertSame($this->image('/comet' . $url), $this->image($url));
    }
}
