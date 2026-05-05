<?php

declare(strict_types=1);

namespace TouristAgent\Claude;

interface LlmClientInterface
{
    public function complete(string $prompt, string $system = ''): string;

    /** @param array<array{role: string, content: string}> $messages */
    public function chat(array $messages, string $system = ''): string;
}