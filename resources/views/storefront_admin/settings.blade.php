@extends('layouts.app')

@section('page-title', 'Storefront Settings')

@section('content')
<div class="max-w-3xl mx-auto space-y-6">

    @if($storefront->is_enabled)
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
        <h2 class="text-base font-semibold mb-1">Your Storefront Link</h2>
        <p class="text-sm text-gray-500 mb-3">Share this with your customers.</p>
        <div class="flex items-center gap-2" x-data="{ copied: false }">
            <input type="text" readonly value="{{ route('storefront.index', $tenant->slug) }}" onclick="this.select()"
                   x-ref="link" class="flex-1 rounded-lg border-gray-200 bg-gray-50 shadow-sm text-sm font-mono text-gray-700">
            <button type="button" @click="navigator.clipboard.writeText($refs.link.value); copied = true; setTimeout(() => copied = false, 1500)"
                    class="px-4 py-2 bg-gray-100 text-gray-700 text-sm font-medium rounded-lg hover:bg-gray-200 transition-colors whitespace-nowrap">
                <span x-show="!copied">Copy link</span>
                <span x-show="copied" x-cloak>Copied!</span>
            </button>
        </div>
    </div>
    @endif

    <form method="POST" action="{{ route('storefront.settings.update') }}"
          x-data="{ pickup: {{ old('pickup_enabled', $storefront->pickup_enabled ?? true) ? 'true' : 'false' }} }">
        @csrf

        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6 space-y-5">
            <div>
                <h2 class="text-base font-semibold">Storefront Settings</h2>
                <p class="text-sm text-gray-500 mt-0.5">Turn your storefront on or off, and set how customers can order.</p>
            </div>

            <label class="flex items-start gap-3 cursor-pointer">
                <input type="hidden" name="is_enabled" value="0">
                <input type="checkbox" name="is_enabled" value="1" {{ old('is_enabled', $storefront->is_enabled) ? 'checked' : '' }}
                       class="mt-0.5 h-4 w-4 rounded border-gray-300 text-green-600 focus:ring-green-500">
                <span>
                    <span class="text-sm font-medium text-gray-700">Storefront enabled</span>
                    <span class="block text-xs text-gray-400 mt-0.5">When off, your storefront link returns a 404 to visitors.</span>
                </span>
            </label>

            <label class="flex items-start gap-3 cursor-pointer">
                <input type="hidden" name="vat_applicable" value="0">
                <input type="checkbox" name="vat_applicable" value="1" {{ old('vat_applicable', $storefront->vat_applicable ?? true) ? 'checked' : '' }}
                       class="mt-0.5 h-4 w-4 rounded border-gray-300 text-green-600 focus:ring-green-500">
                <span>
                    <span class="text-sm font-medium text-gray-700">Charge VAT on this storefront</span>
                    <span class="block text-xs text-gray-400 mt-0.5">When off, no VAT is charged on anything sold here, regardless of individual product/service settings.</span>
                </span>
            </label>

            <div>
                <label class="block text-sm font-medium text-gray-700">WhatsApp Number</label>
                <input type="text" name="whatsapp_number" value="{{ old('whatsapp_number', $storefront->whatsapp_number) }}"
                       placeholder="e.g. +234 801 234 5678"
                       class="mt-1 block w-full rounded-lg border-gray-200 shadow-sm text-sm focus:ring-green-500 focus:border-green-500">
                <p class="mt-0.5 text-xs text-gray-400">Adds an "Order via WhatsApp" option at checkout. Leave blank to hide it.</p>
                @error('whatsapp_number')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700">Shop Description</label>
                <textarea name="description" rows="4" placeholder="Tell customers about your business..."
                          class="mt-1 block w-full rounded-lg border-gray-200 shadow-sm text-sm focus:ring-green-500 focus:border-green-500">{{ old('description', $storefront->description) }}</textarea>
                @error('description')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6 space-y-5 mt-6">
            <div>
                <h2 class="text-base font-semibold">Delivery Options</h2>
                <p class="text-sm text-gray-500 mt-0.5">Choose how customers can receive their order. At least one option must be enabled.</p>
            </div>

            @error('delivery_enabled')<p class="text-xs text-red-600">{{ $message }}</p>@enderror

            <label class="flex items-start gap-3 cursor-pointer">
                <input type="hidden" name="pickup_enabled" value="0">
                <input type="checkbox" name="pickup_enabled" value="1" x-model="pickup"
                       {{ old('pickup_enabled', $storefront->pickup_enabled ?? true) ? 'checked' : '' }}
                       class="mt-0.5 h-4 w-4 rounded border-gray-300 text-green-600 focus:ring-green-500">
                <span class="text-sm font-medium text-gray-700">Offer pickup</span>
            </label>

            <div x-show="pickup" x-cloak>
                <label class="block text-sm font-medium text-gray-700">Pickup Address</label>
                <textarea name="pickup_address" rows="2" placeholder="Where customers collect their order..."
                          class="mt-1 block w-full rounded-lg border-gray-200 shadow-sm text-sm focus:ring-green-500 focus:border-green-500">{{ old('pickup_address', $storefront->pickup_address) }}</textarea>
                @error('pickup_address')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>

            <label class="flex items-start gap-3 cursor-pointer">
                <input type="hidden" name="delivery_enabled" value="0">
                <input type="checkbox" name="delivery_enabled" value="1"
                       {{ old('delivery_enabled', $storefront->delivery_enabled ?? true) ? 'checked' : '' }}
                       class="mt-0.5 h-4 w-4 rounded border-gray-300 text-green-600 focus:ring-green-500">
                <span class="text-sm font-medium text-gray-700">Offer delivery</span>
            </label>

            <div>
                <label class="block text-sm font-medium text-gray-700">Service Area</label>
                <p class="text-xs text-gray-400 mb-2">Leave all unchecked if you deliver anywhere in Nigeria.</p>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-1.5 max-h-48 overflow-y-auto rounded-lg border border-gray-100 p-3">
                    @php $selectedStates = old('delivery_states', $storefront->delivery_states ?? []); @endphp
                    @foreach(config('nigeria_states') as $state)
                    <label class="flex items-center gap-1.5 text-sm text-gray-600">
                        <input type="checkbox" name="delivery_states[]" value="{{ $state }}"
                               {{ in_array($state, $selectedStates ?? []) ? 'checked' : '' }}
                               class="h-3.5 w-3.5 rounded border-gray-300 text-green-600 focus:ring-green-500">
                        {{ $state }}
                    </label>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="flex justify-end pt-4">
            <button type="submit" class="px-6 py-2 bg-green-600 text-white text-sm font-medium rounded-lg hover:bg-green-700 transition-colors">
                Save Settings
            </button>
        </div>
    </form>

    {{-- Shop Directory --}}
    @php
        $dirLabels = ['none' => 'Not listed', 'pending' => 'Waiting for review', 'approved' => 'Live in the directory', 'rejected' => 'Not approved', 'suspended' => 'Suspended'];
        $dirColours = ['none' => 'gray', 'pending' => 'amber', 'approved' => 'green', 'rejected' => 'red', 'suspended' => 'red'];
        $dirStatus = $storefront->directory_status ?? 'none';
    @endphp
    <form method="POST" action="{{ route('storefront.directory.update') }}" data-listing-form class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6 space-y-5"
          x-data="{ on: {{ old('directory_opt_in', $storefront->directory_opt_in) ? 'true' : 'false' }} }">
        @csrf
        <div class="flex items-start justify-between gap-3">
            <div>
                <h2 class="text-base font-semibold">Shop Directory</h2>
                <p class="text-sm text-gray-500 mt-0.5">Let shoppers find your shop by searching the public directory on AccountTaxNG. Optional and free.</p>
            </div>
            <span class="text-xs font-medium px-2.5 py-1 rounded-full whitespace-nowrap bg-{{ $dirColours[$dirStatus] ?? 'gray' }}-50 text-{{ $dirColours[$dirStatus] ?? 'gray' }}-700">{{ $dirLabels[$dirStatus] ?? 'Not listed' }}</span>
        </div>

        @if($dirStatus === 'rejected' && $storefront->directory_review_note)
        <div class="rounded-lg bg-red-50 border border-red-100 px-4 py-3 text-sm text-red-700">Reviewer note: {{ $storefront->directory_review_note }}</div>
        @elseif($dirStatus === 'suspended')
        <div class="rounded-lg bg-red-50 border border-red-100 px-4 py-3 text-sm text-red-700">This listing was suspended{{ $storefront->directory_review_note ? ': ' . $storefront->directory_review_note : '.' }} Contact support to have it reviewed.</div>
        @endif

        @if($errors->has('directory'))
        <div class="rounded-lg bg-amber-50 border border-amber-100 px-4 py-3 text-sm text-amber-800">
            <p class="font-medium mb-1">Almost there. Please fix:</p>
            <ul class="list-disc pl-5 space-y-0.5">@foreach($errors->get('directory') as $m)<li>{{ $m }}</li>@endforeach</ul>
        </div>
        @endif

        <label class="flex items-start gap-3 cursor-pointer">
            <input type="hidden" name="directory_opt_in" value="0">
            <input type="checkbox" name="directory_opt_in" value="1" x-model="on"
                   class="mt-0.5 h-4 w-4 rounded border-gray-300 text-green-600 focus:ring-green-500">
            <span>
                <span class="text-sm font-medium text-gray-700">List my shop in the directory</span>
                <span class="block text-xs text-gray-400 mt-0.5">Our team reviews each listing before it appears. You can remove it at any time.</span>
            </span>
        </label>

        <div x-show="on" x-cloak class="space-y-4">
            <div class="grid lg:grid-cols-2 gap-4">
                <div>
                    <p class="text-sm font-medium text-gray-700 mb-1">Your card in the directory</p>
                    <iframe data-listing-preview data-src="{{ route('storefront.directory.preview') }}" src="{{ route('storefront.directory.preview') }}" loading="lazy" title="Preview of your directory card"
                            class="w-full h-[33rem] rounded-lg border border-gray-200 bg-white"></iframe>
                    <p class="mt-1 text-xs text-gray-400">Changes as you type. Nothing is saved until you press Save.</p>
                    @if($storefront->directoryLive())
                    <a href="{{ route('directory.show', $storefront->id) }}" target="_blank" rel="noopener" class="text-sm text-green-700 underline">See your live listing</a>
                    <a href="{{ route('storefront.directory.results') }}" class="ml-4 text-sm text-green-700 underline">See how it is doing</a>
                    @endif
                </div>
                <div>
                    @if($listingTips)
                    <p class="text-sm font-medium text-gray-700 mb-1">Ways to improve it</p>
                    <ul class="space-y-2 text-sm text-gray-600">
                        @foreach($listingTips as $tip)
                        <li>{{ $tip['text'] }}@if($tip['to']) <a href="{{ route($tip['to']) }}" class="text-green-700 underline whitespace-nowrap">Do it now</a>@endif</li>
                        @endforeach
                    </ul>
                    @else
                    <p class="text-sm text-gray-600">Your listing has everything shoppers look for.</p>
                    @endif
                </div>
            </div>

            @if(!empty($directoryMissing) && !$storefront->directory_opt_in)
            <div class="rounded-lg bg-gray-50 border border-gray-100 px-4 py-3 text-xs text-gray-600">
                <p class="font-medium mb-1">To be listed you need:</p>
                <ul class="list-disc pl-5 space-y-0.5">@foreach($directoryMissing as $m)<li>{{ $m }}</li>@endforeach</ul>
            </div>
            @endif

            <div class="grid sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700">Name in directory</label>
                    <input type="text" name="directory_name" maxlength="120" value="{{ old('directory_name', $storefront->directory_name ?: $tenant->name) }}"
                           class="mt-1 block w-full rounded-lg border-gray-200 shadow-sm text-sm focus:ring-green-500 focus:border-green-500">
                    @error('directory_name')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700">Category</label>
                    <select name="directory_category" class="mt-1 block w-full rounded-lg border-gray-200 shadow-sm text-sm focus:ring-green-500 focus:border-green-500">
                        <option value="">Choose a category</option>
                        @foreach(config('directory.categories') as $key => $label)
                        <option value="{{ $key }}" @selected(old('directory_category', $storefront->directory_category) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('directory_category')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700">State</label>
                    <select name="directory_state" class="mt-1 block w-full rounded-lg border-gray-200 shadow-sm text-sm focus:ring-green-500 focus:border-green-500">
                        <option value="">Choose a state</option>
                        @foreach(config('nigeria_states') as $state)
                        <option value="{{ $state }}" @selected(old('directory_state', $storefront->directory_state ?: $tenant->state) === $state)>{{ $state }}</option>
                        @endforeach
                    </select>
                    @error('directory_state')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700">City / town</label>
                    <input type="text" name="directory_city" maxlength="80" value="{{ old('directory_city', $storefront->directory_city ?: $tenant->city) }}"
                           class="mt-1 block w-full rounded-lg border-gray-200 shadow-sm text-sm focus:ring-green-500 focus:border-green-500">
                    @error('directory_city')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700">One-line tagline <span class="font-normal text-gray-400">(optional)</span></label>
                <input type="text" name="directory_tagline" maxlength="160" value="{{ old('directory_tagline', $storefront->directory_tagline) }}"
                       placeholder="e.g. Fresh bread and cakes baked daily"
                       class="mt-1 block w-full rounded-lg border-gray-200 shadow-sm text-sm focus:ring-green-500 focus:border-green-500">
                @error('directory_tagline')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700">Search keywords <span class="font-normal text-gray-400">(optional)</span></label>
                <input type="text" name="directory_keywords" maxlength="255" value="{{ old('directory_keywords', $storefront->directory_keywords) }}"
                       placeholder="e.g. cakes, bread, pastries, small chops"
                       class="mt-1 block w-full rounded-lg border-gray-200 shadow-sm text-sm focus:ring-green-500 focus:border-green-500">
                <p class="mt-0.5 text-xs text-gray-400">Words shoppers might type. Your shop description above is also shown on your listing.</p>
            </div>

            <div class="space-y-2">
                <p class="text-sm font-medium text-gray-700">What shoppers see on your listing</p>
                @foreach([
                    ['directory_show_items',    true,  'Show my products and services, with photos and prices, so shoppers can search for them'],
                    ['directory_show_whatsapp', true,  'WhatsApp chat button'],
                    ['directory_show_phone',    false, 'Your company phone number'],
                    ['directory_show_address',  false, 'Pickup address (only if pickup is on)'],
                    ['directory_show_orders',   false, 'Roughly how many online orders you have completed, for example "20+ orders completed" (shown from 20)'],
                    ['directory_show_reviews',  false, 'Customer reviews. We email customers once after a completed online order and show what they say, good or bad'],
                ] as [$field, $default, $label])
                <label class="flex items-center gap-2 text-sm text-gray-600">
                    <input type="hidden" name="{{ $field }}" value="0">
                    <input type="checkbox" name="{{ $field }}" value="1" @checked(old($field, $storefront->{$field} ?? $default))
                           class="h-4 w-4 rounded border-gray-300 text-green-600 focus:ring-green-500">
                    {{ $label }}
                </label>
                @endforeach
            </div>

            @if($withheldItems->isNotEmpty())
            <div class="rounded-lg bg-amber-50 border border-amber-100 p-3 text-sm text-amber-900">
                <p class="font-medium">Not shown in the directory</p>
                <p class="mt-0.5 text-xs">These are still on sale in your own shop.</p>
                <ul class="mt-2 space-y-1 text-xs">
                    @foreach($withheldItems as $w)
                    <li>{{ $w['name'] }}: {{ $w['hold'] === 'held' ? 'waiting for our team to check it' : $w['reason'] }}</li>
                    @endforeach
                </ul>
            </div>
            @endif

            @unless($storefront->directory_terms_accepted_at)
            <label class="flex items-start gap-2 text-sm text-gray-600">
                <input type="hidden" name="accept_terms" value="0">
                <input type="checkbox" name="accept_terms" value="1" class="mt-0.5 h-4 w-4 rounded border-gray-300 text-green-600 focus:ring-green-500">
                <span>I confirm my shop is a genuine business, the details are accurate, and I agree that AccountTaxNG may remove a listing that breaks our <a href="{{ route('marketing.terms') }}" target="_blank" class="underline">terms</a>.</span>
            </label>
            @endunless
        </div>

        <div class="flex justify-end">
            <button type="submit" class="px-6 py-2 bg-green-600 text-white text-sm font-medium rounded-lg hover:bg-green-700 transition-colors">Save directory settings</button>
        </div>
    </form>

    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
        <div class="mb-4">
            <h2 class="text-base font-semibold">Shop Banner</h2>
            <p class="text-sm text-gray-500 mt-0.5">Appears at the top of your storefront page. Recommended: wide image, max 2 MB.</p>
        </div>
        <div class="flex flex-col sm:flex-row sm:items-start gap-4 sm:gap-6">
            <div class="flex-shrink-0">
                @if($storefront->banner_image)
                    <img src="{{ Storage::url($storefront->banner_image) }}" alt="Banner" class="h-24 sm:h-20 w-full sm:w-40 object-cover border border-gray-200 rounded-lg bg-gray-50">
                @else
                    <div class="h-24 sm:h-20 w-full sm:w-40 border-2 border-dashed border-gray-300 rounded-lg flex items-center justify-center text-gray-400 text-xs text-center bg-gray-50">No banner</div>
                @endif
            </div>
            <div class="flex-1 min-w-0 space-y-3">
                <form method="POST" action="{{ route('storefront.settings.banner.upload') }}" enctype="multipart/form-data" class="flex flex-col sm:flex-row sm:items-end gap-3">
                    @csrf
                    <div class="flex-1 min-w-0">
                        <input type="file" name="banner" accept="image/*" required
                               class="block w-full text-sm text-gray-600 file:mr-3 file:py-1.5 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-medium file:bg-green-50 file:text-green-700 hover:file:bg-green-100">
                        @error('banner')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <button type="submit" class="w-full sm:w-auto px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-lg hover:bg-green-700 transition-colors">Upload</button>
                </form>
                @if($storefront->banner_image)
                <form method="POST" action="{{ route('storefront.settings.banner.delete') }}">
                    @csrf @method('DELETE')
                    <button type="submit" onclick="return confirm('Remove the banner image?')" class="text-sm text-red-600 hover:text-red-800 underline">Remove banner</button>
                </form>
                @endif
            </div>
        </div>
    </div>

</div>
@endsection

@push('scripts')
<script defer src="{{ asset('js/listing-preview.js') }}?v={{ @filemtime(public_path('js/listing-preview.js')) }}"></script>
@endpush
