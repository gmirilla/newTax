<!DOCTYPE html>
<html>
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"></head>
<body style="font-family: sans-serif; background: #f9fafb; margin: 0; padding: 32px 0;">
<div style="max-width: 560px; margin: 0 auto; background: #fff; border-radius: 8px; border: 1px solid #e5e7eb; padding: 32px;">
    <h1 style="font-size: 20px; color: #111827; margin: 0 0 12px;">How was your order from {{ $shop }}?</h1>
    <p style="color: #374151; font-size: 15px; line-height: 1.6; margin: 0 0 20px;">Hello {{ $order->customer_name }}, your order {{ $order->order_number }} is complete. A short, honest review helps other shoppers, whether it went well or badly.</p>
    <p style="margin: 0 0 24px;"><a href="{{ $link }}" style="display: inline-block; background: #0a5c3a; color: #fff; font-weight: 600; text-decoration: none; padding: 12px 20px; border-radius: 6px;">Review your order</a></p>
    <p style="color: #6b7280; font-size: 13px; line-height: 1.6; margin: 0;">Only your first name and last initial are shown. We ask once: you will not be reminded. The link is private to you, so please do not forward it. Sent by AccountTaxNG, which runs {{ $shop }}'s online shop.</p>
</div>
</body>
</html>
