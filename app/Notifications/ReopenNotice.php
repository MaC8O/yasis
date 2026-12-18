<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * The correction flow after a lock: an in-app notice to the VP Academic (a reopen is requested), to the
 * teachers of the reopened classes (it is approved) and to the Principal (a class is ready to lock again).
 */
class ReopenNotice extends Notification
{
    use Queueable;

    public const REQUESTED = 'reopen_requested';

    public const APPROVED = 'reopen_approved';

    public const CLASS_READY = 'reopen_class_ready';

    public function __construct(public string $kind, public int $reopeningId, public string $title, public string $body, public string $url) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['kind' => $this->kind, 'reopening_id' => $this->reopeningId, 'title' => $this->title, 'body' => $this->body, 'url' => $this->url];
    }
}
