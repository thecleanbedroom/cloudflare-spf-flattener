<?php

declare(strict_types=1);

namespace CloudflareSpf\Tests;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Runs a command with settings from a temporary file
 */
trait SettingsFile
{
    /** @var string */
    private $settingsFile;

    private function createSettingsFile(): void
    {
        $this->settingsFile = tempnam(sys_get_temp_dir(), 'spf');
    }

    private function deleteSettingsFile(): void
    {
        unlink($this->settingsFile);
    }

    private function runCommand(Command $command, $settings, array $input = []): CommandTester
    {
        file_put_contents($this->settingsFile, json_encode($settings));
        $tester = new CommandTester($command);
        $tester->execute(['settings-json' => $this->settingsFile] + $input);
        return $tester;
    }
}
