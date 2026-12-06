<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\AppNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Throwable;

/** Sends in-app, real-time and e-mail notifications. A delivery problem never interrupts the user's action. */
class Notifier
{
    public function user(?User $user, string $category, string $title, string $body, ?string $url = null, string $level = 'info'): void
    {
        if ($user) $this->send(collect([$user]), new AppNotification($category, $title, $body, $url, $level));
    }

    public function admins(string $category, string $title, string $body, ?string $url = null, string $level = 'info', ?int $exceptId = null): void
    {
        $admins = rescue(fn () => User::where('role', 'admin')->where('is_active', true)->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->get(), collect());
        $this->send($admins, new AppNotification($category, $title, $body, $url, $level));
    }

    public function students(string $category, string $title, string $body, ?string $url = null): void
    {
        rescue(fn () => User::where('role', 'student')->where('is_active', true)->chunkById(200, fn ($users) => $this->send($users, new AppNotification($category, $title, $body, $url))));
    }

    private function send(Collection $users, AppNotification $notification): void
    {
        if ($users->isEmpty()) return;
        try {
            Notification::send($users, $notification);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
