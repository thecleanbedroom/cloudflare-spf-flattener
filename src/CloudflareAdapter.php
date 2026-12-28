<?php

declare(strict_types=1);

namespace CloudflareSpf;

use Cloudflare\API\Adapter\Guzzle;
use Cloudflare\API\Adapter\ResponseException;
use Cloudflare\API\Auth\Auth;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;

/**
 * SDK adapter with timeouts. The SDK builds its client without any, so a stalled connection would hang the run
 */
class CloudflareAdapter extends Guzzle
{
    private const CONNECT_TIMEOUT = 10;
    private const TIMEOUT = 60;

    private $client;

    public function __construct(Auth $auth, string $baseURI = null)
    {
        $this->client = new Client([
            'base_uri' => $baseURI ?? 'https://api.cloudflare.com/client/v4/',
            'headers' => $auth->getHeaders(),
            'connect_timeout' => self::CONNECT_TIMEOUT,
            'timeout' => self::TIMEOUT,
        ]);
    }

    public function request(string $method, string $uri, array $data = [], array $headers = [])
    {
        try {
            return $this->client->request($method, $uri, [
                'headers' => $headers,
                ($method === 'get' ? 'query' : 'json') => $data,
            ]);
        } catch (RequestException $err) {
            throw ResponseException::fromRequestException($err);
        }
    }
}
