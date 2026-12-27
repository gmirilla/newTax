@extends('marketing.layouts.app')

@section('title', 'Nigerian tax guides for small businesses: VAT, WHT and PAYE | AccountTaxNG')
@section('meta_description', 'Plain guides to VAT, withholding tax and PAYE for Nigerian small businesses, with a free PAYE calculator.')

@section('content')
@include('marketing.partials.page-head', ['title' => 'Nigerian tax, in plain English', 'intro' => 'Short guides to the taxes most small businesses deal with every month.'])

<section class="mk-sec">
    <ul class="mk-wrap">
        @foreach([
            ['marketing.guide.paye', 'PAYE calculator', 'Enter a salary to see the monthly tax and take-home pay under the 2026 bands.'],
            ['marketing.guide.vat', 'VAT in Nigeria', 'Who charges it, how it is worked out and when to file.'],
            ['marketing.guide.wht', 'Withholding tax', 'When to deduct it, how much, and how to claim what was deducted from you.'],
            ['marketing.tax-rules', 'Tax rates we apply', 'Every rate the software uses, on one page.'],
        ] as [$route, $title, $blurb])
        <li class="border-b border-[color:var(--line)] first:border-t">
            <a href="{{ route($route) }}" class="group grid gap-2 py-8 lg:grid-cols-[1fr_2fr] lg:gap-8">
                <h2 class="!text-3xl group-hover:underline decoration-2 underline-offset-8">{{ $title }}</h2>
                <p class="mk-lead">{{ $blurb }}</p>
            </a>
        </li>
        @endforeach
    </ul>
</section>

@include('marketing.partials.cta')
@endsection
