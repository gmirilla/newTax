@extends('marketing.layouts.app')

@section('title', 'AccountTaxNG: accounting and tax software for Nigerian businesses')
@section('meta_description', 'Send an invoice and your books and VAT return are filled in for you. Invoicing, expenses, payroll with PAYE, stock and an online shop, built for Nigerian tax rules.')

@section('content')

<section class="mk-field mk-perf on-field">
    <div class="mk-wrap grid gap-12 lg:gap-16 lg:grid-cols-[1fr_minmax(0,35rem)] items-center py-14 lg:py-20">
        <div>
            <h1>Write the invoice. Your books and tax fill themselves in.</h1>
            <p class="mk-lead mt-6">AccountTaxNG is accounting software for Nigerian businesses. Every sale, expense and salary you record goes straight into your ledger and your tax returns.</p>
            <div class="mt-8 flex flex-wrap gap-3">
                <a href="{{ route('register') }}" class="mk-btn mk-btn-main">Start free trial</a>
                <button type="button" class="mk-btn mk-btn-line" data-tour-open data-cta="{{ route('register') }}">See the screens</button>
            </div>
            <p class="mt-5">Free for 14 days. No card needed.</p>
        </div>
        <div>
            @include('marketing.partials.book')
            <p class="mt-4">Change the numbers, then record the payment.</p>
        </div>
    </div>
</section>

<section class="border-b border-[color:var(--line)]" aria-labelledby="due-next">
    <div class="mk-wrap py-10 lg:py-12 grid gap-8 lg:grid-cols-[1fr_3fr] items-start">
        <div>
            <h2 id="due-next" class="!text-2xl">Due next</h2>
            <p class="mt-2">Your dashboard keeps these dates in view. <a href="{{ route('marketing.guides') }}" class="mk-link">Read the tax guides</a></p>
        </div>
        <ol class="grid gap-6 sm:grid-cols-3">
            @foreach($deadlines as $d)
            <li class="border-t-4 border-[color:var(--pink)] pt-3">
                <p class="text-[color:var(--ink)] text-3xl font-bold tracking-tight"><time datetime="{{ $d['date']->toDateString() }}">{{ $d['date']->format('j F') }}</time></p>
                <p class="mt-1 text-[color:var(--ink)] font-semibold">{{ $d['tax'] }} for {{ $d['period']->format('F') }}</p>
                <p>{{ $d['days'] === 0 ? 'Today' : ($d['days'] === 1 ? 'Tomorrow' : 'In ' . $d['days'] . ' days') }}, to {{ $d['to'] }}</p>
            </li>
            @endforeach
        </ol>
    </div>
</section>

<section class="mk-sec">
    <div class="mk-wrap">
        <h2 class="max-w-3xl">One entry, three copies</h2>
        <p class="mk-lead mt-4">Like the invoice book on your counter: white for the customer, yellow for you, pink for the tax office. You only write once.</p>

        <div class="mt-12 grid gap-6">
            <article class="mk-copy mk-copy-white">
                <div>
                    <h3 class="!text-2xl">The customer gets a proper invoice</h3>
                    <p class="mt-3">With your logo, your bank details and VAT worked out. Email it or share a link on WhatsApp. If you connect Paystack, they can pay from the same page.</p>
                    <p class="mt-4"><a href="{{ route('marketing.features') }}#invoicing" class="mk-link">Invoices and quotes</a></p>
                </div>
                <img class="mk-shot" src="{{ asset('images/marketing/app/invoice-create.webp') }}" width="1175" height="650" loading="lazy" alt="Creating an invoice for 60 guests in AccountTaxNG, with VAT and the total worked out">
            </article>
            <article class="mk-copy mk-copy-canary">
                <div>
                    <h3 class="!text-2xl">You get books that balance</h3>
                    <p class="mt-3">The sale is posted to the right accounts as soon as you send the invoice. Your profit and loss, balance sheet and ledger are always up to date, and your accountant can open them.</p>
                    <p class="mt-4"><a href="{{ route('marketing.features') }}#reports" class="mk-link">Reports</a></p>
                </div>
                <img class="mk-shot" src="{{ asset('images/marketing/app/ledger.webp') }}" width="1155" height="410" loading="lazy" alt="General ledger showing the entries posted from invoices">
            </article>
            <article class="mk-copy mk-copy-pink">
                <div>
                    <h3 class="!text-2xl">The tax return is ready to check</h3>
                    <p class="mt-3">VAT is added up each month, with the invoices behind every figure. Withholding tax, PAYE and company income tax are worked out from the same records.</p>
                    <p class="mt-4"><a href="{{ route('marketing.features') }}#tax" class="mk-link">Tax</a></p>
                </div>
                <img class="mk-shot" src="{{ asset('images/marketing/app/vat.webp') }}" width="790" height="350" loading="lazy" alt="VAT return for a month showing output VAT, input VAT and the amount payable to the NRS">
            </article>
        </div>
    </div>
