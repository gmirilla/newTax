{{-- Working invoice book. The figures below are the starting state; public/js/marketing.js keeps them in step. --}}
@php
    $qty = 60; $price = 8500; $net = $qty * $price; $vat = $net * $vatRate / 100;
    $n = fn ($v) => '₦' . number_format($v);
@endphp
<div class="mk-book" data-book data-rate="{{ $vatRate }}" role="group" aria-label="Try it: change the invoice and watch the books and VAT return update">
    <div class="mk-sheet mk-sheet-white">
        <div class="flex justify-between gap-4 pb-3 border-b-2 border-[color:var(--ink)]">
            <div><h3>Invoice 0048</h3><p>To Harmattan Foods</p></div>
            <p class="text-right">Your customer&rsquo;s copy</p>
        </div>
        <div class="grid grid-cols-[1fr_4.5rem_7.5rem] gap-3 items-end py-3">
            <p class="pb-2.5">Catering, per guest</p>
            <label>Guests<input class="mk-entry" type="number" inputmode="numeric" min="0" max="100000" value="{{ $qty }}" data-in="qty"></label>
            <label>Price (₦)<input class="mk-entry" type="number" inputmode="numeric" min="0" step="100" value="{{ $price }}" data-in="price"></label>
        </div>
        <div class="relative">
        <span class="mk-stamp" aria-hidden="true">Paid</span>
        <div class="mk-row"><span>Subtotal</span><span data-out="net">{{ $n($net) }}</span></div>
        <div class="mk-row"><span>VAT at {{ $vatRate }}%</span><span data-out="vat">{{ $n($vat) }}</span></div>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3 pt-3">
            <p class="text-xl font-bold">Total <span data-out="total">{{ $n($net + $vat) }}</span></p>
            <button type="button" class="mk-btn !bg-[color:var(--field)] text-white !min-h-[2.75rem] !py-2 !px-4" data-pay>Record payment</button>
        </div>
    </div>
    <div class="mk-sheet mk-sheet-canary">
        <h3>Your books</h3>
        <div class="mk-row mk-only-unpaid"><span>Customer owes you</span><span data-out="total">{{ $n($net + $vat) }}</span></div>
        <div class="mk-row mk-only-paid"><span>Money in the bank</span><span data-out="total">{{ $n($net + $vat) }}</span></div>
        <div class="mk-row"><span>Sales</span><span data-out="net">{{ $n($net) }}</span></div>
        <div class="mk-row mk-row-total"><span>VAT you owe</span><span data-out="vat">{{ $n($vat) }}</span></div>
    </div>
    <div class="mk-sheet mk-sheet-pink">
        <h3>VAT return, {{ $vatPeriod->format('F') }}</h3>
        <div class="mk-row"><span>VAT collected</span><span data-out="counted">₦0</span></div>
        <div class="mk-row mk-only-unpaid"><span>Waiting for payment</span><span data-out="vat">{{ $n($vat) }}</span></div>
        <div class="mk-row mk-only-paid"><span>Waiting for payment</span><span>₦0</span></div>
        <div class="mk-row mk-row-total"><span>Due to the NRS</span><span>{{ $vatDue->format('j M') }}</span></div>
    </div>
</div>
