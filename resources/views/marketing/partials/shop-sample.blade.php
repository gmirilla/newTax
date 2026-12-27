{{-- Sample listings, clearly marked as such. --}}
<div class="border-2 border-[color:var(--ink)] rounded-[10px] overflow-hidden">
    <p class="px-5 py-3.5 border-b border-[color:var(--line)] bg-[color:var(--mist)]"><span class="text-[color:var(--ink)] font-semibold">Shops in Lagos</span></p>
    <ul>
        @foreach([['Bola Bakery', 'Bread, cakes and small chops', 'Ikeja'], ['Third Mainland Gadgets', 'Phones, chargers and repairs', 'Yaba'], ['Aso Ebi Corner', 'Lace, ankara and tailoring', 'Surulere']] as [$name, $what, $where])
        <li class="flex items-center justify-between gap-4 px-5 py-4 border-b border-[color:var(--line)]">
            <div><p class="text-[color:var(--ink)] font-semibold">{{ $name }}</p><p>{{ $what }}</p></div>
            <p class="shrink-0">{{ $where }}</p>
        </li>
        @endforeach
    </ul>
    <p class="px-5 py-3.5">Example shops, to show how listings look.</p>
</div>
