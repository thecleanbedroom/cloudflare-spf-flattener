<?php

declare(strict_types=1);

namespace CloudflareSpf;

use Cloudflare\API\Adapter\Adapter;

/**
 * The Cloudflare API calls needed to read zones and to read and change their DNS records
 */
class CloudflareDns
{
    // maximums allowed by the api
    private const ZONES_PER_PAGE = 50;
    private const RECORDS_PER_PAGE = 5000000;

    private Adapter $adapter;
    /** @var string[] zone ids by name */
    private array $zoneIds = [];

    public function __construct(Adapter $adapter)
    {
        $this->adapter = $adapter;
    }

    /**
     * @return \stdClass with all zones of the account in "result"
     */
    public function listZones(): object
    {
        $zones = [];
        $page = 1;
        do {
            $body = $this->get('zones', ['page' => $page, 'per_page' => self::ZONES_PER_PAGE]);
            $zones = array_merge($zones, $body->result);
        } while ($page++ * self::ZONES_PER_PAGE < $body->result_info->total_count);

        return (object) ['result' => $zones, 'result_info' => $body->result_info];
    }

    public function zoneId(string $zone): string
    {
        if (!isset($this->zoneIds[$zone])) {
            $zones = $this->get('zones', ['name' => $zone])->result;
            if (!isset($zones[0]->id)) {
                throw new SpfException('No zone found using this api token for domain ' . $zone);
            }
            $this->zoneIds[$zone] = $zones[0]->id;
        }
        return $this->zoneIds[$zone];
    }

    /**
     * @return \stdClass with the records in "result"
     */
    public function listRecords(string $zoneId, array $query): object
    {
        return $this->get($this->recordsUri($zoneId), $query + [
            'page' => 1,
            'per_page' => self::RECORDS_PER_PAGE,
            'match' => 'all',
        ]);
    }

    /**
     * Apply all changes in one database transaction, so either all of them are made or none
     *
     * @see https://developers.cloudflare.com/dns/manage-dns-records/how-to/batch-record-changes/
     * @param array[] $records records to write; those with an "id" are changed, the others are created
     */
    public function writeRecords(string $zoneId, array $records): void
    {
        $batch = [];
        foreach ($records as $record) {
            $batch[isset($record['id']) ? 'patches' : 'posts'][] = $record;
        }
        $uri = $this->recordsUri($zoneId) . '/batch';
        $body = json_decode((string) $this->adapter->post($uri, $batch)->getBody());
        if (!isset($body->success) || $body->success !== true) {
            $errors = array_column($body->errors ?? [], 'message');
            throw new SpfException('Problem writing DNS records: ' . (implode(', ', $errors) ?: 'Unknown error'));
        }
    }

    private function recordsUri(string $zoneId): string
    {
        return 'zones/' . $zoneId . '/dns_records';
    }

    private function get(string $uri, array $query): \stdClass
    {
        $body = json_decode((string) $this->adapter->get($uri, $query)->getBody());
        if (!$body instanceof \stdClass || !isset($body->result, $body->result_info) || !is_array($body->result)) {
            throw new SpfException('Unexpected response from the Cloudflare api for ' . $uri);
        }
        return $body;
    }
}
