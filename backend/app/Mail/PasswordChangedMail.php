<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The notice that an account's password has just been changed.
 */
class PasswordChangedMail extends Mailable
{
    public string $changedAt;

    public function __construct()
    {
        $this->changedAt = now()->toDayDateTimeString();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your password was changed');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.password-changed', text: 'mail.password-changed-text');
    }
}
