#!/usr/bin/env php
<?php

/**
 * STEP 2b – Crawl & Ingest Tourist Data
 *
 * Fetches tourist guide content from WikiVoyage and/or WikiTravel,
 * then either saves it to a file or ingests directly into OpenSearch.
 *
 * Usage:
 *   php scripts/crawl.php
 *   php scripts/crawl.php --sources=wikivoyage,wikitravel
 *   php scripts/crawl.php --destinations=Paris,Tokyo,Barcelona
 *   php scripts/crawl.php --destinations-file=data/destinations.txt
 *   php scripts/crawl.php --ingest                          # index into OpenSearch
 *   php scripts/crawl.php --output=data/crawled_docs.php   # save to file
 *   php scripts/crawl.php --ingest --sources=wikivoyage --destinations=Rome
 */

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;
use TouristAgent\Crawler\CrawlerService;
use TouristAgent\Crawler\HttpClient;
use TouristAgent\Crawler\ProxyManager;
use TouristAgent\Crawler\RateLimiter;
use TouristAgent\Crawler\Sources\WikiVoyageSource;
use TouristAgent\Crawler\Sources\WikiTravelSource;
use TouristAgent\ServiceContainer;

// ── Load .env ──────────────────────────────────────────────────────────────
$dotenv = Dotenv::createImmutable(__DIR__ . '/..');
$dotenv->safeLoad();

// ── Parse CLI args ─────────────────────────────────────────────────────────
$args = array_slice($argv, 1);

function argValue(array $args, string $flag): ?string {
    foreach ($args as $arg) {
        if (str_starts_with($arg, "--{$flag}=")) {
            return substr($arg, strlen("--{$flag}="));
        }
    }
    return null;
}

function hasFlag(array $args, string $flag): bool {
    return in_array("--{$flag}", $args, true);
}

$sourcesArg      = argValue($args, 'sources')          ?? $_ENV['CRAWLER_SOURCES']  ?? 'wikivoyage';
$destinationsArg = argValue($args, 'destinations')     ?? null;
$destinFile      = argValue($args, 'destinations-file') ?? $_ENV['CRAWLER_DESTINATIONS_FILE'] ?? __DIR__ . '/../data/destinations.txt';
$outputFile      = argValue($args, 'output')           ?? null;
$doIngest        = hasFlag($args, 'ingest');

// ── Resolve destinations ───────────────────────────────────────────────────
if ($destinationsArg !== null) {
    $destinations = array_map('trim', explode(',', $destinationsArg));
} elseif (file_exists($destinFile)) {
    $lines        = file($destinFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $destinations = array_filter($lines, fn ($l) => !str_starts_with(ltrim($l), '#'));
    $destinations = array_values(array_map('trim', $destinations));
} else {
    // Sensible defaults so it works out of the box
    $destinations = ['Paris', 'Barcelona', 'Tokyo', 'Rome', 'New York City', 'Amsterdam', 'Bangkok'];
}

$selectedSources = array_map('trim', explode(',', strtolower($sourcesArg)));

// ── Build HTTP infrastructure ──────────────────────────────────────────────
$proxies = [];
$rawProxies = $_ENV['CRAWLER_PROXIES'] ?? '';
if (!empty($rawProxies)) {
    $proxies = array_filter(array_map('trim', explode(',', $rawProxies)));
}

$proxyManager = new ProxyManager(
    proxies:         $proxies,
    cooldownSeconds: (int) ($_ENV['CRAWLER_PROXY_COOLDOWN'] ?? 300),
);

$rateLimiter = new RateLimiter(
    minIntervalSeconds: (float) ($_ENV['CRAWLER_RATE_LIMIT_SECONDS'] ?? 2.0),
);

$http = new HttpClient(
    proxyManager: $proxyManager,
    rateLimiter:  $rateLimiter,
    minDelayMs:   (int) ($_ENV['CRAWLER_MIN_DELAY_MS'] ?? 1000),
    maxDelayMs:   (int) ($_ENV['CRAWLER_MAX_DELAY_MS'] ?? 3000),
    maxRetries:   (int) ($_ENV['CRAWLER_MAX_RETRIES']  ?? 3),
);

// ── Optionally wire up the ingester ───────────────────────────────────────
$ingester = null;
if ($doIngest) {
    $container = new ServiceContainer();

    if (!$container->opensearch()->indexExists()) {
        echo "❌ OpenSearch index not found. Run setup_index.php first.\n";
        exit(1);
    }

    $ingester = $container->ingester();
}

// ── Register sources ──────────────────────────────────────────────────────
$crawler = new CrawlerService($ingester);

if (in_array('wikivoyage', $selectedSources, true)) {
    $crawler->addSource(new WikiVoyageSource($http));
}
if (in_array('wikitravel', $selectedSources, true)) {
    $crawler->addSource(new WikiTravelSource($http));
}

// ── Banner ─────────────────────────────────────────────────────────────────
echo "\n";
echo "╔══════════════════════════════════════════════════════════╗\n";
echo "║            🕷️  Tourist Guide Crawler                     ║\n";
echo "╚══════════════════════════════════════════════════════════╝\n\n";
echo "  Sources      : " . implode(', ', $selectedSources) . "\n";
echo "  Destinations : " . count($destinations) . "\n";
echo "  Proxies      : " . (empty($proxies) ? 'none (direct)' : count($proxies)) . "\n";
echo "  Ingest       : " . ($doIngest ? 'yes' : 'no (use --ingest to index)') . "\n";
echo "  Output file  : " . ($outputFile ?? 'none (use --output=path.php to save)') . "\n";
echo "\n";

// ── Run ────────────────────────────────────────────────────────────────────
$crawler->crawl($destinations, ingest: $doIngest, outputFile: $outputFile);

echo "✅ Done!\n\n";

if (!$doIngest && $outputFile === null) {
    echo "💡 Tip: use --ingest to index results, or --output=data/crawled.php to save them.\n\n";
}
