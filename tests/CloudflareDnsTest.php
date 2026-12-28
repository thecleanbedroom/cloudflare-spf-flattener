<?php

declare(strict_types=1);

namespace CloudflareSpf\Tests;

use Cloudflare\API\Adapter\Adapter;
use CloudflareSpf\CloudflareDns;
use CloudflareSpf\SpfException;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

class CloudflareDnsTest extends TestCase
{
    public function testResponseThatIsNotJsonIsReportedWithItsEndpoint(): void
    {
        $adapter = $this->createStub(Adapter::class);
        $adapter->method('get')->willReturn(new Response(200, [], '<html>'));

        $this->expectException(SpfException::class);
        $this->expectExceptionMessage('Unexpected response from the Cloudflare api for zones/1/dns_records');
        (new CloudflareDns($adapter))->listRecords('1', []);
    }
}
