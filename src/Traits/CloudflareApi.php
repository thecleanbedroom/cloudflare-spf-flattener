<?php

declare(strict_types=1);

namespace CloudflareSpf\Traits;

use Cloudflare\API\Adapter\Guzzle;
use Cloudflare\API\Auth\APIToken;
use CloudflareSpf\CloudflareAdapter;
use CloudflareSpf\CloudflareDns;

trait CloudflareApi
{
    /** @var CloudflareDns|null */
    private $cloudflare;

    abstract protected function getApiToken(): string;

    public function getApiAdapter(): Guzzle
    {
        return new CloudflareAdapter(new APIToken($this->getApiToken()));
    }

    protected function cloudflare(): CloudflareDns
    {
        if ($this->cloudflare === null) {
            $this->cloudflare = new CloudflareDns($this->getApiAdapter());
        }
        return $this->cloudflare;
    }
}
