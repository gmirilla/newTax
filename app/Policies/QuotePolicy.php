<?php

namespace App\Policies;

use App\Models\Quote;
use App\Models\User;

class QuotePolicy
{
    public function view(User $user, Quote $quote): bool
    {
        return $user->tenant_id == $quote->tenant_id;
    }

    public function update(User $user, Quote $quote): bool
    {
        return $user->tenant_id == $quote->tenant_id && $user->isAccountant();
    }

    public function delete(User $user, Quote $quote): bool
    {
        return $this->update($user, $quote);
    }
}
