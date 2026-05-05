#!/usr/bin/env php
<?php

/**
 * STEP 3 – Interactive Chat
 *
 * Starts an interactive terminal session with the Tourist RAG Agent.
 *
 * Usage:
 *   php scripts/chat.php
 *   php scripts/chat.php --debug       # Shows retrieved chunks
 *   php scripts/chat.php --country=France  # Filter by country
 */

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;
use TouristAgent\ServiceContainer;

// ── Load .env ──────────────────────────────────────────────────────────────
$dotenv = Dotenv::createImmutable(__DIR__ . '/..');
$dotenv->safeLoad();

// ── Parse CLI args ─────────────────────────────────────────────────────────
$debug   = in_array('--debug', $argv, true);
$country = null;
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--country=')) {
        $country = substr($arg, 10);
    }
}

// ── Filters ────────────────────────────────────────────────────────────────
$filters = [];
if ($country) {
    $filters[] = ['term' => ['country' => $country]];
}

// ── Boot agent ─────────────────────────────────────────────────────────────
$container = new ServiceContainer();
$agent     = $container->agent();

// ── Welcome banner ─────────────────────────────────────────────────────────
echo "\n";
echo "╔══════════════════════════════════════════════════════════╗\n";
echo "║        🌍  Tourist RAG Agent  (powered by Claude)        ║\n";
echo "╚══════════════════════════════════════════════════════════╝\n";
echo "\n";
if ($country) {
    echo "  🗺️  Filter active: Country = {$country}\n";
}
if ($debug) {
    echo "  🔍 Debug mode: ON (retrieved chunks will be shown)\n";
}
echo "\n";
echo "  Ask me anything about tourist destinations, attractions,\n";
echo "  food, transport, tips, and more!\n";
echo "\n";
echo "  Commands: 'reset' (clear history) | 'quit' / 'exit'\n";
echo "  ─────────────────────────────────────────────────────────\n\n";

// ── Chat loop ──────────────────────────────────────────────────────────────
while (true) {
    echo "You: ";
    $input = trim((string) fgets(STDIN));

    if ($input === '') {
        continue;
    }

    if (in_array(strtolower($input), ['quit', 'exit', 'q'], true)) {
        echo "\n👋 Safe travels! Goodbye.\n\n";
        break;
    }

    if (strtolower($input) === 'reset') {
        $agent->resetHistory();
        echo "\n🔄 Conversation history cleared.\n\n";
        continue;
    }

    echo "\n⏳ Searching knowledge base and generating answer...\n\n";

    try {
        $response = $agent->ask($input, $filters);

        // Show retrieved sources in debug mode
        if ($debug && !empty($response->chunks)) {
            echo "┌── Retrieved Chunks ────────────────────────────────────┐\n";
            foreach ($response->chunks as $i => $chunk) {
                $score = number_format($chunk->score, 4);
                echo "│  [" . ($i + 1) . "] Score {$score} | {$chunk->title}\n";
                if ($chunk->location) {
                    echo "│      Location: {$chunk->location}, {$chunk->country}\n";
                }
            }
            echo "└────────────────────────────────────────────────────────┘\n\n";
        }

        echo "Agent: " . $response->answer . "\n";

        // Show sources (always)
        $sources = $response->getSources();
        if (!empty($sources)) {
            echo "\n  📚 Sources: " . implode(' | ', $sources) . "\n";
        }

        echo "\n  ─────────────────────────────────────────────────────────\n\n";

    } catch (\Throwable $e) {
        echo "❌ Error: {$e->getMessage()}\n\n";
        if ($debug) {
            echo $e->getTraceAsString() . "\n\n";
        }
    }
}
