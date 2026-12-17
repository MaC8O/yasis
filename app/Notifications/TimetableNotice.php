<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Timetable PR 3, suggestion F: an in-app notice that a class's timetable was published, to its
 * students, their guardians and its teachers. Shown under My notifications, linking to each person's
 * own week (My Schedule, Schedule, My Timetable).
 */
class TimetableNotice extends Notification
{
    use Queueable;

    public function __construct(public string $title, public string $body, public string $url) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['kind' => 'timetable_published', 'title' => $this->title, 'body' => $this->body, 'url' => $this->url];
    }
}
