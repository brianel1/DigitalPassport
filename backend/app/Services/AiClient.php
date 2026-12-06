<?php

namespace App\Services;

use App\Services\Ai\AiDriver;
use App\Services\Ai\AntigravityDriver;
use App\Services\Ai\OllamaDriver;
use Throwable;

/** Entry point for every AI task. The administrator chooses the provider and models at runtime. */
class AiClient
{
    public const PROVIDERS = ['ollama', 'antigravity'];

    public function __construct(private readonly AppSettings $settings) {}

    public function provider(): string
    {
        $provider = $this->settings->get('ai.provider', config('services.ai.provider', 'ollama'));
        return in_array($provider, self::PROVIDERS, true) ? $provider : 'ollama';
    }

    public function driver(?string $name = null): AiDriver
    {
        return match ($name ?? $this->provider()) {
            'antigravity' => app(AntigravityDriver::class),
            default => app(OllamaDriver::class),
        };
    }

    public function isConfigured(): bool
    {
        return filled($this->modelName());
    }

    public function modelName(?string $provider = null): ?string
    {
        $provider ??= $this->provider();
        return $this->settings->get("ai.$provider.model", config("services.$provider.model"));
    }

    public function chatModelName(?string $provider = null): ?string
    {
        $provider ??= $this->provider();
        return $this->settings->get("ai.$provider.chat_model", config("services.$provider.chat_model")) ?: $this->modelName($provider);
    }

    /** Stored with generated content, e.g. "ollama:qwen3:4b" or "antigravity:gemini-4-hydrogen-medium". */
    public function engine(bool $chat = false): string
    {
        return $this->provider().':'.($chat ? $this->chatModelName() : $this->modelName());
    }

    /** Load the configured local models into memory. Cloud providers do not need warming. */
    public function warm(): array
    {
        if ($this->provider() !== 'ollama') return [];
        return collect([$this->modelName(), $this->chatModelName()])->filter()->unique()->mapWithKeys(function (string $model) {
            $started = microtime(true);
            try {
                app(OllamaDriver::class)->warm($model);
                return [$model => round(microtime(true) - $started, 1)];
            } catch (Throwable $exception) {
                report($exception);
                return [$model => null];
            }
        })->all();
    }

    /** @return array<string, mixed> */
    public function status(bool $fresh = false): array
    {
        $driver = $this->driver();
        $models = collect($driver->models($fresh))->pluck('id');
        $available = fn (?string $model) => filled($model) && ($models->contains($model) || $models->contains($model.':latest'));
        return [
            'provider' => $driver->name(), 'providerLabel' => $driver->label(),
            'configured' => $this->isConfigured(), 'reachable' => $models->isNotEmpty(),
            'model' => $this->modelName(), 'chatModel' => $this->chatModelName(),
            'modelAvailable' => $available($this->modelName()) && $available($this->chatModelName()),
        ];
    }

    /** @return array<string, mixed>|null */
    public function generateJson(string $prompt, ?array $schema = null, ?int $maxTokens = null, ?array $messages = null): ?array
    {
        $model = $messages ? $this->chatModelName() : $this->modelName();
        if (! filled($model)) {
            return null;
        }
        $driver = $this->driver();
        $label = 'AI ('.$driver->label().')';

        try {
            $response = $driver->complete($model, $prompt, $messages, $schema, $maxTokens);
        } catch (Throwable $exception) {
            report($exception);
            app(SystemEventLog::class)->record('ai', 'failed', "$label could not complete a request; the labelled fallback was used.");
            rescue(fn () => app(AdminAlerts::class)->aiFailed($driver->label(), $exception->getMessage()));
            return null;
        }

        if (trim($response) === '') {
            app(SystemEventLog::class)->record('ai', 'failed', "$label returned an empty response; the labelled fallback was used.");
            return null;
        }

        $clean = trim($response);
        $clean = preg_replace('/^`{3}(?:json)?\s*|\s*`{3}$/i', '', $clean) ?? $clean;
        $decoded = json_decode($clean, true);
        if (! is_array($decoded)) {
            $start = strpos($clean, '{');
            $end = strrpos($clean, '}');
            $decoded = $start !== false && $end > $start ? json_decode(substr($clean, $start, $end - $start + 1), true) : null;
        }

        // Parsed JSON that contains none of the requested keys (e.g. an echoed prompt) is still a failed request.
        $required = $schema['required'] ?? [];
        $valid = is_array($decoded) && (! $required || collect($required)->contains(fn ($key) => array_key_exists($key, $decoded)));
        app(SystemEventLog::class)->record('ai', $valid ? 'completed' : 'failed', $valid
            ? "$label returned a structured response."
            : "$label returned an invalid response; the labelled fallback was used.");

        return $valid ? $decoded : null;
    }
}
