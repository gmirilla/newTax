@extends('marketing.layouts.app')

@section('title', 'Saved shops | AccountTaxNG')
@section('robots', 'noindex, follow')

@section('content')
<section class="mk-sec">
    <div class="mk-wrap">
        <a href="{{ route('directory.index') }}" class="mk-link">Back to the directory</a>
        <h1 class="!text-4xl mt-6">Saved shops</h1>
        <p class="mt-3 max-w-2xl">Your list is kept on this device only. Clearing your browser data removes it.</p>
        <div class="mt-8" data-saved-list aria-live="polite">
            <noscript><p>Saving shops needs JavaScript, which is off in this browser. You can still bookmark a shop's page.</p></noscript>
        </div>
    </div>
</section>
@endsection
