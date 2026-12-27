<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Storefront;
use App\Services\DirectoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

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

        $changedMaterial = collect(self::MATERIAL)
            ->contains(fn ($f) => (string) $storefront->{$f} !== (string) $fields[$f]);

        if (! $optIn) {
            $storefront->fill($fields + [
                'directory_opt_in' => false,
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
        } elseif ($status === Storefront::DIR_APPROVED && $changedMaterial) {
            $status = Storefront::DIR_PENDING;
            $storefront->directory_submitted_at = now();
            $note = 'Your changes were saved and sent for review. Your listing is hidden until they are approved.';
        }

        $storefront->directory_opt_in = true;
        $storefront->directory_status = $status;
        $storefront->directory_terms_accepted_at ??= now();
        $storefront->save();

        $this->audit($storefront, $before, 'directory_listing_updated');

        return back()->with('success', $note ?? 'Directory listing updated.');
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
