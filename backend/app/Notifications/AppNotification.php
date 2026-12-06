<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** One notification type for every event: stored for the bell, pushed in real time and e-mailed. */
class AppNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $category,
        public string $title,
        public string $body,
        public ?string $url = null,
        public string $level = 'info',
    ) {}

    public function via(object $notifiable): array
    {
        return [...['database', 'broadcast'], ...(($notifiable->email_notifications ?? true) && filled($notifiable->email) ? ['mail'] : [])];
    }

    /** The bell entry is written during the request; e-mail and the real-time push run on the queue worker. */
    public function viaConnections(): array
    {
        return ['database' => 'sync'];
    }

    public function toArray(object $notifiable): array
    {
        return ['category' => $this->category, 'title' => $this->title, 'body' => $this->body, 'url' => $this->url, 'level' => $this->level];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage([...$this->toArray($notifiable), 'id' => $this->id, 'createdAt' => now()->toISOString(), 'readAt' => null]);
    }

    public function broadcastType(): string
    {
        return 'app.notification';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->title.' · '.config('app.name'))
            ->greeting('Hello '.($notifiable->name ?? 'there').',')
            ->line($this->body);
        if ($this->level === 'error') $mail->error();
        if ($this->url) $mail->action('Open in '.config('app.name'), rtrim((string) config('app.frontend_url'), '/').$this->url);
        return $mail->line('You can turn off e-mail notifications from the notifications page.');
    }
}
