<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The one-time code that completes a sign-in.
 */
class LoginCodeMail extends Mailable
{
    public function __construct(public string $code, public int $minutes)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your Archon Nell sign-in code');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.login-code', text: 'mail.login-code-text');
    }
}
