@extends('marketing.guides.layout')

@section('title', 'Withholding Tax (WHT) in Nigeria: Rates, Remittance & Credit Notes | AccountTaxNG')
@section('meta_description', 'What withholding tax is in Nigeria, typical WHT rates for contracts, services, rent and dividends, how to remit it, and how to claim the credit.')
@section('headline', 'Withholding tax (WHT) in Nigeria, explained')
@section('intro', 'Withholding tax is an advance payment of income tax. When you pay certain suppliers, you deduct a percentage, pay the rest to the supplier, and send the deducted amount to the tax authority.')

@section('article')
<h2>How it works</h2>
<p>Say you owe a consultant ₦200,000 and the WHT rate is 5%. You pay the consultant ₦190,000 and keep ₦10,000 aside. You remit that ₦10,000 to the tax authority and give the consultant a WHT credit note. The consultant uses the credit note to offset their own income tax.</p>

<h2>Typical rates</h2>
<p>These are the rates AccountTaxNG applies. The exact rate depends on the type of payment and on whether the payee is a company or an individual.</p>
<div class="overflow-x-auto not-prose">
<table class="w-full text-sm border border-slate-100 rounded-xl overflow-hidden">
    <thead class="bg-slate-50 text-left text-xs uppercase text-[#64748B]"><tr><th class="p-3">Payment</th><th class="p-3 text-right">Company</th><th class="p-3 text-right">Individual</th></tr></thead>
    <tbody class="divide-y divide-slate-100">
        @foreach([['Contracts (construction, supply)','5%','5%'],['Professional services','5%','10%'],['Management / technical services','5%','10%'],['Rent / lease','10%','10%'],['Dividends','10%','10%'],['Interest / royalties','10%','10%']] as [$t,$c,$i])
        <tr><td class="p-3">{{ $t }}</td><td class="p-3 text-right font-semibold">{{ $c }}</td><td class="p-3 text-right font-semibold">{{ $i }}</td></tr>
        @endforeach
    </tbody>
</table>
</div>

<h2>Remitting what you deduct</h2>
<p>WHT you deduct is generally due to the relevant tax authority by the <strong>21st of the month after the payment</strong>. Federal agencies handle payments by companies, and State Internal Revenue Services handle individuals and some others. Keep proof of every remittance.</p>

<h2>If WHT is deducted from you</h2>
<ul>
    <li>Ask your customer for a WHT credit note every time they deduct tax from your invoice.</li>
    <li>Keep the credit notes. They are treated as tax already paid and reduce what you owe at year end.</li>
    <li>Record the deduction against the invoice so your receivable and your tax credit both stay accurate.</li>
</ul>

<h2>Common mistakes</h2>
<ul>
    <li>Paying the supplier in full and forgetting to deduct</li>
    <li>Deducting but never remitting, which creates a liability and penalties</li>
    <li>Not collecting credit notes, so the tax already paid cannot be claimed</li>
</ul>

<p>In AccountTaxNG, WHT is calculated on each invoice or expense, tracked as a credit or a liability, and summarised for filing. See <a href="{{ route('marketing.features') }}">the features</a>.</p>
@endsection
