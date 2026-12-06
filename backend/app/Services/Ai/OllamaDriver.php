<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class OllamaDriver implements AiDriver
{
    public function name(): string { return 'ollama'; }

    public function label(): string { return 'Ollama (local)'; }

    private function url(string $path): string
    {
        return rtrim((string) config('services.ollama.url'), '/').$path;
    }

    public function models(bool $fresh = false): array
    {
        if ($fresh) Cache::forget('ai-models-ollama');
        return Cache::remember('ai-models-ollama', 15, function () {
            try {
                return collect(Http::timeout(3)->get($this->url('/api/tags'))->throw()->json('models', []))
                    ->map(fn ($m) => ['id' => (string) ($m['name'] ?? ''), 'label' => trim(($m['name'] ?? '').' '.(isset($m['details']['parameter_size']) ? '· '.$m['details']['parameter_size'] : ''))])
                    ->filter(fn ($m) => $m['id'] !== '')->values()->all();
            } catch (Throwable) {
                return [];
            }
        });
    }

    public function complete(string $model, string $prompt, ?array $messages, ?array $schema, ?int $maxTokens): string
    {
        $response = Http::acceptJson()
            ->timeout((int) config('services.ollama.timeout', 90))
            ->post($this->url($messages ? '/api/chat' : '/api/generate'), [
                'model' => $model,
                ...($messages ? ['messages' => $messages] : ['prompt' => $prompt]),
                'stream' => false,
                'think' => false,
                'keep_alive' => config('services.ollama.keep_alive', '30m'),
                'format' => $schema ?? 'json',
                'options' => array_filter([
                    'temperature' => 0.2,
                    'num_predict' => $maxTokens,
                    // Keep small requests on the laptop GPU. Long documents receive a larger window.
                    'num_ctx' => mb_strlen($messages ? json_encode($messages) : $prompt) > 12000 ? 8192 : 4096,
                ], fn ($value) => $value !== null),
            ])
            ->throw()
            ->json();

        return (string) ($messages ? ($response['message']['content'] ?? $response['response'] ?? '') : ($response['response'] ?? ''));
    }

    /** Load models into memory so the first student request is not a cold start. */
    public function warm(string $model): void
    {
        Http::timeout(180)->post($this->url('/api/generate'), ['model' => $model, 'keep_alive' => config('services.ollama.keep_alive', '30m')])->throw();
    }
}
