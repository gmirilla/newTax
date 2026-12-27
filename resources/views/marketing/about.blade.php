@extends('marketing.layouts.app')

@section('title', 'About us | AccountTaxNG')
@section('meta_description', 'AccountTaxNG is made by Bytestream Technologies, a Nigerian company building accounting and tax software around how Nigerian businesses work.')

@section('content')
@include('marketing.partials.page-head', ['title' => 'Built for you, with you', 'intro' => 'AccountTaxNG is made by Bytestream Technologies, a Nigerian software company.'])

<section class="mk-sec">
    <div class="mk-wrap grid gap-10 lg:grid-cols-[1fr_2fr]">
        <h2>Why we made it</h2>
        <div class="mk-prose">
            <p class="mk-lead text-[color:var(--ink)]">Many Nigerian businesses still run on a paper invoice book and a spreadsheet. The sales are written down. The tax is worked out later, in a hurry.</p>
            <p>Most accounting software was made for other countries and adjusted for this one. Naira, withholding tax, PAYE, pension and NHF come as an afterthought, if they come at all.</p>
            <p>We started from the Nigerian rules instead. When you write an invoice or pay your staff, the tax side is worked out at the same moment, from the same record. You do not need to be an accountant to use it, and your accountant will find proper double-entry books behind it.</p>
        </div>
    </div>
</section>

<section class="mk-sec bg-[color:var(--mist)]">
    <div class="mk-wrap grid gap-10 lg:grid-cols-[1fr_2fr]">
        <h2>What we hold ourselves to</h2>
        <dl class="grid gap-8 sm:grid-cols-2">
            @foreach([
                ['Show the working', 'Every tax figure can be traced back to the invoices, expenses and salaries behind it.'],
                ['Publish the rates', 'The rates the software applies are listed on our website, taken from the software itself.'],
                ['Keep up with the law', 'We aim to update the software within 30 days of a change in tax law.'],
                ['Listen in public', 'Ideas and problems are discussed openly in our community forum.'],
            ] as [$t, $d])
            <div><dt class="text-[color:var(--ink)] text-xl font-bold">{{ $t }}</dt><dd class="mt-1.5">{{ $d }}</dd></div>
            @endforeach
        </dl>
    </div>
</section>

@include('marketing.partials.cta', ['title' => 'Come and try it', 'text' => 'Use it for 14 days without a card, or write to us first. We are happy to show you around.'])
@endsection
