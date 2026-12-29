<?php

declare(strict_types=1);

namespace CloudflareSpf\Logger;

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;
use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;

/**
 * Collects log messages and mails them all on flush(), if any of them is at or above the configured level
 */
class Email extends AbstractLogger
{
    // most severe first
    private const LEVELS = [
        LogLevel::EMERGENCY,
        LogLevel::ALERT,
        LogLevel::CRITICAL,
        LogLevel::ERROR,
        LogLevel::WARNING,
        LogLevel::NOTICE,
        LogLevel::INFO,
        LogLevel::DEBUG,
    ];

    private const ENCRYPTION = [
        'none' => '',
        'tls' => PHPMailer::ENCRYPTION_STARTTLS,
        'ssl' => PHPMailer::ENCRYPTION_SMTPS,
    ];

    private array $settings;
    /** @var string[] levels of the collected messages */
    private array $levels = [];
    /** @var string[] */
    private array $lines = [];

    public function __construct(array $settings)
    {
        $this->validate($settings);
        $this->settings = $settings;
    }

    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $this->levels[] = $level;
        $this->lines[] = LogLine::format($level, (string) $message, $context);
    }

    /**
     * Send the collected messages. Without this call no mail is sent
     */
    public function flush(): void
    {
        $lines = $this->lines;
        $reported = array_intersect(self::LEVELS, $this->levels);
        $this->lines = [];
        $this->levels = [];

        $mostSevere = key($reported);
        if ($mostSevere === null || $mostSevere > array_search($this->settings['log_level'], self::LEVELS, true)) {
            return;
        }
        $this->send(
            '[Cloudflare SPF Flattener] ' . ucfirst(self::LEVELS[$mostSevere]),
            implode(PHP_EOL, $lines) . PHP_EOL
        );
    }

    protected function send(string $subject, string $body): void
    {
        $mail = $this->createMail($subject, $body);
        try {
            $mail->send();
        } catch (Exception $e) {
            throw new \RuntimeException('Message could not be sent. Mailer Error: ' . $mail->ErrorInfo, 0, $e);
        }
    }

    protected function createMail(string $subject, string $body): PHPMailer
    {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $this->settings['host'];
        $mail->SMTPAuth = true;
        $mail->Username = $this->settings['username'];
        $mail->Password = $this->settings['password'];
        $mail->SMTPSecure = self::ENCRYPTION[$this->settings['ssl']];
        $mail->SMTPAutoTLS = $this->settings['ssl'] !== 'none';
        $mail->Port = $this->settings['port'];
        $mail->CharSet = PHPMailer::CHARSET_UTF8;

        $mail->setFrom($this->settings['from_email']);
        $mail->addAddress($this->settings['to_email']);

        $mail->isHTML(false);
        $mail->Subject = $subject;
        $mail->Body = $body;
        return $mail;
    }

    private function validate(array $settings): void
    {
        foreach (['host', 'log_level', 'username', 'password', 'port', 'ssl', 'from_email', 'to_email'] as $setting) {
            if (empty($settings[$setting])) {
                throw new \InvalidArgumentException("Missing required setting: $setting");
            }
        }
        foreach (['host', 'username', 'password'] as $setting) {
            if (!is_string($settings[$setting])) {
                throw new \InvalidArgumentException("Invalid type for setting: $setting");
            }
        }
        if (!is_int($settings['port'])) {
            throw new \InvalidArgumentException('Invalid type for setting: port');
        }
        foreach (['log_level' => self::LEVELS, 'ssl' => array_keys(self::ENCRYPTION)] as $setting => $allowed) {
            if (!in_array($settings[$setting], $allowed, true)) {
                throw new \InvalidArgumentException("Invalid setting: $setting. Must be one of: " . implode(', ', $allowed));
            }
        }
        foreach (['from_email', 'to_email'] as $setting) {
            if (!filter_var($settings[$setting], FILTER_VALIDATE_EMAIL)) {
                throw new \InvalidArgumentException("Invalid email format for setting: $setting");
            }
        }
    }
}
