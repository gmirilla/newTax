<!DOCTYPE html>
<html>
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"></head>
<body style="font-family: sans-serif; background: #f9fafb; margin: 0; padding: 32px 0;">
<div style="max-width: 560px; margin: 0 auto; background: #fff; border-radius: 8px; overflow: hidden; border: 1px solid #e5e7eb;">
    <div style="background: #16a34a; padding: 24px 32px;">
        <p style="color: #fff; font-size: 20px; font-weight: 700; margin: 0;">AccountTaxNG</p>
    </div>
    <div style="padding: 32px;">
        <p style="color: #6b7280; font-size: 15px; margin: 0 0 16px;">Hi {{ $tenant->name }},</p>

        @if(in_array($event, ['directory_listing_approved', 'directory_listing_reinstated']))
        <h1 style="font-size: 20px; font-weight: 700; color: #111827; margin: 0 0 12px;">Your shop is live in the directory</h1>
        <p style="color: #374151; font-size: 15px; line-height: 1.6; margin: 0 0 20px;">Shoppers can now find your shop when they search the directory.</p>
        <p style="margin: 0 0 8px;"><a href="{{ route('directory.index') }}" style="color: #16a34a; font-weight: 600;">View the directory</a></p>
        @elseif($event === 'directory_listing_rejected')
        <h1 style="font-size: 20px; font-weight: 700; color: #111827; margin: 0 0 12px;">Your listing was not approved</h1>
        <p style="color: #374151; font-size: 15px; line-height: 1.6; margin: 0 0 12px;">We could not approve your directory listing yet.</p>
        @if($note)<p style="background: #fef2f2; border: 1px solid #fecaca; border-radius: 6px; padding: 12px; color: #991b1b; font-size: 14px; margin: 0 0 16px;">{{ $note }}</p>@endif
        <p style="color: #374151; font-size: 15px; line-height: 1.6; margin: 0;">Fix the details under Storefront Settings, then save to submit it again.</p>
        @else
        <h1 style="font-size: 20px; font-weight: 700; color: #111827; margin: 0 0 12px;">Your listing was suspended</h1>
        <p style="color: #374151; font-size: 15px; line-height: 1.6; margin: 0 0 12px;">Your shop was removed from the directory.</p>
        @if($note)<p style="background: #fef2f2; border: 1px solid #fecaca; border-radius: 6px; padding: 12px; color: #991b1b; font-size: 14px; margin: 0 0 16px;">{{ $note }}</p>@endif
        <p style="color: #374151; font-size: 15px; line-height: 1.6; margin: 0;">Reply to this email if you think this is a mistake.</p>
        @endif
    </div>
</div>
</body>
</html>
