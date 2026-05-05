<?php

declare(strict_types=1);

namespace TouristAgent\RAG;

/**
 * Value object representing a single retrieved document chunk.
 */
readonly class RetrievedChunk
{
    public function __construct(
        public string $id,
        public float  $score,
        public string $title,
        public string $content,
        public string $category,
        public string $location,
        public string $country,
        public array  $tags,
        public array  $metadata,
    ) {}

    public function toArray(): array
    {
        return [
            'id'       => $this->id,
            'score'    => $this->score,
            'title'    => $this->title,
            'content'  => $this->content,
            'category' => $this->category,
            'location' => $this->location,
            'country'  => $this->country,
            'tags'     => $this->tags,
            'metadata' => $this->metadata,
        ];
    }
}
