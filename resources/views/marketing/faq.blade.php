@extends('marketing.layouts.app')

@section('title', 'Questions and answers | AccountTaxNG')
@section('meta_description', 'Answers about AccountTaxNG: tax rules, the free trial, VAT, payroll, NRS e-invoicing, security and sharing your books with an accountant.')

@section('content')
@php
$groups = [
    'Getting started' => [
        ['Can I try it for free?', 'Yes. Every account starts with a 14-day trial, and we do not ask for a card. If you do not choose a paid plan, you move to the free plan and keep your records.'],
        ['Do I need to know accounting?', 'No. You record sales, expenses and salaries in plain terms, and the software makes the ledger entries. Your accountant can open the ledger whenever they need it.'],
        ['Can I use it on my phone?', 'Yes. It runs in the browser on a phone, tablet or computer, so there is nothing to install.'],
        ['Can I bring in records I already have?', 'You can import invoices, stock and employees from a spreadsheet.'],
    ],
    'Tax' => [
        ['Which tax rules does it follow?', 'The Nigeria Tax Act 2025 and the Nigeria Tax Administration Act 2025, which took effect on 1 January 2026. The Tax rates page lists every rate the software applies.'],
        ['How does VAT work?', 'VAT is worked out on each invoice you mark as taxable. Each month the return adds up the VAT on what your customers have paid, takes off the VAT on your approved expenses, and shows what is due to the NRS.'],
        ['Does it file my returns for me?', 'It prepares the figures. You check them and file them with the NRS or your state, and you remain responsible for what you file.'],
        ['Does it work with NRS e-invoicing?', 'You can connect the e-invoicing details the NRS gives your business and send invoices from AccountTaxNG. It is part of the paid plans, and you must register with the NRS first.'],
        ['Does it handle payroll?', 'Yes. It works out PAYE, pension and NHF for each person and makes payslips. Payroll is on the paid plans.'],
    ],
    'Your records' => [
        ['Can my accountant log in?', 'Yes. Invite them with the Accountant role. They can work on your books and tax but cannot change your plan or your team. Accounting firms can also link to your company and look after several clients from one login.'],
        ['Is my information safe?', 'Your connection is encrypted, passwords are stored hashed, and each company sees only its own records. We do not sell your data. The privacy policy lists the companies that help us run the service.'],
    ],
];
@endphp
@push('structured_data')
<script type="application/ld+json">
{!! json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'FAQPage',
    'mainEntity' => collect($groups)->flatten(1)->map(fn ($f) => [
        '@type' => 'Question', 'name' => $f[0],
        'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]],
    ])->values()->all(),
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}
</script>
@endpush

@include('marketing.partials.page-head', ['title' => 'Questions and answers'])

<section class="mk-sec">
    <div class="mk-wrap grid gap-16">
        @foreach($groups as $name => $faqs)
        <div class="grid gap-4 lg:gap-8 lg:grid-cols-[1fr_2fr]">
            <h2 class="!text-3xl">{{ $name }}</h2>
            <div>@include('marketing.partials.faq-list', ['faqs' => $faqs])</div>
        </div>
        @endforeach
        <p class="lg:ml-[33%] lg:pl-5">Something else? <a href="{{ route('marketing.contact') }}" class="mk-link">Send us a question</a></p>
    </div>
</section>

@include('marketing.partials.cta')
@endsection
