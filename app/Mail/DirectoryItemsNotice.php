<?php

namespace App\Mail;

use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

/** Tells an already listed shop that its products and services will appear in the directory. */
class DirectoryItemsNotice extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly Tenant $tenant, public readonly Carbon $startsOn) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Shoppers will soon find your products in the Shop Directory');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.directory-items-notice');
    }
}
