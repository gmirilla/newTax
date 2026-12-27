<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A message from the public contact form, sent to the team. Replying answers the visitor. */
class ContactMessage extends Mailable
{
    use Queueable;

    public const TOPICS = [
        'general'     => 'A general question',
        'demo'        => 'A demo',
        'support'     => 'Help with my account',
        'billing'     => 'Plans and billing',
        'partnership' => 'Working together, or accounting firms',
    ];

    /** @param array{name: string, email: string, subject: string, message: string, phone?: ?string, company?: ?string} $data */
    public function __construct(public readonly array $data) {}

    public function envelope(): Envelope
    {
        // Line breaks are removed so nothing typed into the form can reach the mail headers.
        $name = trim(preg_replace('/\s+/', ' ', $this->data['name']));

        return new Envelope(
            replyTo: [new Address($this->data['email'], $name)],
            subject: 'Website message: ' . self::TOPICS[$this->data['subject']] . ' (' . $name . ')',
        );
    }

    public function content(): Content
    {
        return new Content(text: 'emails.contact-message');
    }
}
