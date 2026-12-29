<?php

declare(strict_types=1);

namespace CloudflareSpf\Command;

use CloudflareSpf\AccountFlattener;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;

#[AsCommand(name: 'account:flatten')]
class AccountFlatten extends AbstractCommand
{
    protected function configure(): void
    {
        parent::configure();
        $this
            ->setDescription('Flattens SPF records for an account.')
            ->setHelp('This command allows you to flatten SPF records for an account.')
        ;
    }

    protected function flatten(InputInterface $input, array $settings, LoggerInterface $logger): void
    {
        $zones = $settings['zones'] ?? [];
        (new AccountFlattener($this->getApiToken($settings), $this->cloudflare))
            ->setLogger($logger)
            ->setDryRun($input->getOption('dry-run'))
            ->setExcluded($this->getNames($zones, 'excluded'))
            ->setOrder($this->getNames($zones, 'order'))
            ->flatten();
    }
}
