@extends('layouts.app')
@section('page-title', 'Online Payments')

@section('content')
<div class="max-w-3xl space-y-5">

    <div>
        <h1 class="text-lg font-semibold text-gray-900">Online Payments</h1>
        <p class="text-xs text-gray-500 mt-0.5">
            Connect your own payment gateway account. Customer payments go to you, not to AccountTaxNG.
        </p>
    </div>

    <div class="rounded-md bg-blue-50 border border-blue-200 px-4 py-3 text-sm text-blue-800">
        With <strong>live</strong> keys active, customers see a <strong>Pay now</strong> button on the online copy of each sent invoice.
        With <strong>test</strong> keys, only you see it (open the invoice link while signed in) and nothing is recorded.
    </div>

    @if($readOnly)
        <div class="rounded-md bg-gray-100 border border-gray-200 px-4 py-3 text-sm text-gray-700">
            View only: payment keys cannot be changed while impersonating a company.
        </div>
    @endif

    {{-- Saved gateways --}}
    @foreach($gateways as $gateway)
    <div class="bg-white rounded-lg shadow p-5 space-y-3">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h2 class="text-sm font-semibold text-gray-900">
                    {{ isset($drivers[$gateway->provider]) ? $drivers[$gateway->provider]->label() : ucfirst($gateway->provider) }}
                    <span class="ml-1 text-xs font-normal text-gray-500">({{ $gateway->mode }} mode)</span>
                </h2>
                <p class="text-xs text-gray-500 mt-1">
                    Secret key ending <span class="font-mono">••••{{ $gateway->secret_last4 }}</span>
                    · {{ $gateway->verified_at ? 'Tested ' . $gateway->verified_at->diffForHumans() : 'Not tested' }}
                    @if($gateway->account) · Ledger: {{ $gateway->account->code }} {{ $gateway->account->name }} @endif
                </p>
            </div>
            <span class="text-xs px-2 py-0.5 rounded-full {{ $gateway->is_active ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-600' }}">
                {{ $gateway->is_active ? 'Active' : 'Inactive' }}
            </span>
        </div>

        <div class="text-xs text-gray-500">
            Add this webhook URL to your {{ isset($drivers[$gateway->provider]) ? $drivers[$gateway->provider]->label() : $gateway->provider }} {{ $gateway->mode }} settings, so payments are confirmed even if the customer closes the page:
            <input type="text" readonly onclick="this.select()" value="{{ route('webhooks.tenant-payments', $gateway->webhook_token) }}"
                   class="mt-1 block w-full rounded-md border-gray-200 bg-gray-50 text-xs font-mono">
        </div>

        @unless($readOnly)
        <div class="flex flex-wrap items-center gap-2 border-t border-gray-100 pt-3">
            <form method="POST" action="{{ route('settings.payments.test', $gateway) }}">
                @csrf
                <button class="px-3 py-1.5 text-sm border border-gray-300 rounded-md hover:bg-gray-50">Test connection</button>
            </form>

            {{-- One password box; each button posts it to its own action --}}
            <form method="POST" action="{{ route('settings.payments.deactivate', $gateway) }}" class="flex flex-wrap items-center gap-2">
                @csrf
                <input type="password" name="current_password" required autocomplete="current-password" placeholder="Your password"
                       class="rounded-md border-gray-300 text-sm py-1.5 focus:ring-green-500 focus:border-green-500">
                @if($gateway->is_active)
                    <button class="px-3 py-1.5 text-sm bg-gray-700 text-white rounded-md hover:bg-gray-800">Deactivate</button>
                @elseif($gateway->verified_at)
                    <button formaction="{{ route('settings.payments.activate', $gateway) }}"
                            class="px-3 py-1.5 text-sm bg-green-600 text-white rounded-md hover:bg-green-700">Activate</button>
                @endif
                <button formaction="{{ route('settings.payments.destroy', $gateway) }}" name="_method" value="DELETE"
                        onclick="return confirm('Remove these keys?')"
                        class="px-3 py-1.5 text-sm text-red-600 border border-red-200 rounded-md hover:bg-red-50">Remove</button>
            </form>
        </div>
        @endunless
    </div>
    @endforeach

    {{-- Add or replace keys --}}
    @unless($readOnly)
    @foreach($drivers as $driver)
    <div class="bg-white rounded-lg shadow p-5">
        <h2 class="text-sm font-semibold text-gray-900">Add or replace {{ $driver->label() }} keys</h2>
        <p class="text-xs text-gray-500 mt-0.5 mb-4">
            Keys are stored encrypted and never shown again. Saving new keys deactivates the gateway until you test and activate it.
        </p>
        <form method="POST" action="{{ route('settings.payments.store') }}" class="space-y-4" autocomplete="off">
            @csrf
            <input type="hidden" name="provider" value="{{ $driver->key() }}">
            <div>
                <label class="block text-sm font-medium text-gray-700">Mode</label>
                <select name="mode" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm text-sm focus:ring-green-500 focus:border-green-500">
                    <option value="test" @selected(old('mode') !== 'live')>Test (no real money)</option>
                    <option value="live" @selected(old('mode') === 'live')>Live</option>
                </select>
            </div>
            @foreach($driver->fields() as $name => $field)
            <div>
                <label class="block text-sm font-medium text-gray-700">{{ $field['label'] }}</label>
                <input type="password" name="{{ $name }}" required autocomplete="new-password" placeholder="{{ $field['placeholder'] }}"
                       class="mt-1 block w-full rounded-md border-gray-300 shadow-sm text-sm font-mono focus:ring-green-500 focus:border-green-500">
            </div>
            @endforeach
            <div>
                <label class="block text-sm font-medium text-gray-700">Your AccountTaxNG password</label>
                <input type="password" name="current_password" required autocomplete="current-password"
                       class="mt-1 block w-full rounded-md border-gray-300 shadow-sm text-sm focus:ring-green-500 focus:border-green-500">
            </div>
            <button class="px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-md hover:bg-green-700">Save keys</button>
        </form>
    </div>
    @endforeach
    @endunless

    @if($payments->isNotEmpty())
    <div class="bg-white rounded-lg shadow p-5">
        <div class="flex items-center justify-between mb-3">
            <h2 class="text-sm font-semibold text-gray-900">Recent online payments</h2>
            <a href="{{ route('payouts.index') }}" class="text-xs text-green-700 hover:underline">Record payouts to your bank →</a>
        </div>
        <table class="w-full text-sm">
            <tbody class="divide-y divide-gray-100">
                @foreach($payments as $payment)
                <tr>
                    <td class="py-2 text-gray-500">{{ $payment->paid_at?->format('d M Y') }}</td>
                    <td class="py-2"><a href="{{ route('invoices.show', $payment->invoice_id) }}" class="text-green-700 hover:underline">{{ $payment->invoice?->invoice_number }}</a></td>
                    <td class="py-2 text-right">&#8358;{{ number_format($payment->amount, 2) }}</td>
                    <td class="py-2 text-right text-xs">
                        @if($payment->status === 'paid') <span class="text-green-700">Recorded</span>
                        @elseif($payment->status === 'test_successful') <span class="text-gray-500">Test</span>
                        @elseif($payment->resolved_at) <span class="text-gray-500">Dealt with</span>
                        @else <span class="text-red-600 font-semibold">Needs attention</span>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif

    <p class="text-xs text-gray-400">Coming later: {{ implode(', ', $comingSoon) }}.</p>
</div>
@endsection
