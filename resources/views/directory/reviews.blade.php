@extends('marketing.layouts.app')

@section('title', 'Reviews of ' . $s['name'] . ' | AccountTaxNG Shop Directory')
@section('robots', 'noindex, follow')

@section('content')
<section class="mk-sec">
    <div class="mk-wrap !max-w-3xl">
        <a href="{{ $s['look'] }}" class="mk-link">Back to {{ $s['name'] }}</a>
        <h1 class="!text-4xl mt-6">Reviews of {{ $s['name'] }}</h1>
        @if($rating)<p class="mt-3 text-xl text-[color:var(--ink)] font-semibold">{{ $rating }}</p>@endif
        <p class="mt-3">Only customers with a completed online order can write one. We check each review for abuse and private details, and publish bad ones as well as good ones.</p>
        <div class="mt-8">
            @forelse($reviews as $r) @include('directory._review')
            @empty<p>No reviews yet.</p>@endforelse
        </div>
        <div class="mt-8">{{ $page->links() }}</div>
    </div>
</section>
@endsection
