<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests\Web;

use Orbitrary\Analemma\Account\Accounts;
use Orbitrary\Analemma\Account\Portraits;
use Orbitrary\Analemma\Configuration\Settings;
use Orbitrary\Analemma\Style\Styles;
use Orbitrary\Analemma\Tests\Account\BrowserCase;
use Orbitrary\Analemma\Web\ImageSource;

final class DefaultAvatarTest extends BrowserCase
{
    private string $config;
    private ?string $original;

    protected function setUp(): void
    {
        parent::setUp();
        $directory = self::getContainer()->getParameter('kernel.cache_dir');
        self::assertIsString($directory);
        $this->config = $directory . '/test-storage/settings.json';
        $this->original = is_file($this->config) ? (string) file_get_contents($this->config) : null;
    }

    protected function tearDown(): void
    {
        if ($this->original !== null) {
            file_put_contents($this->config, $this->original);
        } elseif (is_file($this->config)) {
            unlink($this->config);
        }
        parent::tearDown();
    }

    public function testAdminDefaultAndExplicitStyleHaveSeparateUrlsAndRevalidate(): void
    {
        $url = '/avatar.svg?seed=anonymous';
        $comet = $this->image($url);
        $etag = $this->client->getResponse()->getEtag();
        $this->setupAdmin();
        self::assertSelectorTextSame('#authentik_root', 'http://localhost/avatar.png?email_hash=%(mail_hash)s');
        self::assertSelectorExists('#ANALEMMA_DEFAULT_STYLE option[value=comet][selected]');
        $this->client->submit($this->client->getCrawler()->filter('#style-settings')->form(), [
            'ANALEMMA_DEFAULT_STYLE' => 'pilot',
        ]);
        self::assertResponseRedirects('/admin#styles', 303);
        $this->client->followRedirect();
        self::assertSelectorExists('#ANALEMMA_DEFAULT_STYLE option[value=pilot][selected]');
        $pilot = $this->image('/pilot' . $url);
        self::assertNotSame($comet, $pilot);
        $this->client->request('GET', $url, server: ['HTTP_IF_NONE_MATCH' => $etag]);
        self::assertResponseIsSuccessful();
        self::assertSame($pilot, $this->client->getResponse()->getContent());
        self::assertNotSame($etag, $this->client->getResponse()->getEtag());
        self::assertSame($comet, $this->image('/comet' . $url));
        self::service(Settings::class)->save(['ANALEMMA_STYLE_VISIBILITY' => 'pilot:disabled']);
        self::assertSame($comet, $this->image($url));
        $this->client->request('GET', '/pilot' . $url);
        self::assertResponseStatusCodeSame(404);
    }

    public function testAutomaticSvgLinksCanStillReachHiddenHybridStyles(): void
    {
        $settings = self::service(Settings::class);
        $settings->save(['ANALEMMA_STYLE_VISIBILITY' => 'orbit:hidden']);
        $this->client->request('GET', '/?format=svg');
        self::assertSelectorNotExists('select[name=style] option[value=orbit]');
        self::assertSelectorTextContains('#format-hint:not([hidden])', 'embed PNG');

        $settings->save(['ANALEMMA_STYLE_VISIBILITY' => 'orbit:disabled']);
        $this->client->request('GET', '/?format=svg');
        self::assertSelectorExists('#format-hint[hidden]');
        self::assertSelectorNotExists('select[name=style] option[data-hybrid]');
    }

