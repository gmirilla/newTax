@extends('storefront.layout')

@section('title', 'Order ' . $order->order_number . ' — ' . $tenant->name)
@section('robots', 'noindex, nofollow')

@section('content')

@php
    $statusLabel = ['pending' => 'Pending Confirmation', 'accepted' => 'Confirmed', 'rejected' => 'Declined', 'cancelled' => 'Cancelled'][$order->status] ?? ucfirst($order->status);
    $statusColor = ['pending' => 'bg-amber-50 text-amber-700 border-amber-200', 'accepted' => 'bg-green-50 text-green-700 border-green-200', 'rejected' => 'bg-red-50 text-red-700 border-red-200', 'cancelled' => 'bg-gray-50 text-gray-500 border-gray-200'][$order->status] ?? 'bg-gray-50 text-gray-500 border-gray-200';
@endphp

<div class="max-w-lg mx-auto">
    <div class="text-center mb-7">
        <h1 class="font-display text-2xl font-semibold text-gray-900 tracking-tight">Order {{ $order->order_number }}</h1>
        <span class="inline-block mt-3 text-xs font-semibold px-3 py-1 rounded-full border {{ $statusColor }}">{{ $statusLabel }}</span>
    </div>

    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
        <div class="divide-y divide-gray-100">
            @foreach($order->items as $item)
            <div class="flex justify-between py-2.5 text-sm">
                <span class="text-gray-600">{{ rtrim(rtrim(number_format((float) $item->quantity, 2), '0'), '.') }} × {{ $item->description }}</span>
                <span class="font-medium text-gray-900">₦{{ number_format((float) $item->total, 2) }}</span>
            </div>
            @endforeach
        </div>
        <div class="space-y-1.5 pt-3 mt-3 border-t border-gray-100 text-sm">
            <div class="flex justify-between text-gray-500"><span>Subtotal</span><span>₦{{ number_format((float) $order->subtotal, 2) }}</span></div>
            @if((float) $order->vat_amount > 0)
            <div class="flex justify-between text-gray-500"><span>VAT (7.5%)</span><span>₦{{ number_format((float) $order->vat_amount, 2) }}</span></div>
            @endif
            <div class="flex justify-between font-bold text-gray-900 pt-1.5 mt-1.5 border-t border-gray-100"><span>Total</span><span>₦{{ number_format((float) $order->total_amount, 2) }}</span></div>
        </div>
    </div>

    @if($order->status === 'rejected' && $order->rejection_reason)
    <div class="mt-4 bg-red-50 border border-red-200 rounded-2xl p-4 text-sm text-red-700">
        <strong>Reason:</strong> {{ $order->rejection_reason }}
    </div>
    @endif

    @if($review)
    <section id="review" class="mt-6 bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
        <h2 class="text-lg font-semibold text-gray-900">Your review</h2>
        <p class="mt-1 text-sm text-gray-600">{{ $review->rating }} out of 5 from {{ $review->author }}</p>
        <p class="mt-1 text-sm text-gray-600">{{ ['pending' => 'Waiting for our team to check it.', 'published' => 'Published in the AccountTaxNG Shop Directory.', 'hidden' => 'Not published: ' . $review->hidden_reason][$review->status] }}</p>
        @if($review->body)<p class="mt-3 text-sm text-gray-900 whitespace-pre-line break-words">{{ $review->body }}</p>@endif
        <form method="POST" action="{{ route('storefront.order.review.delete', [$tenant->slug, $order->token]) }}" class="mt-4">
            @csrf @method('DELETE')
            <button class="text-sm text-red-700 underline min-h-[2.75rem]">Remove my review</button>
        </form>
    </section>
    @elseif($canReview)
    <section id="review" class="mt-6 bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
        <h2 class="text-lg font-semibold text-gray-900">How was your order?</h2>
        <p class="mt-1 text-sm text-gray-600">The AccountTaxNG Shop Directory will show your review as {{ \App\Models\DirectoryReview::publicName($order->customer_name) }}, and the shop can reply but cannot remove it.</p>
        <form method="POST" action="{{ route('storefront.order.review', [$tenant->slug, $order->token]) }}" class="mt-4 space-y-4">
            @csrf
            <fieldset>
                <legend class="text-sm font-medium text-gray-900">Your rating</legend>
                <div class="mt-1">
                    @foreach([5 => 'Excellent', 4 => 'Good', 3 => 'Okay', 2 => 'Poor', 1 => 'Very bad'] as $n => $label)
                    <label class="flex items-center gap-3 min-h-[2.75rem] text-gray-900"><input type="radio" name="rating" value="{{ $n }}" required @checked((int) old('rating') === $n) class="h-5 w-5"> {{ $n }}, {{ $label }}</label>
                    @endforeach
                </div>
                @error('rating')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
            </fieldset>
            <div>
                <label for="body" class="text-sm font-medium text-gray-900">What should other shoppers know? (optional)</label>
                <textarea id="body" name="body" rows="4" maxlength="1000" class="mt-1 w-full rounded-lg border border-gray-400 p-3">{{ old('body') }}</textarea>
                <p class="text-sm text-gray-600">Leave out phone numbers, addresses and other private details.</p>
                @error('body')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <button class="px-5 min-h-[3rem] rounded-lg font-semibold" style="background-color: {{ $tenant->accentColor() }}; color: {{ $tenant->accentTextColor() }}">Send review</button>
        </form>
    </section>
    @endif

    <p class="text-center text-sm text-gray-400 mt-6">
        Questions about this order? Contact {{ $tenant->name }} directly.
    </p>
</div>

@endsection
