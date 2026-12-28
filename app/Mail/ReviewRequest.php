<?php

namespace App\Mail;

use App\Models\StorefrontOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Asks a customer, once, how a completed order went. */
class ReviewRequest extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public readonly StorefrontOrder $order, public readonly string $shop, public readonly string $link) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "How was your order from {$this->shop}?");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.review-request');
    }
}
