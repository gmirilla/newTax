<?php

namespace App\Policies;

use App\Models\Payroll;
use App\Models\PayrollItem;
use App\Models\User;

class PayrollPolicy
{
    public function view(User $user, Payroll $payroll): bool
    {
        return $user->tenant_id == $payroll->tenant_id && $user->isAccountant();
    }

    public function update(User $user, Payroll $payroll): bool
    {
        return $this->view($user, $payroll);
    }

    /** A payslip belongs to a company through its payroll run (items carry no tenant_id). */
    public function viewItem(User $user, PayrollItem $item): bool
    {
        $payroll = $item->payroll()->withoutGlobalScope('tenant')->first();

        return $payroll !== null && $this->view($user, $payroll);
    }
}
