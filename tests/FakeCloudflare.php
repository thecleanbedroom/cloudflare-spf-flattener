<?php

declare(strict_types=1);

namespace CloudflareSpf\Tests;

use Cloudflare\API\Adapter\Guzzle;
use Cloudflare\API\Auth\Auth;
use GuzzleHttp\Psr7\Response;

/**
 * In-memory Cloudflare API. The parent constructor is not called, so there is no HTTP client to send with.
 */
class FakeCloudflare extends Guzzle
{
    /** @var array[] records by id */
    public $records = [];
    /** @var array[] written records: [create or update, name, content] */
    public $writes = [];
    /** @var array[] write requests: [method, uri, data] */
    public $batches = [];
    public $rejectWrites = false;
    public $zoneLookups = 0;
    /** @var string[] */
    private $zones = [];

    public function __construct(?Auth $auth = null, ?string $baseURI = null)
    {
    }

    public static function withZones(string ...$zones): self
    {
        $api = new self();
        $api->zones = $zones;
        return $api;
    }

    public function addTxt(string $name, string $content): void
    {
        $id = 'id' . (count($this->records) + 1);
        $this->records[$id] = ['id' => $id, 'type' => 'TXT', 'name' => $name, 'content' => $content];
    }

    /** @return string[] contents of all TXT records at a name */
    public function txt(string $name): array
    {
        $found = array_filter($this->records, function (array $record) use ($name) {
            return $record['name'] === $name;
        });
        return array_values(array_column($found, 'content'));
    }

    public function request(string $method, string $uri, array $data = [], array $headers = [])
    {
        if ($method === 'get') {
            return $uri === 'zones' ? $this->listZones($data) : $this->searchRecords($data);
        }

        // as in the real batch endpoint, one bad change rejects them all
        if ($this->rejectWrites) {
            return new Response(200, [], json_encode(['success' => false, 'errors' => [['message' => 'rejected']]]));
        }
        $this->batches[] = [$method, $uri, $data];
        foreach ($data['patches'] ?? [] as $record) {
            $this->writes[] = ['update', $record['name'], $record['content']];
            $this->records[$record['id']] = $record + $this->records[$record['id']];
        }
        foreach ($data['posts'] ?? [] as $record) {
            $this->writes[] = ['create', $record['name'], $record['content']];
            $this->addTxt($record['name'], $record['content']);
        }
        return $this->respond([]);
    }

    private function listZones(array $query): Response
    {
        $this->zoneLookups++;
        $zones = array_values(array_filter($this->zones, function (string $zone) use ($query) {
            return !isset($query['name']) || $zone === $query['name'];
        }));
        $page = array_map(function (string $zone) {
            return ['id' => 'zone-' . $zone, 'name' => $zone];
        }, array_slice($zones, (($query['page'] ?? 1) - 1) * ($query['per_page'] ?? 20), $query['per_page'] ?? 20));

        return $this->respond($page, ['total_count' => count($zones)]);
    }

    private function searchRecords(array $query): Response
    {
        return $this->respond(array_values(array_filter($this->records, function (array $record) use ($query) {
            return $record['name'] === $query['name']
                && (!isset($query['content.contains']) || strpos($record['content'], $query['content.contains']) !== false);
        })));
    }

    private function respond(array $result, array $info = []): Response
    {
        return new Response(200, [], json_encode(['success' => true, 'result' => $result, 'result_info' => (object) $info]));
    }
}
