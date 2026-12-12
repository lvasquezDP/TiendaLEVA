<?php

namespace App\Http\Requests\Tenant;

use App\Enums\PurchaseStatus;
use App\Models\Purchase;
use App\Tenancy\TenantContext;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $tenantId = app(TenantContext::class)->id();

        return [
            'supplier_id' => [
                'required',
                'integer',
                Rule::exists('suppliers', 'id')->where('tenant_id', $tenantId),
            ],
            'warehouse_id' => [
                'required',
                'integer',
                Rule::exists('warehouses', 'id')->where('tenant_id', $tenantId),
            ],
            'document_number' => [
                'nullable',
                'string',
                'max:80',
                // Un mismo documento no se puede registrar dos veces con el
                // mismo proveedor, salvo que la compra anterior se cancelara.
                Rule::unique('purchases', 'document_number')
                    ->where('tenant_id', $tenantId)
                    ->where('supplier_id', $this->input('supplier_id'))
                    ->whereNot('status', PurchaseStatus::Canceled->value)
                    ->ignore($this->currentPurchase()),
            ],
            'purchased_at' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => [
                'required',
                'integer',
                Rule::exists('products', 'id')->where('tenant_id', $tenantId),
            ],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'supplier_id.required' => 'Selecciona un proveedor.',
            'supplier_id.exists' => 'El proveedor no pertenece a esta tienda.',
            'warehouse_id.required' => 'Selecciona el almacén de destino.',
            'warehouse_id.exists' => 'El almacén no pertenece a esta tienda.',
            'document_number.unique' => 'Ya hay una compra de este proveedor con ese documento.',
            'purchased_at.required' => 'Indica la fecha de compra.',
            'purchased_at.date' => 'La fecha de compra no es válida.',
            'items.required' => 'Agrega al menos un producto.',
            'items.min' => 'Agrega al menos un producto.',
            'items.*.product_id.required' => 'Selecciona un producto en cada línea.',
            'items.*.product_id.exists' => 'Uno de los productos no pertenece a esta tienda.',
            'items.*.quantity.required' => 'Indica la cantidad.',
            'items.*.quantity.numeric' => 'La cantidad debe ser numérica.',
            'items.*.quantity.gt' => 'La cantidad debe ser mayor que cero.',
            'items.*.unit_cost.required' => 'Indica el costo unitario.',
            'items.*.unit_cost.numeric' => 'El costo debe ser numérico.',
            'items.*.unit_cost.min' => 'El costo no puede ser negativo.',
            'notes.max' => 'Las notas no pueden superar los 1000 caracteres.',
        ];
    }

    /**
     * Compra que se está editando (null al crear una nueva).
     */
    protected function currentPurchase(): ?Purchase
    {
        $purchase = $this->route('purchase');

        return $purchase instanceof Purchase ? $purchase : null;
    }
}
