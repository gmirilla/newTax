{{-- Loaded into the saved page. Needs $cards and $gone. --}}
@if($cards->isEmpty() && ! $gone)
<div class="dir-empty">
    <h2>Nothing saved yet</h2>
    <p>Choose Save on any shop to keep it here.</p>
    <a href="{{ route('directory.index') }}" class="mk-btn mk-btn-main">Browse the directory</a>
</div>
@else
@if($gone)
<p class="mb-5">{{ $gone }} saved {{ $gone === 1 ? 'shop is' : 'shops are' }} not listed at the moment.</p>
@endif
<div class="dir-shops">
    @foreach($cards as $c) @include('directory._shop') @endforeach
</div>
@endif
