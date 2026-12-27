@extends('marketing.guides.layout')

@section('title', 'PAYE Calculator Nigeria 2026 — Monthly Tax & Take-Home Pay | AccountTaxNG')
@section('meta_description', 'Free Nigerian PAYE calculator using the 2026 tax bands. Estimate monthly PAYE, pension and take-home pay from your salary.')
@section('headline', 'PAYE calculator for Nigeria (2026 bands)')
@section('intro', 'Enter a salary to estimate the monthly Pay As You Earn tax, pension and take-home pay. It uses the progressive bands AccountTaxNG applies to payroll.')

@push('structured_data')
<script type="application/ld+json">
{!! json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'FAQPage',
    'mainEntity' => [
        ['@type' => 'Question', 'name' => 'How much of my salary is tax free in Nigeria?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'Under the 2026 bands, the first ₦800,000 of taxable income each year is taxed at 0%.']],
        ['@type' => 'Question', 'name' => 'Does the employee pension reduce PAYE?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'Yes. The 8% employee pension contribution is deducted before tax is calculated.']],
    ],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}
</script>
@endpush

@section('article')
<div class="p-6 lg:p-8 rounded-[10px] bg-[color:var(--canary)] text-[color:var(--ink)]" data-paye data-bands="{{ json_encode($bands) }}">
    <div class="grid sm:grid-cols-2 gap-5">
        <label class="mk-label">Monthly salary before tax (₦)
            <input class="mk-input" type="number" inputmode="numeric" min="0" step="1000" value="500000" data-in="salary">
        </label>
        <label class="mk-label">Rent you pay in a year (₦, optional)
            <input class="mk-input" type="number" inputmode="numeric" min="0" step="10000" value="0" data-in="rent">
        </label>
    </div>
    <label class="mt-4 flex items-center gap-3 min-h-[2.75rem]"><input type="checkbox" class="h-5 w-5" checked data-in="pension"> Take off 8% employee pension</label>
    <div class="mt-4" aria-live="polite">
        <p class="text-lg">Take-home pay each month</p>
        <p class="mk-price" data-out="net">₦0</p>
        <div class="mt-5">
            <div class="mk-row"><span>PAYE each month</span><span data-out="paye">₦0</span></div>
            <div class="mk-row"><span>Pension each month</span><span data-out="pension">₦0</span></div>
            <div class="mk-row"><span>Taxable income in a year</span><span data-out="taxable">₦0</span></div>
            <div class="mk-row !border-b-0"><span>Tax as a share of salary</span><span data-out="effective">0%</span></div>
        </div>
    </div>
    <noscript><p class="mt-4">The calculator needs JavaScript. The bands are listed below.</p></noscript>
</div>
<p>This is an estimate. It works out pension on the whole salary, while real payroll uses basic, housing and transport only. NHF, health insurance and other reliefs are left out.</p>

<h2>How the calculation works</h2>
<ul>
    <li>Annual gross = monthly gross × 12.</li>
    <li>Taxable income = annual gross − employee pension (8%) − rent relief.</li>
    <li>Rent relief is 20% of annual rent paid, capped at ₦500,000.</li>
    <li>The bands below are applied to taxable income, and the annual tax is divided by 12.</li>
</ul>

<h2>2026 PAYE bands</h2>
@include('marketing.partials.paye-table')

<h2>Employer duties</h2>
<p>Employers deduct PAYE from each payslip and remit it to the State Internal Revenue Service where the employee works, normally by the 10th of the following month. Pension contributions go to the employee's pension administrator.</p>
<p>AccountTaxNG calculates PAYE, pension and NHF on every payroll run and produces payslips. See <a href="{{ route('marketing.features') }}#payroll">payroll features</a>.</p>
@endsection
