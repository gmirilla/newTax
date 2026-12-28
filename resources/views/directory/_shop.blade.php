{{-- One shop. Needs $c from DirectoryService::cards(). --}}
@php $photos = array_values(array_filter($c['items'], fn ($i) => $i['photo'])); @endphp
<article class="dir-shop" data-shop="{{ $c['id'] }}">
    @if($photos)
    <div class="dir-strip" data-n="{{ count($photos) }}">
        @foreach($photos as $i)
        <a data-hit="visits" href="{{ $i['url'] }}"><img src="{{ $i['photo'] }}" alt="{{ $i['name'] }}, {{ $i['price'] ?? 'contact for price' }}" loading="lazy"></a>
        @endforeach
    </div>
    @elseif($c['banner'])
    <div class="dir-strip" data-n="1"><img src="{{ $c['banner'] }}" alt="" loading="lazy"></div>
    @else
    {{-- No photos: a shop sign in the shop's own colour --}}
    <div class="dir-strip dir-sign" style="border-color: {{ $c['colour'] }}" aria-hidden="true"><span>{{ $c['name'] }}</span></div>
    @endif

    <div class="dir-shop-body">
        @if($paid ?? false)<p class="dir-paid">Sponsored</p>@endif
        <div class="flex items-start gap-3">
            @if($c['logo'])<img src="{{ $c['logo'] }}" alt="" loading="lazy" class="dir-logo">@endif
            <div class="min-w-0">
                <h2 class="!text-xl"><a data-hit="visits" href="{{ $c['url'] }}">{{ $c['name'] }}</a></h2>
                <p>{{ $c['category'] }} in {{ $c['city'] }}, {{ $c['state'] }}</p>
            </div>
        </div>

        @if($c['match'])
        <p class="dir-match">Has <a data-hit="visits" href="{{ $c['match']['url'] }}">{{ $c['match']['name'] }}</a>, {{ $c['match']['price'] ?? 'contact for price' }}</p>
        @elseif($c['tagline'])
        <p class="mt-3 text-[color:var(--ink)]">{{ $c['tagline'] }}</p>
        @endif

        <ul class="mt-3 space-y-0.5">
            @if($c['from_price'])<li><strong class="text-[color:var(--ink)]">From {{ $c['from_price'] }}</strong></li>@endif
            @if($c['rating'])<li>{{ $c['rating'] }}</li>@endif
            @if($c['orders'])<li>{{ $c['orders'] }}</li>@endif
            @if($c['delivery'])<li>{{ $c['delivery'] }}</li>@endif
            @if($c['phone'])<li>Phone: {{ $c['phone'] }}</li>@endif
            @if($c['address'])<li>Pickup: {{ $c['address'] }}</li>@endif
        </ul>

        <div class="mt-auto pt-5 flex gap-2">
            <a data-hit="visits" href="{{ $c['url'] }}" class="mk-btn mk-btn-main flex-1" aria-label="Visit {{ $c['name'] }}">Visit shop</a>
            @if($c['whatsapp'])
            <a data-hit="whatsapp" href="{{ $c['whatsapp'] }}" rel="nofollow noopener" target="_blank" class="mk-btn mk-btn-line" aria-label="WhatsApp {{ $c['name'] }}">WhatsApp</a>
            @endif
        </div>
        <div class="dir-acts">
            <a href="{{ $c['look'] }}" rel="nofollow" data-look aria-label="Quick look at {{ $c['name'] }}">Quick look</a>
            @include('directory._save', ['id' => $c['id'], 'name' => $c['name']])
            <a href="{{ route('directory.report', $c['id']) }}" rel="nofollow" class="ml-auto" aria-label="Report {{ $c['name'] }}">Report</a>
        </div>
    </div>
</article>
