{{-- Opening section of every inner page. Needs $title; $intro is optional. Extra content goes in $slot-style @section('head-extra'). --}}
<section class="mk-field mk-perf on-field">
    <div class="mk-wrap py-14 lg:py-20">
        @hasSection('breadcrumb')<nav class="mb-5" aria-label="Breadcrumb">@yield('breadcrumb')</nav>@endif
        <h1 class="max-w-4xl">{{ $title }}</h1>
        @isset($intro)<p class="mk-lead mt-5">{{ $intro }}</p>@endisset
        @yield('head-extra')
    </div>
</section>
