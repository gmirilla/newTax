{{-- Framed in shop settings and on the review page. Shows, but cannot be used: links are inert. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Listing preview</title>
    <link rel="stylesheet" href="{{ asset('fonts/fonts.css') }}">
    <link rel="stylesheet" href="{{ asset('build/public.css') }}?v={{ @filemtime(public_path('build/public.css')) }}">
</head>
<body class="mk antialiased">
    <main class="dir-preview {{ $s ? 'has-look' : '' }}" inert>
        <div class="dir-preview-card">@include('directory._shop')</div>
        @if($s)<div>@include('directory._look')</div>@endif
    </main>
</body>
</html>
