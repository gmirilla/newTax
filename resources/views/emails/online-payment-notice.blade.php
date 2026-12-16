<!DOCTYPE html>
<html>
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"></head>
<body style="font-family: sans-serif; background: #f9fafb; margin: 0; padding: 32px 0;">
<div style="max-width: 560px; margin: 0 auto; background: #fff; border-radius: 8px; border: 1px solid #e5e7eb; padding: 32px;">
    <h1 style="font-size: 20px; color: #111827; margin: 0 0 16px;">
        {{ $reviewReason ? 'An online payment needs your attention' : 'Online payment received' }}
    </h1>
    <p style="color: #374151; font-size: 15px;">Hi {{ $recipientName }},</p>
    <p style="color: #374151; font-size: 15px; line-height: 1.6;">
        &#8358;{{ number_format($amount, 2) }} was paid online for invoice <strong>{{ $invoiceNumber }}</strong>
        (reference {{ $reference }}).
    </p>
    @if($reviewReason)
    <p style="color: #b91c1c; font-size: 15px; line-height: 1.6;">
        It has <strong>not</strong> been recorded in your books. {{ $reviewReason }}
        Check the transaction in your payment provider's dashboard, then refund it or record it yourself.
    </p>
    @else
    <p style="color: #374151; font-size: 15px; line-height: 1.6;">
        The invoice and your books have been updated. The money is in your payment provider account until it is paid out to your bank.
    </p>
    @endif
    <a href="{{ route('invoices.show', $invoiceId) }}"
       style="display: inline-block; background: #16a34a; color: #fff; font-weight: 600; font-size: 14px; padding: 12px 24px; border-radius: 6px; text-decoration: none;">
        View invoice
    </a>
</div>
</body>
</html>
