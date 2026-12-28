{{-- One published review. Needs $r from DirectoryReviews::card(). --}}
<div class="dir-review">
    <p><strong>{{ $r['rating'] }} out of 5</strong> from {{ $r['author'] }}, {{ $r['date'] }}</p>
    @if($r['body'])<p class="dir-review-body">{{ $r['body'] }}</p>@endif
    @if($r['reply'])<div class="dir-reply"><p><strong>{{ $r['shop'] }} replied</strong></p><p class="dir-review-body">{{ $r['reply'] }}</p></div>@endif
</div>
