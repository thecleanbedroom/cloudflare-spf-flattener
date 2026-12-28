<?php

declare(strict_types=1);

namespace CloudflareSpf\Tests;

use Cloudflare\API\Adapter\ResponseException;
use Cloudflare\API\Auth\APIToken;
use CloudflareSpf\CloudflareAdapter;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

class CloudflareAdapterTest extends TestCase
{
    private function adapter(MockHandler $server): CloudflareAdapter
    {
        return new CloudflareAdapter(new APIToken('secret'), null, HandlerStack::create($server));
    }

    public function testReadSendsTheTokenAndTheQueryToTheApi(): void
    {
        $server = new MockHandler([new Response(200, [], 'answer')]);

        $response = $this->adapter($server)->get('zones', ['name' => 'a.com']);

        $request = $server->getLastRequest();
        $this->assertSame('answer', (string) $response->getBody());
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('https://api.cloudflare.com/client/v4/zones?name=a.com', (string) $request->getUri());
        $this->assertSame('Bearer secret', $request->getHeaderLine('Authorization'));
    }

    public function testWriteSendsTheDataAsJson(): void
    {
        $server = new MockHandler([new Response(200)]);

        $this->adapter($server)->post('zones/1/dns_records/batch', ['posts' => [['name' => 'a.com']]]);

        $request = $server->getLastRequest();
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('/client/v4/zones/1/dns_records/batch', $request->getRequestTarget());
        $this->assertSame('application/json', $request->getHeaderLine('Content-Type'));
        $this->assertSame('{"posts":[{"name":"a.com"}]}', (string) $request->getBody());
    }

    public function testStalledConnectionCannotHangTheRun(): void
    {
        $server = new MockHandler([new Response(200)]);

        $this->adapter($server)->get('zones');

        // Guzzle waits forever when these are 0 or missing
        $this->assertGreaterThan(0, $server->getLastOptions()['connect_timeout'] ?? 0);
        $this->assertGreaterThan(0, $server->getLastOptions()['timeout'] ?? 0);
    }

    public function testRefusedRequestIsReportedWithTheReasonFromTheApi(): void
    {
        $body = json_encode(['success' => false, 'errors' => [['code' => 10000, 'message' => 'Authentication error']]]);
        $server = new MockHandler([new Response(403, ['Content-Type' => 'application/json'], $body)]);

        $this->expectException(ResponseException::class);
        $this->expectExceptionMessage('Authentication error');
        $this->adapter($server)->get('zones');
    }
}
