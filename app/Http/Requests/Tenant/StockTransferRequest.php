<?php

namespace App\Http\Requests\Tenant;

use App\Tenancy\TenantContext;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StockTransferRequest extends FormRequest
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
            'product_id' => [
                'required',
                'integer',
                Rule::exists('products', 'id')->where('tenant_id', $tenantId),
            ],
            'from_warehouse_id' => [
                'required',
                'integer',
                Rule::exists('warehouses', 'id')->where('tenant_id', $tenantId),
            ],
            'to_warehouse_id' => [
                'required',
                'integer',
                Rule::exists('warehouses', 'id')->where('tenant_id', $tenantId),
                'different:from_warehouse_id',
            ],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'product_id.required' => 'Selecciona un producto.',
            'product_id.exists' => 'El producto no pertenece a esta tienda.',
            'from_warehouse_id.required' => 'Selecciona el almacén de origen.',
            'from_warehouse_id.exists' => 'El almacén de origen no pertenece a esta tienda.',
            'to_warehouse_id.required' => 'Selecciona el almacén de destino.',
            'to_warehouse_id.exists' => 'El almacén de destino no pertenece a esta tienda.',
            'to_warehouse_id.different' => 'El almacén de destino debe ser distinto al de origen.',
            'quantity.required' => 'Indica la cantidad a transferir.',
            'quantity.numeric' => 'La cantidad debe ser numérica.',
            'quantity.gt' => 'La cantidad debe ser mayor que cero.',
            'notes.max' => 'La nota no puede superar los 500 caracteres.',
        ];
    }
}
