<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests\Account;

use InvalidArgumentException;
use Orbitrary\Analemma\Account\PictureUpload;
use Orbitrary\Analemma\Style\StyleArchive;
use Orbitrary\Analemma\Web\ImageRenderer;
use Orbitrary\Comet\Avatar;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class PictureTest extends BrowserCase
{
    private const SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 23 23">'
        . '<rect width="23" height="23" fill="#ed2020"/></svg>';

    /** @return iterable<array{string}> */
    public static function formats(): iterable
    {
        yield ['png'];
        yield ['jpg'];
        yield ['svg'];
    }

    #[DataProvider('formats')]
    public function testProfilePictureOverridesGeneratorUntilRemoved(string $format): void
    {
        $this->register();
        $url = '/comet/avatar.svg?seed=' . self::EMAIL;
        $before = $this->image($url);
        $page = $this->client->request('GET', '/account');
        $csrf = $page->filter('form[action="/account/picture"] input[name=_token]')->attr('value');
        $path = $this->file($format === 'svg' ? self::SVG : self::bitmap($format));
        try {
            $this->client->request('POST', '/account/picture', ['_token' => $csrf], [
                'picture' => new UploadedFile($path, 'test.' . $format, 'text/plain', test: true),
            ]);
            self::assertResponseRedirects('/account', 303);
            $page = $this->client->followRedirect();
            $delete = $page->selectButton('Remove picture')->form();
            self::assertSelectorTextContains('#account-url', '/avatar.' . $format . '?seed=');
            $svg = $this->image($url . '&size=131');
            self::assertStringContainsString('width="131" height="131"', $svg);
            self::assertSame($format === 'svg', str_contains($svg, '<rect'));
            self::assertStringNotContainsString('Comet', $svg);
            foreach (['png' => 'image/png', 'jpg' => 'image/jpeg'] as $type => $mime) {
                $data = $this->image("/comet/avatar.$type?size=131&seed=" . self::EMAIL, $mime);
                self::assertSame($data, $this->image("/avatar.$type?size=131&seed=" . self::EMAIL, $mime));
                $bitmap = imagecreatefromstring($data);
                self::assertNotFalse($bitmap);
                self::assertSame(131, imagesx($bitmap));
                self::assertSame(131, imagesy($bitmap));
                $pixel = imagecolorat($bitmap, 65, 65);
                self::assertIsInt($pixel);
                if ($type === $format || $format === 'svg') {
                    self::assertGreaterThan(210, ($pixel >> 16) & 255);
                    self::assertLessThan(60, $pixel & 255);
                } else {
                    self::assertSame($type === 'png' ? 0x7f000000 : 0xffffff, $pixel);
                }
            }

            $this->client->submit($delete);
            self::assertResponseRedirects('/account', 303);
            self::assertSame($before, $this->image($url));
        } finally {
            unlink($path);
        }
    }

    public function testDownloadedCometAndCustomStyleSvgsCanBeReusedAsProfilePictures(): void
    {
        $drawings = [Avatar::svg('sample')];
        foreach (array_keys(StyleArchive::BUNDLED) as $style) {
            $drawings[] = StyleArchive::bundled($style)->draw('sample');
        }
        foreach ($drawings as $drawing) {
            $path = $this->file($drawing);
            try {
                $image = PictureUpload::read(new UploadedFile($path, 'avatar.svg', test: true));
                self::assertSame('svg', $image->format);
                $bitmap = self::service(ImageRenderer::class)->render($image, 'png', 84);
                $original = new \Orbitrary\Analemma\Web\ImageSource('svg', $drawing);
                self::assertSame(self::service(ImageRenderer::class)->render($original, 'png', 84), $bitmap);
            } finally {
                unlink($path);
            }
        }
    }

    public function testRejectsOversizeAndMislabelledImages(): void
    {
        $invalid = [
            ['png', self::bitmap('jpg')],
            ['svg', str_replace('23 23', '1025 23', self::SVG)],
            ['jpg', self::bitmap('jpg', 1025)],
            ['gif', 'GIF89a'],
            ['svg', self::SVG . str_repeat(' ', PictureUpload::MAX_BYTES)],
        ];
        foreach ($invalid as [$extension, $content]) {
            $path = $this->file($content);
            try {
                PictureUpload::read(new UploadedFile($path, 'test.' . $extension, test: true));
                self::fail('Unexpected valid image.');
            } catch (InvalidArgumentException $exception) {
                self::assertStringStartsWith('error.picture', $exception->getMessage());
            } finally {
                unlink($path);
            }
        }
    }

    private function file(string $data): string
    {
        $path = tempnam(sys_get_temp_dir(), 'upload-');
        self::assertIsString($path);
        file_put_contents($path, $data);

        return $path;
    }

    private static function bitmap(string $format, int $width = 65): string
    {
        $img = imagecreatetruecolor(max(1, $width), 39);
        self::assertNotFalse($img);
        imagefill($img, 0, 0, 0xed2020);

        return ImageRenderer::encode($img, $format);
    }
}
