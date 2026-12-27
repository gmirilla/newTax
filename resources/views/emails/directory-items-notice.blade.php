<!DOCTYPE html>
<html>
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"></head>
<body style="font-family: sans-serif; background: #f9fafb; margin: 0; padding: 32px 0;">
<div style="max-width: 560px; margin: 0 auto; background: #fff; border-radius: 8px; overflow: hidden; border: 1px solid #e5e7eb;">
    <div style="background: #16a34a; padding: 24px 32px;">
        <p style="color: #fff; font-size: 20px; font-weight: 700; margin: 0;">AccountTaxNG</p>
    </div>
    <div style="padding: 32px; color: #374151; font-size: 15px; line-height: 1.6;">
        <p style="margin: 0 0 16px;">Hi {{ $tenant->name }},</p>
        <h1 style="font-size: 20px; font-weight: 700; color: #111827; margin: 0 0 12px;">Your products are coming to the directory</h1>
        <p style="margin: 0 0 16px;">From {{ $startsOn->format('j F Y') }}, shoppers can search the Shop Directory for the products and services in your shop, not only for its name. They will see the name, photo and price you already show on your public shop page, with a link to it.</p>
        <p style="margin: 0 0 16px;">You do not need to do anything. If you would rather list only your shop, untick "Show my products and services" under Shop Directory in your storefront settings before that date.</p>
        <p style="margin: 0;"><a href="{{ route('storefront.settings') }}" style="color: #16a34a; font-weight: 600;">Open storefront settings</a></p>
    </div>
</div>
</body>
</html>
