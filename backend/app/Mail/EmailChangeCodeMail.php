<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The one-time code that confirms a new sign-in email address.
 */
class EmailChangeCodeMail extends Mailable
{
    public function __construct(public string $code, public int $minutes)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your email change code');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.email-change-code', text: 'mail.email-change-code-text');
    }
}
