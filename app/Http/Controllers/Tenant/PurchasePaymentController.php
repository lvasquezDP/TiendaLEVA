<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Requests\Tenant\StorePurchasePaymentRequest;
use App\Models\Purchase;
use App\Services\Purchasing\PurchasePaymentManager;
use Illuminate\Http\RedirectResponse;

class PurchasePaymentController extends TenantController
{
    public function store(
        StorePurchasePaymentRequest $request,
        Purchase $purchase,
        PurchasePaymentManager $manager,
    ): RedirectResponse {
        $manager->register($purchase, $request->user(), $request->validated());

        return back()->with('success', 'Pago a proveedor registrado.');
    }
}
