<?php

declare(strict_types=1);

namespace CloudflareSpf\Tests;

use CloudflareSpf\CloudflareDns;
use CloudflareSpf\Command\ZoneFlatten;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class ZoneFlattenTest extends TestCase
{
    use SettingsFile;

    private $api;

    protected function setUp(): void
    {
        $this->createSettingsFile();
        $this->api = FakeCloudflare::withZones('a.com', 'b.com');
        $this->api->addTxt('a.com', 'v=spfmaster mx -all');
        $this->api->addTxt('b.com', 'v=spfmaster mx -all');
    }

    protected function tearDown(): void
    {
        $this->deleteSettingsFile();
    }

    private function flatten(string $domain, array $input = []): CommandTester
    {
        $command = new ZoneFlatten(new CloudflareDns($this->api));
        return $this->runCommand($command, ['api_token' => 'token'], ['domain' => $domain] + $input);
    }

    public function testFlattensOnlyTheGivenZone(): void
    {
        $this->assertSame(0, $this->flatten('a.com')->getStatusCode());
        $this->assertSame([['create', 'a.com', 'v=spf1 mx -all']], $this->api->writes);
    }

    public function testDryRunShowsTheChangesWithoutMakingThem(): void
    {
        $tester = $this->flatten('a.com', ['--dry-run' => true]);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertSame([], $this->api->batches);
        $this->assertStringContainsString('NOTICE: Creating a.com with [v=spf1 mx -all]', $tester->getDisplay());
    }

    #[DataProvider('badDomains')]
    public function testBadDomainIsReported(string $message, string $domain): void
    {
        $tester = $this->flatten($domain);

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertStringContainsString($message, $tester->getDisplay());
        $this->assertSame([], $this->api->batches);
    }

    public static function badDomains(): array
    {
        return [
            'not a domain' => ['Invalid domain provided', 'a_b/c.com'],
            'not in the account' => ['No zone found using this api token for domain other.com', 'other.com'],
        ];
    }
}
