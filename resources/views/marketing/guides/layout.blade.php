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

@section('breadcrumb')
<a href="{{ route('home') }}" class="mk-link">Home</a> / <a href="{{ route('marketing.guides') }}" class="mk-link">Tax guides</a>
@endsection

@section('head-extra')
<p class="mt-5">Last reviewed December 2026</p>
@endsection

@section('content')
@include('marketing.partials.page-head', ['title' => html_entity_decode(trim($__env->yieldContent('headline')), ENT_QUOTES), 'intro' => html_entity_decode(trim($__env->yieldContent('intro')), ENT_QUOTES)])

<section class="mk-sec">
    <div class="mk-wrap">
        <article class="mk-prose">
            @yield('article')
            <p class="border-t border-[color:var(--line)] pt-5 !mt-12">This guide is general information, not tax advice. Rates and thresholds change, so confirm them with the Nigeria Revenue Service (NRS), your State Internal Revenue Service or a tax adviser before you file. The <a href="{{ route('marketing.tax-rules') }}">rates AccountTaxNG applies</a> are listed separately.</p>
        </article>
    </div>
</section>

@include('marketing.partials.cta', ['title' => 'Let the software do the sums'])
@endsection
