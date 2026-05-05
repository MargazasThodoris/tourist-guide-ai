<?php

declare(strict_types=1);

namespace TouristAgent\RAG;

use TouristAgent\OpenSearch\OpenSearchClient;

/**
 * Retriever
 *
 * Fetches the most relevant document chunks from OpenSearch for a given
 * user query, using hybrid search (BM25 + kNN) or plain text search when
 * embeddings are not available.
 */
class Retriever
{
    private OpenSearchClient $opensearch;
    private EmbeddingService $embedding;
    private int              $topK;
    private float            $minScore;

    public function __construct(
        OpenSearchClient $opensearch,
        EmbeddingService $embedding,
        int              $topK     = 5,
        float            $minScore = 0.0
    ) {
        $this->opensearch = $opensearch;
        $this->embedding  = $embedding;
        $this->topK       = $topK;
        $this->minScore   = $minScore;
    }

    // ------------------------------------------------------------------
    // Public API
    // ------------------------------------------------------------------

    /**
     * Retrieve the most relevant chunks for a user query.
     *
     * Tries hybrid search first; falls back to text-only search if the
     * kNN plugin is unavailable.
     *
     * @param  string   $query   User's natural-language question.
     * @param  array    $filters Optional OpenSearch term/range filters.
     * @return RetrievedChunk[]
     */
    public function retrieve(string $query, array $filters = []): array
    {
        try {
            $vector  = $this->embedding->embed($query);
            $results = $this->opensearch->hybridSearch(
                $query,
                $vector,
                $this->topK,
                $filters,
                $this->minScore
            );
        } catch (\Throwable) {
            // Fall back to plain BM25 if kNN is not available
            $results = $this->opensearch->textSearch($query, $this->topK, $filters);
        }

        return $this->parseHits($results);
    }

    /**
     * Pure text retrieval (BM25 only, no vector needed).
     *
     * @return RetrievedChunk[]
     */
    public function retrieveByText(string $query, array $filters = []): array
    {
        $results = $this->opensearch->textSearch($query, $this->topK, $filters);
        return $this->parseHits($results);
    }

    /**
     * Build a context string suitable for injection into a Claude prompt.
     *
     * Each chunk is wrapped with its metadata so Claude can reason about
     * the provenance of the information.
     *
     * @param  RetrievedChunk[] $chunks
     */
    public function buildContext(array $chunks, int $maxTokens = 3000): string
    {
        $context      = '';
        $approxTokens = 0;

        foreach ($chunks as $i => $chunk) {
            $section  = sprintf(
                "--- Document %d ---\n",
                $i + 1
            );
            $section .= "Title: {$chunk->title}\n";

            if ($chunk->location) {
                $section .= "Location: {$chunk->location}";
                if ($chunk->country) {
                    $section .= ", {$chunk->country}";
                }
                $section .= "\n";
            }

            if (!empty($chunk->tags)) {
                $section .= "Tags: " . implode(', ', $chunk->tags) . "\n";
            }

            $section .= "Content:\n{$chunk->content}\n\n";

            // Rough token estimate: 1 token ≈ 4 chars
            $sectionTokens = (int) (strlen($section) / 4);
            if ($approxTokens + $sectionTokens > $maxTokens) {
                break;
            }

            $context      .= $section;
            $approxTokens += $sectionTokens;
        }

        return trim($context);
    }

    // ------------------------------------------------------------------
    // Internal helpers
    // ------------------------------------------------------------------

    /**
     * Parse raw OpenSearch hits into typed RetrievedChunk objects.
     *
     * @return RetrievedChunk[]
     */
    private function parseHits(array $response): array
    {
        $hits   = $response['hits']['hits'] ?? [];
        $chunks = [];

        foreach ($hits as $hit) {
            $source   = $hit['_source'] ?? [];
            $chunks[] = new RetrievedChunk(
                id:       $hit['_id'] ?? '',
                score:    (float) ($hit['_score'] ?? 0),
                title:    $source['title'] ?? '',
                content:  $source['content'] ?? '',
                category: $source['category'] ?? '',
                location: $source['location'] ?? '',
                country:  $source['country'] ?? '',
                tags:     $source['tags'] ?? [],
                metadata: $source['metadata'] ?? [],
            );
        }

        return $chunks;
    }
}
