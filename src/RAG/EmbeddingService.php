<?php

declare(strict_types=1);

namespace TouristAgent\RAG;

use GuzzleHttp\Client;
use RuntimeException;

/**
 * EmbeddingService
 *
 * Generates vector embeddings for text using one of three providers:
 *   - openai      : OpenAI text-embedding-3-small / text-embedding-ada-002
 *   - simple_tfidf: A lightweight TF-IDF-like hash embedding (no API key needed)
 *
 * For production, use the openai provider.
 * For local / demo / testing, use simple_tfidf.
 */
class EmbeddingService
{
    private Client $http;
    private string $provider;
    private string $model;
    private int    $dimensions;

    public function __construct(
        string $provider   = 'simple_tfidf',
        string $model      = 'text-embedding-3-small',
        int    $dimensions = 1536
    ) {
        $this->provider   = $provider;
        $this->model      = $model;
        $this->dimensions = $dimensions;
        $this->http       = new Client(['timeout' => 30]);
    }

    // ------------------------------------------------------------------
    // Public API
    // ------------------------------------------------------------------

    /**
     * Generate an embedding vector for a single piece of text.
     *
     * @return float[]
     */
    public function embed(string $text): array
    {
        return match ($this->provider) {
            'openai'       => $this->embedWithOpenAI($text),
            'simple_tfidf' => $this->embedWithTFIDF($text),
            default        => throw new RuntimeException("Unknown embedding provider: {$this->provider}"),
        };
    }

    /**
     * Generate embeddings for multiple texts in one request (batch).
     *
     * @return float[][]
     */
    public function embedBatch(array $texts): array
    {
        if ($this->provider === 'openai') {
            return $this->embedBatchWithOpenAI($texts);
        }

        // Fallback: embed one by one
        return array_map(fn (string $t) => $this->embed($t), $texts);
    }

    public function getDimensions(): int
    {
        return $this->dimensions;
    }

    // ------------------------------------------------------------------
    // OpenAI provider
    // ------------------------------------------------------------------

    private function embedWithOpenAI(string $text): array
    {
        $apiKey = $_ENV['OPENAI_API_KEY'] ?? '';
        if (empty($apiKey)) {
            throw new RuntimeException('OPENAI_API_KEY is not set');
        }

        $response = $this->http->post('https://api.openai.com/v1/embeddings', [
            'headers' => [
                'Authorization' => "Bearer {$apiKey}",
                'Content-Type'  => 'application/json',
            ],
            'json' => [
                'model'      => $this->model,
                'input'      => $text,
                'dimensions' => $this->dimensions,
            ],
        ]);

        $data = json_decode($response->getBody()->getContents(), true);
        return $data['data'][0]['embedding'];
    }

    private function embedBatchWithOpenAI(array $texts): array
    {
        $apiKey = $_ENV['OPENAI_API_KEY'] ?? '';
        if (empty($apiKey)) {
            throw new RuntimeException('OPENAI_API_KEY is not set');
        }

        $response = $this->http->post('https://api.openai.com/v1/embeddings', [
            'headers' => [
                'Authorization' => "Bearer {$apiKey}",
                'Content-Type'  => 'application/json',
            ],
            'json' => [
                'model'      => $this->model,
                'input'      => $texts,
                'dimensions' => $this->dimensions,
            ],
        ]);

        $data       = json_decode($response->getBody()->getContents(), true);
        $embeddings = [];

        // The API returns items sorted by index
        usort($data['data'], fn ($a, $b) => $a['index'] <=> $b['index']);
        foreach ($data['data'] as $item) {
            $embeddings[] = $item['embedding'];
        }

        return $embeddings;
    }

    // ------------------------------------------------------------------
    // Simple TF-IDF-like hash embedding (no external API)
    // ------------------------------------------------------------------
    //
    // This produces a deterministic, fixed-length vector from text using
    // character n-grams hashed into a dense float array. It is NOT as
    // powerful as a trained embedding model, but it works without an API
    // key and is great for demos, unit tests, and local development.
    //
    // For production RAG systems, replace this with OpenAI or a local
    // model (e.g., llama.cpp with a sentence-transformer).

    private function embedWithTFIDF(string $text): array
    {
        $text   = strtolower(preg_replace('/[^\w\s]/', ' ', $text));
        $tokens = preg_split('/\s+/', trim($text), -1, PREG_SPLIT_NO_EMPTY);

        $vector = array_fill(0, $this->dimensions, 0.0);
        $total  = 0;

        foreach ($tokens as $token) {
            // Unigrams
            $this->addToVector($vector, $token, 1.0);
            $total++;

            // Character trigrams (captures morphological similarity)
            $len = strlen($token);
            for ($i = 0; $i <= $len - 3; $i++) {
                $trigram = substr($token, $i, 3);
                $this->addToVector($vector, $trigram, 0.5);
                $total++;
            }
        }

        // L2-normalise
        return $this->normalise($vector);
    }

    private function addToVector(array &$vector, string $token, float $weight): void
    {
        // Map token to two positions via independent hash functions to reduce
        // collisions (similar to feature hashing / the "hashing trick").
        $hash1 = crc32($token) % $this->dimensions;
        $hash2 = crc32($token . '_2') % $this->dimensions;

        $vector[abs($hash1)] += $weight;
        $vector[abs($hash2)] += $weight * 0.7;
    }

    private function normalise(array $vector): array
    {
        $magnitude = sqrt(array_sum(array_map(fn ($v) => $v * $v, $vector)));

        if ($magnitude < 1e-10) {
            return $vector; // zero vector — leave as-is
        }

        return array_map(fn ($v) => $v / $magnitude, $vector);
    }
}
