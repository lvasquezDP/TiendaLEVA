<?php

namespace App\Services\Pos;

use App\Models\Membership;
use Illuminate\Support\Str;

class PosCashierResolver
{
    public function resolve(int $tenantId, mixed $uuid): ?Membership
    {
        if (! is_string($uuid) || trim($uuid) === '') {
            return null;
        }

        $membership = Membership::query()
            ->where('tenant_id', $tenantId)
            ->where('uuid', Str::lower(trim($uuid)))
            ->with('user:id,name')
            ->first();

        if ($membership === null || ! $membership->canOperatePos()) {
            return null;
        }

        return $membership;
    }
}
