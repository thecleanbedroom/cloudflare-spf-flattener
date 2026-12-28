<?php

declare(strict_types=1);

namespace CloudflareSpf\Logger;

class LogLine
{
    public static function format(string $level, string $message, array $context = []): string
    {
        $line = strtoupper($level) . ': ' . $message;
        if ($context !== []) {
            $line .= ' ' . (json_encode($context) ?: '(context could not be encoded)');
        }
        return $line;
    }
}
