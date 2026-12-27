@extends('marketing.layouts.app')

@section('title', 'Nigerian tax rates we apply: VAT, WHT, PAYE and CIT | AccountTaxNG')
@section('meta_description', 'The VAT, withholding tax, PAYE and company income tax rates AccountTaxNG applies under the Nigeria Tax Act 2025.')

@section('content')
@php $m = fn ($v) => '₦' . number_format($v); @endphp
@include('marketing.partials.page-head', ['title' => 'The tax rates we apply', 'intro' => 'This page reads its figures from the same settings the software calculates with. What you see here is what it uses.'])

<section class="mk-sec">
    <div class="mk-wrap grid gap-16">
        <div class="grid gap-6 lg:grid-cols-[1fr_2fr]">
            <h2 class="!text-3xl">VAT</h2>
            <div>
                <p class="mk-price">{{ $vatRate }}%</p>
                <p class="mt-3">On taxable sales. The return for each month is due by the {{ $vatDay }}st of the next.</p>
            </div>
        </div>

        <div class="grid gap-6 lg:grid-cols-[1fr_2fr]">
            <div><h2 class="!text-3xl">Withholding tax</h2><p class="mt-3">Taken off what you pay a supplier, and sent to the tax office in their name.</p></div>
            <div>
                @include('marketing.partials.wht-table')
                <p class="mt-4">Businesses with a yearly turnover up to {{ $m($cit['threshold']) }} do not deduct on payments under {{ $m(\App\Services\WhtService::WHT_EXEMPTION_THRESHOLD) }}.</p>
            </div>
        </div>

        <div class="grid gap-6 lg:grid-cols-[1fr_2fr]">
            <div><h2 class="!text-3xl">PAYE</h2><p class="mt-3">Each band is taxed at its own rate.</p></div>
            <div>
                @include('marketing.partials.paye-table')
                <p class="mt-4">Pension, NHF and 20% of rent paid (up to {{ $m(\App\Services\PayeService::RENT_RELIEF_CAP) }} a year) come off before tax. <a href="{{ route('marketing.guide.paye') }}" class="mk-link">Work out your own PAYE</a></p>
            </div>
        </div>

        <div class="grid gap-6 lg:grid-cols-[1fr_2fr]">
            <div><h2 class="!text-3xl">Company income tax</h2><p class="mt-3">Based on turnover for the year.</p></div>
            <div class="overflow-x-auto">
                <table class="mk-table">
                    <thead><tr><th scope="col">Company or charge</th><th scope="col" class="num">Rate</th></tr></thead>
                    <tbody>
                        <tr><th scope="row">Small: turnover up to {{ $m($cit['threshold']) }}</th><td class="num">{{ $cit['rates']['small'] }}%</td></tr>
                        <tr><th scope="row">Larger companies, and professional firms of any size</th><td class="num">{{ $cit['rates']['large'] }}% of profit</td></tr>
                        <tr><th scope="row">Development levy, on companies that are not small</th><td class="num">{{ $cit['levy'] }}% of profit</td></tr>
                        <tr><th scope="row">Minimum tax, if company income tax comes out lower</th><td class="num">{{ $cit['min_rate'] }}% of turnover</td></tr>
                    </tbody>
                </table>
                <p class="mt-4">The minimum tax is never less than {{ $m($cit['min_floor']) }}.</p>
            </div>
        </div>
    </div>
</section>

<section class="mk-sec bg-[color:var(--mist)]">
    <div class="mk-wrap grid gap-6 lg:grid-cols-[1fr_2fr]">
        <h2 class="!text-3xl">Where the rules come from</h2>
        <div class="mk-prose">
            <p><strong>Nigeria Tax Act 2025.</strong> Brings company income tax, PAYE, VAT and withholding tax into one law, in force from 1 January 2026.</p>
            <p><strong>Nigeria Tax Administration Act 2025.</strong> Covers registration, filing, payment dates and penalties.</p>
            <p><strong>Nigeria Revenue Service (Establishment) Act 2025.</strong> Sets up the NRS in place of the FIRS.</p>
            <p>Regulations are still being issued under these laws. We aim to update the software within 30 days of a change. This page is general information and not tax advice, so check with the NRS, your state or a tax adviser before you file.</p>
        </div>
    </div>
</section>

@include('marketing.partials.cta', ['title' => 'See these rates applied to your own figures'])
@endsection
