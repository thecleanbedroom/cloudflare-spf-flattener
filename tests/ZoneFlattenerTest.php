<?php

declare(strict_types=1);

namespace CloudflareSpf\Tests;

use CloudflareSpf\CloudflareDns;
use CloudflareSpf\SpfException;
use CloudflareSpf\ZoneFlattener;
use PHPUnit\Framework\TestCase;

class ZoneFlattenerTest extends TestCase
{
    private $api;
    private $logger;

    protected function setUp(): void
    {
        $this->api = FakeCloudflare::withZones('a.com');
        $this->logger = new RecordingLogger();
    }

    private function flatten(?array $split = null, bool $dryRun = false): void
    {
        $flattener = new class ('a.com', 'token', new CloudflareDns($this->api)) extends ZoneFlattener {
            /** @var string[]|null */
            public $split;

            protected function flattenAndSplit(string $spf, int $charsMax, string $pattern): array
            {
                return $this->split ?? parent::flattenAndSplit($spf, $charsMax, $pattern);
            }
        };
        $flattener->split = $split;
        $flattener->setLogger($this->logger)->setDryRun($dryRun)->flatten();
    }

    public function testCreatesSubRecordAndPrimary(): void
    {
        $this->api->addTxt('a.com', 'v=spfmaster ip4:1.2.3.4 -all');

        $this->flatten();

        $this->assertSame([
            ['create', 'spf1.a.com', 'v=spf1 ip4:1.2.3.4'],
            ['create', 'a.com', 'v=spf1 include:spf1.a.com -all'],
        ], $this->api->writes);
    }

    public function testUnrelatedTxtRecordAtSubRecordNameIsKept(): void
    {
        $this->api->addTxt('a.com', 'v=spfmaster ip4:1.2.3.4 -all');
        $this->api->addTxt('spf1.a.com', '"google-site-verification=KEEP"');

        $this->flatten();

        $this->assertSame(['"google-site-verification=KEEP"', 'v=spf1 ip4:1.2.3.4'], $this->api->txt('spf1.a.com'));
    }

    public function testRecordThatOnlyMentionsSpfIsKept(): void
    {
        $this->api->addTxt('a.com', 'v=spfmaster ip4:1.2.3.4 -all');
        $this->api->addTxt('a.com', 'note: v=spf1 is generated');

        $this->flatten();

        $this->assertContains('note: v=spf1 is generated', $this->api->txt('a.com'));
        $this->assertContains('v=spf1 include:spf1.a.com -all', $this->api->txt('a.com'));
    }

    public function testDuplicatePrimaryStopsTheRunBeforeAnyWrite(): void
    {
        $this->api->addTxt('a.com', 'v=spfmaster ip4:1.2.3.4 -all');
        $this->api->addTxt('a.com', 'v=spf1 mx -all');
        $this->api->addTxt('a.com', 'v=spf1 a -all');

        $this->assertStopsWithoutWriting('Multiple SPF records');
    }

    public function testIncludesWithoutIpAddressesWriteNothing(): void
    {
        $this->api->addTxt('a.com', 'v=spfmaster include:sender.test -all');
        $this->api->addTxt('a.com', 'v=spf1 ip4:8.8.8.8 -all');

        $this->assertStopsWithoutWriting('No senders found', ['primary' => 'v=spf1 -all']);
    }

    private function assertStopsWithoutWriting(string $message, ?array $split = null): void
    {
        try {
            $this->flatten($split);
        } catch (\Exception $e) {
            $this->assertStringContainsString($message, $e->getMessage());
            $this->assertSame([], $this->api->writes);
            return;
        }
        $this->fail('Expected an exception');
    }

    public function testStubWithoutIpAddressesUpdatesPrimary(): void
    {
        $this->api->addTxt('a.com', 'v=spfmaster mx -all');
        $this->api->addTxt('a.com', 'v=spf1 include:spf1.a.com -all');

        $this->flatten();

        $this->assertSame([['update', 'a.com', 'v=spf1 mx -all']], $this->api->writes);
    }

    public function testMissingStubWritesNothing(): void
    {
        $this->api->addTxt('a.com', 'v=spf1 ip4:8.8.8.8 -all');

        $this->flatten();

        $this->assertSame([], $this->api->writes);
    }

    public function testStubWithoutAnyTermsWritesNothing(): void
    {
        $this->api->addTxt('a.com', 'v=spfmaster');
        $this->api->addTxt('a.com', 'v=spf1 ip4:8.8.8.8 -all');

        $this->assertStopsWithoutWriting('has no terms');
    }

    public function testOldAndNewContentAreLoggedBeforeAnUpdate(): void
    {
        $this->api->addTxt('a.com', 'v=spfmaster ip4:1.2.3.4 -all');
        $this->api->addTxt('a.com', 'v=spf1 ip4:8.8.8.8 -all');

        $this->flatten();

        $this->assertStringContainsString(
            'notice: Updating a.com from [v=spf1 ip4:8.8.8.8 -all] to [v=spf1 include:spf1.a.com -all]',
            $this->logger->text()
        );
    }

    public function testQuotedRecordWithSameContentIsNotRewritten(): void
    {
        $this->api->addTxt('a.com', '"v=spfmaster ip4:1.2.3.4 -all"');
        $this->api->addTxt('a.com', '"v=spf1 include:spf1.a.com \-all"');
        $this->api->addTxt('spf1.a.com', '"v=spf1 " "ip4:1.2.3.4"');

        $this->flatten();

        $this->assertSame([], $this->api->writes);
    }

