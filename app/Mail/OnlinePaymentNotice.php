<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OnlinePaymentNotice extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $recipientName,
        public readonly string $invoiceNumber,
        public readonly float $amount,
        public readonly string $reference,
        public readonly ?string $reviewReason,
        public readonly int $invoiceId,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->reviewReason
            ? "Action needed: online payment for {$this->invoiceNumber}"
            : "Payment received for {$this->invoiceNumber}");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.online-payment-notice');
    }
}
