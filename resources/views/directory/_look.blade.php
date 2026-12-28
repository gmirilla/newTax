{{-- One shop at a glance. Needs $s from DirectoryService::look(). $page: standing alone, not in the panel. --}}
@php $page ??= false; $tag = $page ? 'h1' : 'h2'; $sub = $page ? 'h2' : 'h3'; @endphp
<article class="dir-look" data-shop="{{ $s['id'] }}" style="border-color: {{ $s['colour'] }}">
    <header class="flex items-start gap-4">
        @if($s['logo'])<img src="{{ $s['logo'] }}" alt="" class="dir-logo">@endif
        <div class="min-w-0">
            <{{ $tag }} id="look-title" class="!text-3xl">{{ $s['name'] }}</{{ $tag }}>
            <p class="mt-1">{{ $s['category'] }} in {{ $s['city'] }}, {{ $s['state'] }}</p>
        </div>
    </header>

    <ul class="dir-trust">
        <li>Listing checked by our team</li>
        @if($s['since'])<li>Listed since {{ $s['since'] }}</li>@endif
        @if($s['rating'])<li>{{ $s['rating'] }}</li>@endif
        @if($s['orders'])<li>{{ $s['orders'] }}</li>@endif
    </ul>

    <div class="flex flex-wrap gap-2 mt-5">
        <a data-hit="visits" href="{{ $s['url'] }}" class="mk-btn mk-btn-main">Visit shop</a>
        @if($s['whatsapp'])<a data-hit="whatsapp" href="{{ $s['whatsapp'] }}" rel="nofollow noopener" target="_blank" class="mk-btn mk-btn-line">Chat on WhatsApp</a>@endif
    </div>

    @if($s['description'])<p class="dir-about">{{ $s['description'] }}</p>@endif

    @if($s['items'])
    <section>
        <{{ $sub }}>On sale</{{ $sub }}>
        <ul class="dir-mini">
            @foreach($s['items'] as $i)
            <li><a data-hit="visits" href="{{ $i['url'] }}">
                @if($i['photo'])<img src="{{ $i['photo'] }}" alt="" loading="lazy">@else<span class="dir-mini-none" aria-hidden="true"></span>@endif
                <span class="min-w-0"><span class="dir-mini-name">{{ $i['name'] }}</span> <strong>{{ $i['price'] ?? 'Contact for price' }}</strong>@if($i['vat']) <small>+ VAT</small>@endif</span>
            </a></li>
            @endforeach
        </ul>
        @if($s['item_count'] > count($s['items']))
        <p class="mt-3"><a data-hit="visits" href="{{ $s['url'] }}" class="mk-link">See all {{ number_format($s['item_count']) }} in the shop</a></p>
        @endif
    </section>
    @endif

    @if($s['reviews'])
    <section>
        <{{ $sub }}>What customers say</{{ $sub }}>
        @foreach($s['reviews'] as $r) @include('directory._review') @endforeach
        @if($s['review_count'] > count($s['reviews']))
        <p class="mt-3"><a href="{{ route('directory.reviews', $s['id']) }}" rel="nofollow" class="mk-link">Read all {{ number_format($s['review_count']) }} reviews</a></p>
        @endif
    </section>
    @endif

    @if($s['delivers_to'] || $s['pickup'])
    <section>
        <{{ $sub }}>Getting it to you</{{ $sub }}>
        @if($s['nationwide'])<p>Delivers to every state.</p>
        @elseif($s['delivers_to'])<p>Delivers to {{ collect($s['delivers_to'])->join(', ', ' and ') }}.</p>@endif
        @if($s['address'])<p>Pickup at {{ $s['address'] }}.</p>
        @elseif($s['pickup'])<p>Pickup available in {{ $s['city'] }}.</p>@endif
    </section>
    @endif

    @if($s['phone'])<p class="mt-5">Phone: <a href="tel:{{ preg_replace('/[^\d+]/', '', $s['phone']) }}" class="mk-link">{{ $s['phone'] }}</a></p>@endif

    <footer class="dir-acts">
        @include('directory._save', ['id' => $s['id'], 'name' => $s['name']])
        <a href="{{ $s['share'] }}" rel="nofollow noopener" target="_blank">Share on WhatsApp</a>
        <a href="{{ route('directory.report', $s['id']) }}" rel="nofollow" class="ml-auto" aria-label="Report {{ $s['name'] }}">Report</a>
    </footer>
</article>
