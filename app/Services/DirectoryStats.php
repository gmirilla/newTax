<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Daily totals per listing. No address, cookie or visitor id is ever stored. */
class DirectoryStats
{
    public const KINDS = ['views', 'looks', 'visits', 'whatsapp'];

    private const NOT_PEOPLE = '/bot|crawl|spider|slurp|preview|facebookexternalhit|whatsapp|curl|wget|python|headless|monitor/i';

    /** Add one to today's total for each shop, once the page has been sent. */
    public function count(Request $request, array $storefrontIds, string $kind): void
    {
        $agent = (string) $request->userAgent();
        $user  = $request->user();
        if (! in_array($kind, self::KINDS, true) || $agent === '' || preg_match(self::NOT_PEOPLE, $agent) || $user?->is_superadmin) {
            return;
        }
        $own = $user?->tenant?->storefront?->id;
        $ids = collect($storefrontIds)->map(fn ($id) => (int) $id)->unique()->reject(fn ($id) => $id === (int) $own)->sort()->values();

        if ($ids->isNotEmpty()) {
            defer(function () use ($ids, $kind) {
                // Counting must never be the reason a page fails.
                rescue(fn () => $this->add($ids->all(), $kind));
            });
        }
    }

    /** One statement for the whole page; ids are sorted so two pages never wait on each other in a circle. */
    public function add(array $ids, string $kind): void
    {
        $day = now()->toDateString();
        DB::table('directory_stats')->upsert(
            array_map(fn ($id) => ['storefront_id' => $id, 'day' => $day, $kind => 1], $ids),
            ['storefront_id', 'day'],
            [$kind => DB::raw("directory_stats.{$kind} + 1")],
        );
    }

    /**
     * The last $days days including today, with a row for every day, plus totals for the period before.
     *
     * @return array{days:Collection,totals:array<string,int>,before:array<string,int>}
     */
    public function report(int $storefrontId, int $days = 30): array
    {
        $start = now()->startOfDay()->subDays($days - 1);
        $rows  = DB::table('directory_stats')->where('storefront_id', $storefrontId)
            ->where('day', '>=', $start->copy()->subDays($days)->toDateString())->get()
            ->keyBy(fn ($r) => substr((string) $r->day, 0, 10));

        $period = fn ($from) => collect(range(0, $days - 1))->map(function ($i) use ($from, $rows) {
            $day = $from->copy()->addDays($i);
            $row = $rows->get($day->toDateString());

            return ['day' => $day] + collect(self::KINDS)->mapWithKeys(fn ($k) => [$k => (int) ($row->{$k} ?? 0)])->all();
        });
        $sum = fn (Collection $p) => collect(self::KINDS)->mapWithKeys(fn ($k) => [$k => (int) $p->sum($k)])->all();
        $now = $period($start);

        return ['days' => $now, 'totals' => $sum($now), 'before' => $sum($period($start->copy()->subDays($days)))];
    }
}
