<?php

declare(strict_types=1);

namespace TouristAgent\Claude;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use RuntimeException;

/**
 * Generic OpenAI-compatible LLM client.
 *
 * Works with any provider that implements the /chat/completions endpoint:
 * Ollama, DeepSeek, Kimi (Moonshot), Groq, Gemini (OpenAI shim), Claude (OpenAI shim).
 *
 * Configure via LLM_PROVIDER in .env — no code changes needed to switch.
 */
class OpenAiCompatibleClient implements LlmClientInterface
{
    private Client $http;
    private string $model;
    private int    $maxTokens;
    private string $endpoint;

    /**
     * @param string   $baseUrl      Provider base URL (e.g. https://api.deepseek.com)
     * @param string   $apiKey       Bearer token (use any non-empty string for Ollama)
     * @param string   $model        Model name as accepted by the provider
     * @param int      $maxTokens    Max tokens in the completion
     * @param string[] $extraHeaders Additional headers required by the provider (e.g. anthropic-version)
     */
    public function __construct(
        string $baseUrl,
        string $apiKey,
        string $model,
        int    $maxTokens    = 2048,
        array  $extraHeaders = []
    ) {
        $this->model     = $model;
        $this->maxTokens = $maxTokens;
        $this->endpoint  = rtrim($baseUrl, '/') . '/chat/completions';

        $this->http = new Client([
            'timeout' => 120,
            'headers' => array_merge(
                [
                    'Authorization' => "Bearer {$apiKey}",
                    'Content-Type'  => 'application/json',
                ],
                $extraHeaders
            ),
        ]);
    }

    public function complete(string $prompt, string $system = ''): string
    {
        $messages = [];
        if ($system !== '') {
            $messages[] = ['role' => 'system', 'content' => $system];
        }
        $messages[] = ['role' => 'user', 'content' => $prompt];

        return $this->send($messages);
    }

    /** @param array<array{role: string, content: string}> $messages */
    public function chat(array $messages, string $system = ''): string
    {
        $payload = [];
        if ($system !== '') {
            $payload[] = ['role' => 'system', 'content' => $system];
        }
        foreach ($messages as $m) {
            $payload[] = $m;
        }

        return $this->send($payload);
    }

    private function send(array $messages): string
    {
        try {
            $response = $this->http->post($this->endpoint, [
                'json' => [
                    'model'      => $this->model,
                    'messages'   => $messages,
                    'max_tokens' => $this->maxTokens,
                ],
            ]);

            $data = json_decode($response->getBody()->getContents(), true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new RuntimeException('Failed to decode API response');
            }

            if (isset($data['error'])) {
                throw new RuntimeException("API error: {$data['error']['message']}");
            }

            return $data['choices'][0]['message']['content'] ?? '';
        } catch (GuzzleException $e) {
            throw new RuntimeException("LLM request failed: {$e->getMessage()}", 0, $e);
        }
    }
}
