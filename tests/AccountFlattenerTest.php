<?php

declare(strict_types=1);

namespace CloudflareSpf\Tests;

use CloudflareSpf\AccountFlattener;
use CloudflareSpf\CloudflareDns;
use PHPUnit\Framework\TestCase;

class AccountFlattenerTest extends TestCase
{
    private $logger;

    protected function setUp(): void
    {
        $this->logger = new RecordingLogger();
    }

    private function account(array $zones): AccountFlattener
    {
        $flattener = new class ('token', new CloudflareDns(FakeCloudflare::withZones(...$zones))) extends AccountFlattener {
            /** @var string[] */
            public $flattened = [];

            protected function flattenZone(string $zoneName): array
            {
                if ($zoneName === 'broken.com') {
                    throw new \RuntimeException('bad stub');
                }
                $this->flattened[] = $zoneName;
                return [$zoneName => true];
            }
        };
        return $flattener->setLogger($this->logger);
    }

    public function testExclusionIgnoresLetterCaseAndSpaces(): void
    {
        $account = $this->account(['a.com', 'keep.com']);
        $account->setExcluded([' Keep.com '])->flatten();

        $this->assertSame(['a.com'], $account->flattened);
    }

    public function testUnknownExclusionStopsTheRunBeforeAnyZone(): void
    {
        $account = $this->account(['a.com', 'keep.com']);
        $account->addExcluded('kep.com');

        try {
            $account->flatten();
            $this->fail('Expected an exception');
        } catch (\Exception $e) {
            $this->assertStringContainsString('kep.com', $e->getMessage());
        }
        $this->assertSame([], $account->flattened);
    }

    public function testOrderedZonesRunFirstAndOnce(): void
    {
        $account = $this->account(['a.com', 'b.com', 'c.com']);
        $account->addOrder('C.com')->addOrder('b.com')->addOrder('c.com')->flatten();

        $this->assertSame(['c.com', 'b.com', 'a.com'], $account->flattened);
    }

    public function testUnknownOrderedZoneIsOnlyAWarning(): void
    {
        $account = $this->account(['a.com']);
        $account->addOrder('typo.com')->flatten();

        $this->assertSame(['a.com'], $account->flattened);
        $this->assertStringContainsString('typo.com', $this->logger->text());
    }

    public function testFailingZoneDoesNotStopTheOthersButFailsTheRun(): void
    {
        $account = $this->account(['broken.com', 'a.com']);

        try {
            $account->flatten();
        } catch (\Exception $e) {
            $this->assertStringContainsString('broken.com', $e->getMessage());
            $this->assertSame(['a.com'], $account->flattened);
            $this->assertStringContainsString('error: Problem flattening broken.com: bad stub', $this->logger->text());
            return;
        }
        $this->fail('Expected an exception');
    }

    public function testAllPagesOfZonesAreSeen(): void
    {
        $zones = array_map(function (int $i) {
            return "z$i.com";
        }, range(1, 120));
        $account = $this->account($zones);
        $account->addExcluded('z120.com')->flatten();

        $this->assertSame(array_slice($zones, 0, 119), $account->flattened);
    }

    public function testDryRunAndResultsPassThroughToTheZones(): void
    {
        $api = FakeCloudflare::withZones('a.com', 'b.com');
        $api->addTxt('a.com', 'v=spfmaster ip4:1.2.3.4 -all');
        $account = new AccountFlattener('token', new CloudflareDns($api));

        $account->setDryRun(true)->flatten();
        $this->assertSame([], $api->batches);

        $this->assertSame(
            ['a.com' => ['spf1.a.com' => true, 'a.com' => true], 'b.com' => []],
            $account->setDryRun(false)->flatten()
        );
    }
}
