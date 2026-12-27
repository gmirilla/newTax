@extends('marketing.layouts.app')

@section('title', 'Sell online in Nigeria from your own stock | AccountTaxNG')
@section('meta_description', 'Open an online shop from the stock you already track. Take orders for products and services, agree delivery on WhatsApp, and be found in the Shop Directory.')

@section('content')
@section('head-extra')
<div class="mt-8 flex flex-wrap gap-3">
    <a href="{{ route('register') }}" class="mk-btn mk-btn-main">Start free trial</a>
    <a href="{{ route('directory.index') }}" class="mk-btn mk-btn-line">See live shops</a>
</div>
@endsection
@include('marketing.partials.page-head', ['title' => 'Your shop online, filled from your own stock', 'intro' => 'Publish what you already track. Orders arrive in the same place as your invoices, so you never copy a sale from one app to another.'])

<section class="mk-sec">
    <div class="mk-wrap">
        <h2>From shelf to order</h2>
        <ol class="mt-10 grid gap-8 md:grid-cols-2 lg:grid-cols-4 list-none">
            @foreach([
                ['Publish', 'Choose items from your stock list and add photos. You can list services too, with a price or with &ldquo;price on request&rdquo;.'],
                ['Share your link', 'Your shop has its own web address. Send it on WhatsApp or put it in your Instagram bio.'],
                ['Get the order', 'Shoppers choose pickup, or delivery to the states you cover. You get an email for each order.'],
                ['Accept it', 'Accepting creates a sales order for you to confirm. From there it becomes part of your sales records.'],
            ] as $i => [$title, $text])
            <li class="border-t-4 border-[color:var(--field)] pt-4">
                <h3>{{ $i + 1 }}. {{ $title }}</h3>
                <p class="mt-2">{!! $text !!}</p>
            </li>
            @endforeach
        </ol>
    </div>
</section>

<section class="mk-sec bg-[color:var(--mist)]">
    <div class="mk-wrap grid gap-12 lg:grid-cols-2 items-center">
        <div>
            <h2>Be found in the Shop Directory</h2>
            <p class="mk-lead mt-4">The directory is a public list of shops that use AccountTaxNG. Joining is your choice.</p>
            <ul class="mk-ticks mt-6">
                <li>Shoppers search by shop name, product, category and state</li>
                <li>You choose whether your WhatsApp, phone and pickup address appear</li>
                <li>We review each listing before it goes live</li>
                <li>You need at least {{ config('directory.min_items') }} published products or services</li>
            </ul>
            <p class="mt-8"><a href="{{ route('directory.index') }}" class="mk-btn mk-btn-line">Browse the directory</a></p>
        </div>
        <div class="bg-white rounded-[10px]">@include('marketing.partials.shop-sample')</div>
    </div>
</section>

<section class="mk-sec">
    <div class="mk-wrap grid gap-8 lg:grid-cols-[1fr_2fr]">
        <h2>Before you open</h2>
        <div>
            @include('marketing.partials.faq-list', ['faqs' => array_values(array_filter([
                $plan ? ['Which plan do I need?', "The online shop is included from the {$plan} plan."] : null,
                ['Do shoppers pay on the shop page?', 'Not yet. They place the order, and you agree payment and delivery with them directly.'],
                ['Is VAT added?', 'You decide whether your shop charges VAT, and you can change it for a single item.'],
                ['Can I sell services only?', 'Yes. You can publish services without having any stock.'],
            ]))])
        </div>
    </div>
</section>

@include('marketing.partials.cta', ['title' => 'Open your shop this week', 'text' => 'Add your items, publish them and share the link. The first 14 days are free.'])
@endsection
