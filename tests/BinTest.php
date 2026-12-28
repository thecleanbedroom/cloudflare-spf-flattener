<?php

declare(strict_types=1);

namespace CloudflareSpf\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BinTest extends TestCase
{
    #[DataProvider('commands')]
    public function testCommandIsAvailableAndFailsWithItsExitCode(string $arguments): void
    {
        $bin = escapeshellarg(__DIR__ . '/../bin/cloudflare-spf-flattener');
        exec(escapeshellarg(PHP_BINARY) . " $bin $arguments 2>&1", $output, $status);

        $this->assertSame(1, $status);
        $this->assertStringContainsString('Settings JSON file is not readable', implode("\n", $output));
    }

    public static function commands(): array
    {
        return ['account' => ['account:flatten missing.json'], 'zone' => ['zone:flatten missing.json a.com']];
    }
}
