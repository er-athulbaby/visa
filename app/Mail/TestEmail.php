<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Sent from Settings → "Send test email" to check the email settings. */
class TestEmail extends Mailable
{
    public function envelope(): Envelope
    {
        return new Envelope(subject: 'BOC Visa Portal test email');
    }

    public function content(): Content
    {
        return new Content(htmlString: '<p>This is a test email from the BOC Visa Portal.</p><p>If you received it, email sending works.</p>');
    }
}
