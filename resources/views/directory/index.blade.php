@extends('marketing.layouts.app')

@section('title', ($landing ? $landing['h1'] : 'Nigerian Online Shop Directory') . ' | AccountTaxNG')
@section('meta_description', $landing ? $landing['description'] : 'Search Nigerian online shops and service providers by product, name, category or state. Every shop is reviewed before it appears.')
@section('robots', $filtered ? 'noindex, follow' : 'index, follow')

@php
    $states = config('nigeria_states');
    $categories = config('directory.categories');
    $chips = $showing->chips();
    $plural = fn ($n, $word) => number_format($n) . ' ' . \Illuminate\Support\Str::plural($word, $n);
@endphp

@if($landing)
@section('breadcrumb')
<a href="{{ route('directory.index') }}" class="mk-link">All shops</a>
@if(count($landing['where']) === 2)
<span aria-hidden="true">/</span> <a href="{{ $showing->page(['category' => null]) }}" class="mk-link">{{ $filters['state'] }}</a>
<span aria-hidden="true">/</span> <a href="{{ $showing->page(['state' => null]) }}" class="mk-link">{{ $categories[$filters['category']] }}</a>
@endif
@endsection
@endif

@section('head-extra')
<form method="GET" action="{{ route('directory.index') }}" class="dir-search" role="search" data-tidy-form>
    @if($view === 'items')<input type="hidden" name="view" value="items">@endif
    <div class="dir-search-bar">
        <div>
            <label for="q">What are you looking for?</label>
            <input id="q" type="search" name="q" value="{{ $filters['q'] }}" maxlength="80" placeholder="Cakes, phone repair, a shop name" class="mk-input">
        </div>
        <div>
            <label for="state">Where?</label>
            <select id="state" name="state" class="mk-input">
                <option value="">All of Nigeria</option>
                @foreach($states as $state)
                <option value="{{ $state }}" @selected($filters['state'] === $state)>{{ $state }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="mk-btn mk-btn-main">Search</button>
    </div>

    {{-- Works without JavaScript. On phones the open panel is a sheet at the bottom of the screen. --}}
    <details class="dir-filters" data-sheet>
        <summary>Filter and sort @if($showing->panelCount())({{ $showing->panelCount() }} on)@endif</summary>
        <div class="dir-panel">
            <div>
                <label for="category" class="mk-label">Category</label>
                <select id="category" name="category" class="mk-input">
                    <option value="">All categories</option>
                    @foreach($categories as $key => $label)
                    @if(isset($categoryCounts[$key]) || $filters['category'] === $key)
                    <option value="{{ $key }}" @selected($filters['category'] === $key)>{{ $label }}</option>
                    @endif
                    @endforeach
                </select>
            </div>
            <div>
                <label for="delivers" class="mk-label">Delivers to</label>
                <select id="delivers" name="delivers" class="mk-input">
                    <option value="">Any state</option>
                    @foreach($states as $state)
                    <option value="{{ $state }}" @selected($filters['delivers'] === $state)>{{ $state }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="type" class="mk-label">Selling</label>
                <select id="type" name="type" class="mk-input">
                    <option value="">Products and services</option>
                    <option value="product" @selected($filters['type'] === 'product')>Products</option>
                    <option value="service" @selected($filters['type'] === 'service')>Services</option>
                </select>
            </div>
            <div>
                <label for="sort" class="mk-label">Sort by</label>
                <select id="sort" name="sort" class="mk-input">
                    <option value="">Best match</option>
                    <option value="newest" @selected($sort === 'newest')>Newest</option>
                    @if($view === 'items')
                    <option value="price" @selected($sort === 'price')>Lowest price</option>
                    @else
                    <option value="name" @selected($sort === 'name')>Shop name, A to Z</option>
                    @endif
                </select>
            </div>
            <label class="dir-check"><input type="checkbox" name="pickup" value="1" @checked($filters['pickup'])> Pickup available</label>
            <button type="submit" class="mk-btn mk-btn-main">Show results</button>
        </div>
    </details>
</form>
@endsection

@section('content')
<div class="dir-page {{ $showing->any() && ! $landing ? 'is-searching' : '' }}">
@include('marketing.partials.page-head', $landing
    ? ['title' => $landing['h1'], 'intro' => $landing['intro']]
    : ['title' => 'Find it from a Nigerian shop', 'intro' => 'Search shops and service providers that chose to be listed. Our team reviews every shop before it appears.'])

<section class="pt-8 pb-14 lg:pb-20">
    <div class="mk-wrap">
        @if(session('success'))
        <div class="mb-6 p-5 rounded-md bg-[color:var(--mist)] border-l-4 border-[color:var(--field)] text-[color:var(--ink)] font-semibold" role="status">{{ session('success') }}</div>
        @endif

        @if($categoryCounts)
        <nav class="dir-cats" aria-label="Categories">
            @foreach($categories as $key => $label)
            @continue(! isset($categoryCounts[$key]))
            <a href="{{ $showing->page(['category' => $key]) }}"
               @if($filters['category'] === $key) aria-current="true" @endif>{{ $label }} <span>{{ $categoryCounts[$key] }}</span></a>
            @endforeach
        </nav>
        @endif

        <div class="dir-bar" id="results">
            <nav class="dir-tabs" aria-label="Result type">
                <a href="{{ $showing->url(['view' => 'shops']) }}#results" @if($view === 'shops') aria-current="page" @endif>{{ $plural($total['shops'], 'shop') }}</a>
                <a href="{{ $showing->url(['view' => 'items']) }}#results" @if($view === 'items') aria-current="page" @endif>{{ $plural($total['items'], 'item') }}</a>
            </nav>
            <a href="{{ route('directory.saved') }}" rel="nofollow" class="dir-saved-link" data-saved-link hidden>Saved shops (<span data-saved-count>0</span>)</a>
            @if($chips)
            <ul class="dir-chips" aria-label="Your filters">
                @foreach($chips as $chip)
                <li><a href="{{ $chip['url'] }}" rel="nofollow" aria-label="Remove {{ $chip['label'] }}">{{ $chip['label'] }} <span aria-hidden="true">&times;</span></a></li>
                @endforeach
                @if(count($chips) > 1)<li><a href="{{ route('directory.index', $view === 'items' ? ['view' => 'items'] : []) }}" class="dir-clear">Clear all</a></li>@endif
            </ul>
            @endif
        </div>

        @if($listings->isEmpty())
        <div class="dir-empty">
            @if($liveShops === 0)
            <h2>The first shops are on their way</h2>
            <p>No shop is listed yet. If you run one, yours could be the first.</p>
            <a href="{{ route('marketing.sell-online') }}" class="mk-btn mk-btn-main">See how to get listed</a>
            @elseif($view === 'items' && $total['shops'] > 0)
            <h2>No single item matches</h2>
            <p>{{ $plural($total['shops'], 'shop') }} may still have what you want.</p>
            <a href="{{ $showing->url(['view' => 'shops']) }}#results" class="mk-btn mk-btn-main">Show {{ $total['shops'] === 1 ? 'the shop' : 'the shops' }}</a>
            @else
            <h2>Nothing matches all of that</h2>
            @if($suggestions)
            <p>Removing one choice finds something:</p>
            <ul>
                @foreach($suggestions as $s)
                <li><a href="{{ $s['url'] }}" rel="nofollow" class="mk-link">Remove {{ $s['label'] }}</a> ({{ $plural($s['count'], 'shop') }})</li>
                @endforeach
            </ul>
            @else
            <p>Try a shorter or more general word, or <a href="{{ route('directory.index') }}" class="mk-link">see every shop</a>.</p>
            @endif
            @endif
        </div>
        @elseif($view === 'items')
        <div class="dir-items">
            @foreach($itemCards as $i) @include('directory._item') @endforeach
        </div>
        @else
        <div class="dir-shops">
            @foreach($sponsored as $c) @include('directory._shop', ['paid' => true]) @endforeach
            @foreach($cards as $c) @include('directory._shop') @endforeach
        </div>
        @endif

        <div class="mt-8">{{ $listings->links() }}</div>

        @if($view === 'shops' && $itemCards->isNotEmpty())
        <div class="mt-14">
            <h2 class="!text-2xl">On sale in these shops</h2>
            <div class="dir-items mt-5">
                @foreach($itemCards as $i) @include('directory._item') @endforeach
            </div>
            <p class="mt-6"><a href="{{ route('directory.index', ['view' => 'items']) }}" class="mk-link">See every product and service</a></p>
        </div>
        @endif

        @if($stateCounts)
        <nav aria-label="Browse by state" class="mt-14">
            <h2 class="!text-2xl mb-3">{{ $landing && $filters['category'] ? $categories[$filters['category']] . ' by state' : 'Browse by state' }}</h2>
            <ul class="flex flex-wrap gap-x-6">
                @foreach($stateCounts as $name => $n)
                <li><a href="{{ $landing && $filters['category'] ? $showing->page(['state' => $name]) : route('directory.state', \Illuminate\Support\Str::slug($name)) }}" class="mk-link inline-block py-2">{{ $name }} ({{ $n }})</a></li>
                @endforeach
            </ul>
        </nav>
        @endif

        <p class="mt-12 max-w-3xl">Shop owners write their own listings and set their own prices. AccountTaxNG does not sell, deliver or guarantee their goods or services. Shops marked Sponsored paid to appear first. Run your own shop? <a href="{{ route('marketing.sell-online') }}" class="mk-link">See how to get listed</a>.</p>
    </div>
</section>
</div>
@endsection
