<?php

declare(strict_types=1);

namespace TouristAgent\OpenSearch;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use RuntimeException;

/**
 * OpenSearch Client
 * Handles all communication with the OpenSearch cluster.
 */
class OpenSearchClient
{
    private Client $http;
    private string $baseUrl;
    private string $index;

    public function __construct(
        string $host,
        int    $port,
        string $index,
        string $username = '',
        string $password = '',
        string $scheme   = 'http'
    ) {
        $this->index   = $index;
        $this->baseUrl = "{$scheme}://{$host}:{$port}";

        $config = [
            'base_uri' => $this->baseUrl,
            'headers'  => ['Content-Type' => 'application/json', 'Accept' => 'application/json'],
            'timeout'  => 30,
        ];

        if ($username && $password) {
            $config['auth'] = [$username, $password];
        }

        $this->http = new Client($config);
    }

    // ------------------------------------------------------------------
    // Index Management
    // ------------------------------------------------------------------

    /**
     * Create the tourist documents index with appropriate mappings.
     */
    public function createIndex(array $mappings = []): array
    {
        $defaultMappings = [
            'settings' => [
                'number_of_shards'   => 1,
                'number_of_replicas' => 0,
                'analysis'           => [
                    'analyzer' => [
                        'tourist_analyzer' => [
                            'type'      => 'standard',
                            'stopwords' => '_english_',
                        ],
                    ],
                ],
            ],
            'mappings' => [
                'properties' => [
                    'id'          => ['type' => 'keyword'],
                    'title'       => ['type' => 'text', 'analyzer' => 'tourist_analyzer', 'boost' => 2],
                    'content'     => ['type' => 'text', 'analyzer' => 'tourist_analyzer'],
                    'category'    => ['type' => 'keyword'],
                    'location'    => ['type' => 'keyword'],
                    'country'     => ['type' => 'keyword'],
                    'tags'        => ['type' => 'keyword'],
                    'language'    => ['type' => 'keyword'],
                    'source'      => ['type' => 'keyword'],
                    'created_at'  => ['type' => 'date'],
                    'embedding'   => [
                        'type'       => 'knn_vector',
                        'dimension'  => (int) ($_ENV['EMBEDDING_DIMENSIONS'] ?? 1536),
                        'method'     => [
                            'name'       => 'hnsw',
                            'space_type' => 'l2',
                            'engine'     => 'faiss',
                        ],
                    ],
                    'metadata'    => ['type' => 'object', 'dynamic' => true],
                ],
            ],
        ];

        $body = array_merge_recursive($defaultMappings, $mappings);

        return $this->request('PUT', "/{$this->index}", $body);
    }

    /**
     * Check whether the index already exists.
     */
    public function indexExists(): bool
    {
        try {
            $response = $this->http->head("/{$this->index}");
            return $response->getStatusCode() === 200;
        } catch (\Exception) {
            return false;
        }
    }

    /**
     * Delete the index (use with care!).
     */
    public function deleteIndex(): array
    {
        return $this->request('DELETE', "/{$this->index}");
    }

    // ------------------------------------------------------------------
    // Document Operations
    // ------------------------------------------------------------------

    /**
     * Index a single document.
     */
    public function indexDocument(string $id, array $document): array
    {
        return $this->request('PUT', "/{$this->index}/_doc/{$id}", $document);
    }

    /**
     * Bulk-index multiple documents in a single request.
     */
    public function bulkIndex(array $documents): array
    {
        $body = '';
        foreach ($documents as $doc) {
            $docId = $doc['id'] ?? uniqid('doc_', true);
            $meta  = json_encode(['index' => ['_index' => $this->index, '_id' => $docId]]);
            $body .= $meta . "\n" . json_encode($doc) . "\n";
        }

        $response = $this->http->post("/_bulk", [
            'body'    => $body,
            'headers' => ['Content-Type' => 'application/x-ndjson'],
        ]);

        return json_decode($response->getBody()->getContents(), true);
    }

