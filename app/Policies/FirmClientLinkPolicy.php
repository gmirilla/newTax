<?php

namespace App\Policies;

use App\Models\FirmClientLink;
use App\Models\User;

class FirmClientLinkPolicy
{
    public function enter(User $user, FirmClientLink $link): bool
    {
        // A shared proxy account, or someone already inside a client, must not hop on to a third company.
        if ($user->is_partner_proxy || session()->has('partner_origin_user_id')) {
            return false;
        }

        return $user->tenant_id == $link->firm_tenant_id && $user->isAccountant() && $link->isActive();
    }

    public function approve(User $user, FirmClientLink $link): bool
    {
        return $user->tenant_id == $link->pendingApprovalTenantId() && $user->isAdmin();
    }

    public function revoke(User $user, FirmClientLink $link): bool
    {
        return ($user->tenant_id == $link->firm_tenant_id || $user->tenant_id == $link->client_tenant_id)
            && $user->isAdmin();
    }
}
