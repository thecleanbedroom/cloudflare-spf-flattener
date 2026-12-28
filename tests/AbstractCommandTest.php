<?php

declare(strict_types=1);

namespace CloudflareSpf\Tests;

use CloudflareSpf\Command\AbstractCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Tester\CommandTester;

class AbstractCommandTest extends TestCase
{
    use SettingsFile;

    // nothing listens on this port, so sending fails at once
    private const EMAIL = [
        'log_level' => 'error', 'host' => '127.0.0.1', 'username' => 'u', 'password' => 'p', 'port' => 1,
        'ssl' => 'none', 'from_email' => 'from@a.test', 'to_email' => 'to@a.test',
    ];

    private $command;

    protected function setUp(): void
    {
        $this->createSettingsFile();
        $this->command = new class extends AbstractCommand {
            /** @var string[]|null */
            public $excluded;
            public $error = '';
            /** @var bool|null */
            public $othersCanStart;

            protected function flatten(InputInterface $input, array $settings, LoggerInterface $logger): void
            {
                $this->excluded = $this->getNames($settings['zones'] ?? [], 'excluded');
                $this->othersCanStart = flock(fopen($input->getArgument('settings-json'), 'r'), LOCK_SH | LOCK_NB);
                if ($this->error !== '') {
                    $logger->error($this->error);
                }
            }
        };
    }

    protected function tearDown(): void
    {
        $this->deleteSettingsFile();
    }

    private function execute($settings): CommandTester
    {
        return $this->runCommand($this->command, $settings);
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

    #[DataProvider('invalidSettings')]
    public function testInvalidSettingsAreRejected(string $message, $settings): void
    {
        $this->assertFails($message, $settings);
        $this->assertNull($this->command->excluded);
    }

    public static function invalidSettings(): array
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

    public function testUnreadableSettingsAreReported(): void
    {
        $tester = new CommandTester($this->command);

        $this->assertSame(1, $tester->execute(['settings-json' => $this->settingsFile . '.missing']));
        $this->assertStringContainsString('not readable or does not exist', $tester->getDisplay());

        file_put_contents($this->settingsFile, '{"zones": ');
        $this->assertSame(1, $tester->execute(['settings-json' => $this->settingsFile]));
        $this->assertStringContainsString('Error decoding JSON from settings file: Syntax error', $tester->getDisplay());
        $this->assertNull($this->command->excluded);
    }

    public function testSecondRunAtTheSameTimeIsRejected(): void
    {
        $lock = fopen($this->settingsFile, 'r');
        flock($lock, LOCK_EX);
        $this->assertFails('Another run with this settings file is still active', ['zones' => []]);

        fclose($lock);
        $this->assertSame(0, $this->execute(['zones' => []])->getStatusCode());
        $this->assertFalse($this->command->othersCanStart);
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
