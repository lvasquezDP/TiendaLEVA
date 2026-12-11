<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Tenancy\TenantContext;

abstract class TenantController extends Controller
{
    protected function tenant(): Tenant
    {
        $tenant = app(TenantContext::class)->get();

        abort_if($tenant === null, 404);

        return $tenant;
    }
}
