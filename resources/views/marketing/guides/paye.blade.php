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
<div class="not-prose border border-slate-200 rounded-2xl p-6 bg-[#F5F7FA]"
     x-data="payeCalc(@js($bands))">
    <div class="grid sm:grid-cols-2 gap-4">
        <label class="block text-sm font-semibold text-[#0A1A2F]">Monthly gross salary (₦)
            <input type="number" min="0" step="1000" x-model.number="monthly" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-normal">
        </label>
        <label class="block text-sm font-semibold text-[#0A1A2F]">Annual rent paid (₦, optional)
            <input type="number" min="0" step="10000" x-model.number="rent" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-normal">
        </label>
    </div>
    <label class="mt-3 flex items-center gap-2 text-sm"><input type="checkbox" x-model="pension"> Deduct 8% employee pension</label>

    <dl class="mt-5 grid sm:grid-cols-2 gap-3 text-sm">
        <div class="bg-white rounded-xl p-4"><dt class="text-[#64748B]">Monthly PAYE</dt><dd class="text-2xl font-bold text-[#0A1A2F]" x-text="fmt(monthlyTax)"></dd></div>
        <div class="bg-white rounded-xl p-4"><dt class="text-[#64748B]">Monthly take-home</dt><dd class="text-2xl font-bold text-green-700" x-text="fmt(takeHome)"></dd></div>
        <div class="bg-white rounded-xl p-4"><dt class="text-[#64748B]">Annual taxable income</dt><dd class="font-semibold" x-text="fmt(taxable)"></dd></div>
        <div class="bg-white rounded-xl p-4"><dt class="text-[#64748B]">Effective tax rate</dt><dd class="font-semibold" x-text="effective"></dd></div>
    </dl>
    <p class="mt-4 text-xs text-[#64748B]">Estimate only. It treats the whole salary as the pension base; in payroll the base is basic + housing + transport. It ignores NHF, NHIS and other reliefs.</p>
</div>

<h2>How the calculation works</h2>
<ul>
    <li>Annual gross = monthly gross × 12.</li>
    <li>Taxable income = annual gross − employee pension (8%) − rent relief.</li>
    <li>Rent relief is 20% of annual rent paid, capped at ₦500,000.</li>
    <li>The bands below are applied to taxable income, and the annual tax is divided by 12.</li>
</ul>

<h2>2026 PAYE bands</h2>
<div class="not-prose overflow-x-auto">
<table class="w-full text-sm border border-slate-100 rounded-xl overflow-hidden">
    <thead class="bg-slate-50 text-left text-xs uppercase text-[#64748B]"><tr><th class="p-3">Annual taxable income</th><th class="p-3 text-right">Rate</th></tr></thead>
    <tbody class="divide-y divide-slate-100">
        @php $from = 0; @endphp
        @foreach($bands as $b)
            @php $to = $b['limit'] >= PHP_INT_MAX ? null : $from + $b['limit']; @endphp
            <tr>
                <td class="p-3">{{ $to === null ? 'Above ₦' . number_format($from) : '₦' . number_format($from) . ' – ₦' . number_format($to) }}</td>
                <td class="p-3 text-right font-semibold">{{ $b['rate'] }}%</td>
            </tr>
            @php $from = $to; @endphp
        @endforeach
    </tbody>
</table>
</div>

<h2>Employer duties</h2>
<p>Employers deduct PAYE from each payslip and remit it to the State Internal Revenue Service where the employee works, normally by the 10th of the following month. Pension contributions go to the employee's pension administrator.</p>
<p>AccountTaxNG calculates PAYE, pension and NHF on every payroll run and produces payslips. See <a href="{{ route('marketing.features') }}#payroll">payroll features</a>.</p>

<script>
function payeCalc(bands) {
    return {
        monthly: 500000, rent: 0, pension: true, bands,
        get annual() { return (Number(this.monthly) || 0) * 12; },
        get rentRelief() { return Math.min(0.2 * (Number(this.rent) || 0), 500000); },
        get taxable() { return Math.max(0, this.annual - (this.pension ? this.annual * 0.08 : 0) - this.rentRelief); },
        get annualTax() {
            let rem = this.taxable, tax = 0;
            for (const b of this.bands) { if (rem <= 0) break; const part = Math.min(rem, b.limit); tax += part * b.rate / 100; rem -= part; }
            return tax;
        },
        get monthlyTax() { return this.annualTax / 12; },
        get takeHome() { return (Number(this.monthly) || 0) - this.monthlyTax - (this.pension ? (Number(this.monthly) || 0) * 0.08 : 0); },
        get effective() { return this.annual > 0 ? (this.annualTax / this.annual * 100).toFixed(1) + '%' : '0%'; },
        fmt(n) { return '₦' + Math.round(n).toLocaleString('en-NG'); },
    };
}
</script>
@endsection