    public function testIncludedSenderWithoutIpAddressesIsAccepted(): void
    {
        $this->api->addTxt('a.com', 'v=spfmaster include:sender.test -all');

        $this->flatten(['primary' => 'v=spf1 mx:sender.test -all']);

        $this->assertSame([['create', 'a.com', 'v=spf1 mx:sender.test -all']], $this->api->writes);
    }

    public function testAllChangesAreSentInOneRequest(): void
    {
        $this->api->addTxt('a.com', 'v=spfmaster ip4:1.2.3.4 -all');
        $this->api->addTxt('a.com', 'v=spf1 ip4:8.8.8.8 -all');

        $this->flatten();

        $this->assertCount(1, $this->api->batches);
        [$method, $uri, $data] = $this->api->batches[0];
        $this->assertSame(['post', 'zones/zone-a.com/dns_records/batch'], [$method, $uri]);
        $this->assertCount(1, $data['posts']);
        $this->assertCount(1, $data['patches']);
        $this->assertWritten(['type' => 'TXT', 'name' => 'spf1.a.com', 'content' => 'v=spf1 ip4:1.2.3.4'], $data['posts'][0]);
        $this->assertWritten(
            ['id' => 'id2', 'type' => 'TXT', 'name' => 'a.com', 'content' => 'v=spf1 include:spf1.a.com -all'],
            $data['patches'][0]
        );
        $this->assertSame(1, $this->api->zoneLookups);
    }

    private function assertWritten(array $expected, array $record): void
    {
        // limits of the api: a ttl of at least 60 seconds and a comment of at most 100 characters
        $this->assertGreaterThanOrEqual(60, $record['ttl']);
        $this->assertLessThanOrEqual(100, strlen($record['comment']));
        $this->assertStringContainsString('v=spfmaster', $record['comment']);

        unset($record['ttl'], $record['comment']);
        $this->assertEquals($expected, $record);
    }

    public function testCommentFitsTheApiLimitWithALongStubName(): void
    {
        $stubName = 'v=' . str_repeat('x', 60);
        $this->api->addTxt('a.com', $stubName . ' mx -all');

        (new ZoneFlattener('a.com', 'token', new CloudflareDns($this->api)))->flatten($stubName);

        $this->assertLessThanOrEqual(100, strlen($this->api->batches[0][2]['posts'][0]['comment']));
    }

    public function testLetterCaseOfTheZoneDoesNotChangeCorrectRecords(): void
    {
        $this->api->addTxt('a.com', 'v=spfmaster ip4:1.2.3.4 -all');
        $this->api->addTxt('a.com', 'v=spf1 include:spf1.a.com -all');
        $this->api->addTxt('spf1.a.com', 'v=spf1 ip4:1.2.3.4');

        $results = (new ZoneFlattener(' A.com ', 'token', new CloudflareDns($this->api)))->flatten();

        $this->assertSame(['spf1.a.com' => true, 'a.com' => true], $results);
        $this->assertSame([], $this->api->writes);
    }

    public function testStubWithBrokenQuotesStopsTheRunBeforeAnyWrite(): void
    {
        $this->api->addTxt('a.com', '"v=spfmaster ip4:1.2.3.4 "-all"');

        $this->assertStopsWithoutWriting('"-all');
    }

    public function testRejectedChangesAreReported(): void
    {
        $this->api->addTxt('a.com', 'v=spfmaster ip4:1.2.3.4 -all');
        $this->api->rejectWrites = true;

        $this->assertStopsWithoutWriting('Problem writing DNS records: rejected');
    }

    public function testDryRunLogsTheChangesWithoutMakingThem(): void
    {
        $this->api->addTxt('a.com', 'v=spfmaster ip4:1.2.3.4 -all');

        $this->flatten(null, true);

        $this->assertSame([], $this->api->batches);
        $this->assertStringContainsString('Creating spf1.a.com with [v=spf1 ip4:1.2.3.4]', $this->logger->text());
        $this->assertStringContainsString('Dry run for a.com, nothing was changed', $this->logger->text());
    }

    public function testLeftoverSubRecordIsReported(): void
    {
        $this->api->addTxt('a.com', 'v=spfmaster ip4:1.2.3.4 -all');
        $this->api->addTxt('spf2.a.com', 'v=spf1 ip4:5.6.7.8');

        $this->flatten();

        $this->assertStringContainsString('warning: spf2.a.com is no longer used', $this->logger->text());
        $this->assertStringNotContainsString('warning: spf1.a.com', $this->logger->text());
    }

    public function testNormalRunRaisesNoWarning(): void
    {
        $this->flatten();
        $this->api->addTxt('a.com', 'v=spfmaster ip4:1.2.3.4 -all');
        $this->flatten();

        $this->assertStringNotContainsString('warning', $this->logger->text());
    }

    public function testPatternWithoutNumberIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('must contain exactly one #');
        (new ZoneFlattener('a.com', 'token', new CloudflareDns($this->api)))->flatten('v=spfmaster', 2048, 'spf');
    }

    public function testUnknownZoneIsNamedAndNoLoggerIsNeeded(): void
    {
        $this->expectException(SpfException::class);
        $this->expectExceptionMessage('No zone found using this api token for domain b.com');
        (new ZoneFlattener('b.com', 'token', new CloudflareDns($this->api)))->flatten();
    }
}
