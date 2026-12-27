<?php

namespace App\Support;

use App\Models\Plan;
use Illuminate\Support\Collection;

/** Turns stored plan limits into the wording on the public pages, so the site always matches what is sold. */
class PlanFeatures
{
    /** limit key => [name, one-line description] */
    private const MODULES = [
        'payroll'         => ['Payroll', 'Salaries, PAYE, pension and NHF, with a payslip for everyone.'],
        'firs'            => ['NRS e-invoicing', 'Send your invoices to the NRS once you have registered with them.'],
        'online_payments' => ['Online invoice payments', 'Customers pay by card or transfer through your own Paystack account.'],
        'inventory'       => ['Stock', 'Items, suppliers, restocking and transfers between locations.'],
        'storefront'      => ['Online shop', 'Sell products and services, and join the Shop Directory.'],
        'manufacturing'   => ['Manufacturing', 'Recipes, production orders, and raw and finished stock.'],
        'maintenance'     => ['Maintenance', 'Equipment, service schedules, breakdowns and repair costs.'],
    ];

    /** Number limits, then on/off features, in display order. */
    private const ROWS = [
        'invoices_per_month' => 'Invoices each month',
        'quotes_per_month'   => 'Quotes each month',
        'customers'          => 'Customers',
        'users'              => 'People with a login',
        'payroll_staff'      => 'Staff on payroll',
        'payroll'            => 'Payroll and PAYE',
        'firs'               => 'NRS e-invoicing',
        'advanced_reports'   => 'Balance sheet, trial balance and ledger',
        'online_payments'    => 'Online invoice payments',
        'inventory'          => 'Stock',
        'inventory_reports'  => 'Stock reports',
        'storefront'         => 'Online shop and directory listing',
        'manufacturing'      => 'Manufacturing',
        'maintenance'        => 'Equipment maintenance',
        'api_access'         => 'API access',
    ];

    private const COUNTED = ['invoices_per_month', 'quotes_per_month', 'customers', 'users', 'payroll_staff'];

    /** Modules with the name of the cheapest listed plan that has them. Modules on no listed plan are left out. */
    public static function modules(Collection $plans): array
    {
        $out = [];
        foreach (self::MODULES as $key => [$name, $text]) {
            $plan = $plans->sortBy('price_monthly')->first(fn (Plan $p) => $p->allows($key));
            if ($plan) {
                $out[] = ['key' => $key, 'name' => $name, 'text' => $text, 'plan' => $plan->name];
            }
        }

        return $out;
    }

    /** Name of the cheapest listed plan with a feature, or null. */
    public static function startsOn(Collection $plans, string $key): ?string
    {
        return $plans->sortBy('price_monthly')->first(fn (Plan $p) => $p->allows($key))?->name;
    }

    /** Rows for the comparison table: label => one cell per plan (text, true or false). */
    public static function comparison(Collection $plans): array
    {
        $rows = [];
        foreach (self::ROWS as $key => $label) {
            $cells = $plans->map(fn (Plan $p) => self::cell($p, $key))->values()->all();
            if (array_filter($cells)) {
                $rows[$label] = $cells;
            }
        }

        return $rows;
    }

    /** Short list for a plan column. */
    public static function summary(Plan $plan): array
    {
        $count = fn (string $key, string $one, string $many) => match (true) {
            self::cell($plan, $key) === 'Unlimited' => "Unlimited {$many}",
            (int) $plan->limit($key) === 1          => "1 {$one}",
            default                                 => number_format((int) $plan->limit($key)) . " {$many}",
        };

        $lines = [
            $count('invoices_per_month', 'invoice a month', 'invoices a month'),
            $count('customers', 'customer', 'customers'),
            $count('users', 'login', 'logins'),
        ];
        if ($plan->allows('payroll')) {
            $lines[] = 'Payroll for ' . (is_null($plan->limit('payroll_staff')) ? 'any number of staff' : "up to {$plan->limit('payroll_staff')} staff");
        }
        foreach (['firs', 'advanced_reports', 'online_payments', 'inventory', 'storefront', 'manufacturing', 'maintenance'] as $key) {
            if ($plan->allows($key)) {
                $lines[] = self::ROWS[$key];
            }
        }

        return $lines;
    }

    private static function cell(Plan $plan, string $key): string|bool
    {
        if (! in_array($key, self::COUNTED, true)) {
            return $plan->allows($key);
        }

        $value = $plan->limit($key);
        if ($key === 'payroll_staff' && ! $plan->allows('payroll')) {
            return false;
        }

        // null means no limit; very large numbers are used the same way.
        return is_null($value) || $value >= 999 ? 'Unlimited' : ((int) $value > 0 ? number_format((int) $value) : false);
    }
}
