@extends('superadmin.layout')
@section('page-title', 'Shop Directory')

@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap gap-2">
        @foreach(['pending' => 'Pending', 'approved' => 'Live', 'rejected' => 'Rejected', 'suspended' => 'Suspended'] as $key => $label)
        <a href="{{ route('superadmin.directory.index', ['tab' => $key]) }}"
           class="px-4 py-1.5 rounded-full text-sm font-medium {{ $tab === $key ? 'bg-indigo-600 text-white' : 'bg-white border border-gray-200 text-gray-600' }}">
            {{ $label }} ({{ $counts[$key] ?? 0 }})
        </a>
        @endforeach
        <a href="{{ route('superadmin.directory.index', ['tab' => 'items']) }}"
           class="px-4 py-1.5 rounded-full text-sm font-medium {{ $tab === 'items' ? 'bg-indigo-600 text-white' : 'bg-white border border-gray-200 text-gray-600' }}">
            Items to check ({{ $itemQueue->where('hold', '!=', 'hidden')->count() }})
        </a>
        @foreach(['auto' => "Edits to check ({$autoCount})", 'reviews' => "Reviews ({$reviewCount})", 'sponsored' => 'Sponsored'] as $key => $label)
        <a href="{{ route('superadmin.directory.index', ['tab' => $key]) }}"
           class="px-4 py-1.5 rounded-full text-sm font-medium {{ $tab === $key ? 'bg-indigo-600 text-white' : 'bg-white border border-gray-200 text-gray-600' }}">{{ $label }}</a>
        @endforeach
    </div>

    @if($errors->any())
    <div class="rounded-lg bg-red-50 border border-red-100 px-4 py-3 text-sm text-red-700" role="alert">{{ $errors->first() }}</div>
    @endif

    @if($tab === 'reviews')
    <p class="text-sm text-gray-600">Publish honest reviews even when they are bad. Hide only abuse, private details, adverts, or something that is not about the order.</p>
    <div class="space-y-4">
        @forelse($reviews as $r)
        <div class="bg-white rounded-lg border border-gray-200 p-5 flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0 flex-1 basis-72">
                <p class="text-sm text-gray-900"><strong>{{ $r->rating }} out of 5</strong> for <a href="{{ route('superadmin.directory.review', $r->storefront_id) }}" class="text-indigo-600 underline">{{ $r->storefront?->directory_name ?? 'a shop' }}</a>, by {{ $r->author }}, {{ $r->created_at->format('j M Y') }}</p>
                @if($r->body)<p class="text-sm text-gray-700 mt-2 max-w-2xl whitespace-pre-line break-words">{{ $r->body }}</p>@endif
                @if($r->reply)<p class="text-sm text-gray-600 mt-2 max-w-2xl whitespace-pre-line break-words">Shop's reply: {{ $r->reply }}</p>@endif
                <p class="text-sm mt-2 {{ $r->status === 'hidden' ? 'text-red-600' : 'text-gray-500' }}">{{ ucfirst($r->status) }}@if($r->hidden_reason): {{ $r->hidden_reason }}@endif</p>
            </div>
            <div class="w-full sm:w-64 space-y-2">
                @if($r->status !== 'published')
                <form method="POST" action="{{ route('superadmin.directory.reviews.publish', $r->id) }}">@csrf
                    <button class="w-full px-3 py-1.5 bg-green-600 text-white text-sm rounded-lg hover:bg-green-700">Publish</button>
                </form>
                @endif
                @if($r->status !== 'hidden')
                <form method="POST" action="{{ route('superadmin.directory.reviews.hide', $r->id) }}" class="space-y-1">@csrf
                    <input type="text" name="note" required maxlength="255" placeholder="Reason (the customer sees this)" aria-label="Reason for hiding" class="w-full rounded-lg border border-gray-300 p-2 text-sm">
                    <button class="w-full px-3 py-1.5 bg-red-600 text-white text-sm rounded-lg hover:bg-red-700">Hide</button>
                </form>
                @endif
                @if($r->reply)
                <form method="POST" action="{{ route('superadmin.directory.reviews.reply', $r->id) }}">@csrf @method('DELETE')
                    <button class="text-sm text-red-700 underline">Remove the shop's reply</button>
                </form>
                @endif
            </div>
        </div>
        @empty
        <div class="bg-white rounded-lg border border-gray-200 p-8 text-center text-sm text-gray-500">No reviews yet.</div>
        @endforelse
    </div>
    {{ $reviews->links() }}
    @elseif($tab === 'sponsored')
    <p class="text-sm text-gray-600">{{ config('directory.feature.price') > 0 ? 'On sale at ₦' . number_format(config('directory.feature.price')) . ' for ' . config('directory.feature.days') . ' days.' : 'Not on sale. Set DIRECTORY_FEATURE_PRICE to start selling. You can still give a place from a shop\'s review page.' }} These payments are not part of Transactions.</p>
    <div class="bg-white rounded-lg border border-gray-200 overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr class="text-left text-gray-500 border-b border-gray-200"><th class="p-3 font-medium">Shop</th><th class="p-3 font-medium">From</th><th class="p-3 font-medium">Until</th><th class="p-3 font-medium">Paid</th><th class="p-3 font-medium">Reference</th></tr></thead>
            <tbody>
                @forelse($features as $f)
                <tr class="border-b border-gray-100">
                    <td class="p-3"><a href="{{ route('superadmin.directory.review', $f->storefront_id) }}" class="text-indigo-600 underline">{{ $f->storefront?->directory_name ?? 'A shop' }}</a></td>
                    <td class="p-3">{{ $f->starts_at?->format('j M Y') }}</td><td class="p-3">{{ $f->ends_at?->format('j M Y') }}</td>
                    <td class="p-3">{{ ['granted' => 'Given free', 'mismatch' => 'Wrong amount paid'][$f->status] ?? '₦' . number_format((float) $f->amount, 2) }}</td>
                    <td class="p-3">{{ $f->reference }}</td>
                </tr>
                @empty
                <tr><td colspan="5" class="p-8 text-center text-gray-500">No sponsored places yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $features->links() }}
    @elseif($tab === 'items')
    <div class="space-y-4">
        @forelse($itemQueue as $i)
        <div class="bg-white rounded-lg border border-gray-200 p-5 flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h3 class="font-semibold text-gray-900">{{ $i['name'] }}</h3>
                <p class="text-sm text-gray-500">{{ ucfirst($i['type']) }} from {{ $i['shop'] }}@if($i['url']) &middot; <a href="{{ $i['url'] }}" target="_blank" rel="noopener" class="text-indigo-600 underline">Open item</a>@endif</p>
                <p class="text-sm mt-1 {{ $i['hold'] ? 'text-red-600' : 'text-gray-600' }}">
                    {{ ['held' => 'Held: ', 'hidden' => 'Hidden: '][$i['hold']] ?? 'Showing in the directory' }}{{ $i['hold'] ? $i['reason'] : '' }}
                </p>
                @if($i['reports']->isNotEmpty())
                <ul class="mt-3 rounded-lg bg-amber-50 border border-amber-100 p-3 text-xs text-amber-900 space-y-1">
                    @foreach($i['reports'] as $r)
                    <li>{{ config('directory.report_reasons.' . $r->reason, $r->reason) }}@if($r->details): {{ $r->details }}@endif</li>
                    @endforeach
                </ul>
                @endif
            </div>
            <div class="flex flex-col gap-2 w-full sm:w-64">
                <form method="POST" action="{{ route('superadmin.directory.items.clear', [$i['type'], $i['id']]) }}">@csrf
                    <button class="w-full px-3 py-1.5 bg-green-600 text-white text-sm rounded-lg hover:bg-green-700">Allow in directory</button>
                </form>
                @if($i['hold'] !== 'hidden')
                <form method="POST" action="{{ route('superadmin.directory.items.hide', [$i['type'], $i['id']]) }}" class="space-y-1">@csrf
                    <input type="text" name="note" required maxlength="255" placeholder="Reason (the owner sees this)" aria-label="Reason" class="w-full rounded-lg border-gray-200 text-sm">
                    <button class="w-full px-3 py-1.5 bg-red-600 text-white text-sm rounded-lg hover:bg-red-700">Hide from directory</button>
                </form>
                @endif
            </div>
        </div>
        @empty
        <div class="bg-white rounded-lg border border-gray-200 p-8 text-center text-sm text-gray-500">No items to check.</div>
        @endforelse
    </div>
    @else
    <div class="space-y-4">
        @forelse($listings as $l)
        <div class="bg-white rounded-lg border border-gray-200 p-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h3 class="font-semibold text-gray-900">{{ $l->directory_name }}</h3>
                    <p class="text-sm text-gray-500">{{ $l->tenant?->name }} &middot; {{ $l->directory_city }}, {{ $l->directory_state }} &middot; {{ config('directory.categories.' . $l->directory_category) }}</p>
                    @if($l->directory_tagline)<p class="text-sm text-gray-700 mt-1">{{ $l->directory_tagline }}</p>@endif
                    @if($l->directory_keywords)<p class="text-xs text-gray-400 mt-1">Keywords: {{ $l->directory_keywords }}</p>@endif
                    <p class="text-sm text-gray-600 mt-2 max-w-2xl">{{ $l->description }}</p>
                    <p class="text-xs text-gray-400 mt-2">
                        {{ $itemCounts[$l->id] ?? 0 }} published items
                        @if($l->tenant) &middot; <a href="{{ route('storefront.index', $l->tenant->slug) }}" target="_blank" rel="noopener" class="text-indigo-600 underline">Open shop</a>@endif
                        @if($l->directory_submitted_at) &middot; Submitted {{ $l->directory_submitted_at->diffForHumans() }}@endif
                    </p>
                    @if($l->directory_review_note)<p class="text-xs text-red-600 mt-1">Note: {{ $l->directory_review_note }}</p>@endif
                    @if(isset($reports[$l->id]))
                    <div class="mt-3 rounded-lg bg-amber-50 border border-amber-100 p-3 text-xs text-amber-900">
                        <p class="font-semibold mb-1">{{ $reports[$l->id]->count() }} open {{ \Illuminate\Support\Str::plural('report', $reports[$l->id]->count()) }}</p>
                        <ul class="space-y-1">
                            @foreach($reports[$l->id] as $r)
                            <li>{{ config('directory.report_reasons.' . $r->reason, $r->reason) }}@if($r->details): {{ $r->details }}@endif <span class="text-amber-700">({{ $r->created_at->diffForHumans() }})</span></li>
                            @endforeach
                        </ul>
                    </div>
                    @endif
                </div>

                <div class="flex flex-col gap-2 w-full sm:w-64">
                    @if($l->tenant)
                    <a href="{{ route('superadmin.directory.review', $l->id) }}" class="w-full px-3 py-1.5 border border-gray-300 text-gray-800 text-sm text-center rounded-lg hover:bg-gray-50">Review in full</a>
                    @endif
                    @if($tab === 'auto')
                    <form method="POST" action="{{ route('superadmin.directory.checked', $l->id) }}">@csrf
                        <button class="w-full px-3 py-1.5 bg-green-600 text-white text-sm rounded-lg hover:bg-green-700">Looks fine</button>
                    </form>
                    @endif
                    @if($tab === 'pending')
                    <form method="POST" action="{{ route('superadmin.directory.approve', $l->id) }}">@csrf
                        <button class="w-full px-3 py-1.5 bg-green-600 text-white text-sm rounded-lg hover:bg-green-700">Approve</button>
                    </form>
                    @endif
                    @if(in_array($tab, ['pending', 'approved', 'auto']))
                    <form method="POST" action="{{ route('superadmin.directory.' . ($tab === 'pending' ? 'reject' : 'suspend'), $l->id) }}" class="space-y-1">@csrf
                        <input type="text" name="note" required maxlength="1000" placeholder="Reason (sent to the owner)"
                               class="w-full rounded-lg border-gray-200 text-sm">
                        <button class="w-full px-3 py-1.5 bg-red-600 text-white text-sm rounded-lg hover:bg-red-700">{{ $tab === 'pending' ? 'Reject' : 'Suspend' }}</button>
                    </form>
                    @endif
                    @if($tab === 'suspended')
                    <form method="POST" action="{{ route('superadmin.directory.reinstate', $l->id) }}">@csrf
                        <button class="w-full px-3 py-1.5 bg-green-600 text-white text-sm rounded-lg hover:bg-green-700">Reinstate</button>
                    </form>
                    @endif
                </div>
            </div>
        </div>
        @empty
        <div class="bg-white rounded-lg border border-gray-200 p-8 text-center text-sm text-gray-500">Nothing here.</div>
        @endforelse
    </div>

    {{ $listings->links() }}
    @endif
</div>
@endsection
