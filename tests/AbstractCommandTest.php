<?php

declare(strict_types=1);

namespace CloudflareSpf\Tests;

use CloudflareSpf\Command\AbstractCommand;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Tester\CommandTester;

class AbstractCommandTest extends TestCase
{
    // nothing listens on this port, so sending fails at once
    private const EMAIL = [
        'log_level' => 'error', 'host' => '127.0.0.1', 'username' => 'u', 'password' => 'p', 'port' => 1,
        'ssl' => 'none', 'from_email' => 'from@a.test', 'to_email' => 'to@a.test',
    ];

    private $settingsFile;
    private $command;

    protected function setUp(): void
    {
        $this->settingsFile = tempnam(sys_get_temp_dir(), 'spf');
        $this->command = new class('test') extends AbstractCommand {
            /** @var string[]|null */
            public $excluded;
            public $error = '';

            protected function flatten(InputInterface $input, array $settings, LoggerInterface $logger): void
            {
                $this->excluded = $this->getNames($settings['zones'] ?? [], 'excluded');
                if ($this->error !== '') {
                    $logger->error($this->error);
                }
            }
        };
    }

    protected function tearDown(): void
    {
        unlink($this->settingsFile);
    }

    private function execute($settings): CommandTester
    {
        file_put_contents($this->settingsFile, json_encode($settings));
        $tester = new CommandTester($this->command);
        $tester->execute(['settings-json' => $this->settingsFile]);
        return $tester;
    }

    private function assertFails(string $message, $settings): void
    {
        $tester = $this->execute($settings);
        $this->assertStringContainsString($message, $tester->getDisplay());
        $this->assertSame(1, $tester->getStatusCode());
    }

    public function testExclusionsAreOptional(): void
    {
        $this->assertSame(0, $this->execute(['zones' => []])->getStatusCode());
        $this->assertSame([], $this->command->excluded);

        $this->execute(['zones' => ['excluded' => ['a.com']]]);
        $this->assertSame(['a.com'], $this->command->excluded);
    }

    /** @dataProvider invalidSettings */
    public function testInvalidSettingsAreRejected(string $message, $settings): void
    {
        $this->assertFails($message, $settings);
        $this->assertNull($this->command->excluded);
    }

    public function invalidSettings(): array
    {
        $list = 'excluded in settings JSON file must be a list of names';
        return [
            'no settings' => ['must contain an object', null],
            'string' => [$list, ['zones' => ['excluded' => 'keep.com']]],
            'number in list' => [$list, ['zones' => ['excluded' => [5]]]],
            'empty name' => [$list, ['zones' => ['excluded' => ['']]]],
            'nested list' => [$list, ['zones' => ['excluded' => [['keep.com']]]]],
            'unknown channel' => ['Unknown notification channel: LogLine', ['notifications' => ['channels' => ['LogLine']]]],
            'enabled as text' => ['must be true or false', ['notifications' => ['enabled' => 'false']]],
        ];
    }

    public function testSecondRunAtTheSameTimeIsRejected(): void
    {
        $lock = fopen($this->settingsFile, 'r');
        flock($lock, LOCK_EX);
        $this->assertFails('Another run with this settings file is still active', ['zones' => []]);

        fclose($lock);
        $this->assertSame(0, $this->execute(['zones' => []])->getStatusCode());
    }

    public function testFailedNotificationIsReportedByTheCommand(): void
    {
        $this->command->error = 'bad zone';
        $notifications = ['channels' => ['email'], 'settings' => ['email' => self::EMAIL]];

        $this->assertFails('Notification failed: Message could not be sent', ['notifications' => $notifications]);
        $this->assertSame(0, $this->execute(['notifications' => ['enabled' => false] + $notifications])->getStatusCode());
    }

    public function testExampleSettingsAreValidJson(): void
    {
        $this->assertIsArray(json_decode(file_get_contents(__DIR__ . '/../settings.json.example'), true));
    }
}
