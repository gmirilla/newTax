@extends('superadmin.layout')
@section('page-title', 'Review ' . $l->directory_name)

@section('content')
@php
    $status = $l->directory_status;
    $labels = ['none' => 'Not listed', 'pending' => 'Pending', 'approved' => 'Live', 'rejected' => 'Rejected', 'suspended' => 'Suspended'];
    $events = ['updated' => 'Owner saved the listing', 'removed' => 'Owner removed the listing', 'approved' => 'Approved', 'rejected' => 'Rejected', 'suspended' => 'Suspended', 'auto_suspended' => 'Suspended automatically after reports', 'reinstated' => 'Reinstated',
        'auto_approved' => 'Owner edited the listing and it stayed live without a review', 'checked' => 'Edit checked'];
    $paidEvents = ['directory_feature_paid' => 'Sponsored place paid', 'directory_feature_granted' => 'Sponsored place given', 'directory_feature_ended' => 'Sponsored place ended', 'directory_feature_mismatch' => 'Sponsored place paid with the wrong amount'];
@endphp
<div class="space-y-6">
    <a href="{{ route('superadmin.directory.index', ['tab' => $status]) }}" class="text-sm text-indigo-600 underline">Back to the queue</a>

    @if($errors->any())
    <div class="rounded-lg bg-red-50 border border-red-100 px-4 py-3 text-sm text-red-700" role="alert">{{ $errors->first() }}</div>
    @endif

    <div class="bg-white rounded-lg border border-gray-200 p-5 flex flex-wrap items-start justify-between gap-5">
        <dl class="grid grid-cols-[auto_1fr] gap-x-5 gap-y-1.5 text-sm min-w-0">
            <dt class="text-gray-500">Status</dt><dd class="font-semibold text-gray-900">{{ $labels[$status] ?? $status }}@if(! $l->directory_opt_in) (owner has switched it off)@endif</dd>
            <dt class="text-gray-500">Company</dt><dd>{{ $l->tenant->name }}, joined {{ $l->tenant->created_at?->format('j M Y') }}</dd>
            <dt class="text-gray-500">Email</dt><dd class="break-all">{{ $l->tenant->email }}</dd>
            <dt class="text-gray-500">WhatsApp</dt><dd>{{ $l->whatsapp_number ?: 'None' }}</dd>
            <dt class="text-gray-500">Keywords</dt><dd>{{ $l->directory_keywords ?: 'None' }}</dd>
            <dt class="text-gray-500">Submitted</dt><dd>{{ $l->directory_submitted_at?->format('j M Y, H:i') ?? 'Not yet' }}</dd>
            <dt class="text-gray-500">Shop</dt><dd><a href="{{ route('storefront.index', $l->tenant->slug) }}" target="_blank" rel="noopener" class="text-indigo-600 underline">Open shop</a></dd>
            @if($l->directory_review_note)<dt class="text-gray-500">Last note</dt><dd class="text-red-600">{{ $l->directory_review_note }}</dd>@endif
        </dl>

        <div class="flex flex-col gap-3 w-full sm:w-72">
            @if($status === 'pending' && $l->directory_opt_in)
            <form method="POST" action="{{ route('superadmin.directory.approve', $l->id) }}">@csrf
                <button class="w-full px-3 py-2 bg-green-600 text-white text-sm rounded-lg hover:bg-green-700">Approve</button>
            </form>
            @endif
            @if($status === 'suspended')
            <form method="POST" action="{{ route('superadmin.directory.reinstate', $l->id) }}">@csrf
                <button class="w-full px-3 py-2 bg-green-600 text-white text-sm rounded-lg hover:bg-green-700">Reinstate</button>
            </form>
            @endif
            @if(in_array($status, ['pending', 'approved'], true))
            <form method="POST" action="{{ route('superadmin.directory.' . ($status === 'pending' ? 'reject' : 'suspend'), $l->id) }}" class="space-y-1">@csrf
                <label for="note" class="text-sm text-gray-700">Reason (sent to the owner)</label>
                <textarea id="note" name="note" required maxlength="1000" rows="3" class="w-full rounded-lg border border-gray-300 p-2 text-sm">{{ old('note') }}</textarea>
                <button class="w-full px-3 py-2 bg-red-600 text-white text-sm rounded-lg hover:bg-red-700">{{ $status === 'pending' ? 'Reject' : 'Suspend' }}</button>
            </form>
            @endif
        </div>
    </div>

    @if($l->directoryLive())
    <div class="bg-white rounded-lg border border-gray-200 p-5 flex flex-wrap items-end justify-between gap-4 text-sm">
        <div>
            <h2 class="font-semibold text-gray-900">Sponsored place</h2>
            <p class="text-gray-600">{{ $sponsored ? 'Until ' . \Illuminate\Support\Carbon::parse($sponsored)->format('j F Y') : 'None' }}</p>
        </div>
        <div class="flex flex-wrap items-end gap-3">
            <form method="POST" action="{{ route('superadmin.directory.feature', $l->id) }}" class="flex items-end gap-2">@csrf
                <label class="text-gray-700">Days <input type="number" name="days" value="30" min="1" max="365" required class="block w-24 rounded-lg border border-gray-300 p-2"></label>
                <button class="px-3 py-2 border border-gray-300 rounded-lg hover:bg-gray-50">Give free of charge</button>
            </form>
            @if($sponsored)
            <form method="POST" action="{{ route('superadmin.directory.feature.end', $l->id) }}">@csrf @method('DELETE')
                <button class="px-3 py-2 text-red-700 underline">End now</button>
            </form>
            @endif
        </div>
    </div>
    @endif

    @if($missing)
    <div class="rounded-lg bg-amber-50 border border-amber-100 px-4 py-3 text-sm text-amber-900">
        <p class="font-semibold">Shoppers will not see this listing until the owner fixes:</p>
        <ul class="list-disc pl-5 mt-1">@foreach($missing as $m)<li>{{ $m }}</li>@endforeach</ul>
    </div>
    @endif

    <section>
        <h2 class="font-semibold text-gray-900 mb-2">What shoppers see</h2>
        <iframe src="{{ route('superadmin.directory.preview', $l->id) }}" title="Card and quick look as shoppers see them" class="w-full h-[42rem] rounded-lg border border-gray-200 bg-white"></iframe>
        @if(! $l->directory_show_items)
        <p class="text-sm text-gray-600 mt-1">The owner chose not to show items in the directory.</p>
        @elseif(! $l->directory_items_from || $l->directory_items_from->isFuture())
        <p class="text-sm text-gray-600 mt-1">Items are not public yet: {{ $l->directory_items_from ? 'they appear on ' . $l->directory_items_from->format('j M Y') : 'the owner has not been told about them' }}.</p>
        @endif
    </section>

    @if($reports->isNotEmpty())
    <section class="bg-white rounded-lg border border-gray-200 p-5">
        <h2 class="font-semibold text-gray-900 mb-2">Reports about the shop</h2>
        <ul class="text-sm space-y-1.5">
            @foreach($reports as $r)
            <li><span class="{{ $r->status === 'open' ? 'text-red-600 font-semibold' : 'text-gray-500' }}">{{ ucfirst($r->status) }}</span>, {{ $r->created_at->format('j M Y') }}: {{ config('directory.report_reasons.' . $r->reason, $r->reason) }}@if($r->details). {{ $r->details }}@endif</li>
            @endforeach
        </ul>
    </section>
    @endif

    <section class="bg-white rounded-lg border border-gray-200 p-5">
        <h2 class="font-semibold text-gray-900">Products and services</h2>
        <p class="text-sm text-gray-500">{{ $items->count() < $itemCount ? "Showing {$items->count()} of {$itemCount}, problems first." : "{$itemCount} published." }}</p>
        <ul class="divide-y divide-gray-100 mt-3">
            @foreach($items as $i)
            <li class="py-4 flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-0 flex-1 basis-72">
                    <p class="font-medium text-gray-900"><a href="{{ $i['url'] }}" target="_blank" rel="noopener" class="underline">{{ $i['name'] }}</a> <span class="font-normal text-gray-500">({{ $i['type'] }})</span></p>
                    @if($i['text'])<p class="text-sm text-gray-600 mt-0.5 max-w-2xl break-words">{{ $i['text'] }}</p>@endif
                    @if($i['hold'] === 'cleared')<p class="text-sm text-green-700 mt-1">Checked and allowed</p>
                    @elseif($i['hold'])<p class="text-sm text-red-600 mt-1">{{ ucfirst($i['hold']) }}: {{ $i['reason'] }}</p>@endif
                    @if($i['photos'])
                    <div class="flex flex-wrap gap-2 mt-2">
                        @foreach($i['photos'] as $p)<img src="{{ $p }}" alt="Photo of {{ $i['name'] }}" loading="lazy" class="h-20 w-20 object-cover rounded border border-gray-200">@endforeach
                    </div>
                    @endif
                </div>
                <div class="w-full sm:w-64 space-y-2">
                    @if(in_array($i['hold'], ['held', 'hidden'], true))
                    <form method="POST" action="{{ route('superadmin.directory.items.clear', [$i['type'], $i['id']]) }}">@csrf
                        <button class="w-full px-3 py-1.5 bg-green-600 text-white text-sm rounded-lg hover:bg-green-700">Allow in directory</button>
                    </form>
                    @endif
                    @if($i['hold'] !== 'hidden')
                    <details>
                        <summary class="text-sm text-red-700 underline cursor-pointer">Hide this item</summary>
                        <form method="POST" action="{{ route('superadmin.directory.items.hide', [$i['type'], $i['id']]) }}" class="space-y-1 mt-2">@csrf
                            <input type="text" name="note" required maxlength="255" placeholder="Reason (the owner sees this)" aria-label="Reason for hiding {{ $i['name'] }}" class="w-full rounded-lg border border-gray-300 p-2 text-sm">
                            <button class="w-full px-3 py-1.5 bg-red-600 text-white text-sm rounded-lg hover:bg-red-700">Hide from directory</button>
                        </form>
                    </details>
                    @endif
                </div>
            </li>
            @endforeach
        </ul>
    </section>

    <section class="bg-white rounded-lg border border-gray-200 p-5">
        <h2 class="font-semibold text-gray-900 mb-2">History</h2>
        <ul class="text-sm space-y-1.5">
            @forelse($history as $h)
            <li>{{ $h->created_at->format('j M Y, H:i') }}: {{ $events[\Illuminate\Support\Str::after($h->event, 'directory_listing_')] ?? $paidEvents[$h->event] ?? $h->event }}@if($h->user) by {{ $h->user->name }}@endif @if(! empty($h->new_values['note'])). Reason: {{ $h->new_values['note'] }}@endif</li>
            @empty
            <li class="text-gray-500">Nothing recorded yet.</li>
            @endforelse
        </ul>
    </section>
</div>
@endsection
