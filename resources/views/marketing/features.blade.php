@extends('marketing.layouts.app')

@section('title', 'Features: invoicing, tax, payroll, stock and reports | AccountTaxNG')
@section('meta_description', 'What AccountTaxNG does: invoices and quotes, expenses, VAT and withholding tax, payroll with PAYE, stock, an online shop and financial reports.')

@section('content')
@include('marketing.partials.page-head', ['title' => 'Everything writes to one set of books', 'intro' => 'Record a sale, a bill or a salary once. The ledger, the reports and the tax figures pick it up from there.'])

<nav class="border-b border-[color:var(--line)]" aria-label="On this page">
    <ul class="mk-wrap py-5 flex flex-wrap gap-x-7 gap-y-2">
        @foreach(['invoicing' => 'Invoices', 'expenses' => 'Expenses', 'tax' => 'Tax', 'payroll' => 'Payroll', 'reports' => 'Reports', 'inventory' => 'Stock', 'shop' => 'Online shop', 'roles' => 'Your team', 'security' => 'Security'] as $id => $label)
        <li><a class="mk-link" href="#{{ $id }}">{{ $label }}</a></li>
        @endforeach
    </ul>
</nav>

<section class="mk-sec">
    <div class="mk-wrap grid gap-6">
        <article id="invoicing" class="mk-copy mk-copy-white">
            <div>
                <h2 class="!text-3xl">Invoices and quotes</h2>
                <p class="mt-3">Send a clean invoice from your phone or computer and know when it is paid.</p>
                <ul class="mk-ticks mt-5">
                    <li>Your logo and bank details on every invoice</li>
                    <li>Turn an accepted quote into an invoice</li>
                    <li>Email it as a PDF or share a link</li>
                    <li>Take card payments through your own Paystack account</li>
                    <li>See what is unpaid, part paid and overdue</li>
                    <li>Import invoices you already have from a spreadsheet</li>
                </ul>
            </div>
            <img class="mk-shot" src="{{ asset('images/marketing/app/invoice-create.webp') }}" width="1175" height="650" loading="lazy" alt="Creating an invoice, with VAT and total worked out">
        </article>
        <article id="expenses" class="mk-copy mk-copy-canary">
            <div>
                <h2 class="!text-3xl">Expenses</h2>
                <p class="mt-3">Know where the money goes, and keep the proof.</p>
                <ul class="mk-ticks mt-5">
                    <li>Attach a photo or PDF of the receipt</li>
                    <li>Approve an expense before it counts</li>
                    <li>Keep a record for each supplier</li>
                    <li>Withholding tax is worked out from the type of supplier</li>
                </ul>
            </div>
            <img class="mk-shot" src="{{ asset('images/marketing/app/expenses.webp') }}" width="1175" height="740" loading="lazy" alt="Expense list with categories, amounts and approval status">
        </article>
        <article id="tax" class="mk-copy mk-copy-pink">
            <div>
                <h2 class="!text-3xl">Tax</h2>
                <p class="mt-3">VAT, withholding tax, PAYE and company income tax, worked out from the records you already keep.</p>
                <ul class="mk-ticks mt-5">
                    <li>VAT at {{ $vatRate }}% on sales, with a monthly return to check</li>
                    <li>Withholding tax you deducted, and tax deducted from you</li>
                    <li>Company income tax, development levy and minimum tax</li>
                    <li>Reminders of the next filing date on your dashboard</li>
                    <li>Send invoices to the NRS e-invoicing system once you have registered with them</li>
                </ul>
                <p class="mt-5"><a href="{{ route('marketing.tax-rules') }}" class="mk-link !text-[color:var(--ink)]">See the exact rates we apply</a></p>
                @if($startsOn('firs'))<p class="mt-5 text-[color:var(--ink)] font-semibold">NRS e-invoicing is included from the {{ $startsOn('firs') }} plan</p>@endif
            </div>
            <img class="mk-shot" src="{{ asset('images/marketing/app/vat.webp') }}" width="790" height="350" loading="lazy" alt="VAT return with output VAT, input VAT and net payable">
        </article>
        <article id="payroll" class="mk-copy mk-copy-canary">
            <div>
                <h2 class="!text-3xl">Payroll</h2>
                <p class="mt-3">Pay your team the right amount, and know what to send to the state, the pension administrator and NHF.</p>
                <ul class="mk-ticks mt-5">
                    <li>PAYE from the 2026 income tax bands</li>
                    <li>Pension at 8% from staff and 10% from you</li>
                    <li>NHF, bonuses, overtime and loan deductions</li>
                    <li>A payslip for each person, which staff can open themselves</li>
                    <li>Payroll is posted to your books when you approve it</li>
                </ul>
                @if($startsOn('payroll'))<p class="mt-5 text-[color:var(--ink)] font-semibold">Included from the {{ $startsOn('payroll') }} plan</p>@endif
            </div>
            <img class="mk-shot" src="{{ asset('images/marketing/app/payroll.webp') }}" width="1165" height="500" loading="lazy" alt="December payroll with PAYE, pension, NHF and net pay for three staff">
        </article>
        <article id="reports" class="mk-copy mk-copy-canary">
            <div>
                <h2 class="!text-3xl">Reports</h2>
                <p class="mt-3">The statements your bank, your accountant and the tax office ask for.</p>
                <ul class="mk-ticks mt-5">
                    <li>Profit and loss, on a sales or cash basis</li>
                    <li>Balance sheet and trial balance</li>
                    <li>General ledger with every entry</li>
                    <li>VAT, company income tax and tax summary reports</li>
                    <li>Download as PDF or Excel</li>
                </ul>
            </div>
            <img class="mk-shot" src="{{ asset('images/marketing/app/profit-loss.webp') }}" width="1175" height="555" loading="lazy" alt="Profit and loss statement for the year">
        </article>
        <article id="inventory" class="mk-copy mk-copy-white">
            <div>
                <h2 class="!text-3xl">Stock</h2>
                <p class="mt-3">Know what you have, what it is worth and what to reorder.</p>
                <ul class="mk-ticks mt-5">
                    <li>Low stock warnings and restock requests</li>
                    <li>Supplier bills and sales orders</li>
                    <li>Move stock between shops and warehouses</li>
                    <li>Recipes and production orders if you make what you sell</li>
                </ul>
                @if($startsOn('inventory'))<p class="mt-5 text-[color:var(--ink)] font-semibold">Included from the {{ $startsOn('inventory') }} plan</p>@endif
            </div>
            <img class="mk-shot" src="{{ asset('images/marketing/app/inventory.webp') }}" width="1175" height="740" loading="lazy" alt="Stock list with quantities, cost and selling price">
        </article>
        <article id="shop" class="mk-copy mk-copy-white">
            <div>
                <h2 class="!text-3xl">Online shop</h2>
                <p class="mt-3">Publish the stock and services you already track. Orders come back into the same books.</p>
                @if($startsOn('storefront'))<p class="mt-5 text-[color:var(--ink)] font-semibold">Included from the {{ $startsOn('storefront') }} plan</p>@endif
                <p class="mt-5"><a href="{{ route('marketing.sell-online') }}" class="mk-link">How selling online works</a></p>
            </div>
            <div class="bg-white rounded-[10px]">@include('marketing.partials.shop-sample')</div>
        </article>
    </div>
