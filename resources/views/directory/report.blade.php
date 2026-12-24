@extends('marketing.layouts.app')

@section('title', 'Report a listing | AccountTaxNG')
@section('robots', 'noindex, nofollow')

@push('head')
@if(config('turnstile.site_key'))
<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
@endif
@endpush

@section('content')
<section class="pt-32 pb-16 bg-slate-50">
    <div class="max-w-xl mx-auto px-4">
        <a href="{{ route('directory.index') }}" class="text-sm text-slate-500 hover:text-slate-700">&larr; Back to the directory</a>

        <div class="mt-4 bg-white rounded-2xl border border-slate-200 p-6">
            <h1 class="font-display text-2xl font-800 text-[#0A1A2F]">Report this listing</h1>
            <p class="mt-2 text-sm text-slate-500">You are reporting <strong>{{ $card['name'] }}</strong> ({{ $card['city'] }}, {{ $card['state'] }}). Reports are anonymous to the shop. If several people report a listing it is hidden until our team reviews it.</p>

            @if(session('error'))
            <div class="mt-4 rounded-lg bg-red-50 border border-red-100 px-4 py-3 text-sm text-red-700">{{ session('error') }}</div>
            @endif

            <form method="POST" action="{{ route('directory.report.store', $id) }}" class="mt-5 space-y-4">
                @csrf
                <div class="hidden" aria-hidden="true">
                    <label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
                </div>
                <fieldset>
                    <legend class="text-sm font-medium text-slate-700 mb-2">What is wrong?</legend>
                    @foreach(config('directory.report_reasons') as $key => $label)
                    <label class="flex items-center gap-2 text-sm text-slate-700 py-1">
                        <input type="radio" name="reason" value="{{ $key }}" @checked(old('reason') === $key) required class="h-4 w-4 text-[#0A1A2F]">
                        {{ $label }}
                    </label>
                    @endforeach
                    @error('reason')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </fieldset>
                <div>
                    <label for="details" class="block text-sm font-medium text-slate-700">Details <span class="font-normal text-slate-400">(optional)</span></label>
                    <textarea id="details" name="details" rows="3" maxlength="1000" class="mt-1 block w-full rounded-lg border-slate-200 text-sm">{{ old('details') }}</textarea>
                    @error('details')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                @if(config('turnstile.site_key'))
                <div class="cf-turnstile" data-sitekey="{{ config('turnstile.site_key') }}"></div>
                @endif
                <button type="submit" class="px-5 py-2.5 bg-[#0A1A2F] text-white text-sm font-medium rounded-lg">Send report</button>
            </form>
        </div>
    </div>
</section>
@endsection
