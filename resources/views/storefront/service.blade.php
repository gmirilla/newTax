@extends('storefront.layout')

@php
    $anchorToast = true;
@endphp

@section('title', $service->name . ' — ' . $tenant->name)
@section('meta_description', $service->description ?: ($service->name . ' from ' . $tenant->name))
@push('structured_data')
<script type="application/ld+json">
{!! json_encode(array_filter([
    '@context' => 'https://schema.org',
    '@type' => 'Service',
    'name' => $service->name,
    'description' => \Illuminate\Support\Str::limit(strip_tags((string) $service->description), 300) ?: null,
    'provider' => ['@type' => 'Organization', 'name' => $tenant->name],
    'offers' => $service->isPriceOnRequest() ? null : ['@type' => 'Offer', 'priceCurrency' => 'NGN', 'price' => number_format((float) $service->price, 2, '.', '')],
]), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}
</script>
@endpush

@section('content')

<a href="{{ route('storefront.index', $tenant->slug) }}" class="text-sm text-gray-500 hover:text-gray-700 inline-flex items-center gap-1 mb-6">
    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18"/></svg>
    Back to shop
</a>

<div class="grid md:grid-cols-2 gap-12">
    <div>
        @if($service->images->isNotEmpty())
        <div x-data="{ active: 0 }">
            <div class="aspect-square bg-gray-50 rounded-2xl overflow-hidden border border-gray-100 shadow-sm">
                @foreach($service->images as $i => $image)
                <img x-show="active === {{ $i }}" x-transition.opacity src="{{ Storage::url($image->image_path) }}" alt="{{ $service->name }}" class="w-full h-full object-cover">
                @endforeach
            </div>
            @if($service->images->count() > 1)
            <div class="flex gap-2 mt-3">
                @foreach($service->images as $i => $image)
                <button @click="active = {{ $i }}" class="w-16 h-16 rounded-xl overflow-hidden ring-2 transition-all" :class="active === {{ $i }} ? 'ring-gray-900' : 'ring-transparent opacity-70 hover:opacity-100'">
                    <img src="{{ Storage::url($image->image_path) }}" class="w-full h-full object-cover">
                </button>
                @endforeach
            </div>
            @endif
        </div>
        @else
        <div class="aspect-square bg-gray-50 rounded-2xl border border-gray-100 flex items-center justify-center">
            <svg class="w-16 h-16 text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M11.42 15.17L17.25 21A2.652 2.652 0 0021 17.25l-5.877-5.877M11.42 15.17l2.496-3.03c.317-.384.74-.626 1.208-.766M11.42 15.17l-4.655 5.653a2.548 2.548 0 11-3.586-3.586l6.837-5.63m5.108-.233c.55-.164 1.163-.188 1.743-.14a4.5 4.5 0 004.486-6.336l-3.276 3.277a3.004 3.004 0 01-2.25-2.25l3.276-3.276a4.5 4.5 0 00-6.336 4.486c.091 1.076-.071 2.264-.904 2.95l-.102.085m-1.745 1.437L5.909 7.5H4.5L2.25 3.75l1.5-1.5L7.5 4.5v1.409l4.26 4.26m-1.745 1.437l1.745-1.437m6.615 8.206L15.75 15.75M4.867 19.125h.008v.008h-.008v-.008z"/></svg>
        </div>
        @endif
    </div>

    <div>
        @php
            $unitPrice     = (float) $service->price;
            $vatApplicable = ($tenant->storefront?->vat_applicable ?? true) && $service->vat_applicable;
            $unitVat       = $vatApplicable ? round($unitPrice * \App\Models\Invoice::VAT_RATE / 100, 2) : 0;
        @endphp
        <span class="inline-block text-[10px] font-semibold uppercase tracking-wide px-2.5 py-1 rounded-full text-white mb-3" style="background-color: {{ $tenant->accentColor() }};">Service</span>
        <h1 class="font-display text-2xl sm:text-3xl font-semibold text-gray-900 tracking-tight">{{ $service->name }}</h1>
        @if($service->isPriceOnRequest())
        <p class="text-xl font-semibold text-gray-900 mt-3">Contact for price</p>
        @else
        <p class="text-2xl font-semibold text-gray-900 mt-3">
            ₦{{ number_format($unitPrice, 2) }}
            @if($vatApplicable)
                <span class="text-sm font-normal text-gray-400">+ VAT</span>
            @endif
        </p>
        @if($vatApplicable)
        <p class="text-xs text-gray-400 mt-1">₦{{ number_format($unitPrice + $unitVat, 2) }} incl. VAT (7.5%)</p>
        @endif
        @endif

        @if($service->description)
        <p class="mt-5 text-sm text-gray-500 leading-relaxed">{{ $service->description }}</p>
        @endif

        @if($service->isPriceOnRequest())
        @php $enquiry = $tenant->storefront?->whatsappLink('Hello, I would like to know the price of "' . $service->name . '". ' . url()->current()); @endphp
        <div class="mt-7">
            @if($enquiry)
            <a href="{{ $enquiry }}" target="_blank" rel="noopener nofollow"
               style="background-color: {{ $tenant->accentColor() }}; color: {{ $tenant->accentTextColor() }};"
               class="inline-block px-7 py-2.5 rounded-lg text-sm font-semibold shadow-sm hover:shadow-md hover:-translate-y-px transition-all">
                Ask for a price on WhatsApp
            </a>
            @else
            <p class="text-sm text-gray-500">Please contact {{ $tenant->name }} directly for a quote.</p>
            @endif
        </div>
        @else
        <form method="POST" action="{{ route('storefront.cart.add', $tenant->slug) }}" class="mt-7 flex items-end gap-3">
            @csrf
            <input type="hidden" name="type" value="service">
            <input type="hidden" name="id" value="{{ $service->id }}">
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Quantity</label>
                <input type="number" name="quantity" value="1" min="0.01" step="any"
                       class="w-20 rounded-lg border-gray-200 shadow-sm text-sm focus:ring-gray-900 focus:border-gray-900">
            </div>
            <button type="submit" style="background-color: {{ $tenant->accentColor() }}; color: {{ $tenant->accentTextColor() }};"
                    class="px-7 py-2.5 rounded-lg text-sm font-semibold shadow-sm hover:shadow-md hover:-translate-y-px transition-all">
                Add to Cart
            </button>
        </form>
        @endif
        @include('storefront.partials._toast', ['anchored' => true])
    </div>
</div>

@endsection
