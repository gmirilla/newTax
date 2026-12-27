@php
    $main = [
        ['marketing.features', 'Features'],
        ['marketing.pricing', 'Pricing'],
        ['marketing.sell-online', 'Sell online'],
        ['marketing.accountants', 'For accountants'],
        ['directory.index', 'Shop Directory'],
    ];
    $more = [
        ['marketing.guides', 'Tax guides'],
        ['marketing.guide.paye', 'PAYE calculator'],
        ['marketing.tax-rules', 'Tax rates we apply'],
        ['marketing.faq', 'Questions and answers'],
        ['marketing.about', 'About us'],
        ['marketing.contact', 'Contact'],
    ];
    $here = fn (string $route) => request()->routeIs($route) ? 'aria-current=page' : '';
@endphp
<header class="mk-nav">
    <nav class="mk-wrap flex items-center gap-2 h-[4.5rem]" aria-label="Main">
        <a href="{{ route('home') }}" class="mr-auto shrink-0">
            <img src="{{ asset('images/logo/logo-480.webp') }}" alt="AccountTaxNG home" width="480" height="157" class="h-11 w-auto">
        </a>

        <div class="hidden xl:flex items-center">
            @foreach($main as [$route, $label])
            <a href="{{ route($route) }}" class="mk-navlink" {{ $here($route) }}>{{ $label }}</a>
            @endforeach
            <details class="relative">
                <summary>Resources <span aria-hidden="true">&#9662;</span></summary>
                <div class="mk-drop">
                    @foreach($more as [$route, $label])
                    <a href="{{ route($route) }}" class="mk-navlink" {{ $here($route) }}>{{ $label }}</a>
                    @endforeach
                    <a href="https://forum.accounttaxng.com" class="mk-navlink" target="_blank" rel="noopener">Community forum</a>
                </div>
            </details>
        </div>

        <div class="hidden sm:flex items-center gap-2 xl:ml-3">
            @auth
            <a href="{{ route('dashboard') }}" class="mk-btn mk-btn-main !min-h-[2.75rem] !py-2">Go to dashboard</a>
            @else
            <a href="{{ route('login') }}" class="mk-navlink">Log in</a>
            <a href="{{ route('register') }}" class="mk-btn mk-btn-main !min-h-[2.75rem] !py-2">Start free trial</a>
            @endauth
        </div>

        <details class="xl:hidden">
            <summary class="!px-3 !py-2.5 border border-[color:var(--line)]">Menu</summary>
            <div class="mk-drop !right-4 !left-4 max-h-[calc(100dvh-6rem)] overflow-y-auto">
                @foreach(array_merge($main, $more) as [$route, $label])
                <a href="{{ route($route) }}" class="mk-navlink !py-2.5" {{ $here($route) }}>{{ $label }}</a>
                @endforeach
                <a href="https://forum.accounttaxng.com" class="mk-navlink !py-2.5" target="_blank" rel="noopener">Community forum</a>
                <div class="grid gap-2 p-2 sm:hidden">
                    @auth
                    <a href="{{ route('dashboard') }}" class="mk-btn mk-btn-main">Go to dashboard</a>
                    @else
                    <a href="{{ route('register') }}" class="mk-btn mk-btn-main">Start free trial</a>
                    <a href="{{ route('login') }}" class="mk-btn mk-btn-line">Log in</a>
                    @endauth
                </div>
            </div>
        </details>
    </nav>
</header>
