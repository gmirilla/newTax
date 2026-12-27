{{-- $bands: PayeService::TAX_BANDS --}}
<div class="overflow-x-auto">
    <table class="mk-table">
        <thead><tr><th scope="col">Taxable income in a year</th><th scope="col" class="num">Rate</th></tr></thead>
        <tbody>
            @php $from = 0; @endphp
            @foreach($bands as $b)
            @php $to = $b['limit'] >= PHP_INT_MAX ? null : $from + $b['limit']; @endphp
            <tr>
                <th scope="row">{{ $to === null ? 'Above ₦' . number_format($from) : ($from === 0 ? 'First ₦' . number_format($to) : '₦' . number_format($from) . ' to ₦' . number_format($to)) }}</th>
                <td class="num">{{ $b['rate'] }}%</td>
            </tr>
            @php $from = $to; @endphp
            @endforeach
        </tbody>
    </table>
</div>
