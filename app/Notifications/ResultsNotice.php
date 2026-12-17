<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * An in-app notice about results (defence follow-up): a family's report card was revised, or the
 * Registrar and VP are asked to review promotion outcomes a correction changed. Shown under My notifications.
 */
class ResultsNotice extends Notification
{
    use Queueable;

    public function __construct(public string $kind, public string $title, public string $body, public string $url) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['kind' => $this->kind, 'title' => $this->title, 'body' => $this->body, 'url' => $this->url];
    }
}
