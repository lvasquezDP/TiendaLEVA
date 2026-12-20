<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Tenancy\TenantContext;
use Illuminate\Contracts\View\View;

class PosShellController extends Controller
{
    public function show(): View
    {
        $tenant = app(TenantContext::class)->get();

        abort_if($tenant === null, 404);

        return view('pos', [
            'tenantName' => $tenant->name,
            'tenantSlug' => $tenant->slug,
            'currency' => $tenant->currency,
        ]);
    }
}
