<?php

declare(strict_types=1);

namespace TouristAgent\Crawler;

use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use RuntimeException;

/**
 * Anti-blocking HTTP client.
 *
 * Mitigations built in:
 *   - Rotating User-Agent strings (real browser fingerprints)
 *   - Random delay between requests (jitter)
 *   - Per-domain cookie jar (session persistence)
 *   - Proxy rotation via ProxyManager
 *   - Per-domain rate limiting via RateLimiter
 *   - Exponential backoff on 429 / 503 / connection errors
 *   - Randomised Accept-Language header
 */
class HttpClient
{
    private const USER_AGENTS = [
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/123.0.0.0 Safari/537.36 Edg/123.0.0.0',
        'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
        'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_4_1) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.4.1 Safari/605.1.15',
        'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:125.0) Gecko/20100101 Firefox/125.0',
        'Mozilla/5.0 (Macintosh; Intel Mac OS X 14.4; rv:125.0) Gecko/20100101 Firefox/125.0',
        'Mozilla/5.0 (X11; Ubuntu; Linux x86_64; rv:125.0) Gecko/20100101 Firefox/125.0',
    ];

    private const ACCEPT_LANGUAGES = [
        'en-US,en;q=0.9',
        'en-GB,en;q=0.9',
        'en-US,en;q=0.9,fr;q=0.8',
        'en-US,en;q=0.8,de;q=0.7',
        'en-US,en;q=0.9,es;q=0.8',
    ];

    private ProxyManager $proxyManager;
    private RateLimiter  $rateLimiter;
    private int          $minDelayMs;
    private int          $maxDelayMs;
    private int          $maxRetries;

    /** @var array<string, CookieJar> */
    private array $cookieJars = [];

    public function __construct(
        ProxyManager $proxyManager,
        RateLimiter  $rateLimiter,
        int          $minDelayMs = 1000,
        int          $maxDelayMs = 3000,
        int          $maxRetries = 3
    ) {
        $this->proxyManager = $proxyManager;
        $this->rateLimiter  = $rateLimiter;
        $this->minDelayMs   = $minDelayMs;
        $this->maxDelayMs   = $maxDelayMs;
        $this->maxRetries   = $maxRetries;
    }

    /**
     * Perform a GET request with full anti-blocking measures applied.
     *
     * @throws RuntimeException on unrecoverable failure
     */
    public function get(string $url, array $headers = []): string
    {
        $this->rateLimiter->throttle($url);
        $this->randomDelay();

        $attempt = 0;
        $proxy   = $this->proxyManager->next();

        while ($attempt <= $this->maxRetries) {
            try {
                $client  = $this->buildClient($url, $proxy);
                $options = [
                    'headers' => array_merge($this->randomHeaders(), $headers),
                ];

                if ($proxy !== null) {
                    $options['proxy'] = $proxy;
                }

                $response   = $client->get($url, $options);
                $statusCode = $response->getStatusCode();

                if ($statusCode === 200) {
                    return (string) $response->getBody();
                }

                if (in_array($statusCode, [429, 503], true)) {
                    $this->backoff($attempt);
                    $proxy = $this->rotateProxy($proxy);
                    $attempt++;
                    continue;
                }

                throw new RuntimeException("HTTP {$statusCode} for {$url}");

            } catch (ConnectException $e) {
                // Network-level failure — try next proxy
                if ($proxy !== null) {
                    $this->proxyManager->markFailed($proxy);
                }
                $proxy = $this->proxyManager->next();
                $this->backoff($attempt);
                $attempt++;

            } catch (RequestException $e) {
                $code = $e->getResponse()?->getStatusCode() ?? 0;

                if (in_array($code, [429, 503], true)) {
                    $this->backoff($attempt);
                    $proxy = $this->rotateProxy($proxy);
                    $attempt++;
                    continue;
                }

                throw new RuntimeException("Request failed for {$url}: {$e->getMessage()}", 0, $e);
            }
        }

        throw new RuntimeException("Gave up after {$this->maxRetries} retries for {$url}");
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    private function buildClient(string $url, ?string $proxy): Client
    {
        $host = parse_url($url, PHP_URL_HOST) ?: 'default';

        if (!isset($this->cookieJars[$host])) {
            $this->cookieJars[$host] = new CookieJar();
        }

        return new Client([
            'timeout'     => 30,
            'cookies'     => $this->cookieJars[$host],
            'verify'      => true,
            'allow_redirects' => ['max' => 5],
        ]);
    }

    private function randomHeaders(): array
    {
        return [
            'User-Agent'      => self::USER_AGENTS[array_rand(self::USER_AGENTS)],
            'Accept'          => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            'Accept-Language' => self::ACCEPT_LANGUAGES[array_rand(self::ACCEPT_LANGUAGES)],
            'Accept-Encoding' => 'gzip, deflate, br',
            'DNT'             => '1',
            'Connection'      => 'keep-alive',
            'Upgrade-Insecure-Requests' => '1',
        ];
    }

    private function randomDelay(): void
    {
        $ms = random_int($this->minDelayMs, $this->maxDelayMs);
        usleep($ms * 1000);
    }

    /** Exponential backoff: 2^attempt seconds, capped at 60. */
    private function backoff(int $attempt): void
    {
        $seconds = min(2 ** $attempt, 60);
        echo "   ⏳ Backing off {$seconds}s (attempt {$attempt})...\n";
        sleep($seconds);
    }

    private function rotateProxy(?string $currentProxy): ?string
    {
        if ($currentProxy !== null) {
            $this->proxyManager->markFailed($currentProxy);
        }
        return $this->proxyManager->next();
    }
}
