@extends('marketing.guides.layout')

@section('title', 'VAT in Nigeria for Small Businesses: Rates, Registration & Filing | AccountTaxNG')
@section('meta_description', 'How Nigerian VAT works for SMEs: the 7.5% rate, input and output VAT, registration with the NRS, invoices, and the monthly filing deadline.')
@section('headline', 'VAT in Nigeria: a guide for small businesses')
@section('intro', 'Value Added Tax is charged on most goods and services you sell. You collect it from customers and pass it on to the government, less the VAT you paid on your own purchases.')

@section('article')
<h2>The rate</h2>
<p>The standard VAT rate in Nigeria is <strong>7.5%</strong>. Some supplies are exempt or zero-rated, such as basic food items and certain medical and educational supplies. Your sector may have its own rules, so check how your products are classified.</p>

<h2>Output VAT and input VAT</h2>
<ul>
    <li><strong>Output VAT</strong> is the VAT you charge customers on your invoices.</li>
    <li><strong>Input VAT</strong> is the VAT you pay suppliers on business purchases, where you hold a valid VAT invoice.</li>
    <li>You remit the difference: output VAT minus input VAT. If input exceeds output in a period, the excess can generally be carried forward.</li>
</ul>
<p>Example: you sell ₦1,000,000 of goods and charge ₦75,000 VAT. Your purchases carried ₦30,000 of VAT. You remit ₦45,000.</p>

<h2>Do you need to register?</h2>
<p>Businesses that supply taxable goods or services are expected to register for VAT with the NRS. Very small businesses below a turnover threshold may be exempt from charging VAT, and that threshold has been the subject of recent reform. Confirm the current figure with the NRS or an adviser rather than relying on an older source.</p>

<h2>What a VAT invoice needs</h2>
<ul>
    <li>Your business name, address and Tax Identification Number (TIN)</li>
    <li>The customer's name and, for business customers, their TIN</li>
    <li>A unique invoice number and the date</li>
    <li>A description, quantity and price of each item</li>
    <li>The VAT charged, shown separately from the price</li>
</ul>
<p>Businesses are also being brought into the NRS e-invoicing system, which assigns each invoice a reference number and a QR code.</p>

<h2>When to file</h2>
<p>VAT returns are filed monthly, and the VAT due is normally payable by the <strong>21st of the following month</strong>. File a nil return in months with no activity. Late filing and late payment attract penalties and interest.</p>

<h2>Common mistakes</h2>
<ul>
    <li>Claiming input VAT without a proper VAT invoice from the supplier</li>
    <li>Charging VAT on exempt items, or missing it on taxable ones</li>
    <li>Forgetting to record VAT on credit sales until the customer pays</li>
    <li>Missing the 21st-of-the-month deadline</li>
</ul>

<p>AccountTaxNG picks out VAT on each invoice and expense automatically and prepares your monthly VAT return from the same records. See <a href="{{ route('marketing.features') }}">the features</a>.</p>
@endsection
