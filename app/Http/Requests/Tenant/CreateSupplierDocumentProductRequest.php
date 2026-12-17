<?php

namespace App\Http\Requests\Tenant;

use App\Tenancy\TenantContext;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateSupplierDocumentProductRequest extends FormRequest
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
        $document = $this->route('supplierDocument');
        $documentId = $document?->id ?? 0;

        return [
            'line_id' => [
                'required',
                'integer',
                Rule::exists('supplier_document_lines', 'id')
                    ->where('tenant_id', $tenantId)
                    ->where('supplier_document_id', $documentId),
            ],
            'name' => ['required', 'string', 'max:255'],
            'sku' => [
                'required',
                'string',
                'max:80',
                Rule::unique('products', 'sku')->where('tenant_id', $tenantId),
            ],
            'barcode' => [
                'nullable',
                'string',
                'max:80',
                Rule::unique('products', 'barcode')->where('tenant_id', $tenantId),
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
            'unit' => ['required', 'string', Rule::in(array_keys((array) config('catalog.units', [])))],
            'price' => ['required', 'numeric', 'min:0'],
            'cost' => ['nullable', 'numeric', 'min:0'],
            'track_stock' => ['boolean'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'line_id.required' => 'La línea del documento es obligatoria.',
            'line_id.exists' => 'La línea no pertenece a este documento.',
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
        ];
    }
}
