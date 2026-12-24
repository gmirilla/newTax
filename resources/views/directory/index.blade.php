@extends('marketing.layouts.app')

@section('title', ($landing ? $landing['h1'] : 'Nigerian Online Shop Directory') . ' | AccountTaxNG')
@section('meta_description', $landing ? $landing['description'] : 'Find Nigerian online shops and service providers by name, category or state. Every listing is reviewed before it appears.')
@section('robots', $filtered ? 'noindex, follow' : 'index, follow')

@section('content')
<section class="gradient-hero pt-32 pb-12 lg:pt-44 lg:pb-16 relative overflow-hidden">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 relative text-center">
        <div class="section-badge mb-6 mx-auto">Shop Directory</div>
        @if($landing)
        <h1 class="font-display text-3xl lg:text-5xl font-900 text-white leading-tight">{{ $landing['h1'] }}</h1>
        <p class="mt-5 text-lg text-slate-300 max-w-2xl mx-auto">{{ $landing['intro'] }}</p>
        <a href="{{ route('directory.index') }}" class="mt-4 inline-block text-sm text-slate-400 hover:text-white">&larr; All shops</a>
        @else
        <h1 class="font-display text-4xl lg:text-5xl font-900 text-white leading-tight">Find a Nigerian <span class="gradient-text">online shop</span></h1>
        <p class="mt-5 text-lg text-slate-300 max-w-2xl mx-auto">Shops and service providers on AccountTaxNG that chose to be listed. Each one is reviewed before it appears.</p>
        @endif
    </div>
</section>

<section class="bg-slate-50 py-10">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
        @if(session('success'))
        <div class="mb-4 rounded-xl bg-green-50 border border-green-100 px-4 py-3 text-sm text-green-800">{{ session('success') }}</div>
        @endif

        <form method="GET" action="{{ route('directory.index') }}" class="bg-white rounded-2xl border border-slate-200 p-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5 items-end">
            <div class="lg:col-span-2">
                <label for="q" class="block text-xs font-medium text-slate-500 mb-1">Search</label>
                <input id="q" type="text" name="q" value="{{ $filters['q'] }}" maxlength="80" placeholder="Shop, product or service"
                       class="w-full rounded-lg border-slate-200 text-sm">
            </div>
            <div>
                <label for="state" class="block text-xs font-medium text-slate-500 mb-1">State</label>
                <select id="state" name="state" class="w-full rounded-lg border-slate-200 text-sm">
                    <option value="">All states</option>
                    @foreach(config('nigeria_states') as $state)
                    <option value="{{ $state }}" @selected($filters['state'] === $state)>{{ $state }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="category" class="block text-xs font-medium text-slate-500 mb-1">Category</label>
                <select id="category" name="category" class="w-full rounded-lg border-slate-200 text-sm">
                    <option value="">All categories</option>
                    @foreach(config('directory.categories') as $key => $label)
                    <option value="{{ $key }}" @selected($filters['category'] === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex gap-2">
                <select name="sort" class="rounded-lg border-slate-200 text-sm" aria-label="Sort">
                    <option value="newest" @selected($filters['sort'] === 'newest')>Newest</option>
                    <option value="name" @selected($filters['sort'] === 'name')>A to Z</option>
                </select>
                <button type="submit" class="flex-1 px-4 py-2 bg-[#0A1A2F] text-white text-sm font-medium rounded-lg">Search</button>
            </div>
        </form>

        <p class="mt-6 text-sm text-slate-500">{{ $listings->total() }} {{ \Illuminate\Support\Str::plural('shop', $listings->total()) }} found</p>

        <div class="mt-4 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            @forelse($cards as $c)
            <article class="bg-white rounded-2xl border border-slate-200 overflow-hidden flex flex-col">
                @if($c['banner'])
                <img src="{{ $c['banner'] }}" alt="" loading="lazy" class="h-32 w-full object-cover">
                @endif
                <div class="p-5 flex-1 flex flex-col">
                    <h2 class="font-semibold text-slate-900 text-lg leading-snug">{{ $c['name'] }}</h2>
                    <p class="text-xs text-slate-500 mt-1">{{ $c['category'] }} &middot; {{ $c['city'] }}, {{ $c['state'] }}</p>
                    @if($c['tagline'])<p class="text-sm text-slate-600 mt-3">{{ $c['tagline'] }}</p>@endif
                    @if($c['phone'] || $c['address'])
                    <ul class="mt-3 text-xs text-slate-500 space-y-0.5">
                        @if($c['phone'])<li>Phone: {{ $c['phone'] }}</li>@endif
                        @if($c['address'])<li>Pickup: {{ $c['address'] }}</li>@endif
                    </ul>
                    @endif
                    <div class="mt-auto pt-4 flex gap-2">
                        <a href="{{ $c['url'] }}" rel="noopener" class="flex-1 text-center px-3 py-2 bg-[#0A1A2F] text-white text-sm font-medium rounded-lg">Visit shop</a>
                        @if($c['whatsapp'])
                        <a href="{{ $c['whatsapp'] }}" rel="nofollow noopener" target="_blank" class="px-3 py-2 border border-slate-200 text-sm font-medium rounded-lg text-slate-700">WhatsApp</a>
                        @endif
                    </div>
                    <a href="{{ route('directory.report', $c['id']) }}" rel="nofollow" class="mt-3 text-xs text-slate-400 hover:text-slate-600 self-end">Report this listing</a>
                </div>
            </article>
            @empty
            <p class="col-span-full text-center text-slate-500 py-12">No shops match your search yet.</p>
            @endforelse
        </div>

        <div class="mt-8">{{ $listings->links() }}</div>

        @if(!empty($stateCounts) || !empty($categoryCounts))
        <div class="mt-12 grid gap-8 md:grid-cols-2">
            @if(!empty($stateCounts))
            <nav aria-label="Browse by state">
                <h2 class="text-sm font-semibold text-slate-700 mb-3">Browse by state</h2>
                <ul class="flex flex-wrap gap-2">
                    @foreach($stateCounts as $name => $n)
                    <li><a href="{{ route('directory.state', \Illuminate\Support\Str::slug($name)) }}" class="inline-block px-3 py-1 bg-white border border-slate-200 rounded-full text-xs text-slate-700 hover:border-slate-400">{{ $name }} ({{ $n }})</a></li>
                    @endforeach
                </ul>
            </nav>
            @endif
            @if(!empty($categoryCounts))
            <nav aria-label="Browse by category">
                <h2 class="text-sm font-semibold text-slate-700 mb-3">Browse by category</h2>
                <ul class="flex flex-wrap gap-2">
                    @foreach($categoryCounts as $key => $n)
                    <li><a href="{{ route('directory.category', $key) }}" class="inline-block px-3 py-1 bg-white border border-slate-200 rounded-full text-xs text-slate-700 hover:border-slate-400">{{ config('directory.categories')[$key] }} ({{ $n }})</a></li>
                    @endforeach
                </ul>
            </nav>
            @endif
        </div>
        @endif

        <p class="mt-10 text-xs text-slate-400 text-center">Listings are provided by the shop owners. AccountTaxNG does not sell, deliver or guarantee their goods or services. Run your own shop? Turn on the directory in your Storefront Settings.</p>
    </div>
</section>
@endsection
