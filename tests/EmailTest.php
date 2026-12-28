<?php

declare(strict_types=1);

namespace CloudflareSpf\Tests;

use CloudflareSpf\Logger\Email;
use PHPMailer\PHPMailer\PHPMailer;
use PHPUnit\Framework\TestCase;

class EmailTest extends TestCase
{
    private function email(array $settings = []): Email
    {
        return new class($settings + [
            'log_level' => 'warning', 'host' => 'smtp.a.test', 'username' => 'u', 'password' => 'p', 'port' => 587,
            'ssl' => 'tls', 'from_email' => 'from@a.test', 'to_email' => 'to@a.test',
        ]) extends Email {
            /** @var PHPMailer[] */
            public $sent = [];

            protected function send(string $subject, string $body): void
            {
                $this->sent[] = $this->createMail($subject, $body);
            }
        };
    }

    public function testMailNamesTheMostSevereLevelAndHoldsAllMessages(): void
    {
        $email = $this->email();
        $email->info('start');
        $email->critical('broken', ['zone' => 'a.com']);
        $email->warning('odd');
        $email->flush();
        $email->flush();

        $this->assertCount(1, $email->sent);
        $this->assertSame('[Cloudflare SPF Flattener] Critical', $email->sent[0]->Subject);
        $this->assertSame("INFO: start\nCRITICAL: broken {\"zone\":\"a.com\"}\nWARNING: odd\n", $email->sent[0]->Body);
        $this->assertSame('utf-8', $email->sent[0]->CharSet);
    }

    public function testNothingIsSentBelowTheLevel(): void
    {
        $email = $this->email();
        $email->flush();
        $email->notice('fine');
        $email->flush();

        $this->assertSame([], $email->sent);
    }

    /** @dataProvider encryptions */
    public function testEncryption(string $ssl, string $secure, bool $autoTls): void
    {
        $email = $this->email(['ssl' => $ssl]);
        $email->error('x');
        $email->flush();

        $this->assertSame([$secure, $autoTls], [$email->sent[0]->SMTPSecure, $email->sent[0]->SMTPAutoTLS]);
    }

    public function encryptions(): array
    {
        return ['none' => ['none', '', false], 'tls' => ['tls', 'tls', true], 'ssl' => ['ssl', 'ssl', true]];
    }

    public function testLooselyMatchingSettingIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid setting: ssl');
        $this->email(['ssl' => true]);
    }
}
