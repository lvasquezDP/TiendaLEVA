<?php

namespace App\Policies;

use App\Enums\MembershipRole;
use App\Models\Tenant;
use App\Models\User;

class TenantPolicy
{
    public function update(User $user, Tenant $tenant): bool
    {
        if ($user->is_platform_admin) {
            return true;
        }

        return $user->memberships()
            ->where('tenant_id', $tenant->id)
            ->whereIn('role', [MembershipRole::Owner->value, MembershipRole::Admin->value])
            ->exists();
    }

    public function manageBilling(User $user, Tenant $tenant): bool
    {
        if ($user->is_platform_admin) {
            return true;
        }

        return $user->memberships()
            ->where('tenant_id', $tenant->id)
            ->where('role', MembershipRole::Owner->value)
            ->exists();
    }
}
