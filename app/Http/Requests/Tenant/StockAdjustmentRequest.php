<?php

namespace App\Http\Requests\Tenant;

use App\Tenancy\TenantContext;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StockAdjustmentRequest extends FormRequest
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
            'warehouse_id' => [
                'required',
                'integer',
                Rule::exists('warehouses', 'id')->where('tenant_id', $tenantId),
            ],
            'new_quantity' => ['required', 'numeric', 'min:0'],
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
            'warehouse_id.required' => 'Selecciona un almacén.',
            'warehouse_id.exists' => 'El almacén no pertenece a esta tienda.',
            'new_quantity.required' => 'Indica la cantidad contada.',
            'new_quantity.numeric' => 'La cantidad debe ser numérica.',
            'new_quantity.min' => 'La cantidad no puede ser negativa.',
            'notes.max' => 'La nota no puede superar los 500 caracteres.',
        ];
    }
}
