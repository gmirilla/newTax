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
    </div>

    @if($tab === 'items')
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
                    @if($tab === 'pending')
                    <form method="POST" action="{{ route('superadmin.directory.approve', $l->id) }}">@csrf
                        <button class="w-full px-3 py-1.5 bg-green-600 text-white text-sm rounded-lg hover:bg-green-700">Approve</button>
                    </form>
                    @endif
                    @if(in_array($tab, ['pending', 'approved']))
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
