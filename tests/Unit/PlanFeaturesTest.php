<?php

namespace Tests\Unit;

use App\Models\Plan;
use App\Support\PlanFeatures;
use PHPUnit\Framework\TestCase;

class PlanFeaturesTest extends TestCase
{
    private function plan(string $name, float $price, array $limits): Plan
    {
        return new Plan(['name' => $name, 'price_monthly' => $price, 'limits' => $limits]);
    }

    public function test_a_module_starts_on_the_cheapest_plan_that_has_it(): void
    {
        $plans = collect([
            $this->plan('Big', 18000, ['payroll' => true, 'storefront' => true]),
            $this->plan('Small', 8000, ['payroll' => true]),
            $this->plan('Free', 0, []),
        ]);

        $this->assertSame('Small', PlanFeatures::startsOn($plans, 'payroll'));
        $this->assertSame('Big', PlanFeatures::startsOn($plans, 'storefront'));
        $this->assertNull(PlanFeatures::startsOn($plans, 'manufacturing'));
        $this->assertSame(['payroll', 'storefront'], array_column(PlanFeatures::modules($plans), 'key'));
    }

    public function test_comparison_shows_limits_and_leaves_out_features_no_plan_has(): void
    {
        $rows = PlanFeatures::comparison(collect([
            $this->plan('Free', 0, ['invoices_per_month' => 5, 'payroll_staff' => 10]),
            $this->plan('Paid', 8000, ['invoices_per_month' => null, 'payroll' => true, 'payroll_staff' => 10]),
        ]));

        $this->assertSame(['5', 'Unlimited'], $rows['Invoices each month']);
        // A staff limit means nothing on a plan without payroll.
        $this->assertSame([false, '10'], $rows['Staff on payroll']);
        $this->assertArrayNotHasKey('API access', $rows);
    }

    public function test_summary_wording_for_one_many_and_unlimited(): void
    {
        $lines = PlanFeatures::summary($this->plan('X', 1, ['invoices_per_month' => null, 'customers' => 20, 'users' => 1, 'payroll' => true, 'payroll_staff' => null]));

        $this->assertSame(['Unlimited invoices a month', '20 customers', '1 login', 'Payroll for any number of staff'], $lines);
    }
}
