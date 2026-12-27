@extends('marketing.layouts.app')

@section('title', 'Pricing | AccountTaxNG')
@section('meta_description', 'AccountTaxNG plans for Nigerian businesses. Start with a 14-day trial, then stay on the free plan or pay monthly or yearly in naira.')

@section('content')
<div data-cycle="monthly">
@section('head-extra')
<p class="mt-6"><a href="#compare" class="mk-link">Compare the plans line by line</a></p>
@endsection
@include('marketing.partials.page-head', ['title' => 'Plans in naira, with a free one to stay on', 'intro' => 'Every account starts with a 14-day trial and no card. If you do nothing when it ends, you move to the free plan and keep your records.'])

<section class="mk-sec">
    <div class="mk-wrap">
        @if($plans->isNotEmpty())
        @if($plans->contains(fn ($p) => (float) $p->price_yearly > 0))
        <div class="mk-toggle mb-8" role="group" aria-label="How often you pay">
            <button type="button" data-set-cycle="monthly" aria-pressed="true">Pay monthly</button>
            <button type="button" data-set-cycle="yearly" aria-pressed="false">Pay yearly{{ $plans->max(fn ($p) => $p->yearlyDiscount()) > 0 ? ', save up to ' . $plans->max(fn ($p) => $p->yearlyDiscount()) . '%' : '' }}</button>
        </div>
        @endif
        @include('marketing.partials.plans')
        @else
        <p class="mk-lead">Our plans are being updated. <a href="{{ route('marketing.contact') }}" class="mk-link">Ask us for current prices</a>.</p>
        @endif

        <div class="mt-6 p-7 lg:p-9 rounded-[10px] bg-[color:var(--mist)] flex flex-col lg:flex-row lg:items-center lg:justify-between gap-6">
            <div>
                <h2 class="!text-2xl">Larger company?</h2>
                <p class="mt-2 max-w-2xl">We can agree a plan with more people, more payroll staff, API access, and payment by invoice.</p>
            </div>
            <a href="{{ route('marketing.contact') }}" class="mk-btn mk-btn-line shrink-0">Talk to us</a>
        </div>
    </div>
</section>

@if($rows)
<section id="compare" class="mk-sec !pt-0">
    <div class="mk-wrap">
        <h2>Line by line</h2>
        <div class="mt-8 overflow-x-auto" tabindex="0" role="region" aria-label="Plan comparison">
            <table class="mk-table min-w-[40rem]">
                <thead><tr><td></td>@foreach($plans as $p)<th scope="col" class="num">{{ $p->name }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach($rows as $label => $cells)
                    <tr><th scope="row">{{ $label }}</th>@foreach($cells as $c)<td class="num {{ $c === false ? '' : 'text-[color:var(--ink)] font-semibold' }}">{{ $c === true ? 'Yes' : ($c === false ? 'No' : $c) }}</td>@endforeach</tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</section>
@endif
</div>

<section class="mk-sec bg-[color:var(--mist)]">
    <div class="mk-wrap grid gap-8 lg:grid-cols-[1fr_2fr]">
        <h2>About paying</h2>
        <div>
            @include('marketing.partials.faq-list', ['faqs' => [
                ['What happens when the trial ends?', 'If you have chosen a paid plan, it carries on. If not, your account moves to the free plan. Nothing is deleted, and you can upgrade whenever you like.'],
                ['Can I change plans?', 'Yes, from the billing page in your account.'],
                ['Can I cancel?', 'Yes, at any time from your billing page. You keep the plan until the end of the period you have paid for.'],
                ['How do I pay?', 'By card through Paystack. If you need to pay by invoice, talk to us about a larger plan.'],
            ]])
        </div>
    </div>
</section>

@include('marketing.partials.cta')
@endsection
