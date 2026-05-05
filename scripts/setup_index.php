#!/usr/bin/env php
<?php

/**
 * STEP 1 – Setup OpenSearch Index
 *
 * Run this once before ingesting any documents.
 *
 * Usage:
 *   php scripts/setup_index.php
 *   php scripts/setup_index.php --recreate   # Drop and recreate
 */

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;
use TouristAgent\ServiceContainer;

// ── Load .env ──────────────────────────────────────────────────────────────
$dotenv = Dotenv::createImmutable(__DIR__ . '/..');
$dotenv->safeLoad();

$recreate  = in_array('--recreate', $argv, true);
$container = new ServiceContainer();
$os        = $container->opensearch();

// ── Health check ───────────────────────────────────────────────────────────
echo "🔍 Checking OpenSearch health...\n";
try {
    $health = $os->health();
    $status = $health['status'] ?? 'unknown';
    echo "   Cluster status: {$status}\n\n";
} catch (\Throwable $e) {
    echo "❌ Cannot connect to OpenSearch: {$e->getMessage()}\n";
    echo "   Make sure OpenSearch is running on {$_ENV['OPENSEARCH_HOST']}:{$_ENV['OPENSEARCH_PORT']}\n";
    exit(1);
}

$indexName = $_ENV['OPENSEARCH_INDEX'] ?? 'tourist_documents';

// ── Optionally drop existing index ─────────────────────────────────────────
if ($recreate && $os->indexExists()) {
    echo "🗑️  Deleting existing index '{$indexName}'...\n";
    $os->deleteIndex();
    echo "   Done.\n";
}

// ── Create index ───────────────────────────────────────────────────────────
if ($os->indexExists()) {
    echo "ℹ️  Index '{$indexName}' already exists. Use --recreate to reset it.\n";
    exit(0);
}

echo "📦 Creating index '{$indexName}'...\n";

try {
    $result = $os->createIndex();

    if (isset($result['acknowledged']) && $result['acknowledged']) {
        echo "✅ Index created successfully!\n";
        echo "   Index: {$result['index']}\n";
    } else {
        echo "⚠️  Unexpected response:\n";
        print_r($result);
    }
} catch (\Throwable $e) {
    echo "❌ Failed to create index: {$e->getMessage()}\n";
    exit(1);
}

echo "\n🎉 Setup complete! Next step:\n";
echo "   php scripts/ingest_documents.php\n\n";
