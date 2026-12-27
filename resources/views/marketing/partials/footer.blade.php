@php
    $columns = [
        'Product' => [
            ['Features', route('marketing.features')],
            ['Pricing', route('marketing.pricing')],
            ['Sell online', route('marketing.sell-online')],
            ['For accountants', route('marketing.accountants')],
            ['Shop Directory', route('directory.index')],
        ],
        'Tax help' => [
            ['PAYE calculator', route('marketing.guide.paye')],
            ['VAT guide', route('marketing.guide.vat')],
            ['Withholding tax guide', route('marketing.guide.wht')],
            ['Tax rates we apply', route('marketing.tax-rules')],
            ['Questions and answers', route('marketing.faq')],
        ],
        'Company' => [
            ['About us', route('marketing.about')],
            ['Contact', route('marketing.contact')],
            ['Community forum', 'https://forum.accounttaxng.com'],
            ['Privacy policy', route('marketing.privacy')],
            ['Terms of service', route('marketing.terms')],
        ],
    ];
@endphp
<footer class="bg-[color:var(--field-deep)] text-[#c4dacd] on-field">
    <div class="mk-wrap py-14 grid gap-10 md:grid-cols-[1.6fr_1fr_1fr_1fr]">
        <div>
            <p class="text-white text-xl font-bold">AccountTaxNG</p>
            <p class="mt-3 max-w-xs">Accounting, payroll and tax software for Nigerian businesses. Made by Bytestream Technologies.</p>
            <p class="mt-4 flex gap-5">
                <a class="underline underline-offset-4 hover:text-white" href="https://www.facebook.com/profile.php?id=61590706463974" rel="noopener">Facebook</a>
                <a class="underline underline-offset-4 hover:text-white" href="https://www.linkedin.com/company/accounttaxng/posts/" rel="noopener">LinkedIn</a>
            </p>
        </div>
        @foreach($columns as $title => $links)
        <nav aria-label="{{ $title }}">
            <p class="text-white font-semibold">{{ $title }}</p>
            <ul class="mt-2">
                @foreach($links as [$label, $url])
                <li><a href="{{ $url }}" class="inline-block py-1.5 hover:text-white hover:underline underline-offset-4">{{ $label }}</a></li>
                @endforeach
            </ul>
        </nav>
        @endforeach
    </div>
    <div class="border-t border-[#2a5f48]">
        <p class="mk-wrap py-5 text-[.95rem]">&copy; {{ date('Y') }} Bytestream Technologies</p>
    </div>
</footer>
