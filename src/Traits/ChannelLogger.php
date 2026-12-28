<?php

declare(strict_types=1);

namespace CloudflareSpf\Traits;

use Psr\Log\LoggerInterface;
use Psr\Log\LoggerTrait;
use Psr\Log\NullLogger;

/**
 * Forwards log messages to the logger that was set, if any
 */
trait ChannelLogger
{
    use LoggerTrait;

    protected ?LoggerInterface $logger = null;

    public function setLogger(LoggerInterface $logger): self
    {
        $this->logger = $logger;
        return $this;
    }

    public function logger(): LoggerInterface
    {
        return $this->logger ?? new NullLogger();
    }

    /**
     * @param mixed $level
     * @param string $message
     */
    public function log($level, $message, array $context = []): void
    {
        $this->logger()->log($level, $message, $context);
    }
}
