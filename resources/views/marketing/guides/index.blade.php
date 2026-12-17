@extends('marketing.layouts.app')

@section('title', 'Nigerian Tax Guides for SMEs — VAT, WHT, PAYE | AccountTaxNG')
@section('meta_description', 'Plain-English guides to VAT, withholding tax and PAYE for Nigerian small businesses, with a free PAYE calculator.')

@section('content')
<section class="gradient-hero pt-32 pb-16 lg:pt-44 lg:pb-20 relative overflow-hidden">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 relative text-center">
        <div class="section-badge mb-6 mx-auto">Guides</div>
        <h1 class="font-display text-4xl lg:text-5xl font-900 text-white leading-tight">Nigerian tax guides for <span class="gradient-text">small business</span></h1>
        <p class="mt-6 text-lg text-slate-300 max-w-2xl mx-auto">Plain-English explanations of the taxes most SMEs deal with every month.</p>
    </div>
</section>
<section class="py-16 bg-white">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 grid md:grid-cols-3 gap-6">
        @foreach([
            ['marketing.guide.paye', 'PAYE calculator', 'Estimate monthly PAYE and take-home pay under the 2026 bands.'],
            ['marketing.guide.vat', 'VAT in Nigeria', 'Who charges VAT, how input and output VAT work, and when to file.'],
            ['marketing.guide.wht', 'Withholding tax', 'What WHT is, typical rates, and how to remit and claim credit.'],
        ] as [$route, $title, $blurb])
        <a href="{{ route($route) }}" class="block border border-slate-100 rounded-2xl p-6 shadow-sm hover:shadow-md card-hover">
            <h2 class="font-display text-xl font-bold text-[#0A1A2F]">{{ $title }}</h2>
            <p class="mt-2 text-sm text-[#64748B]">{{ $blurb }}</p>
            <span class="mt-4 inline-block text-sm font-semibold text-[#B8960F]">Read the guide &rarr;</span>
        </a>
        @endforeach
    </div>
</section>
@endsection
