<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * To the homeroom teacher and the subject teachers of a class: a student left it, or a leaving
 * recorded by mistake was undone. Names the student, so `student_ids` lets an erasure clear it.
 */
class StudentLeavingNotice extends Notification
{
    use Queueable;

    public function __construct(public string $kind, public int $studentId, public string $title, public string $body) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['kind' => $this->kind, 'student_ids' => [$this->studentId], 'title' => $this->title, 'body' => $this->body, 'url' => route('teacher.classes.index')];
    }
}
