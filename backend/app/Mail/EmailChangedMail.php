<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The notice, sent to the old address, that an account's sign-in email changed.
 */
class EmailChangedMail extends Mailable
{
    public function __construct(public string $newEmail)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your sign-in email was changed');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.email-changed', text: 'mail.email-changed-text');
    }
}