    public function testOneLinkFollowsSavedPartsAndUploadAcrossDefaultChanges(): void
    {
        self::service(Settings::class)->save(['ANALEMMA_DEFAULT_STYLE' => 'pilot']);
        $url = '/avatar.svg?seed=' . self::EMAIL;
        $first = $this->image($url);
        self::assertSame($first, $this->image('/pilot' . $url));
        $this->register();
        self::assertSame($first, $this->image($url));
        $page = $this->client->request('GET', '/account?style=sprout');
        self::assertSelectorCount(2, 'button[data-roll-color]');
        self::assertSelectorExists('button[data-roll-color][aria-label="Randomize Color 2"]');
        $choices = [
            'body' => 'cactus', 'face' => 'giggles', 'prop' => 'mug', 'background' => 'dawn',
            'pose' => 'left', 'color1' => 'iris', 'color2' => 'mint',
        ];
        $form = $page->selectButton('Save avatar')->form();
        $this->client->request('GET', '/account/preview', ['style' => 'sprout', 'seed' => 'first'] + $choices);
        self::assertResponseIsSuccessful();
        $preview = $this->client->getResponse()->getContent();
        $this->client->submit($form, ['seed' => 'first', 'alias' => 'little-star'] + $choices);
        self::assertResponseRedirects('/account?status=saved', 303);
        $page = $this->client->followRedirect();
        self::assertSelectorTextSame('#account-url', 'http://localhost/avatar.png?seed=little-star');
        self::assertSelectorExists('#style option[value=sprout][selected]');
        foreach ($choices as $field => $value) {
            self::assertSelectorExists("select[name=$field] option[value=$value][selected]");
        }
        $reset = $page->selectButton('Reset to generated avatar')->form();
        $custom = $this->image($url);
        self::assertSame($preview, $this->image('/avatar.png?seed=little-star', 'image/png'));
        self::assertSame($custom, $this->image('/sprout' . $url));
        self::assertSame($custom, $this->image('/avatar.svg?email_hash=' . md5(self::EMAIL)));
        self::assertSame($custom, $this->image('/avatar.svg?email_hash=' . hash('sha256', self::EMAIL)));
        self::assertSame($custom, $this->image('/avatar.svg?seed=little-star'));
        self::assertSame($this->image('/pilot/avatar.svg?seed=first'), $this->image('/pilot' . $url));
        self::service(Settings::class)->save(['ANALEMMA_DEFAULT_STYLE' => 'comet']);
        self::assertSame($custom, $this->image($url));
        $user = self::service(Accounts::class)->email(self::EMAIL);
        self::assertNotNull($user);
        $portraits = self::service(Portraits::class);
        $portraits->picture($user, new ImageSource('svg', '<svg width="12" height="12"><circle r="3"/></svg>'));
        $upload = $this->image($url);
        self::assertNotSame($custom, $upload);
        self::assertSame($upload, $this->image('/pilot' . $url));
        $this->client->request('GET', '/missing' . $url);
        self::assertResponseStatusCodeSame(404);
        $portraits->picture($user, null);
        self::assertSame($custom, $this->image($url));
        $this->client->submit($reset);
        self::assertResponseRedirects('/account?status=reset', 303);
        self::assertSame($this->image('/comet' . $url), $this->image('/avatar.svg?seed=little-star'));
    }

    public function testRenamingOrDeletingAnUploadedPackAlsoUpdatesStyleSettings(): void
    {
        $styles = self::service(Styles::class);
        $settings = self::service(Settings::class);
        $pack = $styles->load('rover');
        $styles->save('pup', $pack);
        $styles->save('kitty', $pack);
        $settings->save(['ANALEMMA_DEFAULT_STYLE' => 'pup', 'ANALEMMA_STYLE_VISIBILITY' => 'kitty:disabled']);
        $styles->save('dog', $pack, 'pup');
        $styles->save('cat', $pack, 'kitty');
        self::assertSame('dog', $styles->visibility()->default);
        self::assertFalse($styles->visibility()->published('cat'));
        $styles->delete('dog');
        $styles->delete('cat');
        $styles->save('dog', $pack);
        $styles->save('cat', $pack);
        self::assertSame('comet', $settings->get('ANALEMMA_DEFAULT_STYLE'));
        self::assertSame('', $settings->get('ANALEMMA_STYLE_VISIBILITY'));
        self::assertSame('comet', $styles->visibility()->default);
        self::assertTrue($styles->visibility()->published('cat'));
    }

    public function testAliasAloneFollowsTheDefaultAndExplicitCometPinsIt(): void
    {
        $this->register();
        $page = $this->client->followRedirect();
        $this->client->submit($page->selectButton('Save avatar')->form(), ['alias' => 'stella']);
        self::service(Settings::class)->save(['ANALEMMA_DEFAULT_STYLE' => 'pilot']);
        $url = '/avatar.svg?seed=stella';
        self::assertSame($this->image('/pilot' . $url), $this->image($url));
        $page = $this->client->request('GET', '/account?style=comet');
        $this->client->submit($page->selectButton('Save avatar')->form());
        self::assertSame($this->image('/comet' . $url), $this->image($url));
        self::assertNotSame($this->image('/pilot' . $url), $this->image($url));
    }

