@extends('marketing.layouts.app')

@section('title', $s['name'] . ' | AccountTaxNG Shop Directory')
@section('meta_description', $s['tagline'] ?: $s['category'] . ' in ' . $s['city'] . ', ' . $s['state'])
@section('robots', 'noindex, follow')

@section('content')
<section class="mk-sec">
    <div class="mk-wrap !max-w-3xl">
        <a href="{{ route('directory.index') }}" class="mk-link">Back to the directory</a>
        <div class="mt-6">@include('directory._look', ['page' => true])</div>
    </div>
</section>
@endsection
