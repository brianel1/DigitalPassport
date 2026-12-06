<?php

namespace App\Console\Commands;

use App\Services\AiClient;
use Illuminate\Console\Command;

class WarmAi extends Command
{
    protected $signature = 'ai:warm';

    protected $description = 'Load the configured Ollama models before a demo or class session';

    public function handle(AiClient $ai): int
    {
        if ($ai->provider() !== 'ollama') {
            $this->info('The active AI provider is '.$ai->driver()->label().'; it does not need warming.');
            return self::SUCCESS;
        }
        if (! $ai->isConfigured()) {
            $this->warn('No Ollama model is selected (admin AI settings or OLLAMA_MODEL); nothing to warm.');
            return self::FAILURE;
        }
        $failed = false;
        foreach ($ai->warm() as $model => $seconds) {
            $seconds === null ? $this->error("{$model}: could not be loaded. Is `ollama serve` running?") : $this->info("{$model}: ready ({$seconds}s).");
            $failed = $failed || $seconds === null;
        }
        if ($ai->modelName() !== $ai->chatModelName()) {
            $this->line('Two different models are configured. On a GPU with limited memory they replace each other, so switching between job/CV and chat features can be slow.');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
