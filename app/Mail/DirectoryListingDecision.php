<?php

namespace App\Mail;

use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tells a shop owner what happened to their Shop Directory listing. */
class DirectoryListingDecision extends Mailable
{
    use Queueable, SerializesModels;

    private const SUBJECTS = [
        'directory_listing_approved'   => 'Your shop is now live in the AccountTaxNG directory',
        'directory_listing_reinstated' => 'Your directory listing is live again',
        'directory_listing_rejected'   => 'Your directory listing was not approved',
        'directory_listing_suspended'  => 'Your directory listing was suspended',
    ];

    public function __construct(
        public readonly Tenant $tenant,
        public readonly string $event,
        public readonly ?string $note = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: self::SUBJECTS[$this->event] ?? 'Update on your directory listing');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.directory-listing-decision');
    }
}