    public function testACustomFeaturePinsTheActiveStyleAndAStaleFormCannotOverwriteIt(): void
    {
        self::service(Settings::class)->save(['ANALEMMA_DEFAULT_STYLE' => 'sprout']);
        $this->register();
        $page = $this->client->followRedirect();
        self::assertSelectorExists('#style option[value=""][selected]');
        $form = $page->selectButton('Save avatar')->form();
        $this->client->submit($form, ['body' => 'tide']);
        $page = $this->client->followRedirect();
        self::assertSelectorExists('#style option[value=sprout][selected]');
        self::assertSelectorExists('select[name=body] option[value=tide][selected]');
        $url = '/avatar.svg?seed=' . self::EMAIL;
        $personal = $this->image($url);
        self::service(Settings::class)->save(['ANALEMMA_DEFAULT_STYLE' => 'rover']);
        self::assertSame($personal, $this->image($url));
        $this->client->submit($form, ['body' => 'sunny']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role=alert]', 'The style has changed');
        self::assertSame($personal, $this->image($url));
    }

    public function testHiddenAndDisabledStylesPreserveTheSavedDesign(): void
    {
        $this->setupAdmin();
        $page = $this->client->request('GET', '/account?style=rover');
        $this->client->submit($page->selectButton('Save avatar')->form(), ['body' => 'owl', 'face' => 'wink']);
        $url = '/avatar.svg?seed=' . self::EMAIL;
        $personal = $this->image($url);
        $before = $this->client->getResponse()->getEtag();
        self::assertSame($personal, $this->image('/rover' . $url));

        $this->setRoverVisibility('hidden');
        self::assertSame($personal, $this->image($url));
        self::assertSame($personal, $this->image('/rover' . $url));
        $this->client->request('GET', '/');
        self::assertSelectorNotExists('#style option[value=rover]');
        $this->client->request('GET', '/account');
        self::assertSelectorExists('#style option[value=rover][selected]');

        $this->setRoverVisibility('disabled');
        $this->client->request('HEAD', '/rover' . $url, server: ['HTTP_IF_NONE_MATCH' => $before]);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/rover' . $url);
        self::assertResponseStatusCodeSame(404);
        self::assertSame($this->image('/comet' . $url), $this->image($url));
        $page = $this->client->request('GET', '/account');
        self::assertSelectorNotExists('#style option[value=rover]');
        $this->client->submit($page->selectButton('Save avatar')->form(), ['alias' => 'atlas']);
        $this->client->request('GET', '/admin/styles/rover/preview');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/svg+xml');
        $this->setRoverVisibility('visible');
        self::assertSame($personal, $this->image('/avatar.svg?seed=atlas'));
    }

    private function setRoverVisibility(string $mode): void
    {
        $page = $this->client->request('GET', '/admin');
        $this->client->submit($page->filter('#style-settings')->form(), [
            'ANALEMMA_STYLE_VISIBILITY[rover]' => $mode,
        ]);
        self::assertResponseRedirects('/admin#styles', 303);
    }

    public function testAHiddenStyleCannotBeNewlySelectedAndInvalidChoicesAreRejected(): void
    {
        self::service(Settings::class)->save(['ANALEMMA_STYLE_VISIBILITY' => 'pilot:hidden']);
        $this->register();
        $url = '/avatar.svg?seed=' . self::EMAIL;
        $original = $this->image($url);
        $page = $this->client->request('GET', '/account');
        self::assertSelectorNotExists('#style option[value=pilot]');
        $token = $page->filter('#avatar-form input[name=_token]')->attr('value');
        $invalid = [
            ['style' => 'pilot'], ['style' => 'unpublished'], ['style' => 'sprout', 'body' => 'bob'],
            ['style' => 'rover', 'color1' => 'red'], ['style' => 'rover', 'pose' => ['left']],
        ];
        foreach ($invalid as $values) {
            $this->client->request('GET', '/account/preview', $values);
            self::assertResponseStatusCodeSame(400);
            $this->client->request('POST', '/account', ['_token' => $token] + $values);
            self::assertResponseStatusCodeSame(422);
            self::assertSame($original, $this->image($url));
        }
        $this->client->request('GET', '/account/options?style=pilot');
        self::assertResponseStatusCodeSame(404);
    }
}
