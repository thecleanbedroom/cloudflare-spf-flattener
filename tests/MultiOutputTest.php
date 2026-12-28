<?php

declare(strict_types=1);

namespace CloudflareSpf\Tests;

use CloudflareSpf\Logger\MultiOutput;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;

class MultiOutputTest extends TestCase
{
    public function testDnsContentIsNotReadAsConsoleMarkup(): void
    {
        $output = new BufferedOutput();
        (new MultiOutput([$output]))->notice('content </error> <info>x</info>');

        $this->assertStringContainsString('content </error> <info>x</info>', $output->fetch());
    }
}
