<?php

declare(strict_types=1);

namespace TouristAgent\RAG;

use TouristAgent\OpenSearch\OpenSearchClient;

/**
 * DocumentIngester
 *
 * Responsible for:
 *  1. Splitting raw tourist documents into overlapping chunks.
 *  2. Generating embeddings for each chunk.
 *  3. Indexing chunks into OpenSearch ready for retrieval.
 */
class DocumentIngester
{
    private OpenSearchClient $opensearch;
    private EmbeddingService $embedding;

    // Chunking parameters
    private int $chunkSize;    // target chars per chunk
    private int $chunkOverlap; // overlap chars between consecutive chunks

    public function __construct(
        OpenSearchClient $opensearch,
        EmbeddingService $embedding,
        int              $chunkSize    = 800,
        int              $chunkOverlap = 150
    ) {
        $this->opensearch   = $opensearch;
        $this->embedding    = $embedding;
        $this->chunkSize    = $chunkSize;
        $this->chunkOverlap = $chunkOverlap;
    }

    // ------------------------------------------------------------------
    // Public API
    // ------------------------------------------------------------------

    /**
     * Ingest a single document into OpenSearch.
     *
     * @param array{
     *   id?: string,
     *   title: string,
     *   content: string,
     *   category?: string,
     *   location?: string,
     *   country?: string,
     *   tags?: string[],
     *   source?: string,
     *   metadata?: array
     * } $document
     * @return int Number of chunks indexed.
     */
    public function ingest(array $document): int
    {
        $chunks = $this->chunk($document);
        $this->indexChunks($chunks);
        return count($chunks);
    }

    /**
     * Ingest multiple documents at once (uses OpenSearch bulk API).
     *
     * @return int Total chunks indexed.
     */
    public function ingestBatch(array $documents): int
    {
        $allChunks = [];
        foreach ($documents as $document) {
            $chunks      = $this->chunk($document);
            $allChunks[] = $chunks;
        }

        $merged = array_merge(...$allChunks);
        if (!empty($merged)) {
            $this->indexChunks($merged, batch: true);
        }

        return count($merged);
    }

    // ------------------------------------------------------------------
    // Chunking
    // ------------------------------------------------------------------

    /**
     * Split a document into overlapping text chunks.
     *
     * Each chunk inherits the parent document's metadata and gets its own
     * auto-generated ID.  The chunk index and total chunk count are
     * recorded so the LLM can understand provenance.
     *
     * @return array[]
     */
    public function chunk(array $document): array
    {
        $content = trim($document['content'] ?? '');
        if (empty($content)) {
            return [];
        }

        // First try to split on paragraph boundaries (double newline)
        $paragraphs = preg_split('/\n{2,}/', $content, -1, PREG_SPLIT_NO_EMPTY);
        $rawChunks  = $this->mergeIntoChunks($paragraphs);

        $docId    = $document['id'] ?? uniqid('doc_', true);
        $title    = $document['title'] ?? 'Untitled';
        $chunks   = [];

        foreach ($rawChunks as $index => $text) {
            $chunkId = "{$docId}_chunk_{$index}";

            // Prepend title for better retrieval context
            $embeddingText = "{$title}\n\n{$text}";

            $chunks[] = [
                'id'          => $chunkId,
                'doc_id'      => $docId,
                'title'       => $title,
                'content'     => $text,
                'chunk_index' => $index,
                'chunk_total' => 0, // filled after loop
                'category'    => $document['category'] ?? 'general',
                'location'    => $document['location'] ?? '',
                'country'     => $document['country'] ?? '',
                'tags'        => $document['tags'] ?? [],
                'source'      => $document['source'] ?? '',
                'language'    => $document['language'] ?? 'en',
                'created_at'  => date('c'),
                'metadata'    => $document['metadata'] ?? [],
                'embedding'   => $this->embedding->embed($embeddingText),
            ];
        }

        // Fill in total count
        $total = count($chunks);
        foreach ($chunks as &$chunk) {
            $chunk['chunk_total'] = $total;
        }

        return $chunks;
    }

    // ------------------------------------------------------------------
    // Internal helpers
    // ------------------------------------------------------------------

    /**
     * Merge paragraph strings into fixed-size chunks with overlap.
     *
     * @param  string[] $paragraphs
     * @return string[]
     */
    private function mergeIntoChunks(array $paragraphs): array
    {
        $chunks  = [];
        $current = '';

        foreach ($paragraphs as $paragraph) {
            // If adding this paragraph would exceed the chunk size, save current
            if (strlen($current) + strlen($paragraph) > $this->chunkSize && $current !== '') {
                $chunks[] = trim($current);

                // Keep the overlap from the end of the current chunk
                $overlap = substr($current, -$this->chunkOverlap);
                $current = $overlap . "\n\n";
            }

            $current .= $paragraph . "\n\n";
        }

        if (trim($current) !== '') {
            $chunks[] = trim($current);
        }

        return $chunks ?: [implode("\n\n", $paragraphs)];
    }

    /**
     * Index chunks into OpenSearch, one by one or in bulk.
     */
    private function indexChunks(array $chunks, bool $batch = false): void
    {
        if ($batch) {
            // Split into batches of 100 to stay under the bulk API limit
            foreach (array_chunk($chunks, 100) as $batchChunk) {
                $this->opensearch->bulkIndex($batchChunk);
            }
        } else {
            foreach ($chunks as $chunk) {
                $this->opensearch->indexDocument($chunk['id'], $chunk);
            }
        }

        $this->opensearch->refresh();
    }
}
