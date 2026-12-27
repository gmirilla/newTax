@extends('marketing.layouts.app')

@section('title', 'Contact us | AccountTaxNG')
@section('meta_description', 'Ask a question, book a demo or get help with your AccountTaxNG account. We reply within one business day.')

@push('head')
@if(config('turnstile.site_key'))
<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
@endif
@endpush

@section('content')
@include('marketing.partials.page-head', ['title' => 'Talk to us', 'intro' => 'Ask a question, book a demo or get help with your account. We reply within one business day.'])

<section class="mk-sec">
    <div class="mk-wrap grid gap-14 lg:grid-cols-[3fr_2fr]">
        <div id="contact">
            @if(session('success'))
            <div role="status" class="mb-8 p-5 rounded-md bg-[color:var(--mist)] border-l-4 border-[color:var(--field)] text-[color:var(--ink)] font-semibold">{{ session('success') }}</div>
            @endif
            @if(session('error'))
            <div role="alert" class="mb-8 p-5 rounded-md bg-red-50 border-l-4 border-red-700 text-red-900 font-semibold">{{ session('error') }}</div>
            @endif

            <form method="POST" action="{{ route('marketing.contact.submit') }}" class="grid gap-6 sm:grid-cols-2">
                @csrf
                <div class="hidden" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
                @foreach([
                    ['name', 'Your name', 'text', 'name', true, 255],
                    ['email', 'Email', 'email', 'email', true, 255],
                    ['phone', 'Phone (optional)', 'tel', 'tel', false, 20],
                    ['company', 'Business name (optional)', 'text', 'organization', false, 255],
                ] as [$field, $label, $type, $auto, $required, $max])
                <div>
                    <label class="mk-label" for="{{ $field }}">{{ $label }}</label>
                    <input class="mk-input" id="{{ $field }}" type="{{ $type }}" name="{{ $field }}" value="{{ old($field) }}" autocomplete="{{ $auto }}" maxlength="{{ $max }}" @required($required) @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror>
                    @error($field)<p class="mk-error" id="{{ $field }}-error">{{ $message }}</p>@enderror
                </div>
                @endforeach
                <div class="sm:col-span-2">
                    <label class="mk-label" for="subject">What is it about?</label>
                    <select class="mk-input" id="subject" name="subject" required>
                        <option value="">Choose a topic</option>
                        @foreach(\App\Mail\ContactMessage::TOPICS as $key => $label)
                        <option value="{{ $key }}" @selected(old('subject') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('subject')<p class="mk-error">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <label class="mk-label" for="message">Your message</label>
                    <textarea class="mk-input" id="message" name="message" rows="6" maxlength="3000" required>{{ old('message') }}</textarea>
                    @error('message')<p class="mk-error">{{ $message }}</p>@enderror
                </div>
                @if(config('turnstile.site_key'))
                <div class="sm:col-span-2 cf-turnstile" data-sitekey="{{ config('turnstile.site_key') }}"></div>
                @endif
                <div class="sm:col-span-2">
                    <button type="submit" class="mk-btn mk-btn-main">Send message</button>
                    <p class="mt-4">We use your details only to reply. See our <a href="{{ route('marketing.privacy') }}" class="mk-link">privacy policy</a>.</p>
                </div>
            </form>
        </div>

        <aside class="grid gap-8 content-start">
            <div>
                <h2 class="!text-2xl">Other ways to reach us</h2>
                <p class="mt-3">Email<br><a class="mk-link" href="mailto:{{ config('marketing.contact_email') }}">{{ config('marketing.contact_email') }}</a></p>
                @if(config('marketing.phone'))
                <p class="mt-3">Phone<br><a class="mk-link" href="tel:{{ preg_replace('/[^+0-9]/', '', config('marketing.phone')) }}">{{ config('marketing.phone') }}</a></p>
                @endif
                <p class="mt-3">Other users<br><a class="mk-link" href="https://forum.accounttaxng.com">Community forum</a></p>
            </div>
            <div>
                <h2 class="!text-2xl">Already have an account?</h2>
                <p class="mt-3">The Help Center inside the app has step-by-step guides. <a class="mk-link" href="{{ route('help.index') }}">Open the Help Center</a></p>
            </div>
        </aside>
    </div>
</section>
@endsection
