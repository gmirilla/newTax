<?php

namespace App\Support;

/** "20+ orders completed": rounded down to a step, and silent until there is enough to mean something. */
class OrderBadge
{
    public static function label(int $orders): ?string
    {
        $reached = array_filter((array) config('directory.order_steps'), fn ($step) => $step <= $orders);

        return $reached ? number_format(max($reached)) . '+ orders completed' : null;
    }
}
