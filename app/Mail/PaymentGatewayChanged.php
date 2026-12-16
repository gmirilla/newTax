<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PaymentGatewayChanged extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $recipientName,
        public readonly string $actorName,
        public readonly string $action,
        public readonly string $gatewayLabel,
        public readonly string $mode,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your payment gateway settings changed');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.payment-gateway-changed');
    }
}
