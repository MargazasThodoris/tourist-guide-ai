<?php

declare(strict_types=1);

namespace TouristAgent;

use TouristAgent\Claude\LlmClientInterface;
use TouristAgent\Claude\OpenAiCompatibleClient;
use TouristAgent\OpenSearch\OpenSearchClient;
use TouristAgent\RAG\DocumentIngester;
use TouristAgent\RAG\EmbeddingService;
use TouristAgent\RAG\Retriever;
use TouristAgent\Tourist\TouristAgent;

/**
 * ServiceContainer
 *
 * Reads configuration from environment variables and wires all dependencies.
 *
 * Supported LLM_PROVIDER values:
 *   ollama   – local Ollama instance (no API key needed)
 *   deepseek – DeepSeek API
 *   kimi     – Kimi / Moonshot API
 *   groq     – Groq API
 *   gemini   – Google Gemini (via OpenAI-compatible shim)
 *   claude   – Anthropic Claude (via OpenAI-compatible shim)
 */
class ServiceContainer
{
    private ?OpenSearchClient   $opensearchClient = null;
    private ?EmbeddingService   $embeddingService = null;
    private ?LlmClientInterface $llmClient        = null;
    private ?Retriever          $retriever        = null;
    private ?DocumentIngester   $ingester         = null;
    private ?TouristAgent       $agent            = null;

    // ------------------------------------------------------------------
    // Factory methods (lazy-initialised singletons)
    // ------------------------------------------------------------------

    public function opensearch(): OpenSearchClient
    {
        return $this->opensearchClient ??= new OpenSearchClient(
            host:     $_ENV['OPENSEARCH_HOST']     ?? 'localhost',
            port:     (int) ($_ENV['OPENSEARCH_PORT'] ?? 9200),
            index:    $_ENV['OPENSEARCH_INDEX']    ?? 'tourist_documents',
            username: $_ENV['OPENSEARCH_USERNAME'] ?? '',
            password: $_ENV['OPENSEARCH_PASSWORD'] ?? '',
            scheme:   $_ENV['OPENSEARCH_SCHEME']   ?? 'http',
        );
    }

    public function embedding(): EmbeddingService
    {
        return $this->embeddingService ??= new EmbeddingService(
            provider:   $_ENV['EMBEDDING_PROVIDER']   ?? 'simple_tfidf',
            model:      $_ENV['EMBEDDING_MODEL']      ?? 'text-embedding-3-small',
            dimensions: (int) ($_ENV['EMBEDDING_DIMENSIONS'] ?? 1536),
        );
    }

    public function claude(): LlmClientInterface
    {
        return $this->llmClient ??= $this->buildLlmClient();
    }

    public function retriever(): Retriever
    {
        return $this->retriever ??= new Retriever(
            opensearch: $this->opensearch(),
            embedding:  $this->embedding(),
            topK:       (int) ($_ENV['RAG_TOP_K']      ?? 5),
            minScore:   (float) ($_ENV['RAG_MIN_SCORE'] ?? 0.0),
        );
    }

    public function ingester(): DocumentIngester
    {
        return $this->ingester ??= new DocumentIngester(
            opensearch:   $this->opensearch(),
            embedding:    $this->embedding(),
            chunkSize:    800,
            chunkOverlap: 150,
        );
    }

    public function agent(): TouristAgent
    {
        return $this->agent ??= new TouristAgent(
            claude:           $this->claude(),
            retriever:        $this->retriever(),
            maxContextTokens: (int) ($_ENV['RAG_MAX_CONTEXT_TOKENS'] ?? 3000),
        );
    }

    // ------------------------------------------------------------------
    // LLM provider factory
    // ------------------------------------------------------------------

    private function buildLlmClient(): OpenAiCompatibleClient
    {
        $provider  = strtolower($_ENV['LLM_PROVIDER'] ?? 'ollama');
        $maxTokens = (int) ($_ENV['LLM_MAX_TOKENS'] ?? 2048);

        return match ($provider) {

            'ollama' => new OpenAiCompatibleClient(
                baseUrl:   ($_ENV['OLLAMA_HOST'] ?? 'http://localhost:11434') . '/v1',
                apiKey:    'ollama',   // Ollama ignores the key; value is required by the header
                model:     $_ENV['OLLAMA_MODEL'] ?? 'llama3.2',
                maxTokens: $maxTokens,
            ),

            'deepseek' => new OpenAiCompatibleClient(
                baseUrl:   'https://api.deepseek.com',
                apiKey:    $this->requireKey('DEEPSEEK_API_KEY', $provider),
                model:     $_ENV['DEEPSEEK_MODEL'] ?? 'deepseek-chat',
                maxTokens: $maxTokens,
            ),

            'kimi' => new OpenAiCompatibleClient(
                baseUrl:   'https://api.moonshot.cn/v1',
                apiKey:    $this->requireKey('KIMI_API_KEY', $provider),
                model:     $_ENV['KIMI_MODEL'] ?? 'moonshot-v1-8k',
                maxTokens: $maxTokens,
            ),

            'groq' => new OpenAiCompatibleClient(
                baseUrl:   'https://api.groq.com/openai/v1',
                apiKey:    $this->requireKey('GROQ_API_KEY', $provider),
                model:     $_ENV['GROQ_MODEL'] ?? 'llama-3.3-70b-versatile',
                maxTokens: $maxTokens,
            ),

            'gemini' => new OpenAiCompatibleClient(
                baseUrl:   'https://generativelanguage.googleapis.com/v1beta/openai',
                apiKey:    $this->requireKey('GEMINI_API_KEY', $provider),
                model:     $_ENV['GEMINI_MODEL'] ?? 'gemini-1.5-flash',
                maxTokens: $maxTokens,
            ),

            'claude' => new OpenAiCompatibleClient(
                baseUrl:      'https://api.anthropic.com/v1',
                apiKey:       $this->requireKey('ANTHROPIC_API_KEY', $provider),
                model:        $_ENV['CLAUDE_MODEL'] ?? 'claude-sonnet-4-20250514',
                maxTokens:    $maxTokens,
                extraHeaders: ['anthropic-version' => '2023-06-01'],
            ),

            default => throw new \RuntimeException(
                "Unknown LLM_PROVIDER '{$provider}'. Supported: ollama, deepseek, kimi, groq, gemini, claude"
            ),
        };
    }

    private function requireKey(string $envVar, string $provider): string
    {
        $value = $_ENV[$envVar] ?? '';
        if (empty($value)) {
            throw new \RuntimeException("{$envVar} is not set in your .env file (required for LLM_PROVIDER={$provider}).");
        }
        return $value;
    }
}
