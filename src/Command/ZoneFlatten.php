<?php

declare(strict_types=1);

namespace CloudflareSpf\Command;

use CloudflareSpf\ZoneFlattener;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Exception\RuntimeException;
use Symfony\Component\Console\Input\{InputArgument, InputInterface};

#[AsCommand(name: 'zone:flatten')]
class ZoneFlatten extends AbstractCommand
{
    protected function configure(): void
    {
        parent::configure();
        $this
            ->setDescription('Flattens SPF records for a domain.')
            ->setHelp('This command allows you to flatten SPF records for a specified domain...')
            ->addArgument('domain', InputArgument::REQUIRED, 'Domain to flatten SPF records for')
        ;
    }

    protected function flatten(InputInterface $input, array $settings, LoggerInterface $logger): void
    {
        $domain = $input->getArgument('domain');
        if (!filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            throw new RuntimeException('Invalid domain provided.');
        }

        (new ZoneFlattener($domain, $this->getApiToken($settings), $this->cloudflare))
            ->setLogger($logger)
            ->setDryRun($input->getOption('dry-run'))
            ->flatten();
    }
}
