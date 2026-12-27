@extends('marketing.layouts.app')

@section('title', ($landing ? $landing['h1'] : 'Nigerian Online Shop Directory') . ' | AccountTaxNG')
@section('meta_description', $landing ? $landing['description'] : 'Find Nigerian online shops and service providers by name, category or state. Every listing is reviewed before it appears.')
@section('robots', $filtered ? 'noindex, follow' : 'index, follow')

@section('content')
@if($landing)
@section('breadcrumb')
<a href="{{ route('directory.index') }}" class="mk-link">All shops</a>
@endsection
@endif
@include('marketing.partials.page-head', $landing
    ? ['title' => $landing['h1'], 'intro' => $landing['intro']]
    : ['title' => 'Find a Nigerian online shop', 'intro' => 'Shops and service providers on AccountTaxNG that chose to be listed. Each one is reviewed before it appears.'])

<section class="py-12 lg:py-16">
    <div class="mk-wrap">
        @if(session('success'))
        <div class="mb-6 p-5 rounded-md bg-[color:var(--mist)] border-l-4 border-[color:var(--field)] text-[color:var(--ink)] font-semibold" role="status">{{ session('success') }}</div>
        @endif

        <form method="GET" action="{{ route('directory.index') }}" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_1.4fr] items-end">
            <div>
                <label for="q" class="mk-label">Search</label>
                <input id="q" type="text" name="q" value="{{ $filters['q'] }}" maxlength="80" placeholder="Shop, product or service"
                       class="mk-input">
            </div>
            <div>
                <label for="state" class="mk-label">State</label>
                <select id="state" name="state" class="mk-input">
                    <option value="">All states</option>
                    @foreach(config('nigeria_states') as $state)
                    <option value="{{ $state }}" @selected($filters['state'] === $state)>{{ $state }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="category" class="mk-label">Category</label>
                <select id="category" name="category" class="mk-input">
                    <option value="">All categories</option>
                    @foreach(config('directory.categories') as $key => $label)
                    <option value="{{ $key }}" @selected($filters['category'] === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex gap-2">
                <select name="sort" class="mk-input !mt-0 !w-auto" aria-label="Sort">
                    <option value="newest" @selected($filters['sort'] === 'newest')>Newest</option>
                    <option value="name" @selected($filters['sort'] === 'name')>A to Z</option>
                </select>
                <button type="submit" class="mk-btn mk-btn-main flex-1">Search</button>
            </div>
        </form>

        <p class="mt-8 text-[color:var(--ink)] font-semibold">{{ $listings->total() }} {{ \Illuminate\Support\Str::plural('shop', $listings->total()) }} found</p>

        <div class="mt-4 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            @forelse($cards as $c)
            <article class="rounded-[10px] border border-[color:var(--line)] overflow-hidden flex flex-col">
                @if($c['banner'])
                <img src="{{ $c['banner'] }}" alt="" loading="lazy" class="h-32 w-full object-cover">
                @endif
                <div class="p-5 flex-1 flex flex-col">
                    <h2 class="!text-xl">{{ $c['name'] }}</h2>
                    <p class="mt-1">{{ $c['category'] }} in {{ $c['city'] }}, {{ $c['state'] }}</p>
                    @if($c['tagline'])<p class="mt-3 text-[color:var(--ink)]">{{ $c['tagline'] }}</p>@endif
                    @if($c['phone'] || $c['address'])
                    <ul class="mt-3 space-y-0.5">
                        @if($c['phone'])<li>Phone: {{ $c['phone'] }}</li>@endif
                        @if($c['address'])<li>Pickup: {{ $c['address'] }}</li>@endif
                    </ul>
                    @endif
                    <div class="mt-auto pt-4 flex gap-2">
                        <a href="{{ $c['url'] }}" rel="noopener" class="mk-btn mk-btn-main !min-h-[2.75rem] !py-2 flex-1">Visit shop</a>
                        @if($c['whatsapp'])
                        <a href="{{ $c['whatsapp'] }}" rel="nofollow noopener" target="_blank" class="mk-btn mk-btn-line !min-h-[2.75rem] !py-2">WhatsApp</a>
                        @endif
                    </div>
                    <a href="{{ route('directory.report', $c['id']) }}" rel="nofollow" class="mt-3 text-[.95rem] underline underline-offset-4 self-start">Report this listing</a>
                </div>
            </article>
            @empty
            <p class="col-span-full py-8">No shops match your search yet. Try fewer words, or another state or category.</p>
            @endforelse
        </div>

        <div class="mt-8">{{ $listings->links() }}</div>

        @if(!empty($stateCounts) || !empty($categoryCounts))
        <div class="mt-12 grid gap-8 md:grid-cols-2">
            @if(!empty($stateCounts))
            <nav aria-label="Browse by state">
                <h2 class="!text-2xl mb-4">Browse by state</h2>
                <ul class="flex flex-wrap gap-x-6">
                    @foreach($stateCounts as $name => $n)
                    <li><a href="{{ route('directory.state', \Illuminate\Support\Str::slug($name)) }}" class="mk-link inline-block py-1.5">{{ $name }} ({{ $n }})</a></li>
                    @endforeach
                </ul>
            </nav>
            @endif
            @if(!empty($categoryCounts))
            <nav aria-label="Browse by category">
                <h2 class="!text-2xl mb-4">Browse by category</h2>
                <ul class="flex flex-wrap gap-x-6">
                    @foreach($categoryCounts as $key => $n)
                    <li><a href="{{ route('directory.category', $key) }}" class="mk-link inline-block py-1.5">{{ config('directory.categories')[$key] }} ({{ $n }})</a></li>
                    @endforeach
                </ul>
            </nav>
            @endif
        </div>
        @endif

        <p class="mt-12 max-w-3xl">Listings are provided by the shop owners. AccountTaxNG does not sell, deliver or guarantee their goods or services. Run your own shop? <a href="{{ route('marketing.sell-online') }}" class="mk-link">See how to get listed</a>.</p>
    </div>
</section>
@endsection
