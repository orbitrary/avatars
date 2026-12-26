<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests;

use Orbitrary\Comet\Avatar;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class CliTest extends TestCase
{
    private const CLI = __DIR__ . '/../bin/analemma';

    public function testArgumentAndStandardInputGiveTheSameStandalonePortrait(): void
    {
        $argument = new Process([PHP_BINARY, self::CLI, 'orbit-42']);
        $stdin = new Process([PHP_BINARY, self::CLI], input: "orbit-42\n");
        $expected = Avatar::svg('orbit-42');
        self::assertSame($expected, $argument->mustRun()->getOutput());
        self::assertSame($expected, $stdin->mustRun()->getOutput());
    }

    public function testBatchLeavesExistingFilesAloneAndReportsErrorsOnStandardError(): void
    {
        $directory = sys_get_temp_dir() . '/analemma-' . bin2hex(random_bytes(6));
        $command = [PHP_BINARY, self::CLI, '--batch', $directory, '2'];
        try {
            self::assertSame('', (new Process($command))->mustRun()->getOutput());
            $first = $directory . '/comet-0001.svg';
            $second = $directory . '/comet-0002.svg';
            self::assertSame(Avatar::svg('sample-0'), file_get_contents($first));
            self::assertFileExists($second);
            file_put_contents($first, 'keep');
            $again = new Process($command);
            self::assertNotSame(0, $again->run());
            self::assertSame('', $again->getOutput());
            self::assertStringContainsString('empty', $again->getErrorOutput());
            self::assertSame('keep', file_get_contents($first));
        } finally {
            foreach (glob($directory . '/*.svg') ?: [] as $file) {
                unlink($file);
            }
            if (is_dir($directory)) {
                rmdir($directory);
            }
        }
    }
}
