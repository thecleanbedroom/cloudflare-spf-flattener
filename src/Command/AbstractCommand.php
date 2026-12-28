<?php

declare(strict_types=1);

namespace CloudflareSpf\Command;

use CloudflareSpf\CloudflareDns;
use CloudflareSpf\Logger\Email;
use CloudflareSpf\Logger\ErrorsAsNotices;
use CloudflareSpf\Logger\MultiOutput;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\RuntimeException;
use Symfony\Component\Console\Input\{InputArgument, InputInterface, InputOption};
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Loads the settings, sets up logging and reports failures; each command only does its own flattening
 */
abstract class AbstractCommand extends Command
{
    private const CHANNELS = ['email' => Email::class];
    // long enough for a short network or DNS outage to pass
    private const RETRY_MINUTES = 5;

    protected ?CloudflareDns $cloudflare;

    /**
     * @param CloudflareDns|null $cloudflare null to connect with the token from the settings
     */
    public function __construct(?CloudflareDns $cloudflare = null)
    {
        parent::__construct();
        $this->cloudflare = $cloudflare;
    }

    /**
     * @param array $settings decoded settings file
     */
    abstract protected function flatten(InputInterface $input, array $settings, LoggerInterface $logger): void;

    protected function configure(): void
    {
        $this
            ->addArgument('settings-json', InputArgument::REQUIRED, 'Path to the settings JSON file')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show the changes without making them')
            ->addOption('retry', null, InputOption::VALUE_NONE, sprintf('Try once more after %d minutes if the run fails', self::RETRY_MINUTES))
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $logger = new MultiOutput([$output]);
        $channels = [];
        $status = Command::SUCCESS;
        try {
            $settingsPath = $input->getArgument('settings-json');
            $settings = $this->loadSettings($settingsPath);
            foreach ($this->createChannels($settings) as $channel) {
                $logger->addLogger($channel);
                $channels[] = $channel;
            }
            $lock = $this->lock($settingsPath);
            if ($input->getOption('retry')) {
                $this->flattenWithRetry($input, $settings, $logger);
            } else {
                $this->flatten($input, $settings, $logger);
            }
        } catch (\Throwable $e) {
            $logger->critical(sprintf('%s in %s on %d %s', $e->getMessage(), $e->getFile(), $e->getLine(), PHP_EOL . $e->getTraceAsString()));
            $status = Command::FAILURE;
        }

        foreach ($channels as $channel) {
            try {
                $channel->flush();
            } catch (\Throwable $e) {
                $logger->error('Notification failed: ' . $e->getMessage());
                $status = Command::FAILURE;
            }
        }
        return $status;
    }

    private function flattenWithRetry(InputInterface $input, array $settings, LoggerInterface $logger): void
    {
        try {
            $this->flatten($input, $settings, new ErrorsAsNotices($logger));
        } catch (\Throwable $e) {
            $logger->notice(sprintf('Run failed, trying again in %d minutes: %s', self::RETRY_MINUTES, $e->getMessage()));
            $this->wait(self::RETRY_MINUTES * 60);
            $this->flatten($input, $settings, $logger);
        }
    }

    protected function wait(int $seconds): void
    {
        sleep($seconds);
    }

    private function loadSettings(string $path): array
    {
        $json = is_readable($path) ? file_get_contents($path) : false;
        if ($json === false) {
            throw new RuntimeException('Settings JSON file is not readable or does not exist.');
        }

        $settings = json_decode($json, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new RuntimeException('Error decoding JSON from settings file: ' . json_last_error_msg());
        }
        if (!is_array($settings)) {
            throw new RuntimeException('Settings JSON file must contain an object.');
        }
        return $settings;
    }

    /**
     * Two runs at the same time could both create the same record
     *
     * @return resource the lock is held for as long as this is referenced
     */
    private function lock(string $settingsPath)
    {
        $file = fopen($settingsPath, 'r');
        if ($file === false) {
            throw new RuntimeException('Settings JSON file could not be opened for locking.');
        }
        if (!flock($file, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('Another run with this settings file is still active.');
        }
        return $file;
    }

    /**
     * @return Email[]
     */
    private function createChannels(array $settings): array
    {
        $notifications = $settings['notifications'] ?? [];
        $enabled = $notifications['enabled'] ?? true;
        if (!is_bool($enabled)) {
            throw new RuntimeException('notifications.enabled in settings JSON file must be true or false.');
        }
        if (!$enabled) {
            return [];
        }

        $channels = [];
        foreach ($this->getNames($notifications, 'channels') as $name) {
            $class = self::CHANNELS[strtolower($name)] ?? null;
            if ($class === null) {
                throw new RuntimeException('Unknown notification channel: ' . $name);
            }
            $channels[] = new $class($notifications['settings'][$name] ?? []);
        }
        return $channels;
    }

    protected function getApiToken(array $settings): string
    {
        $apiToken = $settings['api_token'] ?? null;
        if (!is_string($apiToken) || $apiToken === '') {
            throw new RuntimeException('api_token in settings JSON file is missing, empty or not a string.');
        }
        return $apiToken;
    }

    /**
     * Get an optional list of names from a section of the settings
     */
    protected function getNames(array $section, string $key): array
    {
        $names = $section[$key] ?? [];
        if (!is_array($names) || array_filter($names, [$this, 'isName']) !== $names) {
            throw new RuntimeException(sprintf('%s in settings JSON file must be a list of names.', $key));
        }
        return $names;
    }

    private function isName(mixed $name): bool
    {
        return is_string($name) && trim($name) !== '';
    }
}
