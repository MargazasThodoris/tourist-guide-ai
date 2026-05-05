<?php

declare(strict_types=1);

namespace TouristAgent\Tourist;

use TouristAgent\RAG\RetrievedChunk;

/**
 * Value object returned by TouristAgent::ask().
 */
readonly class AgentResponse
{
    /**
     * @param RetrievedChunk[] $chunks
     */
    public function __construct(
        public string $answer,
        public string $question,
        public array  $chunks,
        public string $context,
    ) {}

    /**
     * Return source titles used to generate the answer (de-duplicated).
     *
     * @return string[]
     */
    public function getSources(): array
    {
        $seen    = [];
        $sources = [];

        foreach ($this->chunks as $chunk) {
            if (!isset($seen[$chunk->title])) {
                $seen[$chunk->title] = true;
                $sources[]           = $chunk->title;
            }
        }

        return $sources;
    }

    public function toArray(): array
    {
        return [
            'answer'   => $this->answer,
            'question' => $this->question,
            'sources'  => $this->getSources(),
            'chunks'   => array_map(fn ($c) => $c->toArray(), $this->chunks),
        ];
    }
}
