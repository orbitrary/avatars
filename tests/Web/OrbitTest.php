<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests\Web;

use Orbitrary\Analemma\Style\Styles;
use Orbitrary\Analemma\Tests\Account\BrowserCase;
use Orbitrary\Analemma\Web\ImageRenderer;
use Orbitrary\Analemma\Web\ImageSource;

final class OrbitTest extends BrowserCase
{
    public function testThePlaygroundExplainsEmbeddedPngsAndKeepsTheSvgDownload(): void
    {
        $this->client->request('GET', '/?style=orbit&format=svg&lang=de');
        self::assertSelectorTextSame('option[value="orbit"][selected]', 'Orbit');
        self::assertSelectorTextContains('#format-hint:not([hidden])', 'PNG-Bilder');
        self::assertSelectorExists('[download="orbit-avatar.svg"]');
        self::assertSelectorTextContains('#image-url', '/orbit/avatar.svg?');
        $this->client->request('GET', '/?style=orbit&format=png');
        self::assertSelectorExists('#format-hint[hidden]');
        $this->client->request('GET', '/?style=pilot&format=svg');
        self::assertSelectorExists('#format-hint[hidden]');
        self::assertSelectorExists('[download="pilot-avatar.svg"]');
    }

    public function testTheFormatHintFollowsTheArtworkWhenReplacingACustomStyle(): void
    {
        $styles = self::service(Styles::class);
        $custom = '/?style=crew&format=svg';
        $styles->save('crew', $styles->load('pilot'));
        $this->client->request('GET', $custom);
        self::assertSelectorExists('#format-hint[hidden]');
        self::assertSelectorNotExists('select[name=format][aria-describedby]');

        $styles->save('crew', $styles->load('orbit'), 'crew');
        $this->client->request('GET', $custom);
        self::assertSelectorTextContains('#format-hint:not([hidden])', 'embed PNG');
        self::assertSelectorExists('select[name=format][aria-describedby="format-hint"]');
        self::assertSelectorExists('[download="crew-avatar.svg"]');

        $styles->save('crew', $styles->load('rover'), 'crew');
        $this->client->request('GET', $custom);
        self::assertSelectorExists('#format-hint[hidden]');
    }

    public function testEveryReflectionKeepsTheChosenFaceVisibleAtIconSize(): void
    {
        $pack = self::service(Styles::class)->load('orbit');
        $renderer = self::service(ImageRenderer::class);
        foreach (array_diff($pack->options()['visor'], ['bare', 'clear']) as $visor) {
            $portraits = [];
            foreach (['comet', 'lana'] as $face) {
                $svg = $pack->draw('visor', [
                    'body' => 'lynx-graphite', 'visor' => $visor, 'face' => $face,
                    'prop' => 'none', 'special' => 'none',
                ]);
                // An opaque overlay would hide a correctly embedded head in the rendered image.
                $png = $renderer->render(new ImageSource('svg', $svg), 'png', 64);
                $portraits[] = hash('sha256', $png);
            }
            self::assertNotSame($portraits[0], $portraits[1], $visor);
        }
    }

    public function testAProfileCanSwitchToOrbitWithoutChangingItsSvgLink(): void
    {
        $url = '/avatar.svg?seed=' . self::EMAIL;
        $first = $this->image($url);
        $etag = $this->client->getResponse()->getEtag();
        $this->register();
        $page = $this->client->request('GET', '/account?style=orbit');
        self::assertSelectorTextContains('[data-orbit-note]', 'embed PNG');
        self::assertSelectorTextSame('select[name=face] option[value=comet]', 'Comet');
        self::assertSelectorCount(9, '#appearance select');
        $choices = [
            'face' => 'comet', 'body' => 'lynx-graphite', 'visor' => 'ice', 'prop' => 'duck', 'special' => 'scarf',
            'background' => 'earth', 'pose' => 'look-left', 'color1' => 'blue', 'color2' => 'gold',
        ];
        $this->client->submit($page->selectButton('Save avatar')->form(), $choices);
        self::assertResponseRedirects('/account?status=saved', 303);
        $this->client->followRedirect();
        foreach ($choices as $field => $value) {
            self::assertSelectorExists("select[name=$field] option[value=\"$value\"][selected]");
        }

        $this->client->request('GET', $url, server: ['HTTP_IF_NONE_MATCH' => $etag]);
        self::assertResponseIsSuccessful();
        $svg = (string) $this->client->getResponse()->getContent();
        self::assertNotSame($etag, $this->client->getResponse()->getEtag());
        $policy = $this->client->getResponse()->headers->get('Content-Security-Policy');
        self::assertStringContainsString('img-src data:', (string) $policy);
        self::assertSame(5, substr_count($svg, 'data:image/png;base64,'));
        $pack = self::service(Styles::class)->load('orbit');
        $image = new ImageSource('svg', $pack->draw('fixed', $choices));
        self::assertSame($image->svg(512), $svg);
        self::assertSame($svg, $this->image('/orbit' . $url));
        self::assertSame($first, $this->image('/comet' . $url));
        foreach (['png' => IMAGETYPE_PNG, 'jpg' => IMAGETYPE_JPEG] as $format => $type) {
            $link = "/avatar.$format?seed=" . self::EMAIL . '&size=64';
            $data = $this->image($link, ImageSource::TYPES[$format]);
            self::assertSame($data, $this->image('/orbit' . $link, ImageSource::TYPES[$format]));
            $info = getimagesizefromstring($data);
            self::assertIsArray($info);
            self::assertSame([64, 64, $type], array_slice($info, 0, 3));
        }
    }
}
