<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Throwable;

/**
 * Uses the officially supported headless mode of the installed Antigravity CLI (`agy`), so requests run on the
 * Google account and plan that is signed in on this machine. No OAuth token is read or copied by the application.
 */
class AntigravityDriver implements AiDriver
{
    public function name(): string { return 'antigravity'; }

    public function label(): string { return 'Antigravity (Google AI plan)'; }

    public function binary(): ?string
    {
        $configured = config('services.antigravity.binary');
        $home = getenv('USERPROFILE') ?: getenv('HOME') ?: '';
        $candidates = array_filter([$configured, $home ? $home.DIRECTORY_SEPARATOR.'.gemini'.DIRECTORY_SEPARATOR.'bin'.DIRECTORY_SEPARATOR.(PHP_OS_FAMILY === 'Windows' ? 'agy.exe' : 'agy') : null]);
        foreach ($candidates as $path) if (is_file($path)) return $path;
        return null;
    }

    /**
     * The CLI needs the user's profile variables to find its sign-in. Under `php artisan serve` on Windows the
     * default child environment is reduced to request variables, so the full environment is passed explicitly.
     */
    private function process(): \Illuminate\Process\PendingProcess
    {
        return Process::path($this->workspace())->env(array_filter(getenv(), 'is_string'));
    }

    /** An empty working directory: the agent has no project files to read or change. */
    private function workspace(): string
    {
        $path = storage_path('app/ai-workspace');
        File::ensureDirectoryExists($path);
        return $path;
    }

    public function models(bool $fresh = false): array
    {
        if ($fresh) Cache::forget('ai-models-antigravity');
        $binary = $this->binary();
        if (! $binary) return [];
        // Only successful lookups are cached, so signing in or reconnecting is picked up on the next check.
        $cached = Cache::get('ai-models-antigravity');
        if (is_array($cached) && $cached) return $cached;
        try {
            $result = $this->process()->timeout(45)->run([$binary, 'models']);
            $models = collect(preg_split('/\R/', $result->output()) ?: [])
                ->map(fn ($line) => explode("\t", trim($line), 2))
                ->filter(fn ($parts) => count($parts) === 2 && preg_match('/^[a-z0-9][a-z0-9.\-]+$/i', $parts[0]))
                ->map(fn ($parts) => ['id' => $parts[0], 'label' => trim($parts[1])])
                ->values()->all();
            if ($models) Cache::put('ai-models-antigravity', $models, 300);
            return $models;
        } catch (Throwable) {
            return [];
        }
    }

    public function complete(string $model, string $prompt, ?array $messages, ?array $schema, ?int $maxTokens): string
    {
        $binary = $this->binary() ?? throw new RuntimeException('The Antigravity CLI (agy) was not found. Install Antigravity and sign in once.');
        $message = json_encode(['event' => 'user', 'message' => ['content' => $this->buildPrompt($prompt, $messages, $schema)]], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $result = $this->process()
            ->timeout((int) config('services.antigravity.timeout', 180))
            ->input($message."\n")
            ->run([$binary, '--input-format', 'stream-json', '--output-format', 'stream-json', '--model', $model, '--disable-slash-commands', '--sandbox']);

        $final = collect(preg_split('/\R/', $result->output()) ?: [])
            ->map(fn ($line) => json_decode(trim($line), true))
            ->first(fn ($event) => is_array($event) && ($event['event'] ?? null) === 'result')['result'] ?? null;
        if (! empty($final['conversation_id'])) $this->forget($binary, $final['conversation_id']);
        if (! is_array($final) || ($final['status'] ?? null) !== 'SUCCESS') {
            $reason = $final['error'] ?? trim(mb_substr($result->errorOutput(), 0, 300)) ?: 'no result was returned';
            throw new RuntimeException('Antigravity request failed: '.$reason);
        }

        return (string) ($final['response'] ?? '');
    }

    /** Each headless run is saved as an Antigravity conversation; remove only the one this request created. */
    private function forget(string $binary, string $conversationId): void
    {
        try {
            $this->process()->timeout(30)->run([$binary, 'conversations', 'clean', '--yes', $conversationId]);
        } catch (Throwable) {
            // A leftover conversation in the local history is harmless.
        }
    }

    private function buildPrompt(string $prompt, ?array $messages, ?array $schema): string
    {
        $parts = ['You are the text-generation backend of the Skills & Career web application. Do not use any tools, do not read or write files and do not run commands. Reply with exactly one JSON object and nothing else: no Markdown fences and no commentary.'];
        if ($schema) $parts[] = 'The JSON object must follow this JSON Schema: '.json_encode($schema, JSON_UNESCAPED_UNICODE);
        if (! $messages) {
            $parts[] = "TASK:\n".$prompt;
            return implode("\n\n", $parts);
        }
        foreach ($messages as $entry) {
            $content = (string) ($entry['content'] ?? '');
            $parts[] = match ($entry['role'] ?? 'user') {
                'system' => "INSTRUCTIONS:\n".$content,
                'assistant' => "ASSISTANT:\n".$content,
                default => "USER:\n".$content,
            };
        }
        $parts[] = 'Write the next ASSISTANT reply as the JSON object.';
        return implode("\n\n", $parts);
    }
}
