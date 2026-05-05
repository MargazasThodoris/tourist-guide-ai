<?php

declare(strict_types=1);

namespace TouristAgent\Crawler\Sources;

interface SourceInterface
{
    public function getName(): string;

    /**
     * Fetch tourist guide documents for the given destination.
     *
     * @return array<array{
     *   title: string,
     *   content: string,
     *   category: string,
     *   location: string,
     *   country: string,
     *   tags: string[],
     *   source: string,
     *   language: string
     * }>
     */
    public function fetch(string $destination): array;
}
