#!/usr/bin/env php
<?php

/**
 * STEP 2 – Ingest Documents
 *
 * Chunks, embeds, and indexes all sample tourist documents into OpenSearch.
 *
 * Usage:
 *   php scripts/ingest_documents.php
 *   php scripts/ingest_documents.php --file=data/my_docs.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;
use TouristAgent\ServiceContainer;

// ── Load .env ──────────────────────────────────────────────────────────────
$dotenv = Dotenv::createImmutable(__DIR__ . '/..');
$dotenv->safeLoad();

// ── Resolve document file ──────────────────────────────────────────────────
$fileArg  = null;
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--file=')) {
        $fileArg = substr($arg, 7);
    }
}

$docFile = $fileArg
    ? realpath($fileArg)
    : realpath(__DIR__ . '/../data/sample_documents.php');

if (!$docFile || !file_exists($docFile)) {
    echo "❌ Document file not found: " . ($fileArg ?? 'data/sample_documents.php') . "\n";
    exit(1);
}

echo "📄 Loading documents from: {$docFile}\n\n";
$documents = require $docFile;

if (!is_array($documents) || empty($documents)) {
    echo "❌ No documents found in the file.\n";
    exit(1);
}

// ── Setup services ─────────────────────────────────────────────────────────
$container = new ServiceContainer();
$ingester  = $container->ingester();
$os        = $container->opensearch();

if (!$os->indexExists()) {
    echo "⚠️  Index does not exist. Run setup_index.php first.\n";
    exit(1);
}

// ── Ingest ─────────────────────────────────────────────────────────────────
$total        = count($documents);
$totalChunks  = 0;
$errors       = 0;

echo "🚀 Ingesting {$total} documents...\n\n";

foreach ($documents as $i => $document) {
    $title = $document['title'] ?? "Document #" . ($i + 1);
    $num   = $i + 1;

    try {
        $chunks = $ingester->ingest($document);
        $totalChunks += $chunks;
        echo "  [{$num}/{$total}] ✅ '{$title}' → {$chunks} chunk(s)\n";
    } catch (\Throwable $e) {
        $errors++;
        echo "  [{$num}/{$total}] ❌ '{$title}' → Error: {$e->getMessage()}\n";
    }
}

echo "\n";
echo "─────────────────────────────────────────\n";
echo "📊 Summary\n";
echo "─────────────────────────────────────────\n";
echo "   Documents processed : {$total}\n";
echo "   Total chunks indexed: {$totalChunks}\n";
echo "   Errors              : {$errors}\n";
echo "─────────────────────────────────────────\n\n";

if ($errors === 0) {
    echo "✅ All documents ingested successfully!\n";
    echo "\n🎉 Next step:\n";
    echo "   php scripts/chat.php\n\n";
} else {
    echo "⚠️  Ingestion completed with {$errors} error(s). Check output above.\n\n";
}
