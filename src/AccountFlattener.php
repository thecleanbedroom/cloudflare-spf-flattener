<?php

declare(strict_types=1);

namespace CloudflareSpf;

use CloudflareSpf\Traits\CloudflareApi;
use CloudflareSpf\Traits\ChannelLogger;

class AccountFlattener
{
    use CloudflareApi;
    use ChannelLogger;

    protected string $apiToken;
    /** @var string[] */
    protected array $excluded = [];
    /** @var string[] */
    protected array $order = [];
    private bool $dryRun = false;

    public function __construct(string $apiToken, ?CloudflareDns $cloudflare = null)
    {
        $this->cloudflare = $cloudflare;
        $this->apiToken = $apiToken;
    }

    /**
     * Only log the changes that would be made
     */
    public function setDryRun(bool $dryRun): self
    {
        $this->dryRun = $dryRun;
        return $this;
    }

    protected function getApiToken(): string
    {
        return $this->apiToken;
    }

    public function setExcluded(array $excluded): self
    {
        $this->excluded = [];
        foreach ($excluded as $zone) {
            $this->addExcluded($zone);
        }
        return $this;
    }

    public function addExcluded(string $excluded): self
    {
        $this->excluded[] = ZoneFlattener::normalizeZoneName($excluded);
        return $this;
    }

    public function getExcluded(): array
    {
        return array_values($this->excluded);
    }

    /**
     * @return \stdClass with all zones of the account in "result"
     */
    public function getZones(): object
    {
        return $this->cloudflare()->listZones();
    }

    public function setOrder(array $order): self
    {
        $this->order = [];
        foreach ($order as $zone) {
            $this->addOrder($zone);
        }
        return $this;
    }

    public function addOrder(string $order): self
    {
        $this->order[] = ZoneFlattener::normalizeZoneName($order);
        return $this;
    }

    public function getOrder(): array
    {
        return array_values($this->order);
    }

    /**
     * @return array[] results of ZoneFlattener::flatten() by zone name
     */
    public function flatten(): array
    {
        $zoneNames = array_column($this->getZones()->result, 'name');
        $this->assertExclusionsExist($zoneNames);

        $this->notice('Start account spf flattening');
        $flattened = [];
        $failed = [];
        foreach ($this->sortZones($zoneNames) as $zoneName) {
            if (in_array($zoneName, $this->excluded, true)) {
                $this->info(sprintf('Excluded %s.  Skipping', $zoneName));
                continue;
            }
            try {
                $flattened[$zoneName] = $this->flattenZone($zoneName);
            } catch (\Throwable $e) {
                $failed[] = $zoneName;
                $this->error(sprintf('Problem flattening %s: %s', $zoneName, $e->getMessage()));
            }
        }
        if ($failed !== []) {
            throw new SpfException('Problem flattening zones: ' . implode(', ', $failed));
        }
        $this->notice('Finished account spf flattening');
        return $flattened;
    }

    protected function flattenZone(string $zoneName): array
    {
        $flattener = new ZoneFlattener($zoneName, $this->getApiToken(), $this->cloudflare());
        return $flattener->setLogger($this->logger())->setDryRun($this->dryRun)->flatten();
    }

    /**
     * A misspelled exclusion would leave the zone it was meant to protect open to changes
     */
    private function assertExclusionsExist(array $zoneNames): void
    {
        $unknown = array_diff($this->excluded, $zoneNames);
        if ($unknown !== []) {
            throw new SpfException('Excluded zones not found in this account: ' . implode(', ', $unknown));
        }
    }

    /**
     * @return string[] zones listed in the order setting first, then all others
     */
    private function sortZones(array $zoneNames): array
    {
        $unknown = array_diff($this->order, $zoneNames);
        if ($unknown !== []) {
            $this->warning('Ordered zones not found in this account: ' . implode(', ', $unknown));
        }
        return array_values(array_unique(array_merge(array_intersect($this->order, $zoneNames), $zoneNames)));
    }
}
