<?php

namespace App\Support;

/** The shopper's current choices in the directory, and the links that change one of them. */
class DirectoryFilters
{
    /** @param array{q:string,state:?string,category:?string,delivers:?string,pickup:bool,type:?string} $filters */
    public function __construct(
        private readonly array $filters,
        private readonly string $view = 'shops',
        private readonly string $sort = 'best',
    ) {}

    public function any(): bool
    {
        return $this->active() !== [];
    }

    /** How many choices sit in the filter panel (the search box and state are always on screen). */
    public function panelCount(): int
    {
        return count(array_diff_key($this->active(), ['q' => 1, 'state' => 1]));
    }

    /** Link to the directory with some choices changed; null removes one. Always returns to page 1. */
    public function url(array $change = []): string
    {
        $all = $change + $this->active() + [
            'view' => $this->view === 'shops' ? null : $this->view,
            'sort' => $this->sort === 'best' ? null : $this->sort,
        ];

        // A sort that only one view has must not follow the shopper to the other.
        $view = $all['view'] ?? 'shops';
        if (($all['sort'] ?? null) === ($view === 'items' ? 'name' : 'price')) {
            $all['sort'] = null;
        }

        return route('directory.index', array_filter($all, fn ($v) => $v !== null && $v !== '' && $v !== 'shops'));
    }

    /** @return list<array{label:string,url:string,without:array}> */
    public function chips(): array
    {
        $chips = [];
        foreach ($this->active() as $key => $value) {
            $chips[] = [
                'label' => match ($key) {
                    'q'        => "\"{$value}\"",
                    'state'    => "Shops in {$value}",
                    'category' => (string) config("directory.categories.{$value}"),
                    'delivers' => "Delivers to {$value}",
                    'pickup'   => 'Pickup available',
                    'type'     => $value === 'product' ? 'Products' : 'Services',
                },
                'url'     => $this->url([$key => null]),
                'without' => [$key => null] + $this->filters,
            ];
        }

        return $chips;
    }

    private function active(): array
    {
        return array_filter(['pickup' => $this->filters['pickup'] ? 1 : null] + $this->filters, fn ($v) => $v !== null && $v !== '' && $v !== false);
    }
}
