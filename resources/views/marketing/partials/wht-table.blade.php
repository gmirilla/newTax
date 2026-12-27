{{-- $wht: [label, company %, individual %], straight from the tax engine --}}
<div class="overflow-x-auto">
    <table class="mk-table">
        <thead><tr><th scope="col">Payment for</th><th scope="col" class="num">To a company</th><th scope="col" class="num">To a person</th></tr></thead>
        <tbody>
            @foreach($wht as [$label, $company, $person])
            <tr><th scope="row">{{ $label }}</th><td class="num">{{ $company }}%</td><td class="num">{{ $person }}%</td></tr>
            @endforeach
        </tbody>
    </table>
</div>
