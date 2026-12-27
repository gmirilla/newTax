<section class="mk-field on-field">
    <div class="mk-wrap py-16 lg:py-20 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-8">
        <div>
            <h2>{{ $title ?? 'Send your first invoice today' }}</h2>
            <p class="mk-lead mt-3">{{ $text ?? 'Try everything for 14 days without a card. After that, stay on the free plan or choose a paid one.' }}</p>
        </div>
        <div class="flex flex-wrap gap-3 shrink-0">
            <a href="{{ route('register') }}" class="mk-btn mk-btn-main">Start free trial</a>
            <a href="{{ route('marketing.contact') }}" class="mk-btn mk-btn-line">Talk to us</a>
        </div>
    </div>
</section>
