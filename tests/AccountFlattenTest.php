<?php

declare(strict_types=1);

namespace CloudflareSpf\Tests;

use CloudflareSpf\CloudflareDns;
use CloudflareSpf\Command\AccountFlatten;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AccountFlattenTest extends TestCase
{
    use SettingsFile;

    private $api;

    protected function setUp(): void
    {
        $this->createSettingsFile();
        $this->api = FakeCloudflare::withZones('a.com', 'keep.com', 'b.com');
        foreach (['a.com', 'keep.com', 'b.com'] as $zone) {
            $this->api->addTxt($zone, 'v=spfmaster mx -all');
        }
    }

    protected function tearDown(): void
    {
        $this->deleteSettingsFile();
    }

    /** @return array{int, string} exit code and output */
    private function flatten(array $settings, array $input = []): array
    {
        $tester = $this->runCommand(new AccountFlatten(new CloudflareDns($this->api)), $settings, $input);
        return [$tester->getStatusCode(), $tester->getDisplay()];
    }

    public function testFlattensTheAccountUsingTheZoneSettings(): void
    {
        [$status] = $this->flatten([
            'api_token' => 'token',
            'zones' => ['excluded' => ['keep.com'], 'order' => ['b.com']],
        ]);

        $this->assertSame(0, $status);
        $this->assertSame(['b.com', 'a.com'], array_column($this->api->writes, 1));
    }

    public function testDryRunShowsTheChangesWithoutMakingThem(): void
    {
        [$status, $display] = $this->flatten(['api_token' => 'token'], ['--dry-run' => true]);

        $this->assertSame(0, $status);
        $this->assertSame([], $this->api->batches);
        $this->assertStringContainsString('NOTICE: Creating a.com with [v=spf1 mx -all]', $display);
    }

    public function testFailedZoneFailsTheCommand(): void
    {
        $this->api->addTxt('a.com', 'v=spfmaster a -all');

        [$status, $display] = $this->flatten(['api_token' => 'token']);

        $this->assertSame(1, $status);
        $this->assertStringContainsString('Problem flattening zones: a.com', $display);
        $this->assertSame(['keep.com', 'b.com'], array_column($this->api->writes, 1));
    }

    #[DataProvider('invalidSettings')]
    public function testInvalidSettingsChangeNothing(string $message, array $settings): void
    {
        [$status, $display] = $this->flatten($settings);

        $this->assertSame(1, $status);
        $this->assertStringContainsString($message, $display);
        $this->assertSame([], $this->api->batches);
    }

    public static function invalidSettings(): array
    {
        return [
            'no token' => ['api_token in settings JSON file is missing', ['zones' => []]],
            'empty token' => ['api_token in settings JSON file is missing', ['api_token' => '']],
            'token is not text' => ['api_token in settings JSON file is missing', ['api_token' => 123]],
            'order is not a list' => ['order in settings JSON file must be a list', ['api_token' => 't', 'zones' => ['order' => 'a.com']]],
            'misspelled exclusion' => ['kep.com', ['api_token' => 't', 'zones' => ['excluded' => ['kep.com']]]],
        ];
    }
}
