@extends('marketing.layouts.app')

@push('structured_data')
<script type="application/ld+json">
{!! json_encode([
    '@context' => 'https://schema.org',
    '@graph' => [
        [
            '@type' => 'Article',
            'headline' => trim($__env->yieldContent('headline')),
            'description' => trim($__env->yieldContent('meta_description')),
            'dateModified' => '2026-12-17',
            'inLanguage' => 'en-NG',
            'mainEntityOfPage' => url()->current(),
            'author' => ['@type' => 'Organization', 'name' => 'AccountTaxNG'],
            'publisher' => ['@type' => 'Organization', 'name' => 'AccountTaxNG', 'logo' => ['@type' => 'ImageObject', 'url' => asset('images/logo/logo.png')]],
        ],
        [
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => route('home')],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Guides', 'item' => route('marketing.guides')],
                ['@type' => 'ListItem', 'position' => 3, 'name' => trim($__env->yieldContent('headline')), 'item' => url()->current()],
            ],
        ],
    ],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}
</script>
@endpush

@section('content')
<section class="gradient-hero pt-32 pb-16 lg:pt-44 lg:pb-20 relative overflow-hidden">
    <div class="absolute inset-0 grid-bg opacity-30 pointer-events-none"></div>
    <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 relative">
        <nav class="text-xs text-slate-400 mb-4" aria-label="Breadcrumb">
            <a href="{{ route('home') }}" class="hover:text-white">Home</a> /
            <a href="{{ route('marketing.guides') }}" class="hover:text-white">Guides</a>
        </nav>
        <h1 class="font-display text-3xl lg:text-5xl font-900 text-white leading-tight">@yield('headline')</h1>
        <p class="mt-5 text-lg text-slate-300 leading-relaxed">@yield('intro')</p>
        <p class="mt-4 text-xs text-slate-400">Last reviewed December 2026</p>
    </div>
</section>

<section class="py-14 bg-white">
    <article class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 text-[#334155] leading-relaxed space-y-5 [&_h2]:font-display [&_h2]:text-2xl [&_h2]:font-extrabold [&_h2]:text-[#0A1A2F] [&_h2]:mt-10 [&_h3]:font-bold [&_h3]:text-[#0A1A2F] [&_h3]:mt-6 [&_ul]:list-disc [&_ul]:pl-6 [&_ul]:space-y-1.5 [&_a]:text-[#B8960F] [&_a]:underline">
        @yield('article')

        <p class="text-sm text-[#64748B] border-t border-slate-100 pt-5 mt-10">
            This guide is general information, not tax advice. Rates and thresholds change; confirm current figures with the
            Nigeria Revenue Service (NRS), your State Internal Revenue Service, or a qualified tax adviser before filing.
            See our <a href="{{ route('marketing.tax-rules') }}">tax rules page</a> for the rates AccountTaxNG applies.
        </p>
    </article>
</section>

<section class="py-16 bg-[#F5F7FA]">
    <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
        <h2 class="font-display text-2xl lg:text-3xl font-extrabold text-[#0A1A2F]">Let the software do the sums</h2>
        <p class="mt-3 text-[#64748B]">AccountTaxNG works out VAT, WHT and PAYE as you record transactions. 14-day free trial, no credit card.</p>
        <a href="{{ route('register') }}" class="mt-6 btn-gold inline-flex items-center gap-2 px-8 py-3.5 rounded-xl text-sm shadow-lg">Start Free Trial</a>
    </div>
</section>
@endsection
