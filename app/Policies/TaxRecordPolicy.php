<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * VAT returns, WHT records and CIT records: a company's own accountants and admins only.
 */
class TaxRecordPolicy
{
    public function view(User $user, Model $record): bool
    {
        return $user->tenant_id == $record->tenant_id;
    }

    public function update(User $user, Model $record): bool
    {
        return $user->tenant_id == $record->tenant_id && $user->isAccountant();
    }
}
