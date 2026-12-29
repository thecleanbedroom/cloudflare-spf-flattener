<?php

declare(strict_types=1);

namespace CloudflareSpf\Logger;

use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

/**
 * For an attempt that is repeated if it fails: its errors stay visible, but do not count as errors of the run
 */
class ErrorsAsNotices extends AbstractLogger
{
    private const ERRORS = [LogLevel::EMERGENCY, LogLevel::ALERT, LogLevel::CRITICAL, LogLevel::ERROR];

    private LoggerInterface $logger;

    public function __construct(LoggerInterface $logger)
    {
        $this->logger = $logger;
    }

    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $this->logger->log(in_array($level, self::ERRORS, true) ? LogLevel::NOTICE : $level, $message, $context);
    }
}
