<?php

/**
 * REST API Entry Point
 *
 * A lightweight REST API for the Tourist RAG Agent.
 * Place this file in the `public/` directory and point your web server here.
 *
 * Endpoints:
 *   POST /ask          - Ask the agent a question (stateless)
 *   POST /chat         - Multi-turn chat (stateful via session_id)
 *   GET  /health       - Health check
 *
 * Example request:
 *   curl -X POST http://localhost:8080/ask \
 *        -H "Content-Type: application/json" \
 *        -d '{"question": "What are the best restaurants in Barcelona?"}'
 */

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;
use TouristAgent\ServiceContainer;

// ── Bootstrap ──────────────────────────────────────────────────────────────
$dotenv = Dotenv::createImmutable(__DIR__ . '/..');
$dotenv->safeLoad();

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// ── Simple router ──────────────────────────────────────────────────────────
$path   = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$path   = rtrim($path, '/');
$method = $_SERVER['REQUEST_METHOD'];

try {
    match (true) {
        $method === 'GET'  && $path === '/health' => handleHealth(),
        $method === 'POST' && $path === '/ask'    => handleAsk(),
        $method === 'POST' && $path === '/chat'   => handleChat(),
        default                                   => notFound(),
    };
} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error'   => $e->getMessage(),
    ]);
}

// ── Handlers ──────────────────────────────────────────────────────────────

function handleHealth(): void
{
    $container = new ServiceContainer();
    try {
        $health = $container->opensearch()->health();
        echo json_encode([
            'success'    => true,
            'status'     => 'ok',
            'opensearch' => $health['status'] ?? 'unknown',
        ]);
    } catch (\Throwable $e) {
        http_response_code(503);
        echo json_encode([
            'success'    => false,
            'status'     => 'degraded',
            'opensearch' => 'unavailable',
            'error'      => $e->getMessage(),
        ]);
    }
}

/**
 * Stateless single question/answer.
 *
 * Request body:
 * {
 *   "question": "What should I visit in Tokyo?",
 *   "filters": {                        // optional
 *     "country": "Japan",
 *     "category": "attraction"
 *   }
 * }
 */
function handleAsk(): void
{
    $body     = getJsonBody();
    $question = trim($body['question'] ?? '');

    if (empty($question)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => '`question` is required']);
        return;
    }

    $filters   = buildFilters($body['filters'] ?? []);
    $container = new ServiceContainer();
    $agent     = $container->agent();

    $response = $agent->ask($question, $filters);

    echo json_encode([
        'success'  => true,
        'question' => $response->question,
        'answer'   => $response->answer,
        'sources'  => $response->getSources(),
        'chunks'   => array_map(fn ($c) => [
            'title'    => $c->title,
            'score'    => round($c->score, 4),
            'location' => $c->location,
            'country'  => $c->country,
        ], $response->chunks),
    ]);
}

/**
 * Stateful multi-turn conversation via session_id.
 *
 * Request body:
 * {
 *   "session_id": "abc123",            // required; create any unique string
 *   "message": "Tell me more about that",
 *   "filters": { "country": "France" } // optional
 * }
 *
 * NOTE: For true stateful sessions across requests, replace the $_SESSION
 * storage below with Redis or a database store.
 */
function handleChat(): void
{
    session_start();

    $body      = getJsonBody();
    $sessionId = trim($body['session_id'] ?? '');
    $message   = trim($body['message'] ?? '');

    if (empty($sessionId) || empty($message)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => '`session_id` and `message` are required']);
        return;
    }

    // Restore conversation history from session
    $filters   = buildFilters($body['filters'] ?? []);
    $container = new ServiceContainer();
    $agent     = $container->agent();

    if (!empty($_SESSION["history_{$sessionId}"])) {
        // Manually inject the stored history into the agent's internal state
        // (using Reflection to access the private property for this demo)
        $reflection = new ReflectionClass($agent);
        $prop       = $reflection->getProperty('history');
        $prop->setAccessible(true);
        $prop->setValue($agent, $_SESSION["history_{$sessionId}"]);
    }

    $response = $agent->ask($message, $filters);

    // Persist updated history in session
    $reflection = $reflection ?? new ReflectionClass($agent);
    $prop       = $prop ?? $reflection->getProperty('history');
    $prop->setAccessible(true);
    $_SESSION["history_{$sessionId}"] = $prop->getValue($agent);

    echo json_encode([
        'success'    => true,
        'session_id' => $sessionId,
        'message'    => $message,
        'answer'     => $response->answer,
        'sources'    => $response->getSources(),
    ]);
}

// ── Utilities ─────────────────────────────────────────────────────────────

function getJsonBody(): array
{
    $raw = file_get_contents('php://input');
    if (empty($raw)) {
        return [];
    }
    $decoded = json_decode($raw, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid JSON body']);
        exit;
    }
    return $decoded;
}

function buildFilters(array $filterInput): array
{
    $filters = [];
    if (!empty($filterInput['country'])) {
        $filters[] = ['term' => ['country' => $filterInput['country']]];
    }
    if (!empty($filterInput['category'])) {
        $filters[] = ['term' => ['category' => $filterInput['category']]];
    }
    if (!empty($filterInput['location'])) {
        $filters[] = ['term' => ['location' => $filterInput['location']]];
    }
    return $filters;
}

function notFound(): void
{
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Endpoint not found']);
}
