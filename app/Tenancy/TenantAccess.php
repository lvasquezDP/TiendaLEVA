<?php

namespace App\Tenancy;

use App\Enums\MembershipRole;
use App\Models\Membership;
use App\Models\Tenant;
use App\Models\User;

class TenantAccess
{
    public function membershipFor(?User $user, ?Tenant $tenant): ?Membership
    {
        if ($user === null || $tenant === null) {
            return null;
        }

        return $user->memberships()
            ->where('tenant_id', $tenant->id)
            ->first();
    }

    public function role(?User $user, ?Tenant $tenant): ?MembershipRole
    {
        if ($user === null || $tenant === null) {
            return null;
        }

        if ($user->is_platform_admin) {
            return MembershipRole::Owner;
        }

        $membership = $this->membershipFor($user, $tenant);

        return $membership !== null ? MembershipRole::tryFrom($membership->role) : null;
    }

    public function can(?User $user, ?Tenant $tenant, string $permission): bool
    {
        if ($user === null || $tenant === null) {
            return false;
        }

        if ($user->is_platform_admin) {
            return true;
        }

        return $this->role($user, $tenant)?->can($permission) ?? false;
    }

    /**
     * @return list<string>
     */
    public function permissions(?User $user, ?Tenant $tenant): array
    {
        if ($user === null || $tenant === null) {
            return [];
        }

        if ($user->is_platform_admin) {
            return MembershipRole::permissionList();
        }

        return $this->role($user, $tenant)?->permissions() ?? [];
    }
}