</section>

<section id="roles" class="mk-sec bg-[color:var(--mist)]">
    <div class="mk-wrap">
        <h2>Everyone sees only what they should</h2>
        <div class="mt-8 overflow-x-auto">
            <table class="mk-table min-w-[36rem]">
                <thead><tr><th scope="col">What they can do</th><th scope="col" class="num">Admin</th><th scope="col" class="num">Accountant</th><th scope="col" class="num">Staff</th></tr></thead>
                <tbody>
                    @foreach([['See their own payslips', 1, 1, 1], ['Create invoices and record expenses', 1, 1, 0], ['Run payroll', 1, 1, 0], ['Open reports and tax returns', 1, 1, 0], ['Manage billing and the plan', 1, 0, 0], ['Invite and remove people', 1, 0, 0]] as [$what, $a, $b, $c])
                    <tr><th scope="row">{{ $what }}</th>@foreach([$a, $b, $c] as $yes)<td class="num">{{ $yes ? 'Yes' : 'No' }}</td>@endforeach</tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</section>

<section id="security" class="mk-sec">
    <div class="mk-wrap grid gap-10 lg:grid-cols-[1fr_2fr]">
        <h2>How your records are protected</h2>
        <ul class="mk-ticks sm:grid-cols-2 sm:gap-x-10 sm:gap-y-5">
            <li>Your connection to AccountTaxNG is encrypted</li>
            <li>Passwords are stored hashed, so nobody can read them, including us</li>
            <li>Each company&rsquo;s records are kept separate from every other company&rsquo;s</li>
            <li>An activity log shows who changed what, and when</li>
            <li>Bank and salary details are hidden in the activity log</li>
            <li>Your rights under the Nigeria Data Protection Act are set out in our <a href="{{ route('marketing.privacy') }}" class="mk-link">privacy policy</a></li>
        </ul>
    </div>
</section>

@include('marketing.partials.cta')
@endsection
