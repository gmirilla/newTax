<?php

namespace App\Http\Controllers;

use App\Mail\NewStorefrontOrder;
use App\Models\Invoice;
use App\Models\StorefrontCategory;
use App\Models\StorefrontOrder;
use App\Models\StorefrontOrderItem;
use App\Models\StorefrontProduct;
use App\Models\StorefrontService;
use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StorefrontController extends Controller
{
    /** Matches the grid-cols-4 layout — 6 full rows at the widest breakpoint. */
    private const CATALOG_PER_PAGE = 24;

    // ── Catalog ──────────────────────────────────────────────────────────────

    public function index(Request $request, Tenant $tenant): View
    {
        $categoryId = $request->integer('category') ?: null;
        $search     = trim((string) $request->string('q')) ?: null;

        // Category tabs must reflect the *whole* catalog, not just the active
        // filter/page — computed from its own unfiltered, lightweight query so
        // picking a category (or paging) never hides sibling tabs.
        $productCategoryIds = StorefrontProduct::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->where('is_published', true)
            ->whereNotNull('storefront_category_id')
            ->whereHas('item', fn($q) => $q->where('is_active', true))
            ->distinct()
            ->pluck('storefront_category_id');

        $serviceCategoryIds = StorefrontService::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->where('is_published', true)
            ->whereNotNull('storefront_category_id')
            ->distinct()
            ->pluck('storefront_category_id');

        $categories = StorefrontCategory::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->whereIn('id', $productCategoryIds->merge($serviceCategoryIds)->unique())
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $products = StorefrontProduct::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->where('is_published', true)
            ->when($categoryId, fn($q) => $q->where('storefront_category_id', $categoryId))
            ->when($search, fn($q) => $q->where(
                fn($q) => $q->whereHas('item', fn($iq) => $iq->where('name', db_like(), "%{$search}%"))
                            ->orWhere('web_description', db_like(), "%{$search}%")
            ))
            ->with(['item', 'images'])
            ->whereHas('item', fn($q) => $q->where('is_active', true))
            ->orderBy('sort_order')
            ->paginate(self::CATALOG_PER_PAGE, ['*'], 'products_page')
            ->withQueryString();

        $services = StorefrontService::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->where('is_published', true)
            ->when($categoryId, fn($q) => $q->where('storefront_category_id', $categoryId))
            ->when($search, fn($q) => $q->where(
                fn($q) => $q->where('name', db_like(), "%{$search}%")
                            ->orWhere('description', db_like(), "%{$search}%")
            ))
            ->with('images')
            ->orderBy('sort_order')
            ->paginate(self::CATALOG_PER_PAGE, ['*'], 'services_page')
            ->withQueryString();

        $storeVatApplicable = (bool) ($tenant->storefront?->vat_applicable ?? true);

        return view('storefront.index', compact('tenant', 'products', 'services', 'categories', 'categoryId', 'search', 'storeVatApplicable'));
    }

    public function show(Tenant $tenant, StorefrontProduct $storefrontProduct): View
    {
        abort_unless($storefrontProduct->tenant_id === $tenant->id && $storefrontProduct->is_published, 404);

        $storefrontProduct->load(['item', 'images']);

        return view('storefront.show', ['tenant' => $tenant, 'product' => $storefrontProduct]);
    }

    public function showService(Tenant $tenant, StorefrontService $storefrontService): View
    {
        abort_unless($storefrontService->tenant_id === $tenant->id && $storefrontService->is_published, 404);

        $storefrontService->load('images');

        return view('storefront.service', ['tenant' => $tenant, 'service' => $storefrontService]);
    }

    // ── Cart (session-based, no persistence until checkout) ────────────────────

    public function cart(Tenant $tenant): View
    {
        $lines = $this->cartLines($tenant);

        return view('storefront.cart', ['tenant' => $tenant, 'lines' => $lines]);
    }

    public function addToCart(Request $request, Tenant $tenant): RedirectResponse
    {
        $validated = $request->validate([
            'type'       => 'required|in:product,service',
            'id'         => 'required|integer',
            'quantity'   => 'required|numeric|min:0.01',
        ]);

        $this->assertPublished($tenant, $validated['type'], $validated['id']);

        // A service with no listed price cannot be bought online, whatever the browser sends.
        if ($validated['type'] === 'service' && StorefrontService::withoutGlobalScope('tenant')
                ->where('tenant_id', $tenant->id)->whereKey($validated['id'])->where('price_on_request', true)->exists()) {
            return back()->with('error', 'This service has no listed price. Please contact the shop for a quote.');
        }

        $key  = $this->cartLineKey($validated['type'], (int) $validated['id']);
        $cart = session()->get($this->cartKey($tenant), []);
        $cart[$key] = ($cart[$key] ?? 0) + (float) $validated['quantity'];
        session()->put($this->cartKey($tenant), $cart);

        return back()->with('success', 'Added to cart.');
    }

    public function removeFromCart(Request $request, Tenant $tenant): RedirectResponse
    {
        $validated = $request->validate([
            'type' => 'required|in:product,service',
            'id'   => 'required|integer',
        ]);

        $cart = session()->get($this->cartKey($tenant), []);
        unset($cart[$this->cartLineKey($validated['type'], (int) $validated['id'])]);
        session()->put($this->cartKey($tenant), $cart);

        return back()->with('success', 'Removed from cart.');
    }

    // ── Checkout ─────────────────────────────────────────────────────────────

    public function checkout(Tenant $tenant): View|RedirectResponse
    {
        $lines = $this->cartLines($tenant);

        if ($lines->isEmpty()) {
            return redirect()->route('storefront.cart', $tenant->slug)->with('error', 'Your cart is empty.');
        }

        return view('storefront.checkout', ['tenant' => $tenant, 'lines' => $lines, 'storefront' => $tenant->storefront]);
    }

    /** Cloudflare Turnstile, when configured (see TurnstileVerifier); passes everyone when it is not. */
    private function failedBotCheck(Request $request): ?RedirectResponse
    {
        if (app(\App\Services\TurnstileVerifier::class)->verify($request->input('cf-turnstile-response'), $request->ip())) {
            return null;
        }

        return back()->withInput()->with('error', 'We could not confirm you are not a robot. Please try again.');
    }

    public function placeOrder(Request $request, Tenant $tenant): RedirectResponse
    {
        if ($failed = $this->failedBotCheck($request)) {
            return $failed;
        }

        $order = $this->createOrderFromCart($request, $tenant, StorefrontOrder::CHANNEL_WEB);

        if (!$order) {
            return redirect()->route('storefront.cart', $tenant->slug)->with('error', 'Your cart is empty.');
        }

        return redirect()->route('storefront.order.status', ['tenant' => $tenant->slug, 'token' => $order->token])
            ->with('success', "Order {$order->order_number} submitted — {$tenant->name} will be in touch shortly.");
    }

    public function placeOrderViaWhatsapp(Request $request, Tenant $tenant): RedirectResponse
    {
        if ($failed = $this->failedBotCheck($request)) {
            return $failed;
        }

        $storefront = $tenant->storefront;

        if (!$storefront || !$storefront->whatsapp_number) {
            return back()->with('error', 'WhatsApp ordering is not available for this store.');
        }

        $order = $this->createOrderFromCart($request, $tenant, StorefrontOrder::CHANNEL_WHATSAPP);

        if (!$order) {
            return redirect()->route('storefront.cart', $tenant->slug)->with('error', 'Your cart is empty.');
        }

        return redirect()->away($storefront->whatsappLink($order->summaryText()));
    }

    public function orderStatus(Tenant $tenant, string $token): View
    {
        $order = StorefrontOrder::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->where('token', $token)
            ->with('items')
            ->firstOrFail();

        return view('storefront.order-status', [
            'tenant'  => $tenant,
            'order'   => $order,
            'review'  => \App\Models\DirectoryReview::where('storefront_order_id', $order->id)->first(),
            'canReview' => app(\App\Services\DirectoryReviews::class)->blocked($order, $tenant) === null,
        ]);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    private function cartKey(Tenant $tenant): string
    {
        return "storefront_cart_{$tenant->id}";
    }

    private function cartLineKey(string $type, int $id): string
    {
        return "{$type}_{$id}";
    }

    private function assertPublished(Tenant $tenant, string $type, int $id): void
    {
        if ($type === 'product') {
            StorefrontProduct::withoutGlobalScope('tenant')
                ->where('tenant_id', $tenant->id)
                ->where('is_published', true)
                ->findOrFail($id);
        } else {
            StorefrontService::withoutGlobalScope('tenant')
                ->where('tenant_id', $tenant->id)
                ->where('is_published', true)
                ->findOrFail($id);
        }
    }

    /** Cart lines with live product/service pricing data, uniform across both types. */
    private function cartLines(Tenant $tenant)
    {
        $cart = session()->get($this->cartKey($tenant), []);

        if (empty($cart)) {
            return collect();
        }

        // Store-level VAT is a master switch: if it's off, nothing on this
        // storefront ever carries VAT regardless of the item's own setting.
        $storeVatApplicable = (bool) ($tenant->storefront?->vat_applicable ?? true);

        $productIds = [];
        $serviceIds = [];
        foreach (array_keys($cart) as $key) {
            if (str_starts_with($key, 'product_')) {
                $productIds[] = (int) substr($key, strlen('product_'));
            } elseif (str_starts_with($key, 'service_')) {
                $serviceIds[] = (int) substr($key, strlen('service_'));
            }
        }

        $lines = collect();

        if (!empty($productIds)) {
            $lines = $lines->merge(
                StorefrontProduct::withoutGlobalScope('tenant')
                    ->where('tenant_id', $tenant->id)
                    ->whereIn('id', $productIds)
                    ->with('item', 'images')
                    ->get()
                    ->map(function (StorefrontProduct $product) use ($cart, $storeVatApplicable) {
                        $qty           = (float) $cart[$this->cartLineKey('product', $product->id)];
                        $unitPrice     = (float) $product->item->selling_price;
                        $subtotal      = round($qty * $unitPrice, 2);
                        $vatApplicable = $storeVatApplicable && $product->vat_applicable;
                        $vatAmount     = $vatApplicable ? round($subtotal * Invoice::VAT_RATE / 100, 2) : 0.0;

                        return (object) [
                            'type'           => 'product',
                            'product'        => $product,
                            'service'        => null,
                            'name'           => $product->item->name,
                            'quantity'       => $qty,
                            'unit_price'     => $unitPrice,
                            'subtotal'       => $subtotal,
                            'vat_applicable' => $vatApplicable,
                            'vat_amount'     => $vatAmount,
                            'total'          => $subtotal + $vatAmount,
                        ];
                    })
            );
        }

        if (!empty($serviceIds)) {
            $lines = $lines->merge(
                StorefrontService::withoutGlobalScope('tenant')
                    ->where('tenant_id', $tenant->id)
                    ->whereIn('id', $serviceIds)
                    ->where('is_published', true)
                    ->where('price_on_request', false)
                    ->with('images')
                    ->get()
                    ->map(function (StorefrontService $service) use ($cart, $storeVatApplicable) {
                        $qty           = (float) $cart[$this->cartLineKey('service', $service->id)];
                        $unitPrice     = (float) $service->price;
                        $subtotal      = round($qty * $unitPrice, 2);
                        $vatApplicable = $storeVatApplicable && $service->vat_applicable;
                        $vatAmount     = $vatApplicable ? round($subtotal * Invoice::VAT_RATE / 100, 2) : 0.0;

                        return (object) [
                            'type'           => 'service',
                            'product'        => null,
                            'service'        => $service,
                            'name'           => $service->name,
                            'quantity'       => $qty,
                            'unit_price'     => $unitPrice,
                            'subtotal'       => $subtotal,
                            'vat_applicable' => $vatApplicable,
                            'vat_amount'     => $vatAmount,
                            'total'          => $subtotal + $vatAmount,
                        ];
                    })
            );
        }

        return $lines;
    }

    private function createOrderFromCart(Request $request, Tenant $tenant, string $channel): ?StorefrontOrder
    {
        $lines = $this->cartLines($tenant);

        if ($lines->isEmpty()) {
            return null;
        }

        $storefront      = $tenant->storefront;
        $pickupEnabled   = $storefront->pickup_enabled ?? true;
        $deliveryEnabled = $storefront->delivery_enabled ?? true;

        $rules = [
            'customer_name'  => 'required|string|max:150',
            'customer_email' => 'required|email|max:150',
            'customer_phone' => 'required|string|max:30',
            'notes'          => 'nullable|string|max:1000',
        ];

        if ($pickupEnabled && $deliveryEnabled) {
            $rules['delivery_method']  = ['required', Rule::in([StorefrontOrder::DELIVERY_METHOD_PICKUP, StorefrontOrder::DELIVERY_METHOD_DELIVERY])];
            $rules['delivery_address'] = 'required_if:delivery_method,' . StorefrontOrder::DELIVERY_METHOD_DELIVERY . '|nullable|string|max:1000';
        } elseif ($deliveryEnabled) {
            $rules['delivery_address'] = 'required|string|max:1000';
        } else {
            $rules['delivery_address'] = 'nullable|string|max:1000';
        }

        $validated = $request->validate($rules);

        $deliveryMethod = $pickupEnabled && $deliveryEnabled
            ? $validated['delivery_method']
            : ($deliveryEnabled ? StorefrontOrder::DELIVERY_METHOD_DELIVERY : StorefrontOrder::DELIVERY_METHOD_PICKUP);

        $deliveryAddress = $deliveryMethod === StorefrontOrder::DELIVERY_METHOD_DELIVERY
            ? ($validated['delivery_address'] ?? null)
            : null;

        $order = DB::transaction(function () use ($validated, $tenant, $channel, $lines, $deliveryMethod, $deliveryAddress) {
            $order = StorefrontOrder::withoutGlobalScope('tenant')->create([
                'tenant_id'         => $tenant->id,
                'order_number'      => $this->generateOrderNumber($tenant->id),
                'customer_name'     => $validated['customer_name'],
                'customer_email'    => $validated['customer_email'],
                'customer_phone'    => $validated['customer_phone'],
                'delivery_address'  => $deliveryAddress,
                'delivery_method'   => $deliveryMethod,
                'notes'             => $validated['notes'] ?? null,
                'status'            => StorefrontOrder::STATUS_PENDING,
                'channel'           => $channel,
            ]);

            foreach ($lines as $line) {
                $item = new StorefrontOrderItem([
                    'storefront_order_id'    => $order->id,
                    'inventory_item_id'      => $line->type === 'product' ? $line->product->inventory_item_id : null,
                    'storefront_service_id'  => $line->type === 'service' ? $line->service->id : null,
                    'description'            => $line->name,
                    'quantity'               => $line->quantity,
                    'unit_price'             => $line->unit_price,
                    'vat_applicable'         => $line->vat_applicable,
                ]);
                $item->calculateTotals();
                $item->save();
            }

            $order->load('items');
            $order->update([
                'subtotal'     => $order->items->sum('subtotal'),
                'vat_amount'   => $order->items->sum('vat_amount'),
                'total_amount' => $order->items->sum('total'),
            ]);

            return $order;
        });

        session()->forget($this->cartKey($tenant));

        Mail::to($tenant->email)->queue(new NewStorefrontOrder($order, $tenant));

        return $order;
    }

    private function generateOrderNumber(int $tenantId): string
    {
        $prefix = 'WEB-' . now()->format('Ym') . '-';

        $last = StorefrontOrder::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('order_number', 'like', $prefix . '%')
            ->orderBy('order_number', 'desc')
            ->lockForUpdate()
            ->first();

        $next = $last ? ((int) substr($last->order_number, -4)) + 1 : 1;

        return $prefix . str_pad($next, 4, '0', STR_PAD_LEFT);
    }
}
