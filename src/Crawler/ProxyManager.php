<?php

declare(strict_types=1);

namespace TouristAgent\Crawler;

/**
 * Manages a pool of HTTP proxies with round-robin rotation and failure tracking.
 * If no proxies are configured, all requests go direct.
 */
class ProxyManager
{
    /** @var string[] */
    private array $proxies;

    /** @var array<string, int> failed proxy → unix timestamp when it failed */
    private array $failed = [];

    private int $cooldownSeconds;
    private int $current = 0;

    /**
     * @param string[] $proxies          Proxy URLs: http://user:pass@host:port
     * @param int      $cooldownSeconds  How long to skip a failed proxy before retrying
     */
    public function __construct(array $proxies = [], int $cooldownSeconds = 300)
    {
        $this->proxies         = $proxies;
        $this->cooldownSeconds = $cooldownSeconds;
    }

    public function hasProxies(): bool
    {
        return !empty($this->proxies);
    }

    /** Return the next available proxy URL, or null for a direct connection. */
    public function next(): ?string
    {
        if (empty($this->proxies)) {
            return null;
        }

        $total   = count($this->proxies);
        $checked = 0;

        while ($checked < $total) {
            $proxy = $this->proxies[$this->current % $total];
            $this->current++;
            $checked++;

            if (!$this->isFailed($proxy)) {
                return $proxy;
            }
        }

        // All proxies are in cooldown — clear the failed list and try again
        $this->failed = [];
        return $this->proxies[0];
    }

    public function markFailed(string $proxy): void
    {
        $this->failed[$proxy] = time();
    }

    private function isFailed(string $proxy): bool
    {
        if (!isset($this->failed[$proxy])) {
            return false;
        }
        if ((time() - $this->failed[$proxy]) > $this->cooldownSeconds) {
            unset($this->failed[$proxy]);
            return false;
        }
        return true;
    }
}
