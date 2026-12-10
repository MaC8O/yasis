<?php

namespace App\Notifications;

use App\Support\SchoolProfile;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Phase 10c: a staff member's leave of one type is running low. Always stored in-app; e-mailed too
 * when $email is set (only when mail is really configured, and never for a reminder sent by hand).
 */
class LeaveBalanceNotice extends Notification
{
    use Queueable;

    public function __construct(
        public string $leaveType,
        public int $remaining,
        public string $yearLabel,
        public string $url,
        public bool $byHand = false,
        public bool $email = false,
    ) {}

    public function via(object $notifiable): array
    {
        return $this->email && $notifiable->email ? ['database', 'mail'] : ['database'];
    }

    public function title(): string
    {
        return "{$this->leaveType} leave: {$this->remaining} ".($this->remaining === 1 ? 'day' : 'days').' left';
    }

    public function body(): string
    {
        return "You have {$this->remaining} ".($this->remaining === 1 ? 'day' : 'days')." of {$this->leaveType} leave left for {$this->yearLabel}."
            .($this->byHand ? ' A reminder from the HR Office.' : ' Please plan any further leave with the HR Office.');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'leave_balance',
            'leave_type' => $this->leaveType,
            'remaining' => $this->remaining,
            'by_hand' => $this->byHand,
            'title' => $this->title(),
            'body' => $this->body(),
            'url' => $this->url,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title().' — '.SchoolProfile::current()->nameEn())
            ->greeting('Dear '.$notifiable->name.',')
            ->line($this->body())
            ->action('Open your leave', $this->url)
            ->line('This is an automated message from the Integrated School Management System.');
    }
}
