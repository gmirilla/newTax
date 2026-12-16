<!DOCTYPE html>
<html>
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"></head>
<body style="font-family: sans-serif; background: #f9fafb; margin: 0; padding: 32px 0;">
<div style="max-width: 560px; margin: 0 auto; background: #fff; border-radius: 8px; border: 1px solid #e5e7eb; padding: 32px;">
    <h1 style="font-size: 20px; color: #111827; margin: 0 0 16px;">Payment gateway settings changed</h1>
    <p style="color: #374151; font-size: 15px;">Hi {{ $recipientName }},</p>
    <p style="color: #374151; font-size: 15px; line-height: 1.6;">
        <strong>{{ $actorName }}</strong> {{ $action }} <strong>{{ $gatewayLabel }}</strong> ({{ $mode }} mode).
    </p>
    <p style="color: #374151; font-size: 15px; line-height: 1.6;">
        If you did not expect this, sign in, deactivate the gateway, change your password, and contact your payment
        provider to replace your API keys.
    </p>
    <a href="{{ route('settings.payments.index') }}"
       style="display: inline-block; background: #16a34a; color: #fff; font-weight: 600; font-size: 14px; padding: 12px 24px; border-radius: 6px; text-decoration: none;">
        Review payment settings
    </a>
</div>
</body>
</html>
