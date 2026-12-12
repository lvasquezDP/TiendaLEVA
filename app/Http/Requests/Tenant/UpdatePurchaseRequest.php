<?php

namespace App\Http\Requests\Tenant;

/**
 * Las reglas son las mismas que al crear: la validación del documento ignora
 * la compra actual gracias a `currentPurchase()`.
 */
class UpdatePurchaseRequest extends StorePurchaseRequest {}
