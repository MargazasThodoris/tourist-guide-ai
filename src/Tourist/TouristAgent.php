<?php

declare(strict_types=1);

namespace TouristAgent\Tourist;

use TouristAgent\Claude\LlmClientInterface;
use TouristAgent\RAG\Retriever;
use TouristAgent\RAG\RetrievedChunk;

/**
 * TouristAgent
 *
 * The main orchestrator that ties together:
 *   1. Retrieval  – finding relevant documents from OpenSearch
 *   2. Augmentation – injecting retrieved context into the prompt
 *   3. Generation – calling Claude to produce a grounded answer
 *
 * It also manages multi-turn conversation history so the agent can
 * handle follow-up questions naturally.
 */
class TouristAgent
{
    // Maximum conversation turns to keep in history
    private const MAX_HISTORY_TURNS = 10;

    private LlmClientInterface $claude;
    private Retriever    $retriever;
    private int          $maxContextTokens;

    /** @var array<array{role: string, content: string}> */
    private array $history = [];

    public function __construct(
        LlmClientInterface $claude,
        Retriever    $retriever,
        int          $maxContextTokens = 3000
    ) {
        $this->claude           = $claude;
        $this->retriever        = $retriever;
        $this->maxContextTokens = $maxContextTokens;
    }

    // ------------------------------------------------------------------
    // Public API
    // ------------------------------------------------------------------

    /**
     * Ask the tourist agent a question.
     *
     * The agent will:
     *  1. Search OpenSearch for relevant context.
     *  2. Build an augmented prompt.
     *  3. Call Claude and return the answer.
     *  4. Store both turns in conversation history.
     *
     * @param  string $question Natural-language user question.
     * @param  array  $filters  Optional OpenSearch filters (e.g. by country).
     * @return AgentResponse
     */
    public function ask(string $question, array $filters = []): AgentResponse
    {
        // Step 1 – Retrieve
        $chunks = $this->retriever->retrieve($question, $filters);

        // Step 2 – Build context + prompt
        $context    = $this->retriever->buildContext($chunks, $this->maxContextTokens);
        $systemPrompt = $this->buildSystemPrompt();
        $userMessage  = $this->buildUserMessage($question, $context);

        // Step 3 – Compose messages (include history for multi-turn)
        $messages   = $this->composeMessages($userMessage);

        // Step 4 – Generate
        $answer     = $this->claude->chat($messages, $systemPrompt);

        // Step 5 – Update history
        $this->addToHistory('user', $userMessage);
        $this->addToHistory('assistant', $answer);

        return new AgentResponse(
            answer:   $answer,
            question: $question,
            chunks:   $chunks,
            context:  $context,
        );
    }

    /**
     * Ask a follow-up question (same as ask(), just semantically clearer).
     */
    public function followUp(string $question, array $filters = []): AgentResponse
    {
        return $this->ask($question, $filters);
    }

    /**
     * Clear conversation history to start a fresh session.
     */
    public function resetHistory(): void
    {
        $this->history = [];
    }

    /**
     * Return the current conversation history.
     */
    public function getHistory(): array
    {
        return $this->history;
    }

    // ------------------------------------------------------------------
    // Prompt construction
    // ------------------------------------------------------------------

    private function buildSystemPrompt(): string
    {
        return <<<SYSTEM
        You are an expert tourist guide assistant with deep knowledge about
        travel destinations, attractions, local culture, food, and practical
        travel information around the world.

        ## Your role
        - Answer questions about tourist destinations, attractions, hotels, restaurants,
          local customs, visa requirements, transportation, and travel tips.
        - Always base your answers on the **provided context documents**.
        - If the context does not contain enough information to answer, say so honestly
          and offer general advice, clearly marking it as general knowledge.
        - Be conversational, enthusiastic, and helpful – like a knowledgeable local friend.
        - When recommending places or activities, provide specific, actionable information.
        - Mention opening hours, prices, or booking requirements if available in the context.

        ## Format guidelines
        - Use clear, readable formatting with short paragraphs.
        - Use bullet points for lists of recommendations or tips.
        - Bold important place names or key facts.
        - Keep answers concise but complete – typically 150-400 words.
        - End with a helpful follow-up tip or invitation to ask more.

        ## Important rules
        - Never fabricate facts about specific places, prices, or hours.
        - If the context contradicts your training data, trust the context.
        - Do not recommend illegal activities in any destination.
        SYSTEM;
    }

    private function buildUserMessage(string $question, string $context): string
    {
        if (empty($context)) {
            return $question;
        }

        return <<<MSG
        ## Retrieved Context
        {$context}

        ---

        ## Question
        {$question}

        Please answer the question using the context above.
        If the context does not cover the topic, say so and provide general guidance.
        MSG;
    }

    // ------------------------------------------------------------------
    // History management
    // ------------------------------------------------------------------

    private function composeMessages(string $userMessage): array
    {
        // Include prior turns (excluding the current one)
        $messages = $this->history;
        $messages[] = ['role' => 'user', 'content' => $userMessage];
        return $messages;
    }

    private function addToHistory(string $role, string $content): void
    {
        $this->history[] = ['role' => $role, 'content' => $content];

        // Trim to keep only the most recent N turns (2 entries per turn)
        $maxEntries = self::MAX_HISTORY_TURNS * 2;
        if (count($this->history) > $maxEntries) {
            $this->history = array_slice($this->history, -$maxEntries);
        }
    }
}
