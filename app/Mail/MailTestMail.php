<?php

namespace App\Mail;

use App\Support\SchoolProfile;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** One plain test message from the Admin's mail test page. No link, no personal data. */
class MailTestMail extends Mailable
{
    public function __construct(public string $sentBy) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'ISMS mail test — '.SchoolProfile::current()->nameEn());
    }

    public function content(): Content
    {
        return new Content(htmlString: '<p>This is a test e-mail from ISMS, sent by '.e($this->sentBy).' from the Admin\'s mail test page.</p><p>If you can read it, the school\'s mail settings work.</p>');
    }
}
