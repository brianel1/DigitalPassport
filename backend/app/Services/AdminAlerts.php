<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/** Operational alerts for administrators, limited so a failing service does not flood inboxes. */
class AdminAlerts
{
    public function __construct(private readonly Notifier $notifier) {}

    public function aiFailed(string $provider, string $reason): void
    {
        if (! Cache::add('admin-alert:ai-failed', true, now()->addMinutes(30))) return;
        $this->notifier->admins('system', 'AI provider is failing', "$provider could not complete a request, so students received the labelled fallback. Reason: ".mb_substr($reason, 0, 240), '/admin/settings', 'error');
    }

    public function jobSyncFailed(string $source, ?string $message): void
    {
        if (! Cache::add("admin-alert:sync:$source", true, now()->addHours(6))) return;
        $this->notifier->admins('system', 'Job source refresh failed', ucfirst($source).' could not be refreshed. '.mb_substr((string) $message, 0, 240), '/admin/dashboard', 'warning');
    }
}
