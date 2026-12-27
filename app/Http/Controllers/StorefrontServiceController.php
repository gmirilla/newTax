<?php

namespace App\Http\Controllers;

use App\Models\StorefrontCategory;
use App\Models\StorefrontService;
use App\Models\StorefrontServiceImage;
use App\Services\ThumbnailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StorefrontServiceController extends Controller
{
    public function index(Request $request): View
    {
        $tenant = $request->user()->tenant;

        $services = StorefrontService::where('storefront_services.tenant_id', $tenant->id)
            ->withoutGlobalScope('tenant')
            ->with('images', 'category')
            ->orderBy('name')
            ->paginate(25);

        $categories = StorefrontCategory::where('storefront_categories.tenant_id', $tenant->id)
            ->withoutGlobalScope('tenant')
            ->orderBy('name')
            ->get();

        return view('storefront_admin.services.index', compact('services', 'categories'));
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = $request->user()->tenant;

        $validated = $this->validateService($request, $tenant->id);

        if ($error = $this->priceOnRequestProblem($request, $tenant, $validated)) {
            return back()->withInput()->withErrors(['price_on_request' => $error]);
        }

        StorefrontService::withoutGlobalScope('tenant')->create([
            ...$validated,
            'tenant_id'      => $tenant->id,
            'vat_applicable' => $request->boolean('vat_applicable'),
        ]);

        return back()->with('success', 'Service created.');
    }

    public function update(Request $request, StorefrontService $storefrontService): RedirectResponse
    {
        $this->authorizeService($request, $storefrontService);

        $validated = $this->validateService($request, $storefrontService->tenant_id);

        if ($error = $this->priceOnRequestProblem($request, $request->user()->tenant, $validated)) {
            return back()->withInput()->withErrors(['price_on_request' => $error]);
        }

        $storefrontService->update([
            ...$validated,
            'vat_applicable' => $request->boolean('vat_applicable'),
        ]);

        return back()->with('success', 'Service updated.');
    }

    public function publish(Request $request, StorefrontService $storefrontService): RedirectResponse
    {
        $this->authorizeService($request, $storefrontService);

        if ($storefrontService->isPriceOnRequest() && blank($request->user()->tenant->storefront?->whatsapp_number)) {
            return back()->with('error', 'Add your WhatsApp number in Storefront Settings before publishing a service with price on request.');
        }

        $storefrontService->update(['is_published' => true]);

        return back()->with('success', "{$storefrontService->name} published to your storefront.");
    }

    public function unpublish(Request $request, StorefrontService $storefrontService): RedirectResponse
    {
        $this->authorizeService($request, $storefrontService);

        $storefrontService->update(['is_published' => false]);

        return back()->with('success', "{$storefrontService->name} removed from your storefront.");
    }

    public function destroy(Request $request, StorefrontService $storefrontService): RedirectResponse
    {
        $this->authorizeService($request, $storefrontService);

        $storefrontService->delete();

        return back()->with('success', 'Service deleted.');
    }

    public function uploadImage(Request $request, StorefrontService $storefrontService): RedirectResponse
    {
        $this->authorizeService($request, $storefrontService);

        $request->validate([
            'images'   => 'required|array',
            'images.*' => 'image|mimes:jpeg,png,jpg,webp|max:2048',
        ]);

        $currentCount = $storefrontService->images()->count();

        if ($currentCount >= StorefrontService::MAX_IMAGES) {
            return back()->with('error', 'You\'ve reached the maximum of ' . StorefrontService::MAX_IMAGES . ' photos. Remove one to add more.');
        }

        $files    = $request->file('images');
        $slots    = StorefrontService::MAX_IMAGES - $currentCount;
        $accepted = array_slice($files, 0, $slots);
        $skipped  = count($files) - count($accepted);

        foreach ($accepted as $file) {
            $path = $file->store("storefront/{$storefrontService->tenant_id}/services/{$storefrontService->id}", 'public');

            StorefrontServiceImage::withoutGlobalScope('tenant')->create([
                'tenant_id'              => $storefrontService->tenant_id,
                'storefront_service_id'  => $storefrontService->id,
                'image_path'             => $path,
                'thumb_path'             => app(ThumbnailService::class)->make($path),
                'sort_order'             => $currentCount++,
            ]);
        }

        $message = 'Added ' . count($accepted) . ' photo' . (count($accepted) === 1 ? '' : 's') . '.';
        if ($skipped > 0) {
            $message .= " {$skipped} " . ($skipped === 1 ? 'was' : 'were') . ' not added — you\'ve reached the ' . StorefrontService::MAX_IMAGES . '-photo limit.';
        }

        return back()->with('success', $message);
    }

    public function deleteImage(Request $request, StorefrontServiceImage $image): RedirectResponse
    {
        abort_unless($image->tenant_id === $request->user()->tenant_id, 403);

        if (Storage::disk('public')->exists($image->image_path)) {
            Storage::disk('public')->delete($image->image_path);
        }
        app(ThumbnailService::class)->delete($image->thumb_path);
        $image->delete();

        return back()->with('success', 'Image removed.');
    }

    private function validateService(Request $request, int $tenantId): array
    {
        return $request->validate([
            'name'                    => ['required', 'string', 'max:150'],
            'description'             => ['nullable', 'string', 'max:3000'],
            'price_on_request'        => ['boolean'],
            // The price is ignored (stored as 0) when the service is price on request.
            'price'                   => ['required_unless:price_on_request,1', 'nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'storefront_category_id'  => ['nullable', 'integer', Rule::exists('storefront_categories', 'id')->where('tenant_id', $tenantId)],
            'vat_applicable'          => ['boolean'],
        ]);
    }

    /** Enquiries arrive by WhatsApp, so a price-on-request service needs a number to receive them. */
    private function priceOnRequestProblem(Request $request, $tenant, array &$validated): ?string
    {
        if (! $request->boolean('price_on_request')) {
            $validated['price_on_request'] = false;

            return null;
        }

        $validated['price_on_request'] = true;
        $validated['price']            = 0;

        return blank($tenant->storefront?->whatsapp_number)
            ? 'Add your WhatsApp number in Storefront Settings first. Customers use it to ask for the price.'
            : null;
    }

    private function authorizeService(Request $request, StorefrontService $storefrontService): void
    {
        abort_unless($storefrontService->tenant_id === $request->user()->tenant_id, 403);
    }
}
