<?php

namespace App\Services\Ai;

interface AiDriver
{
    public function name(): string;

    public function label(): string;

    /** @return list<array{id: string, label: string}> Models that can be used right now (empty when the service is unavailable). */
    public function models(bool $fresh = false): array;

    /**
     * Return the raw model text for a JSON task. Throws when the provider cannot complete the request.
     *
     * @param  array<int, array{role: string, content: string}>|null  $messages
     * @param  array<string, mixed>|null  $schema
     */
    public function complete(string $model, string $prompt, ?array $messages, ?array $schema, ?int $maxTokens): string;
}