</section>

@if($modules)
<section class="mk-sec bg-[color:var(--mist)]">
    <div class="mk-wrap grid gap-10 lg:grid-cols-[1fr_2fr]">
        <div>
            <h2>Room for the rest of the business</h2>
            <p class="mk-lead mt-4">Turn on what you need. It all writes to the same set of books.</p>
            <p class="mt-6"><a href="{{ route('marketing.features') }}" class="mk-btn mk-btn-line">See all features</a></p>
        </div>
        <table class="mk-table">
            <thead><tr><th scope="col">What it does</th><th scope="col" class="num">Starts on</th></tr></thead>
            <tbody>
                @foreach($modules as $m)
                <tr>
                    <td><span class="block text-[color:var(--ink)] font-semibold">{{ $m['name'] }}</span>{{ $m['text'] }}</td>
                    <td class="num text-[color:var(--ink)] font-semibold">{{ $m['plan'] }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>
@endif

<section class="mk-sec">
    <div class="mk-wrap grid gap-12 lg:grid-cols-2 items-center">
        <div>
            <h2>Get found by new customers</h2>
            <p class="mk-lead mt-4">Open an online shop from the stock you already track, then list it in our public Shop Directory. Shoppers search by name, product, category or state.</p>
            <ul class="mk-ticks mt-6">
                <li>You decide whether your WhatsApp, phone and pickup address are shown</li>
                <li>We review every listing before it goes live</li>
                <li>You can take your listing down at any time</li>
            </ul>
            <div class="mt-8 flex flex-wrap gap-3">
                <a href="{{ route('marketing.sell-online') }}" class="mk-btn mk-btn-main">How selling online works</a>
                <a href="{{ route('directory.index') }}" class="mk-btn mk-btn-line">Browse the directory</a>
            </div>
        </div>
        @include('marketing.partials.shop-sample')
    </div>
</section>

<section class="mk-sec bg-[color:var(--canary)] text-[#4a4320]">
    <div class="mk-wrap grid gap-10 lg:grid-cols-[1fr_1.2fr] items-center">
        <div>
            <h2>Keep books for other people?</h2>
            <p class="mk-lead mt-4">Accountants and bookkeepers can open every client&rsquo;s books from one login. Each client keeps its own separate records and can end your access at any time.</p>
            <p class="mt-8"><a href="{{ route('marketing.accountants') }}" class="mk-btn mk-btn-line hover:!bg-white">See how it works for firms</a></p>
        </div>
        <img class="mk-shot" src="{{ asset('images/marketing/app/clients.webp') }}" width="895" height="425" loading="lazy" alt="Client list with a button to enter each client's workspace">
    </div>
</section>

@if($plans->isNotEmpty())
<section class="mk-sec">
    <div class="mk-wrap">
        <h2>Pick a plan when you are ready</h2>
        <p class="mk-lead mt-4">Every account starts with a 14-day trial. If you do nothing, you move to the free plan and keep your records.</p>
        <div class="mt-10" data-cycle="monthly">
            @include('marketing.partials.plans', ['short' => true])
        </div>
        <p class="mt-6"><a href="{{ route('marketing.pricing') }}" class="mk-link">Compare the plans line by line</a></p>
    </div>
</section>
@endif

@include('marketing.partials.cta')

<script type="application/json" id="tour-slides">{!! json_encode($tour, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endsection

@push('head')
<script defer src="{{ asset('js/image-tour.js') }}"></script>
@endpush
