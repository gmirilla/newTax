<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'AccountTaxNG: accounting and tax software for Nigerian businesses')</title>
    <meta name="description" content="@yield('meta_description', 'Cloud-based accounting and tax compliance platform built for Nigerian SMEs. Automate VAT, WHT, PAYE and manage your books with ease.')">
    <meta name="keywords" content="accounting software Nigeria, tax compliance software Nigeria, VAT automation Nigeria, SME accounting platform, Nigerian payroll software, NRS compliance">
    <meta name="robots" content="@yield('robots', 'index, follow')">
    <link rel="canonical" href="{{ url()->current() }}">
    <meta name="theme-color" content="#0A5C3A">

    {{-- Open Graph --}}
    <meta property="og:type" content="website">
    <meta property="og:title" content="@yield('title', 'AccountTaxNG: accounting and tax software for Nigerian businesses')">
    <meta property="og:description" content="@yield('meta_description', 'Cloud-based accounting and tax compliance platform built for Nigerian SMEs.')">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:site_name" content="AccountTaxNG">
    <meta property="og:locale" content="en_NG">
    <meta property="og:image" content="{{ asset('images/marketing/social.png') }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="@yield('title', 'AccountTaxNG: accounting and tax software for Nigerian businesses')">
    <meta name="twitter:description" content="@yield('meta_description', 'Cloud-based accounting and tax compliance platform built for Nigerian SMEs.')">
    <meta name="twitter:image" content="{{ asset('images/marketing/social.png') }}">

    {{-- Structured data --}}
    <script type="application/ld+json">
    {!! json_encode([
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'Organization',
                'name'  => 'AccountTaxNG',
                'url'   => url('/'),
                'logo'  => asset('images/logo/logo.png'),
                'parentOrganization' => ['@type' => 'Organization', 'name' => 'Bytestream Technologies'],
            ],
            [
                '@type' => 'SoftwareApplication',
                'name'  => 'AccountTaxNG',
                'applicationCategory' => 'BusinessApplication',
                'operatingSystem' => 'Web',
                'url'   => url('/'),
                'description' => 'Cloud accounting and tax compliance software for Nigerian SMEs: VAT, WHT, PAYE, invoicing and payroll.',
            ],
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}
    </script>
    @stack('structured_data')

    {{-- Fonts — self-hosted (see public/fonts/fonts.css); no request to Google on this page --}}
    <link rel="stylesheet" href="{{ asset('fonts/fonts.css') }}">

    {{-- Tailwind CSS: prebuilt (npm run build:public) --}}
    <link rel="stylesheet" href="{{ asset('build/public.css') }}?v={{ @filemtime(public_path('build/public.css')) }}">

    <link rel="preload" href="{{ asset('fonts/archivo.woff2') }}" as="font" type="font/woff2" crossorigin>
    <script defer src="{{ asset('js/marketing.js') }}?v={{ @filemtime(public_path('js/marketing.js')) }}"></script>

    @stack('head')
</head>
<body class="mk antialiased">
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:bg-white focus:p-3">Skip to content</a>

    @include('marketing.partials.nav')

    <main id="main">
        @yield('content')
    </main>

    @include('marketing.partials.footer')

    @stack('scripts')
</body>
</html>
