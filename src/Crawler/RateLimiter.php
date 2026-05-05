<?php

declare(strict_types=1);

namespace TouristAgent\Crawler;

/**
 * Per-domain rate limiter.
 * Tracks the last request time per host and sleeps if the minimum interval
 * has not yet elapsed.
 */
class RateLimiter
{
    /** @var array<string, float> host → microtime of last request */
    private array $lastRequest = [];

    private float $minIntervalSeconds;

    public function __construct(float $minIntervalSeconds = 2.0)
    {
        $this->minIntervalSeconds = $minIntervalSeconds;
    }

    /**
     * Block until the rate limit allows a request to the given URL's host.
     */
    public function throttle(string $url): void
    {
        $host = parse_url($url, PHP_URL_HOST) ?: $url;

        if (isset($this->lastRequest[$host])) {
            $elapsed = microtime(true) - $this->lastRequest[$host];
            $wait    = $this->minIntervalSeconds - $elapsed;

            if ($wait > 0) {
                usleep((int) ($wait * 1_000_000));
            }
        }

        $this->lastRequest[$host] = microtime(true);
    }
}
