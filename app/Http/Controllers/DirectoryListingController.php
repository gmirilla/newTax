<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Storefront;
use App\Services\DirectoryApproval;
use App\Services\DirectoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Owner side of the Shop Directory: opt in/out and edit the listing. */
class DirectoryListingController extends Controller
{
    /** Changing any of these on a live listing sends it back for review. */
    private const MATERIAL = ['directory_name', 'directory_tagline', 'directory_category', 'directory_keywords'];

    public function update(Request $request, DirectoryService $directory): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isAccountant(), 403);

        $tenant = $user->tenant;

        $validated = $request->validate([
            'directory_opt_in'        => 'boolean',
            'directory_name'          => 'nullable|string|max:120',
            'directory_tagline'       => 'nullable|string|max:160',
            'directory_category'      => ['nullable', Rule::in(array_keys(config('directory.categories')))],
            'directory_keywords'      => 'nullable|string|max:255',
            'directory_city'          => 'nullable|string|max:80',
            'directory_state'         => ['nullable', Rule::in(config('nigeria_states'))],
            'directory_show_whatsapp' => 'boolean',
            'directory_show_phone'    => 'boolean',
            'directory_show_address'  => 'boolean',
            'directory_show_items'    => 'boolean',
            'directory_show_orders'   => 'boolean',
            'directory_show_reviews'  => 'boolean',
            'accept_terms'            => 'boolean',
        ]);

        $storefront = Storefront::withoutGlobalScope('tenant')->firstOrCreate(['tenant_id' => $tenant->id]);
        $before     = $storefront->only(['directory_opt_in', 'directory_status']);
        $optIn      = $request->boolean('directory_opt_in');

        $fields = [
            'directory_name'          => $this->clean($validated['directory_name'] ?? null),
            'directory_tagline'       => $this->clean($validated['directory_tagline'] ?? null),
            'directory_category'      => $validated['directory_category'] ?? null,
            'directory_keywords'      => $this->clean($validated['directory_keywords'] ?? null),
            'directory_city'          => $this->clean($validated['directory_city'] ?? null),
            'directory_state'         => $validated['directory_state'] ?? null,
            'directory_show_whatsapp' => $request->boolean('directory_show_whatsapp'),
            'directory_show_phone'    => $request->boolean('directory_show_phone'),
            'directory_show_address'  => $request->boolean('directory_show_address'),
        ];

        if ($request->has('directory_show_items')) {
            $fields['directory_show_items'] = $request->boolean('directory_show_items');
            // The owner has now seen and chosen this, so no notice period is needed.
            $fields['directory_items_from'] = $fields['directory_show_items'] ? now() : null;
        }

        foreach (['directory_show_orders', 'directory_show_reviews'] as $field) {
            if ($request->has($field)) {
                $fields[$field] = $request->boolean($field);
            }
        }

        $changedMaterial = collect(self::MATERIAL)
            ->contains(fn ($f) => (string) $storefront->{$f} !== (string) $fields[$f]);

        if (! $optIn) {
            $storefront->fill($fields + [
                'directory_opt_in' => false,
                'directory_listed_since' => null, // "Listed since" must not count time spent off the directory
                // A suspended shop stays suspended so opting out and in again is not a way round it.
                'directory_status' => $storefront->directory_status === Storefront::DIR_SUSPENDED
                    ? Storefront::DIR_SUSPENDED : Storefront::DIR_NONE,
            ])->save();

            $this->audit($storefront, $before, 'directory_listing_removed');

            return back()->with('success', 'Your shop is no longer listed in the directory.');
        }

        // Save the details as a draft first so nothing typed is lost if something is missing.
        $storefront->fill($fields);
        $missing = $directory->missing($tenant, $storefront);

        if (! $storefront->directory_terms_accepted_at && ! $request->boolean('accept_terms')) {
            $missing['accept_terms'] = 'Tick the box to accept the directory terms.';
        }

        if ($missing) {
            $storefront->directory_opt_in = false;
            $storefront->save();

            return back()->withInput()->withErrors(['directory' => array_values($missing)]);
        }

        $status = $storefront->directory_status;
        $note   = null;

        if ($status === Storefront::DIR_SUSPENDED) {
            $storefront->directory_opt_in = false;
            $storefront->save();

            return back()->withInput()->withErrors(['directory' => ['This listing was suspended. Contact support to have it reviewed.']]);
        }

        if (in_array($status, [Storefront::DIR_NONE, Storefront::DIR_REJECTED], true)) {
            $status = Storefront::DIR_PENDING;
            $storefront->directory_submitted_at = now();
            $note = 'Your shop was submitted for review. It appears in the directory once approved.';
        } elseif ($status === Storefront::DIR_APPROVED && $changedMaterial && app(DirectoryApproval::class)->canSkipReview($storefront)) {
            $storefront->directory_auto_approved_at = now();
            $auto = true;
            $note = 'Your changes are live.';
        } elseif ($status === Storefront::DIR_APPROVED && $changedMaterial) {
            $status = Storefront::DIR_PENDING;
            $storefront->directory_submitted_at = now();
            $note = 'Your changes were saved and sent for review. Your listing is hidden until they are approved.';
        }

        $storefront->directory_opt_in = true;
        $storefront->directory_status = $status;
        $storefront->directory_terms_accepted_at ??= now();
        $storefront->save();

        $this->audit($storefront, $before, isset($auto) ? 'directory_listing_auto_approved' : 'directory_listing_updated');

        return back()->with('success', $note ?? 'Directory listing updated.');
    }

    /** The listing card as shoppers would see it with what is typed in the form. Saves nothing. */
    public function preview(Request $request, DirectoryService $directory): View
    {
        $user = $request->user();
        abort_unless($user->isAccountant(), 403);

        $storefront = $user->tenant->storefront ?? new Storefront(['tenant_id' => $user->tenant_id]);

        // Half-typed or odd input is ignored or cut, never an error: this only feeds a picture.
        foreach (['directory_name' => 120, 'directory_tagline' => 160, 'directory_city' => 80] as $field => $max) {
            if (is_string($request->query($field))) {
                $storefront->{$field} = $this->clean(mb_substr($request->query($field), 0, $max));
            }
        }
        foreach (['directory_category' => array_keys(config('directory.categories')), 'directory_state' => config('nigeria_states')] as $field => $allowed) {
            if (in_array($request->query($field), $allowed, true)) {
                $storefront->{$field} = $request->query($field);
            }
        }
        foreach (['whatsapp', 'phone', 'address', 'items', 'orders'] as $part) {
            if ($request->has("directory_show_{$part}")) {
                $storefront->{"directory_show_{$part}"} = $request->boolean("directory_show_{$part}");
            }
        }
        $storefront->directory_name  ??= $user->tenant->name;
        $storefront->directory_city  ??= $user->tenant->city;
        $storefront->directory_state ??= $user->tenant->state;

        return view('directory.preview', ['c' => $directory->preview($storefront, $user->tenant)['card'], 's' => null]);
    }

    private function clean(?string $value): ?string
    {
        $value = trim(strip_tags((string) $value));

        return $value === '' ? null : $value;
    }

    private function audit(Storefront $storefront, array $before, string $event): void
    {
        AuditLog::record(
            $event,
            $storefront,
            $before,
            $storefront->only(['directory_opt_in', 'directory_status']),
            'directory',
        );
    }
}
