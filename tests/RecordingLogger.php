<?php

declare(strict_types=1);

namespace CloudflareSpf\Tests;

use Psr\Log\AbstractLogger;

class RecordingLogger extends AbstractLogger
{
    /** @var string[] */
    public $lines = [];

    public function log($level, $message, array $context = []): void
    {
        $this->lines[] = $level . ': ' . $message;
    }

    public function text(): string
    {
        return implode("\n", $this->lines);
    }
}
