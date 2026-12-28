{{-- One product or service. Needs $i from DirectoryService::itemCards(). --}}
<article class="dir-item" data-shop="{{ $i['shop_id'] }}">
    <a data-hit="visits" href="{{ $i['url'] }}" class="dir-item-link">
        @if($i['photo'])
        <img src="{{ $i['photo'] }}" alt="" width="480" height="480" loading="lazy" class="dir-photo">
        @else
        <span class="dir-photo dir-nophoto" aria-hidden="true">{{ $i['type'] === 'service' ? 'Service' : 'No photo yet' }}</span>
        @endif
        <span class="dir-item-name">{{ $i['name'] }}</span>
        <span class="dir-price">{{ $i['price'] ?? 'Contact for price' }}@if($i['vat']) <small>+ VAT</small>@endif</span>
    </a>
    <p class="dir-item-shop"><a data-hit="visits" href="{{ $i['shop_url'] }}">{{ $i['shop'] }}</a><br>{{ $i['place'] }}</p>
    <a href="{{ route('directory.report', ['storefront' => $i['shop_id'], 'item' => $i['type'] . ':' . $i['id']]) }}" rel="nofollow" class="dir-report" aria-label="Report {{ $i['name'] }}">Report</a>
</article>