    /**
     * Delete a document by ID.
     */
    public function deleteDocument(string $id): array
    {
        return $this->request('DELETE', "/{$this->index}/_doc/{$id}");
    }

    // ------------------------------------------------------------------
    // Search Operations
    // ------------------------------------------------------------------

    /**
     * Perform a BM25 full-text search.
     */
    public function search(array $query): array
    {
        return $this->request('POST', "/{$this->index}/_search", $query);
    }

    /**
     * Perform a k-NN vector similarity search.
     */
    public function knnSearch(array $vector, int $k = 5, array $filters = []): array
    {
        $query = [
            'size'  => $k,
            'query' => [
                'knn' => [
                    'embedding' => [
                        'vector' => $vector,
                        'k'      => $k,
                    ],
                ],
            ],
            '_source' => ['title', 'content', 'category', 'location', 'country', 'tags', 'metadata'],
        ];

        if (!empty($filters)) {
            $query['query'] = [
                'bool' => [
                    'must'   => $query['query'],
                    'filter' => $filters,
                ],
            ];
        }

        return $this->request('POST', "/{$this->index}/_search", $query);
    }

    /**
     * Hybrid search: combines BM25 text search + kNN vector search.
     */
    public function hybridSearch(
        string $text,
        array  $vector,
        int    $k        = 5,
        array  $filters  = [],
        float  $minScore = 0.0
    ): array {
        $query = [
            'size'      => $k,
            'min_score' => $minScore,
            'query'     => [
                'bool' => [
                    'should' => [
                        [
                            'multi_match' => [
                                'query'  => $text,
                                'fields' => ['title^2', 'content', 'tags', 'location', 'country'],
                                'type'   => 'best_fields',
                                'boost'  => 0.4,
                            ],
                        ],
                        [
                            'knn' => [
                                'embedding' => [
                                    'vector' => $vector,
                                    'k'      => $k,
                                    'boost'  => 0.6,
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            '_source' => ['id', 'title', 'content', 'category', 'location', 'country', 'tags', 'metadata'],
        ];

        if (!empty($filters)) {
            $query['query']['bool']['filter'] = $filters;
        }

        return $this->request('POST', "/{$this->index}/_search", $query);
    }

    /**
     * Pure BM25 text search (no vectors needed).
     */
    public function textSearch(string $text, int $size = 5, array $filters = []): array
    {
        $query = [
            'size'  => $size,
            'query' => [
                'bool' => [
                    'must' => [
                        'multi_match' => [
                            'query'  => $text,
                            'fields' => ['title^2', 'content', 'tags', 'location', 'country'],
                            'type'   => 'best_fields',
                        ],
                    ],
                ],
            ],
            '_source' => ['id', 'title', 'content', 'category', 'location', 'country', 'tags', 'metadata'],
        ];

        if (!empty($filters)) {
            $query['query']['bool']['filter'] = $filters;
        }

        return $this->request('POST', "/{$this->index}/_search", $query);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * Force refresh so newly indexed documents are immediately searchable.
     */
    public function refresh(): void
    {
        $this->request('POST', "/{$this->index}/_refresh");
    }

    /**
     * Return basic cluster health information.
     */
    public function health(): array
    {
        return $this->request('GET', '/_cluster/health');
    }

    // ------------------------------------------------------------------
    // Internal HTTP helper
    // ------------------------------------------------------------------

    private function request(string $method, string $path, array $body = []): array
    {
        try {
            $options = [];
            if (!empty($body)) {
                $options['json'] = $body;
            }

            $response = $this->http->request($method, $path, $options);
            $data     = json_decode($response->getBody()->getContents(), true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new RuntimeException('Failed to decode OpenSearch response');
            }

            return $data;
        } catch (GuzzleException $e) {
            throw new RuntimeException("OpenSearch request failed: {$e->getMessage()}", 0, $e);
        }
    }
}
