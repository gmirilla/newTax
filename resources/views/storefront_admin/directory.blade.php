@extends('layouts.app')

@section('page-title', 'Shop Directory')

@section('content')
@php
    $kinds = ['views' => ['Times shown', 'in search results and lists'], 'looks' => ['Quick looks', 'opened your details'], 'visits' => ['Shop visits', 'went to your shop'], 'whatsapp' => ['WhatsApp taps', 'started a chat']];
    $max   = max(1, $stats['days']->max('visits'));
    $until = $features->filter(fn ($f) => $f->ends_at?->isFuture() && $f->status !== 'mismatch')->max('ends_at');
@endphp
<div class="max-w-4xl mx-auto space-y-6">
    @if(! $live)
    <div class="rounded-lg bg-amber-50 border border-amber-200 px-4 py-3 text-sm text-amber-900">Your shop is not showing in the directory at the moment. <a href="{{ route('storefront.settings') }}" class="underline font-medium">Open directory settings</a></div>
    @endif

    <section class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="text-base font-semibold">Last 30 days</h2>
            @if($live)<a href="{{ route('directory.show', $shop->id) }}" target="_blank" rel="noopener" class="text-sm text-green-700 underline">See your listing</a>@endif
        </div>
        <dl class="grid grid-cols-2 md:grid-cols-4 gap-x-4 gap-y-6 mt-4">
            @foreach($kinds as $k => [$label, $help])
            <div>
                <dt class="text-sm text-gray-600">{{ $label }}</dt>
                <dd class="text-3xl font-semibold text-gray-900 mt-1">{{ number_format($stats['totals'][$k]) }}</dd>
                <dd class="text-xs text-gray-600 mt-1">{{ $help }}. {{ number_format($stats['before'][$k]) }} in the 30 days before.</dd>
            </div>
            @endforeach
        </dl>

        @if($stats['totals']['visits'] > 0)
        <h3 class="text-sm font-medium text-gray-900 mt-8">Shop visits each day</h3>
        <div class="flex gap-2 mt-2" aria-hidden="true">
            <div class="flex flex-col justify-between text-xs text-gray-600 text-right h-40"><span>{{ $max }}</span><span>0</span></div>
            <div class="flex-1 min-w-0">
                <div class="flex items-stretch h-40 border-b border-gray-300">
                    @foreach($stats['days'] as $d)
                    <div class="group relative flex-1 flex items-end px-px hover:bg-gray-50">
                        <div class="w-full bg-green-600 rounded-t" style="height: {{ round($d['visits'] / $max * 100, 1) }}%"></div>
                        <span class="hidden group-hover:block absolute bottom-full mb-1 z-10 whitespace-nowrap rounded bg-gray-900 px-2 py-1 text-xs text-white {{ $loop->index < 8 ? 'left-0' : ($loop->remaining < 8 ? 'right-0' : 'left-1/2 -translate-x-1/2') }}">{{ $d['day']->format('j M') }}: {{ $d['visits'] }} {{ \Illuminate\Support\Str::plural('visit', $d['visits']) }}</span>
                    </div>
                    @endforeach
                </div>
                <div class="flex justify-between text-xs text-gray-600 mt-1"><span>{{ $stats['days']->first()['day']->format('j M') }}</span><span>{{ $stats['days']->last()['day']->format('j M') }}</span></div>
            </div>
        </div>
        @endif
        <details class="mt-5">
            <summary class="text-sm text-green-700 underline cursor-pointer py-2">See the numbers day by day</summary>
            <div class="overflow-x-auto mt-2">
                <table class="w-full text-sm">
                    <thead><tr class="text-left text-gray-600 border-b border-gray-200"><th scope="col" class="py-2 pr-3 font-medium">Day</th>@foreach($kinds as [$label]) <th scope="col" class="py-2 pr-3 font-medium text-right">{{ $label }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach($stats['days']->reverse() as $d)
                        <tr class="border-b border-gray-100"><th scope="row" class="py-1.5 pr-3 font-normal text-left whitespace-nowrap">{{ $d['day']->format('j M Y') }}</th>@foreach(array_keys($kinds) as $k) <td class="py-1.5 pr-3 text-right tabular-nums">{{ number_format($d[$k]) }}</td>@endforeach</tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
        <p class="text-xs text-gray-600 mt-3">Totals only. We do not record who the visitors are, and your own visits while signed in are not counted.</p>
    </section>

    <section id="reviews" class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
        <h2 class="text-base font-semibold">Customer reviews</h2>
        @if(! $shop->directory_show_reviews)
        <p class="text-sm text-gray-600 mt-1">Reviews are off. Switch them on in <a href="{{ route('storefront.settings') }}" class="text-green-700 underline">directory settings</a> and we will ask customers after each completed online order. You can turn reviews off again, but you cannot pick which ones show.</p>
        @endif
        @error('reply')<p class="mt-3 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
        <ul class="divide-y divide-gray-100">
            @forelse($reviews as $r)
            <li class="py-4">
                <p class="text-sm text-gray-900"><strong>{{ $r->rating }} out of 5</strong> from {{ $r->author }}, {{ $r->published_at?->format('j M Y') }}</p>
                @if($r->body)<p class="text-sm text-gray-700 mt-1 whitespace-pre-line break-words">{{ $r->body }}</p>@endif
                <details class="mt-2" @if($r->reply) open @endif>
                    <summary class="text-sm text-green-700 underline cursor-pointer py-1">{{ $r->reply ? 'Your reply' : 'Reply' }}</summary>
                    <form method="POST" action="{{ route('storefront.directory.reviews.reply', $r->id) }}" class="mt-2 space-y-2">
                        @csrf @method('PUT')
                        <textarea name="reply" rows="3" maxlength="600" aria-label="Reply to {{ $r->author }}" class="w-full rounded-lg border border-gray-300 p-2 text-sm">{{ $r->reply }}</textarea>
                        <button class="px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-lg hover:bg-green-700">{{ $r->reply ? 'Save reply' : 'Publish reply' }}</button>
                        <span class="text-xs text-gray-600">Everyone can read it. Leave it empty to remove it.</span>
                    </form>
                </details>
            </li>
            @empty
            @if($shop->directory_show_reviews)<li class="py-4 text-sm text-gray-600">No reviews yet. We check each one before it appears here.</li>@endif
            @endforelse
        </ul>
        {{ $reviews->fragment('reviews')->links() }}
    </section>

    @if($onSale || $features->isNotEmpty())
    <section class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
        <h2 class="text-base font-semibold">Sponsored place</h2>
        @if($until)<p class="mt-2 text-sm text-gray-900">Your shop is sponsored until <strong>{{ \Illuminate\Support\Carbon::parse($until)->format('j F Y') }}</strong>.</p>@endif
        @if($onSale)
        <p class="text-sm text-gray-600 mt-2">Your shop appears above the others whenever it matches what a shopper is looking for, marked "Sponsored".</p>
        <ul class="list-disc pl-5 text-sm text-gray-600 mt-2 space-y-1">
            <li>At most {{ config('directory.feature.per_page') }} sponsored shops show on a page. If more match, they take turns.</li>
            <li>It is one payment for {{ config('directory.feature.days') }} days. It does not renew by itself.</li>
            <li>Time keeps running if your listing is hidden, suspended or waiting for review.</li>
            <li>It does not change your reviews or how closely we check your listing.</li>
        </ul>
        @if(auth()->user()->isAdmin())
        @if($live && ($places > 0 || $until))
        <form method="POST" action="{{ route('storefront.directory.feature') }}" class="mt-4">@csrf
            <button class="px-5 py-2.5 bg-green-600 text-white text-sm font-medium rounded-lg hover:bg-green-700">Pay ₦{{ number_format((float) config('directory.feature.price')) }} for {{ config('directory.feature.days') }} {{ $until ? 'more ' : '' }}days</button>
        </form>
        @else
        <p class="mt-4 text-sm text-gray-900">{{ $live ? 'Every sponsored place is taken at the moment. Please try again later.' : 'Your listing must be live before you can buy a place.' }}</p>
        @endif
        @else
        <p class="mt-4 text-sm text-gray-900">Only an admin of your company can buy a place.</p>
        @endif
        @endif
        @if($features->isNotEmpty())
        <ul class="mt-5 text-sm text-gray-700 space-y-1.5">
            @foreach($features as $f)
            <li>@if($f->status === 'mismatch')Payment {{ $f->reference }} needs our help: the amount did not match. Please contact support.@else{{ $f->starts_at?->format('j M Y') }} to {{ $f->ends_at?->format('j M Y') }}, {{ $f->status === 'granted' ? 'given by AccountTaxNG' : '₦' . number_format((float) $f->amount, 2) . ', reference ' . $f->reference }}@endif</li>
            @endforeach
        </ul>
        @endif
    </section>
    @endif
</div>
@endsection
