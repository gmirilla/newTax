@extends('marketing.layouts.app')

@section('title', 'Report a listing | AccountTaxNG')
@section('robots', 'noindex, nofollow')

@push('head')
@if(config('turnstile.site_key'))
<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
@endif
@endpush

@section('content')
<section class="mk-sec">
    <div class="mk-wrap !max-w-2xl">
        <a href="{{ route('directory.index') }}" class="mk-link">Back to the directory</a>

        <div class="mt-6">
            <h1 class="!text-4xl">{{ $item ? 'Report this item' : 'Report this listing' }}</h1>
            <p class="mt-4">You are reporting @if($item)<strong>{{ $item['name'] }}</strong> from @endif<strong>{{ $card['name'] }}</strong> ({{ $card['city'] }}, {{ $card['state'] }}). Reports are anonymous to the shop. If several people report {{ $item ? 'an item' : 'a listing' }} it is hidden until our team reviews it.</p>

            @if(session('error'))
            <div class="mt-4 rounded-lg bg-red-50 border border-red-100 px-4 py-3 text-sm text-red-700">{{ session('error') }}</div>
            @endif

            <form method="POST" action="{{ route('directory.report.store', $id) }}" class="mt-5 space-y-4">
                @csrf
                @if($item)<input type="hidden" name="item" value="{{ $item['type'] }}:{{ $item['id'] }}">@endif
                <div class="hidden" aria-hidden="true">
                    <label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
                </div>
                <fieldset>
                    <legend class="mk-label mb-2">What is wrong?</legend>
                    @foreach(config('directory.report_reasons') as $key => $label)
                    <label class="flex items-center gap-3 py-2">
                        <input type="radio" name="reason" value="{{ $key }}" @checked(old('reason') === $key) required class="h-5 w-5">
                        {{ $label }}
                    </label>
                    @endforeach
                    @error('reason')<p class="mk-error">{{ $message }}</p>@enderror
                </fieldset>
                <div>
                    <label for="details" class="mk-label">Details <span class="font-normal">(optional)</span></label>
                    <textarea id="details" name="details" rows="3" maxlength="1000" class="mk-input">{{ old('details') }}</textarea>
                    @error('details')<p class="mk-error">{{ $message }}</p>@enderror
                </div>
                @if(config('turnstile.site_key'))
                <div class="cf-turnstile" data-sitekey="{{ config('turnstile.site_key') }}"></div>
                @endif
                <button type="submit" class="mk-btn mk-btn-main">Send report</button>
            </form>
        </div>
    </div>
</section>
@endsection
