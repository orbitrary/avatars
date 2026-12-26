<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests\Style;

use Orbitrary\Analemma\Style\StyleArchive;
use Orbitrary\Analemma\Style\StylePack;
use Orbitrary\Analemma\Style\SvgArtwork;
use PHPUnit\Framework\TestCase;

final class PilotPoseTest extends TestCase
{
    public function testTheFaceAndGlassesFollowTheSameHeadPose(): void
    {
        $pack = $this->withGlasses();
        $poses = [];
        for ($i = 0; $i < 64; ++$i) {
            $svg = $pack->draw('portrait-' . $i);
            self::assertStringNotContainsString('data-pose', $svg);
            preg_match_all('/<g transform="(rotate\([^)]+\)(?: translate\([^)]+\))?)"/', $svg, $matches);
            self::assertCount(4, $matches[1]);
            [$head, $nose, $face, $glasses] = $matches[1];
            self::assertStringStartsWith($head, $face);
            self::assertSame($nose, $face);
            self::assertSame($face, $glasses);
            $poses[$face] = true;
        }
        self::assertCount(8, $poses);
        self::assertNotEmpty(SvgArtwork::clean($pack->draw('portrait-1')));
    }

    private function withGlasses(): StylePack
    {
        $files = StyleArchive::bundled('pilot')->files;
        $selection = [
            'bodies' => 'pilot', 'faces' => 'wink', 'props' => 'glasses', 'backgrounds' => 'orbit',
        ];
        $fixed = [];
        foreach ($selection as $group => $name) {
            for ($i = 0; $i < StylePack::MINIMUM[$group]; ++$i) {
                $fixed["$group/$i.svg"] = $files["$group/$name.svg"];
            }
        }

        return new StylePack($fixed);
    }

    public function testClothingAndBackgroundsDoNotFollowTheHead(): void
    {
        $pack = StyleArchive::bundled('pilot');
        $headwear = ['aviator', 'beanie', 'beret', 'catband', 'crown', 'flower', 'phones', 'visor'];
        foreach ($pack->files as $path => $source) {
            $name = pathinfo($path, PATHINFO_FILENAME);
            $pose = match (dirname($path)) {
                'bodies' => 'head',
                'faces' => 'face',
                'props' => $name === 'glasses' ? 'face' : (in_array($name, $headwear, true) ? 'head' : null),
                default => null,
            };
            if ($pose === null) {
                self::assertStringNotContainsString('data-pose', $source, $path);
            } else {
                self::assertStringContainsString('data-pose="' . $pose . '"', $source, $path);
            }
        }
    }

    public function testTheShirtStaysOutsideMovingGroupsForEveryBody(): void
    {
        $document = new \DOMDocument();
        foreach (StyleArchive::bundled('pilot')->group('bodies') as $path => $svg) {
            self::assertTrue($document->loadXML($svg));
            $query = new \DOMXPath($document);
            self::assertSame(1.0, $query->evaluate('count(//*[@fill="var(--color-1)"])'), $path);
            self::assertSame(0.0, $query->evaluate('count(//*[@data-pose]//*[@fill="var(--color-1)"])'), $path);
        }
    }
}
