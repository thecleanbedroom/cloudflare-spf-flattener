<?php

declare(strict_types=1);

namespace CloudflareSpf\Logger;

use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Output\OutputInterface;

class MultiOutput extends AbstractLogger
{
    /** @var OutputInterface[] */
    private array $outputs;
    /** @var LoggerInterface[] */
    private array $loggers;

    /**
     * @param OutputInterface[] $outputs
     * @param LoggerInterface[] $loggers
     */
    public function __construct(array $outputs = [], array $loggers = [])
    {
        $this->outputs = $outputs;
        $this->loggers = $loggers;
    }

    public function addOutput(OutputInterface $output): void
    {
        $this->outputs[] = $output;
    }

    public function addLogger(LoggerInterface $logger): void
    {
        $this->loggers[] = $logger;
    }

    public function log($level, string|\Stringable $message, array $context = []): void
    {
        // Output to all outputs
        foreach ($this->outputs as $output) {
            // messages contain DNS content, which must not be read as console markup
            $output->writeln(LogLine::format($level, (string) $message, $context), OutputInterface::OUTPUT_RAW);
        }

        // Log to all loggers
        foreach ($this->loggers as $logger) {
            $logger->log($level, $message, $context);
        }
    }
}
