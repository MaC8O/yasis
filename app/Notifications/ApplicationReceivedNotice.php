<?php

namespace App\Notifications;

use App\Support\SchoolProfile;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Online registration: the confirmation e-mailed to the applicant's main contact. Sent only when a
 * real mailer is set up (never through the log mailer, so no applicant's address or reference
 * reaches laravel.log). It carries the reference number and nothing else from the application.
 */
class ApplicationReceivedNotice extends Notification
{
    public function __construct(
        public string $reference,
        public string $yearLabel,
        public string $statusUrl,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Application {$this->reference} received — ".SchoolProfile::current()->nameEn())
            ->line("Thank you. The school has received your application for {$this->yearLabel}.")
            ->line("Your reference number is {$this->reference}. Please keep it.")
            ->action('Check the status', $this->statusUrl)
            ->line("To check the status you will need the reference number and the child's date of birth.")
            ->line('This is an automated message from the Integrated School Management System.');
    }
}
