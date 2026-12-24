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

    /** @param  list<int>  $studentIds  the students a staff notice names, so an erasure finds it */
    public function __construct(public string $kind, public string $title, public string $body, public string $url, public array $studentIds = []) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['kind' => $this->kind, 'title' => $this->title, 'body' => $this->body, 'url' => $this->url]
            + ($this->studentIds ? ['student_ids' => $this->studentIds] : []);
    }
}
