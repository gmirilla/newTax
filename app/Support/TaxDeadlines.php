<?php

namespace App\Support;

use App\Services\VatService;
use Carbon\CarbonInterface;

/**
 * The next monthly filing dates every Nigerian employer or VAT-registered
 * business faces, for the marketing pages. Each one covers the month before it.
 */
class TaxDeadlines
{
    public const PAYE_DAY = 10;
    public const WHT_DAY  = 21;

    /** @return array<int, array{tax: string, date: CarbonInterface, period: CarbonInterface, days: int, to: string}> soonest first */
    public static function upcoming(CarbonInterface $now): array
    {
        $today = $now->copy()->timezone('Africa/Lagos')->startOfDay();

        $rows = [
            self::row('PAYE', self::PAYE_DAY, 'your State Internal Revenue Service', $today),
            self::row('VAT return', VatService::VAT_FILING_DAY, 'the NRS', $today),
            self::row('Withholding tax', self::WHT_DAY, 'the NRS or your state', $today),
        ];

        usort($rows, fn ($a, $b) => $a['days'] <=> $b['days']);

        return $rows;
    }

    private static function row(string $tax, int $day, string $to, CarbonInterface $today): array
    {
        $month = $today->copy()->startOfMonth();
        if ($today->day > $day) {
            $month = $month->addMonthNoOverflow();
        }
        $date = $month->copy()->day($day);

        return [
            'tax'    => $tax,
            'date'   => $date,
            'period' => $month->copy()->subMonthNoOverflow(),
            'days'   => (int) $today->diffInDays($date),
            'to'     => $to,
        ];
    }
}
