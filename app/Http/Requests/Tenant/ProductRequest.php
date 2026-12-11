<?php

namespace App\Http\Requests\Tenant;

use App\Tenancy\TenantContext;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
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
        $product = $this->route('product');

        return [
            'name' => ['required', 'string', 'max:255'],
            'sku' => [
                'required',
                'string',
                'max:80',
                Rule::unique('products', 'sku')->where('tenant_id', $tenantId)->ignore($product),
            ],
            'barcode' => [
                'nullable',
                'string',
                'max:80',
                Rule::unique('products', 'barcode')->where('tenant_id', $tenantId)->ignore($product),
            ],
            'category_id' => [
                'nullable',
                'integer',
                Rule::exists('categories', 'id')->where('tenant_id', $tenantId),
            ],
            'tax_id' => [
                'nullable',
                'integer',
                Rule::exists('taxes', 'id')->where('tenant_id', $tenantId),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'unit' => ['required', 'string', Rule::in(array_keys(config('catalog.units', [])))],
            'price' => ['required', 'numeric', 'min:0'],
            'cost' => ['nullable', 'numeric', 'min:0'],
            'track_stock' => ['boolean'],
            'is_active' => ['boolean'],
            'warehouse_id' => [
                'nullable',
                'integer',
                Rule::exists('warehouses', 'id')->where('tenant_id', $tenantId),
            ],
            'initial_stock' => ['nullable', 'numeric', 'min:0'],
            'min_stock' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'El nombre del producto es obligatorio.',
            'name.max' => 'El nombre no puede superar los 255 caracteres.',
            'sku.required' => 'El SKU es obligatorio.',
            'sku.max' => 'El SKU no puede superar los 80 caracteres.',
            'sku.unique' => 'Ese SKU ya existe en esta tienda.',
            'barcode.max' => 'El código de barras no puede superar los 80 caracteres.',
            'barcode.unique' => 'Ese código de barras ya existe en esta tienda.',
            'category_id.exists' => 'La categoría no pertenece a esta tienda.',
            'tax_id.exists' => 'El impuesto no pertenece a esta tienda.',
            'unit.required' => 'La unidad es obligatoria.',
            'unit.in' => 'Selecciona una unidad válida.',
            'price.required' => 'El precio es obligatorio.',
            'price.numeric' => 'El precio debe ser numérico.',
            'price.min' => 'El precio no puede ser negativo.',
            'cost.numeric' => 'El costo debe ser numérico.',
            'cost.min' => 'El costo no puede ser negativo.',
            'warehouse_id.exists' => 'El almacén no pertenece a esta tienda.',
            'initial_stock.numeric' => 'El stock inicial debe ser numérico.',
            'initial_stock.min' => 'El stock inicial no puede ser negativo.',
            'min_stock.numeric' => 'El stock mínimo debe ser numérico.',
            'min_stock.min' => 'El stock mínimo no puede ser negativo.',
        ];
    }
}
