<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', $tenant->name . ' — Shop')</title>
    @php $seoDesc = trim($__env->yieldContent('meta_description')) ?: ($tenant->storefront?->description ?: 'Shop online with ' . $tenant->name . '.'); @endphp
    <meta name="description" content="{{ \Illuminate\Support\Str::limit(strip_tags($seoDesc), 160) }}">
    <meta name="robots" content="@yield('robots', 'index, follow')">
    <link rel="canonical" href="{{ url()->current() }}">
    <meta property="og:type" content="@yield('og_type', 'website')">
    <meta property="og:title" content="@yield('title', $tenant->name . ' — Shop')">
    <meta property="og:description" content="{{ \Illuminate\Support\Str::limit(strip_tags($seoDesc), 160) }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:site_name" content="{{ $tenant->name }}">
    @hasSection('og_image')<meta property="og:image" content="@yield('og_image')">@endif
    @stack('structured_data')
    @if(config('turnstile.site_key'))
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    @endif
    <link rel="stylesheet" href="{{ asset('fonts/fonts.css') }}">
    <link rel="stylesheet" href="{{ asset('build/public.css') }}?v={{ @filemtime(public_path('build/public.css')) }}">
    <script defer src="{{ asset('js/vendor/alpine-3.17.6.min.js') }}"></script>
    <style>
        [x-cloak]{display:none!important}
        body{font-family:'Inter',ui-sans-serif,system-ui,sans-serif;}
        .font-display{font-family:'Fraunces',ui-serif,Georgia,serif;}
    </style>
</head>
<body class="bg-gray-50 min-h-screen flex flex-col">

@php
    $accent     = $tenant->accentColor();
    $accentText = $tenant->accentTextColor();
    $cartCount  = collect(session('storefront_cart_' . $tenant->id, []))->count();
@endphp

<header style="background-color: {{ $accent }}; color: {{ $accentText }};" class="shadow-[0_1px_0_rgba(0,0,0,0.06),0_4px_16px_-4px_rgba(0,0,0,0.12)] relative z-10">
    <div class="max-w-5xl mx-auto px-4 py-5 flex items-center justify-between">
        <a href="{{ route('storefront.index', $tenant->slug) }}" class="flex items-center gap-3">
            @if($tenant->logo)
                <img src="{{ Storage::url($tenant->logo) }}" alt="{{ $tenant->name }}" class="h-9 bg-white rounded px-1.5 py-1 object-contain">
            @else
                <span class="font-display text-xl font-semibold tracking-tight">{{ $tenant->name }}</span>
            @endif
        </a>
        <a href="{{ route('storefront.cart', $tenant->slug) }}" class="flex items-center gap-2 text-sm font-medium opacity-90 hover:opacity-100 transition-opacity">
            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 00-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.114 60.114 0 00-16.536-1.84M7.5 14.25L5.106 5.272M6 20.25a.75.75 0 11-1.5 0 .75.75 0 011.5 0zm12.75 0a.75.75 0 11-1.5 0 .75.75 0 011.5 0z"/>
            </svg>
            Cart
            @if($cartCount > 0)
                <span class="inline-flex items-center justify-center h-5 w-5 rounded-full bg-white text-[11px] font-bold" style="color: {{ $accent }};">{{ $cartCount }}</span>
            @endif
        </a>
    </div>
</header>

@unless($anchorToast ?? false)
    @include('storefront.partials._toast')
@endunless

<main class="flex-1 max-w-5xl w-full mx-auto px-4 py-10">
    @yield('content')
</main>

@php $directoryBadge = app(\App\Services\DirectoryService::class)->badgeFor($tenant); @endphp
<footer class="border-t border-gray-100 bg-white mt-8">
    <div class="max-w-5xl mx-auto px-4 py-8 text-center text-xs text-gray-400">
        @if($directoryBadge)
        <p class="mb-4">
            <a href="{{ $directoryBadge['directory_url'] }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 border border-gray-200 rounded-full text-gray-600 hover:border-gray-400">
                Listed in the AccountTaxNG Shop Directory
            </a>
            <span class="block mt-2">More shops in <a href="{{ $directoryBadge['state_url'] }}" class="underline hover:text-gray-600">{{ $directoryBadge['state'] }}</a></span>
        </p>
        @endif
        {{ $tenant->name }} @if($tenant->address) · {{ $tenant->address }} @endif
        <br class="sm:hidden">
        <span class="text-gray-300">·</span> Powered by AccountTaxNG
        <span class="text-gray-300">·</span> <a href="{{ route('marketing.privacy') }}" class="hover:text-gray-600">Privacy Policy</a>
    </div>
</footer>

</body>
</html>
