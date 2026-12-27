<?php

namespace Tests\Unit;

use App\Support\TaxDeadlines;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class TaxDeadlinesTest extends TestCase
{
    private function dates(string $now): array
    {
        return array_map(
            fn ($d) => [$d['tax'], $d['date']->toDateString(), $d['period']->format('Y-m'), $d['days']],
            TaxDeadlines::upcoming(Carbon::parse($now, 'Africa/Lagos')),
        );
    }

    public function test_early_in_the_month_everything_is_due_this_month(): void
    {
        $this->assertSame([
            ['PAYE', '2026-05-10', '2026-04', 5],
            ['VAT return', '2026-05-21', '2026-04', 16],
            ['Withholding tax', '2026-05-21', '2026-04', 16],
        ], $this->dates('2026-05-05 09:00'));
    }

    public function test_a_deadline_still_shows_on_the_day_and_moves_on_the_day_after(): void
    {
        $this->assertSame(['PAYE', '2026-05-10', '2026-04', 0], $this->dates('2026-05-10 23:30')[0]);
        // PAYE has moved to June, so VAT is now the soonest.
        $this->assertSame(['VAT return', '2026-05-21', '2026-04', 10], $this->dates('2026-05-11 00:10')[0]);
        $this->assertSame(['PAYE', '2026-06-10', '2026-05', 30], $this->dates('2026-05-11 00:10')[2]);
    }

    public function test_year_end_and_month_end_roll_over_correctly(): void
    {
        $this->assertSame(['PAYE', '2027-01-10', '2026-12', 14], $this->dates('2026-12-27 12:00')[0]);
        $this->assertSame(['PAYE', '2027-02-10', '2027-01', 10], $this->dates('2027-01-31 12:00')[0]);
    }

    public function test_the_day_is_counted_in_nigerian_time(): void
    {
        // 23:30 UTC on the 10th is already the 11th in Lagos.
        $rows = TaxDeadlines::upcoming(Carbon::parse('2026-05-10 23:30', 'UTC'));
        $this->assertSame('VAT return', $rows[0]['tax']);
    }
}
