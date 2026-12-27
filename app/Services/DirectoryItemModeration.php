<?php

namespace App\Services;

use App\Models\DirectoryReport;
use App\Models\Storefront;
use App\Models\StorefrontProduct;
use App\Models\StorefrontService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Holding, hiding and allowing single products and services in the public directory. */
class DirectoryItemModeration
{
    private const MODELS = ['product' => StorefrontProduct::class, 'service' => StorefrontService::class];

    public function find(string $type, int $id): StorefrontProduct|StorefrontService
    {
        abort_unless(isset(self::MODELS[$type]), 404);

        return self::MODELS[$type]::withoutGlobalScope('tenant')->findOrFail($id);
    }

    public function set(Model $item, string $hold, ?string $reason): void
    {
        $item->forceFill(['directory_hold' => $hold, 'directory_hold_reason' => $reason])->save();
    }

    /** Items from listed shops that are held, hidden or reported, for the moderator. */
    public function queue(): Collection
    {
        $shops = Storefront::withoutGlobalScope('tenant')->with('tenant:id,name,slug')
            ->where('directory_opt_in', true)->get()->keyBy('tenant_id');
        $reports = DirectoryReport::where('status', DirectoryReport::OPEN)->whereNotNull('item_type')->get()
            ->groupBy(fn ($r) => "{$r->item_type}:{$r->item_id}");

        return collect(self::MODELS)->flatMap(function (string $model, string $type) use ($shops, $reports) {
            $reported = $reports->keys()->filter(fn ($k) => str_starts_with($k, "$type:"))->map(fn ($k) => (int) substr($k, strlen($type) + 1));

            return $model::withoutGlobalScope('tenant')
                ->whereIn('tenant_id', $shops->keys())->where('is_published', true)
                ->where(fn ($q) => $q->whereIn('directory_hold', ['held', 'hidden'])->orWhereIn('id', $reported))
                ->get()
                ->map(fn ($m) => [
                    'type'    => $type,
                    'id'      => $m->id,
                    'name'    => $this->name($m),
                    'shop'    => $shops[$m->tenant_id]->directory_name ?: $shops[$m->tenant_id]->tenant?->name,
                    'url'     => $shops[$m->tenant_id]->tenant ? route("storefront.$type", [$shops[$m->tenant_id]->tenant->slug, $m->id]) : null,
                    'hold'    => $m->directory_hold,
                    'reason'  => $m->directory_hold_reason,
                    'reports' => $reports->get("$type:{$m->id}", collect()),
                ]);
        })->sortBy(fn ($i) => $i['hold'] === 'hidden' ? 1 : 0)->values();
    }

    /**
     * Every published item of one shop as a moderator needs to see it, problems first.
     *
     * @return Collection<int,array>
     */
    public function allFor(Storefront $shop, int $limit = 100): Collection
    {
        return collect(self::MODELS)->flatMap(fn (string $model, string $type) => $model::withoutGlobalScope('tenant')
            ->with(['images' => fn ($q) => $q->withoutGlobalScope('tenant')])
            ->where('tenant_id', $shop->tenant_id)->where('is_published', true)
            ->orderByRaw("case when directory_hold in ('held', 'hidden') then 0 else 1 end")->orderBy('id')->limit($limit)->get()
            ->map(fn ($m) => [
                'type'   => $type,
                'id'     => $m->id,
                'name'   => $this->name($m),
                'text'   => Str::limit(trim(Str::after($m->directoryText(), $this->name($m))), 200),
                'photos' => $m->images->map(fn ($i) => $i->thumbUrl())->all(),
                'url'    => route("storefront.$type", [$shop->tenant->slug, $m->id]),
                'hold'   => $m->directory_hold,
                'reason' => $m->directory_hold_reason,
            ]))->sortBy(fn ($i) => in_array($i['hold'], ['held', 'hidden'], true) ? 0 : 1)->take($limit)->values();
    }

    /** What the owner sees in settings: their own items that are not in the directory, and why. */
    public function withheldFor(int $tenantId): Collection
    {
        return collect(self::MODELS)->flatMap(fn (string $model) => $model::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)->where('is_published', true)
            ->whereIn('directory_hold', ['held', 'hidden'])->get()
            ->map(fn ($m) => ['name' => $this->name($m), 'hold' => $m->directory_hold, 'reason' => $m->directory_hold_reason]))->values();
    }

    /** Re-check every published item, for example after the watch list changes. Returns how many are now held. */
    public function screenAll(): int
    {
        $held = 0;
        foreach (self::MODELS as $model) {
            $model::withoutGlobalScope('tenant')->where('is_published', true)
                ->where(fn ($q) => $q->whereNull('directory_hold')->orWhere('directory_hold', 'held'))
                ->chunkById(200, function ($items) use (&$held) {
                    foreach ($items as $item) {
                        $item->screenForDirectory();
                        $item->saveQuietly();
                        $held += $item->directory_hold === 'held' ? 1 : 0;
                    }
                });
        }

        return $held;
    }

    private function name(Model $m): string
    {
        return $m instanceof StorefrontProduct
            ? (string) \App\Models\InventoryItem::withoutGlobalScopes()->whereKey($m->inventory_item_id)->value('name')
            : (string) $m->name;
    }
}
