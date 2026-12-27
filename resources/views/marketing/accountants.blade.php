@extends('marketing.layouts.app')

@section('title', 'For accountants and bookkeepers in Nigeria | AccountTaxNG')
@section('meta_description', 'Manage the books, payroll and tax of several client companies from one login. Each client keeps separate records and controls your access.')

@section('content')
@section('head-extra')
<div class="mt-8 flex flex-wrap gap-3">
    <a href="{{ route('register') }}" class="mk-btn mk-btn-main">Start free trial</a>
    <a href="{{ route('marketing.contact') }}" class="mk-btn mk-btn-line">Talk to us</a>
</div>
@endsection
@include('marketing.partials.page-head', ['title' => 'All your clients’ books, one login', 'intro' => 'Move from one client to the next without logging out, chasing files on WhatsApp or keeping a list of passwords.'])

<section class="mk-sec">
    <div class="mk-wrap grid gap-6">
        <article class="mk-copy mk-copy-canary">
            <div>
                <h2 class="!text-3xl">Open a client and get to work</h2>
                <p class="mt-3">Choose a client and you are in their books. Record expenses, run payroll, check the VAT return and download the reports, then go back to your list.</p>
            </div>
            <img class="mk-shot" src="{{ asset('images/marketing/app/clients.webp') }}" width="895" height="425" loading="lazy" alt="Client list with a button to enter each client's workspace">
        </article>
    </div>
</section>

<section class="mk-sec !pt-0">
    <div class="mk-wrap grid gap-12 lg:grid-cols-2">
        <div>
            <h2 class="!text-3xl">Adding a client</h2>
            <div class="mt-6 grid gap-6">
                <div><h3>New to AccountTaxNG</h3><p class="mt-1">Set the company up yourself, with a login for the owner. It is linked to your firm at once.</p></div>
                <div><h3>Already has an account</h3><p class="mt-1">Send a request by email. You get access when the client approves it.</p></div>
            </div>
        </div>
        <div>
            <h2 class="!text-3xl">What clients can rely on</h2>
            <ul class="mk-ticks mt-6">
                <li>Each company&rsquo;s records stay separate</li>
                <li>Owners can log in to their own books whenever they want</li>
                <li>They can remove your access at any time</li>
                <li>Work done by your firm shows in their activity log</li>
            </ul>
        </div>
    </div>
</section>

<section class="mk-sec bg-[color:var(--mist)]">
    <div class="mk-wrap grid gap-8 lg:grid-cols-[1fr_2fr]">
        <h2>Rates you can check</h2>
        <div>
            <p class="mk-lead">You should not have to guess what the software is doing. We publish every VAT, withholding, PAYE and company income tax rate it applies.</p>
            <p class="mt-6"><a href="{{ route('marketing.tax-rules') }}" class="mk-btn mk-btn-line">See the rates we apply</a></p>
        </div>
    </div>
</section>

@include('marketing.partials.cta', ['title' => 'Bring one client over first', 'text' => 'Try it with a single set of books for 14 days, without a card.'])
@endsection
