<?php

declare(strict_types=1);

namespace CloudflareSpf\Tests;

use CloudflareSpf\Logger\Email;
use PHPMailer\PHPMailer\PHPMailer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EmailTest extends TestCase
{
    private function email(array $settings = []): Email
    {
        return new class ($settings + [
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

    public function testMessagesAreMailedOnlyOnce(): void
    {
        $email = $this->email();
        $email->error('first');
        $email->flush();
        $email->error('second');
        $email->flush();

        $this->assertSame("ERROR: second\n", $email->sent[1]->Body);
    }

    public function testNothingIsSentBelowTheLevel(): void
    {
        $email = $this->email();
        $email->flush();
        $email->notice('fine');
        $email->flush();

        $this->assertSame([], $email->sent);
    }

    #[DataProvider('encryptions')]
    public function testEncryption(string $ssl, string $secure, bool $autoTls): void
    {
        $email = $this->email(['ssl' => $ssl]);
        $email->error('x');
        $email->flush();

        $this->assertSame([$secure, $autoTls], [$email->sent[0]->SMTPSecure, $email->sent[0]->SMTPAutoTLS]);
    }

    public static function encryptions(): array
    {
        return ['none' => ['none', '', false], 'tls' => ['tls', 'tls', true], 'ssl' => ['ssl', 'ssl', true]];
    }

    public function testMailUsesTheConfiguredServerAndAddresses(): void
    {
        $email = $this->email(['host' => 'mail.b.test', 'username' => 'user', 'password' => 'secret', 'port' => 2525]);
        $email->error('x');
        $email->flush();

        $mail = $email->sent[0];
        $this->assertSame(
            ['smtp', 'mail.b.test', true, 'user', 'secret', 2525],
            [$mail->Mailer, $mail->Host, $mail->SMTPAuth, $mail->Username, $mail->Password, $mail->Port]
        );
        $this->assertSame('from@a.test', $mail->From);
        $this->assertSame([['to@a.test', '']], $mail->getToAddresses());
    }

    #[DataProvider('invalidSettings')]
    public function testInvalidSettingIsRejected(string $message, array $settings): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        $this->email($settings);
    }

    public static function invalidSettings(): array
    {
        return [
            'missing value' => ['Missing required setting: host', ['host' => '']],
            'password is not text' => ['Invalid type for setting: password', ['password' => 12345]],
            'port as text' => ['Invalid type for setting: port', ['port' => '587']],
            'unknown level' => ['Invalid setting: log_level', ['log_level' => 'loud']],
            'loosely matching encryption' => ['Invalid setting: ssl', ['ssl' => true]],
            'bad address' => ['Invalid email format for setting: to_email', ['to_email' => 'nobody']],
        ];
    }
}
