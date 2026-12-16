@extends('layouts.app')
@section('page-title', 'Gateway Payouts')

@section('content')
@php
    $ready = $payments->whereNotNull('fee');
    $holding = $payments->sum(fn ($p) => (float) $p->amount - (float) $p->fee);
    $netById = $ready->mapWithKeys(fn ($p) => [$p->id => (int) round(((float) $p->amount - (float) $p->fee) * 100)]);
@endphp
<div class="max-w-4xl space-y-5">

    <div>
        <h1 class="text-lg font-semibold text-gray-900">Gateway Payouts</h1>
        <p class="text-xs text-gray-500 mt-0.5">
            Your payment gateway collects from customers, keeps its fee and sends the rest to your bank.
            When a transfer arrives, record it here so your books match your bank statement.
        </p>
    </div>

    <div class="rounded-md bg-blue-50 border border-blue-200 px-4 py-3 text-sm text-blue-800">
        Still to reach your bank: <strong>&#8358;{{ number_format($holding, 2) }}</strong>
    </div>

    @if($errors->any())
        <div class="rounded-md bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-700">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('payouts.store') }}" class="bg-white rounded-lg shadow p-5 space-y-4"
          x-data="{ selected: @js(array_map('strval', (array) old('payments', []))), net: @js((object) $netById->all()),
                    total() { return (this.selected.reduce((sum, id) => sum + (this.net[id] || 0), 0) / 100).toLocaleString('en-NG', { minimumFractionDigits: 2 }) } }">
        @csrf
        <h2 class="text-sm font-semibold text-gray-900">Record a payout</h2>

        @if($payments->isEmpty())
            <p class="text-sm text-gray-500">No online payments are waiting to be paid out.</p>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="text-xs text-gray-500 text-left">
                    <tr><th class="py-2"></th><th>Paid</th><th>Invoice</th><th class="text-right">Amount</th><th class="text-right">Fee</th><th class="text-right">Net</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($payments as $payment)
                    <tr>
                        <td class="py-2">
                            <input type="checkbox" name="payments[]" value="{{ $payment->id }}" x-model="selected"
                                   @disabled($readOnly || $payment->fee === null)
                                   class="rounded border-gray-300 text-green-600 focus:ring-green-500">
                        </td>
                        <td class="text-gray-500">{{ $payment->paid_at?->format('d M Y') }}</td>
                        <td><a href="{{ route('invoices.show', $payment->invoice_id) }}" class="text-green-700 hover:underline">{{ $payment->invoice?->invoice_number }}</a></td>
                        <td class="text-right">&#8358;{{ number_format($payment->amount, 2) }}</td>
                        <td class="text-right">{!! $payment->fee === null ? '<span class="text-xs text-amber-600">Not known yet</span>' : '&#8358;' . number_format($payment->fee, 2) !!}</td>
                        <td class="text-right">{!! $payment->fee === null ? '—' : '&#8358;' . number_format((float) $payment->amount - (float) $payment->fee, 2) !!}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @unless($readOnly)
        <p class="text-sm text-gray-700">Ticked, after fees: <strong>&#8358;<span x-text="total()">0.00</span></strong></p>
        <div class="grid gap-4 sm:grid-cols-3">
            <label class="block text-sm font-medium text-gray-700">Bank account
                <select name="bank_account_id" required class="mt-1 block w-full rounded-md border-gray-300 text-sm focus:ring-green-500 focus:border-green-500">
                    @foreach($bankAccounts as $account)
                        <option value="{{ $account->id }}" @selected(old('bank_account_id') == $account->id)>{{ $account->code }} {{ $account->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="block text-sm font-medium text-gray-700">Date received
                <input type="date" name="payout_date" required max="{{ now()->toDateString() }}" value="{{ old('payout_date', now()->toDateString()) }}"
                       class="mt-1 block w-full rounded-md border-gray-300 text-sm focus:ring-green-500 focus:border-green-500">
            </label>
            <label class="block text-sm font-medium text-gray-700">Amount on bank statement
                <input type="number" name="amount" required step="0.01" min="0.01" value="{{ old('amount') }}"
                       class="mt-1 block w-full rounded-md border-gray-300 text-sm focus:ring-green-500 focus:border-green-500">
            </label>
        </div>
        <label class="block text-sm font-medium text-gray-700">Note (optional)
            <input type="text" name="note" maxlength="255" value="{{ old('note') }}"
                   class="mt-1 block w-full rounded-md border-gray-300 text-sm focus:ring-green-500 focus:border-green-500">
        </label>
        <button class="px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-md hover:bg-green-700">Record payout</button>
        @endunless
        @endif
    </form>

    @if($payouts->isNotEmpty())
    <div class="bg-white rounded-lg shadow p-5 overflow-x-auto">
        <h2 class="text-sm font-semibold text-gray-900 mb-3">Recorded payouts</h2>
        <table class="w-full text-sm">
            <thead class="text-xs text-gray-500 text-left">
                <tr><th class="py-2">Date</th><th>Bank account</th><th class="text-right">Gross</th><th class="text-right">Fees</th><th class="text-right">Received</th><th></th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach($payouts as $payout)
                <tr class="{{ $payout->isVoided() ? 'text-gray-400' : '' }}">
                    <td class="py-2">{{ $payout->payout_date->format('d M Y') }}</td>
                    <td>{{ $payout->bankAccount?->name }}
                        @if($payout->note)<span class="block text-xs text-gray-500">{{ $payout->note }}</span>@endif
                    </td>
                    <td class="text-right">&#8358;{{ number_format($payout->gross, 2) }}</td>
                    <td class="text-right">&#8358;{{ number_format($payout->fees, 2) }}</td>
                    <td class="text-right">&#8358;{{ number_format($payout->net, 2) }}</td>
                    <td class="text-right">
                        @if($payout->isVoided())
                            <span class="text-xs">Undone</span>
                        @elseif(!$readOnly)
                            <form method="POST" action="{{ route('payouts.destroy', $payout) }}" onsubmit="return confirm('Undo this payout? A reversing entry will be posted.')">
                                @csrf @method('DELETE')
                                <button class="text-xs text-red-600 hover:underline">Undo</button>
                            </form>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
</div>
@endsection
